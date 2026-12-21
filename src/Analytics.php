<?php

class Analytics
{
    private const DB_PATH =
        '/var/www/storage/analytics/statistics.sqlite';

    private const TIMEZONE = 'Europe/Berlin';

    private const ALLOWED_METRICS = [
        'page_views',
        'form_submissions',
        'pdf_generated',
        'zip_generated',
        'flatten_performed',

        'ua1_checks',
        'ua1_passed',
        'ua1_failed',
        'ua1_errors',
        'ua1_violations',

        'ua2_checks',
        'ua2_passed',
        'ua2_failed',
        'ua2_errors',
        'ua2_violations',

        'processing_time_ms',
        'processing_count',
        'generation_errors'
    ];

    private static ?PDO $db = null;

    /**
     * Verbindung zur SQLite-Datenbank herstellen.
     */
    private static function connect(): PDO
    {
        if (self::$db !== null) {
            return self::$db;
        }

        $db = new PDO('sqlite:' . self::DB_PATH);

        $db->setAttribute(
            PDO::ATTR_ERRMODE,
            PDO::ERRMODE_EXCEPTION
        );

        $db->setAttribute(
            PDO::ATTR_DEFAULT_FETCH_MODE,
            PDO::FETCH_ASSOC
        );

        $db->exec('PRAGMA busy_timeout = 1000');

        $db->exec("
            CREATE TABLE IF NOT EXISTS daily_statistics (
                date TEXT NOT NULL,
                metric TEXT NOT NULL,
                value INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (date, metric),
                CHECK (value >= 0)
            )
        ");

        self::$db = $db;

        return self::$db;
    }

    /**
     * Aktuelles Datum in der konfigurierten Zeitzone.
     */
    private static function currentDate(): string
    {
        $now = new DateTimeImmutable(
            'now',
            new DateTimeZone(self::TIMEZONE)
        );

        return $now->format('Y-m-d');
    }

    /**
     * Einzelne Kennzahl erhöhen.
     */
    public static function increment(
        string $metric,
        int $value = 1
    ): bool {
        return self::record([
            $metric => $value
        ]);
    }

    /**
     * Mehrere Kennzahlen gemeinsam speichern.
     */
    public static function record(array $metrics): bool
    {
        $db = null;

        try {
            if ($metrics === []) {
                return true;
            }

            // Alle Kennzahlen vor dem Speichern prüfen.
            foreach ($metrics as $metric => $value) {
                if (!in_array(
                    $metric,
                    self::ALLOWED_METRICS,
                    true
                )) {
                    throw new InvalidArgumentException(
                        'Unzulässige Statistikkennzahl.'
                    );
                }

                if (!is_int($value) || $value < 0) {
                    throw new InvalidArgumentException(
                        'Ungültiger Statistikwert.'
                    );
                }
            }

            $db = self::connect();
            $date = self::currentDate();

            $db->beginTransaction();

            $stmt = $db->prepare("
                INSERT INTO daily_statistics (
                    date,
                    metric,
                    value
                )
                VALUES (
                    :date,
                    :metric,
                    :value
                )
                ON CONFLICT(date, metric)
                DO UPDATE SET
                    value = value + excluded.value
            ");

            foreach ($metrics as $metric => $value) {
                $stmt->bindValue(
                    ':date',
                    $date,
                    PDO::PARAM_STR
                );

                $stmt->bindValue(
                    ':metric',
                    $metric,
                    PDO::PARAM_STR
                );

                $stmt->bindValue(
                    ':value',
                    $value,
                    PDO::PARAM_INT
                );

                $stmt->execute();
            }

            $db->commit();

            return true;

        } catch (Throwable $e) {

            if ($db !== null && $db->inTransaction()) {
                try {
                    $db->rollBack();
                } catch (Throwable $rollbackError) {
                    self::$db = null;
                }
            }

            // Keine personenbezogenen Daten protokollieren.
            error_log(
                'Analytics: Statistik konnte nicht gespeichert werden.'
            );

            return false;
        }
    }

    /**
     * Verfügbare Statistikkennzahlen zurückgeben.
     */
    public static function getAllowedMetrics(): array
    {
        return self::ALLOWED_METRICS;
    }
}
