<?php
declare(strict_types=1);

date_default_timezone_set('Europe/Berlin');

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

$format = $_GET['format'] ?? '';

if (!in_array($format, ['csv', 'json'], true)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Ungültiges Exportformat.');
}

$metrics = [
    'page_views',
    'form_submissions',
    'pdf_generated',
    'zip_generated',
    'flatten_performed',
    'processing_time_ms',
    'processing_count',
    'generation_errors',
    'ua1_checks',
    'ua1_passed',
    'ua1_failed',
    'ua1_errors',
    'ua1_violations',
    'ua2_checks',
    'ua2_passed',
    'ua2_failed',
    'ua2_errors',
    'ua2_violations'
];

try {
    // Datenbank ausschließlich lesend öffnen.

    $db = new PDO(
        'sqlite:/var/www/storage/analytics/statistics.sqlite',
        null,
        null,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY
        ]
    );

    $db->exec('PRAGMA query_only = ON');
    $db->exec('PRAGMA busy_timeout = 1000');

    // Alle vorhandenen Statistikdaten auslesen.

    $rows = $db->query("
        SELECT date, metric, value
        FROM daily_statistics
        ORDER BY date ASC, metric ASC
    ")->fetchAll();

    $daily = [];
    $totals = array_fill_keys($metrics, 0);

    foreach ($rows as $row) {

        $date = $row['date'];
        $metric = $row['metric'];
        $value = (int) $row['value'];

        if (!array_key_exists($metric, $totals)) {
            continue;
        }

        if (!isset($daily[$date])) {
            $daily[$date] = array_fill_keys($metrics, 0);
        }

        $daily[$date][$metric] = $value;
        $totals[$metric] += $value;
    }

    $dates = array_keys($daily);

    $firstDate = $dates !== []
        ? min($dates)
        : null;

    $lastDate = $dates !== []
        ? max($dates)
        : null;

    $timestamp = date('Y-m-d_H-i-s');

    $filename = 'pdf-form-studio-analytics-'
        . $timestamp
        . '.'
        . $format;

    // CSV-Export

    if ($format === 'csv') {

        $output = fopen('php://temp', 'w+b');

        if ($output === false) {
            throw new RuntimeException(
                'CSV konnte nicht erstellt werden.'
            );
        }

        // UTF-8 BOM für Excel-Kompatibilität.

        fwrite($output, "\xEF\xBB\xBF");

        $columns = array_merge(
            ['date'],
            $metrics,
            ['average_processing_time_ms']
        );

        fputcsv(
            $output,
            $columns,
            ';',
            '"',
            ''
        );

        foreach ($daily as $date => $values) {

            $line = [$date];

            foreach ($metrics as $metric) {
                $line[] = $values[$metric];
            }

            $count = $values['processing_count'];

            $average = $count > 0
                ? number_format(
                    $values['processing_time_ms'] / $count,
                    2,
                    ',',
                    ''
                )
                : '';

            $line[] = $average;

            fputcsv(
                $output,
                $line,
                ';',
                '"',
                ''
            );
        }

        rewind($output);

        $content = stream_get_contents($output);

        fclose($output);

        if ($content === false) {
            throw new RuntimeException(
                'CSV konnte nicht gelesen werden.'
            );
        }

        $contentType = 'text/csv; charset=UTF-8';

    } else {

        // JSON-Export

        $dailyExport = [];

        foreach ($daily as $date => $values) {

            $count = $values['processing_count'];

            $average = $count > 0
                ? round(
                    $values['processing_time_ms'] / $count,
                    2
                )
                : null;

            $dailyExport[] = array_merge(
                ['date' => $date],
                $values,
                [
                    'average_processing_time_ms' => $average
                ]
            );
        }

        $totals['average_processing_time_ms'] =
            $totals['processing_count'] > 0
                ? round(
                    $totals['processing_time_ms']
                    / $totals['processing_count'],
                    2
                )
                : null;

        $data = [
            'schema_version' => '1.0',
            'application' => 'PDF Form Studio',
            'exported_at' => date(DATE_ATOM),
            'timezone' => 'Europe/Berlin',
            'period' => [
                'from' => $firstDate,
                'to' => $lastDate,
                'days_with_data' => count($daily)
            ],
            'totals' => $totals,
            'daily_statistics' => $dailyExport
        ];

        $content = json_encode(
            $data,
            JSON_PRETTY_PRINT
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_THROW_ON_ERROR
        );

        $contentType = 'application/json; charset=UTF-8';
    }

    // Download an den Browser übergeben.

    header('Content-Type: ' . $contentType);

    header(
        'Content-Disposition: attachment; filename="'
        . $filename
        . '"'
    );

    header('Content-Length: ' . strlen($content));

    echo $content;
    exit;

} catch (Throwable $e) {

    error_log('Analytics: Statistikexport fehlgeschlagen.');

    http_response_code(500);

    header('Content-Type: text/plain; charset=UTF-8');

    exit('Die Statistikdaten konnten nicht exportiert werden.');
}
