<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

date_default_timezone_set('Europe/Berlin');

function h(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function number(int $value): string
{
    return number_format($value, 0, ',', '.');
}

$metrics = array_fill_keys([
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
], 0);

$connected = false;
$daily = [];
$firstDate = null;
$lastDate = null;

try {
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

    $db->beginTransaction();

    $rows = $db->query("
        SELECT metric, SUM(value) AS total
        FROM daily_statistics
        GROUP BY metric
    ")->fetchAll();

    foreach ($rows as $row) {
        if (array_key_exists($row['metric'], $metrics)) {
            $metrics[$row['metric']] = (int) $row['total'];
        }
    }

    $dailyRows = $db->query("
        SELECT date, metric, value
        FROM daily_statistics
        ORDER BY date DESC, metric ASC
    ")->fetchAll();

    foreach ($dailyRows as $row) {
        $date = $row['date'];

        if (!isset($daily[$date])) {
            $daily[$date] = [];
        }

        $daily[$date][$row['metric']] = (int) $row['value'];
    }

    if ($daily !== []) {
        $dates = array_keys($daily);
        $firstDate = min($dates);
        $lastDate = max($dates);
    }

    $db->commit();
    $connected = true;

} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    http_response_code(500);
    error_log('Analytics: Datenbankzugriff fehlgeschlagen.');
}

$averageTime = $metrics['processing_count'] > 0
    ? number_format(
        $metrics['processing_time_ms']
        / $metrics['processing_count'],
        0,
        ',',
        '.'
    ) . ' ms'
    : '–';

$cards = [
    ['Seitenaufrufe', number($metrics['page_views'])],
    ['Formularübermittlungen', number($metrics['form_submissions'])],
    ['Erzeugte PDFs', number($metrics['pdf_generated'])],
    ['Erzeugte ZIP-Dateien', number($metrics['zip_generated'])],
    ['Flatten-Vorgänge', number($metrics['flatten_performed'])],
    ['Generierungsfehler', number($metrics['generation_errors'])],
    ['Ø Verarbeitungszeit', $averageTime],
    ['Zeitmessungen', number($metrics['processing_count'])]
];

$usage = [
    'Seitenaufrufe' => $metrics['page_views'],
    'Formularübermittlungen' => $metrics['form_submissions'],
    'PDF-Dateien' => $metrics['pdf_generated'],
    'ZIP-Dateien' => $metrics['zip_generated']
];

$maximum = max(1, max($usage));

$profiles = [
    'PDF/UA-1' => 'ua1',
    'PDF/UA-2' => 'ua2'
];

?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>PDF Form Studio – Analytics</title>

    <link rel="stylesheet" href="style.css">
</head>

<body>

<a class="skip-link" href="#main">
    Zum Inhalt springen
</a>

<header class="header">
    <div class="container header-content">
        <div>
            <h1>PDF Form Studio</h1>
            <p>Analytics Dashboard</p>
        </div>

        <span class="status <?= $connected ? 'online' : 'offline' ?>">
            <?= $connected
                ? 'SQLite verbunden'
                : 'SQLite nicht erreichbar' ?>
        </span>
    </div>
</header>

<main id="main" class="container">

<?php if (!$connected): ?>

    <section class="panel">
        <h2>Datenbank nicht erreichbar</h2>
        <p>Die Statistikdaten konnten nicht geladen werden.</p>
        <p>Bitte überprüfe den Analytics-Container.</p>
    </section>

<?php else: ?>

    <section class="panel export-panel"
         aria-labelledby="export-heading">

    <div class="export-description">

        <h2 id="export-heading">
            Statistik exportieren
        </h2>

        <p class="muted">
            Gesamten Statistikdatenbestand herunterladen.
        </p>

    </div>

    <div class="export-actions">

            <a href="export.php?format=csv"
            class="export-button">

                CSV herunterladen

            </a>

            <a href="export.php?format=json"
            class="export-button">

                JSON herunterladen

            </a>

        </div>

    </section>

    <section class="overview">
        <h2>Übersicht</h2>

        <p class="muted">
            Gesamter Erfassungszeitraum:
            <?php if ($firstDate !== null): ?>
                <?= h($firstDate) ?> bis <?= h($lastDate) ?>
            <?php else: ?>
                Noch keine Statistikdaten vorhanden
            <?php endif; ?>
        </p>

        <div class="metrics-grid">

            <?php foreach ($cards as [$label, $value]): ?>

                <div class="metric-card">
                    <h3><?= h($label) ?></h3>
                    <p class="metric-value">
                        <?= h($value) ?>
                    </p>
                </div>

            <?php endforeach; ?>

        </div>
    </section>

    <section>
        <h2>PDF/UA-Validierung</h2>

        <div class="validation-grid">

            <?php foreach ($profiles as $label => $prefix): ?>

                <?php
                $checks = $metrics[$prefix . '_checks'];
                $passed = $metrics[$prefix . '_passed'];
                $failed = $metrics[$prefix . '_failed'];
                $errors = $metrics[$prefix . '_errors'];
                $violations = $metrics[$prefix . '_violations'];

                $completed = $passed + $failed;
                $rate = $completed > 0
                    ? $passed / $completed * 100
                    : null;

                $total = max(1, $passed + $failed + $errors);
                ?>

                <article class="panel">
                    <h3><?= h($label) ?></h3>

                    <p class="muted">
                        <?= number($checks) ?> Prüfungen
                    </p>

                    <div class="validation-bar"
                         aria-hidden="true">

                        <div class="bar-passed"
                             style="width:<?= $passed / $total * 100 ?>%">
                        </div>

                        <div class="bar-failed"
                             style="width:<?= $failed / $total * 100 ?>%">
                        </div>

                        <div class="bar-error"
                             style="width:<?= $errors / $total * 100 ?>%">
                        </div>

                    </div>

                    <dl class="statistics-list">
                        <div>
                            <dt>Bestanden</dt>
                            <dd class="positive">
                                <?= number($passed) ?>
                            </dd>
                        </div>

                        <div>
                            <dt>Nicht bestanden</dt>
                            <dd class="negative">
                                <?= number($failed) ?>
                            </dd>
                        </div>

                        <div>
                            <dt>Technische Prüffehler</dt>
                            <dd><?= number($errors) ?></dd>
                        </div>

                        <div>
                            <dt>Regelverletzungen</dt>
                            <dd><?= number($violations) ?></dd>
                        </div>

                        <div>
                            <dt>Bestehensquote</dt>
                            <dd>
                                <?= $rate !== null
                                    ? number_format($rate, 1, ',', '.') . ' %'
                                    : '–' ?>
                            </dd>
                        </div>
                    </dl>
                </article>

            <?php endforeach; ?>

        </div>

        <p class="muted">
            Die Bestehensquote berücksichtigt nur abgeschlossene
            Prüfungen. Regelverletzungen verschiedener PDF/UA-Profile
            sind nicht unmittelbar vergleichbar.
            Automatische Prüfungen ersetzen keine manuelle
            Barrierefreiheitsprüfung.
        </p>
    </section>

    <section>
        <h2>Nutzungsstatistik</h2>

        <div class="panel">

            <?php foreach ($usage as $label => $value): ?>

                <div class="usage-item">
                    <div class="usage-label">
                        <span><?= h($label) ?></span>
                        <strong><?= number($value) ?></strong>
                    </div>

                    <div class="usage-track" aria-hidden="true">
                        <div class="usage-bar"
                             style="width:<?= $value / $maximum * 100 ?>%">
                        </div>
                    </div>
                </div>

            <?php endforeach; ?>

        </div>

        <p class="muted">
            Seitenaufrufe entsprechen nicht der Anzahl eindeutiger
            Besucher. ZIP-Dateien enthalten bereits erzeugte PDFs.
        </p>
    </section>

    <section>
        <h2>Tagesstatistik</h2>

        <div class="panel table-wrapper"
             role="region"
             aria-label="Tagesstatistik"
             tabindex="0">

            <table>
                <caption>
                    Aggregierte Nutzungsdaten pro Tag
                </caption>

                <thead>
                    <tr>
                        <th scope="col">Datum</th>
                        <th scope="col">Aufrufe</th>
                        <th scope="col">Formulare</th>
                        <th scope="col">PDFs</th>
                        <th scope="col">ZIPs</th>
                        <th scope="col">Fehler</th>
                        <th scope="col">Ø Dauer</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($daily === []): ?>

                    <tr>
                        <td colspan="7">
                            Noch keine Daten vorhanden.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($daily as $date => $values): ?>

                        <?php
                        $count = $values['processing_count'] ?? 0;
                        $time = $values['processing_time_ms'] ?? 0;
                        ?>

                        <tr>
                            <th scope="row"><?= h($date) ?></th>

                            <td>
                                <?= number($values['page_views'] ?? 0) ?>
                            </td>

                            <td>
                                <?= number($values['form_submissions'] ?? 0) ?>
                            </td>

                            <td>
                                <?= number($values['pdf_generated'] ?? 0) ?>
                            </td>

                            <td>
                                <?= number($values['zip_generated'] ?? 0) ?>
                            </td>

                            <td>
                                <?= number($values['generation_errors'] ?? 0) ?>
                            </td>

                            <td>
                                <?= $count > 0
                                    ? number_format($time / $count, 0, ',', '.') . ' ms'
                                    : '–' ?>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>
            </table>
        </div>
    </section>

<?php endif; ?>

</main>

<footer class="footer">
    <div class="container">
        <p>PDF Form Studio – Lokale Analytics</p>
        <p>
            Aggregierte Statistik ohne Cookies,
            Besucherkennungen oder externe Trackingdienste.
        </p>
        <p>
            Aktualisiert:
            <?= h(date('d.m.Y H:i:s')) ?> Uhr
        </p>
    </div>
</footer>

</body>
</html>
