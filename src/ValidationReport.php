<?php

class ValidationReport
{
    private static function h(mixed $value): string
    {
        return htmlspecialchars(
            (string) $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }

    public static function render(
        string $filename,
        array $validationResults,
        array $validationErrors = []
    ): string {

        $date = new DateTimeImmutable(
            'now',
            new DateTimeZone('Europe/Berlin')
        );

        $timestamp = $date->format('d.m.Y – H:i:s T');

        $passed = 0;
        $failed = 0;
        $totalViolations = 0;

        foreach ($validationResults as $validation) {

            if ($validation['compliant'] === true) {
                $passed++;
            } else {
                $failed++;
            }

            $totalViolations +=
                (int) $validation['violationCount'];
        }

        $technicalErrors = count($validationErrors);

        ob_start();

        ?>
<!DOCTYPE html>
<html lang="de">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>PDF/UA-Validierungsbericht</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px;
            background: #f1f5f9;
            color: #1e293b;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 16px;
            line-height: 1.6;
        }

        main {
            max-width: 1200px;
            margin: 0 auto;
        }

        header {
            margin-bottom: 30px;
        }

        h1 {
            font-size: 32px;
            margin-bottom: 5px;
        }

        h2 {
            font-size: 23px;
            margin-top: 0;
        }

        h3 {
            font-size: 19px;
        }

        section {
            background: #ffffff;
            border: 1px solid #dce1e7;
            border-radius: 12px;
            padding: 30px;
            margin-bottom: 25px;
        }

        .subtitle {
            color: #526174;
        }

        .document-grid {
            display: grid;
            grid-template-columns: repeat(
                2, minmax(0, 1fr)
            );
            gap: 20px;
        }

        dt {
            font-size: 14px;
            color: #526174;
        }

        dd {
            margin: 5px 0 0;
            font-size: 18px;
            font-weight: bold;
            overflow-wrap: anywhere;
        }

        .summary {
            display: grid;
            grid-template-columns: repeat(
                4, minmax(0, 1fr)
            );
            gap: 15px;
        }

        .summary-card {
            padding: 20px;
            border: 1px solid #dce1e7;
            border-radius: 8px;
        }

        .summary-number {
            display: block;
            font-size: 30px;
            font-weight: bold;
        }

        .badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 14px;
            font-weight: bold;
        }

        .badge-green {
            background: #dcfce7;
            color: #166534;
        }

        .badge-red {
            background: #fee2e2;
            color: #991b1b;
        }

        .badge-yellow {
            background: #fef3c7;
            color: #854d0e;
        }

        .badge-blue {
            background: #dbeafe;
            color: #1e40af;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        caption {
            text-align: left;
            font-weight: bold;
            padding-bottom: 10px;
        }

        th,
        td {
            padding: 12px;
            border: 1px solid #dce1e7;
            text-align: left;
            vertical-align: top;
            overflow-wrap: anywhere;
        }

        th {
            background: #e2e8f0;
        }

        tbody tr:nth-child(even) {
            background: #f8fafc;
        }

        .notice {
            padding: 15px;
            background: #eff6ff;
            border-left: 4px solid #2563eb;
            margin-top: 20px;
        }

        .error {
            padding: 15px;
            background: #fee2e2;
            color: #991b1b;
            border-radius: 8px;
            overflow-wrap: anywhere;
        }

        footer {
            text-align: center;
            color: #526174;
            font-size: 14px;
            padding: 20px;
        }

        @media (max-width: 768px) {

            body {
                padding: 15px;
            }

            section {
                padding: 20px;
            }

            .document-grid,
            .summary {
                grid-template-columns: 1fr;
            }
        }

        @media print {

            body {
                background: #ffffff;
                padding: 0;
            }

            section {
                border: 0;
                padding: 0;
            }

            .table-wrapper {
                overflow: visible;
            }

            thead {
                display: table-header-group;
            }

            tr {
                break-inside: avoid;
            }
        }

    </style>

</head>

<body>

<main>

    <header>

        <h1>PDF/UA-Validierungsbericht</h1>

        <p class="subtitle">
            PDF Form Studio
        </p>

    </header>


    <!-- Dokumentinformationen -->

    <section>

        <h2>Dokumentinformationen</h2>

        <dl class="document-grid">

            <div>

                <dt>Dokument</dt>

                <dd><?= self::h($filename) ?></dd>

            </div>

            <div>

                <dt>Prüfdatum</dt>

                <dd><?= self::h($timestamp) ?></dd>

            </div>

            <div>

                <dt>Validator</dt>

                <dd>Gotenberg</dd>

            </div>

            <div>

                <dt>Prüfverfahren</dt>

                <dd>Automatische PDF/UA-Validierung</dd>

            </div>

        </dl>

    </section>


    <!-- Zusammenfassung -->

    <section>

        <h2>Zusammenfassung</h2>

        <div class="summary">

            <div class="summary-card">

                <span class="summary-number">
                    <?= $passed ?>
                </span>

                Bestandene Prüfungen

            </div>

            <div class="summary-card">

                <span class="summary-number">
                    <?= $failed ?>
                </span>

                Nicht bestandene Prüfungen

            </div>

            <div class="summary-card">

                <span class="summary-number">
                    <?= $totalViolations ?>
                </span>

                Gemeldete Regelverstöße

            </div>

            <div class="summary-card">

                <span class="summary-number">
                    <?= $technicalErrors ?>
                </span>

                Technische Fehler

            </div>

        </div>

        <p>
            Die Anzahl der Regelverstöße ist die Summe
            aller durchgeführten Profilprüfungen.
            Derselbe Fehler kann in mehreren Prüfprofilen
            enthalten sein.
        </p>

    </section>


    <!-- Ergebnisse der einzelnen Prüfprofile -->

    <?php foreach (
        $validationResults as $profile => $validation
    ): ?>

        <section>

            <h2>

                Prüfprofil: <?= self::h($profile) ?>

            </h2>

            <?php if ($validation['compliant']): ?>

                <p>

                    <span class="badge badge-green">
                        Maschinenprüfung bestanden
                    </span>

                </p>

            <?php else: ?>

                <p>

                    <span class="badge badge-red">
                        Nicht konform
                    </span>

                </p>

            <?php endif; ?>

            <p>

                Anzahl der Regelverstöße:

                <strong>
                    <?= (int) $validation['violationCount'] ?>
                </strong>

            </p>


            <?php if (!empty($validation['violations'])): ?>

                <div class="table-wrapper">

                    <table>

                        <caption>
                            Regelverstöße für
                            <?= self::h($profile) ?>
                        </caption>

                        <thead>

                            <tr>

                                <th scope="col">Nr.</th>

                                <th scope="col">Norm</th>

                                <th scope="col">Abschnitt</th>

                                <th scope="col">Test</th>

                                <th scope="col">Beschreibung</th>

                                <th scope="col">Kontext</th>

                                <th scope="col">Schweregrad</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach (
                                $validation['violations']
                                as $index => $violation
                            ): ?>

                                <tr>

                                    <td>
                                        <?= (int) $index + 1 ?>
                                    </td>

                                    <td>
                                        <?= self::h(
                                            $violation['specification'] ?? ''
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= self::h(
                                            $violation['clause'] ?? ''
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= self::h(
                                            $violation['testNumber'] ?? ''
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= self::h(
                                            $violation['description'] ?? ''
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= self::h(
                                            $violation['context'] ?? ''
                                        ) ?>
                                    </td>

                                    <td>

                                        <?php

                                        $severity =
                                            $violation['severity']
                                            ?? 'unknown';

                                        $badgeClass = match (
                                            strtolower($severity)
                                        ) {
                                            'fatal', 'error'
                                                => 'badge-red',

                                            'warning'
                                                => 'badge-yellow',

                                            default
                                                => 'badge-blue'
                                        };

                                        ?>

                                        <span class="badge <?= $badgeClass ?>">

                                            <?= self::h($severity) ?>

                                        </span>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <p>
                    Es wurden keine Regelverstöße gemeldet.
                </p>

            <?php endif; ?>

        </section>

    <?php endforeach; ?>


    <!-- Technische Validierungsfehler -->

    <?php if (!empty($validationErrors)): ?>

        <section>

            <h2>Technische Validierungsfehler</h2>

            <?php foreach (
                $validationErrors as $profile => $error
            ): ?>

                <h3>
                    <?= self::h($profile) ?>
                </h3>

                <div class="error">

                    <?= self::h($error) ?>

                </div>

            <?php endforeach; ?>

        </section>

    <?php endif; ?>


    <!-- Hinweise zur Validierung -->

    <section>

        <h2>Hinweise zur Validierung</h2>

        <div class="notice">

            Dieser Bericht dokumentiert die Ergebnisse
            einer automatischen PDF/UA-Prüfung.

            Eine bestandene Maschinenprüfung ersetzt
            nicht die erforderliche manuelle Prüfung
            der Barrierefreiheit.

        </div>

    </section>


    <footer>

        PDF Form Studio &middot;
        Automatischer PDF/UA-Validierungsbericht

    </footer>

</main>

</body>
</html>

        <?php

        return ob_get_clean();
    }
}