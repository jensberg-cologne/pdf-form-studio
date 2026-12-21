<?php

require_once __DIR__ . '/../src/GotenbergClient.php';
require_once __DIR__ . '/../src/PdfProfile.php';
require_once __DIR__ . '/../src/ValidationReport.php';
require_once __DIR__ . '/../src/DownloadPackage.php';
require_once __DIR__ . '/../src/Analytics.php';

// ==================================================

// KONFIGURATION

// ==================================================

// PDF-Formularfelder verflachen:

// true  = Flatten aktiviert

// false = Flatten deaktiviert

$flatten_output_pdf = false;

// ==================================================

// INITIALISIERUNG

// ==================================================

$pdf = '/var/www/storage/templates/formular.pdf';

$tempPdf = null;
$validationResults = [];
$validationErrors = [];

try {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Ungültige Anfrage.');
    }

    // Zeitmessung starten
    $processingStart = hrtime(true);

    // Abgesendetes Formular statistisch erfassen
    Analytics::increment('form_submissions');

    if (!is_file($pdf)) {
        throw new RuntimeException(
            'PDF-Vorlage nicht gefunden.'
        );
    }

    $gotenberg = new GotenbergClient();


    // --------------------------------------------------
    // Downloadoption auslesen
    // --------------------------------------------------

    $includeReport =
        ($_POST['validate_pdf'] ?? '') === '1';


    // --------------------------------------------------
    // PDF/UA-Profil der Vorlage erkennen
    // --------------------------------------------------

    $pdfProfile = PdfProfile::detect($pdf);

    if ($pdfProfile['declared']) {

        $validationProfiles = [
            $pdfProfile['profile']
        ];

    } else {

        $validationProfiles = [
            'PDF/UA-1',
            'PDF/UA-2'
        ];
    }


    // --------------------------------------------------
    // Originale PDF-Felder erneut auslesen
    // --------------------------------------------------

    $originalFields = $gotenberg->getFormFields($pdf);

    $submittedFields = $_POST['fields'] ?? [];

    if (!is_array($submittedFields)) {
        throw new RuntimeException(
            'Ungültige Formulardaten.'
        );
    }

    $pdfFields = [];

    foreach ($originalFields as $index => $field) {

        $id = 'field_' . $index;
        $name = $field['name'];
        $type = $field['type'];

        // PDF-interne Schaltflächen ignorieren.

        if ($type === 'button') {
            continue;
        }

        // Textfelder übernehmen.

        if ($type === 'text') {

            $value = $submittedFields[$id] ?? '';

            if (!is_string($value)) {
                throw new RuntimeException(
                    'Ungültiger Textwert.'
                );
            }

            $pdfFields[$name] = $value;
        }

        // Checkboxen übernehmen.

        if ($type === 'checkbox') {

            $value = $submittedFields[$id] ?? 'Off';

            $allowedStates = $field['states'] ?? [];
            $allowedStates[] = 'Off';

            if (
                !is_string($value) ||
                !in_array($value, $allowedStates, true)
            ) {
                throw new RuntimeException(
                    'Ungültiger Checkbox-Wert.'
                );
            }

            $pdfFields[$name] = $value;
        }
    }


    // PDF über Gotenberg befüllen
$result = $gotenberg->fillForm($pdf, $pdfFields);

// Optional: PDF verflachen
if ($flatten_output_pdf === true) {
    $result = $gotenberg->flattenPdf($result);

    Analytics::increment('flatten_performed');
}

// Erfolgreiche PDF-Erstellung erfassen
Analytics::increment('pdf_generated');


    // --------------------------------------------------
    // Ausgefülltes PDF temporär speichern
    // --------------------------------------------------

    try {

        $tempPdf = tempnam(
            sys_get_temp_dir(),
            'pdf_form_'
        );

        if ($tempPdf === false) {

            $tempPdf = null;

            throw new RuntimeException(
                'Temporäre PDF-Datei konnte nicht erstellt werden.'
            );
        }

        $writtenBytes = file_put_contents(
            $tempPdf,
            $result
        );

        if ($writtenBytes !== strlen($result)) {

            throw new RuntimeException(
                'Temporäre PDF-Datei konnte nicht vollständig gespeichert werden.'
            );
        }


        // --------------------------------------------------
        // PDF/UA-Validierung durchführen
        // --------------------------------------------------

        foreach ($validationProfiles as $profile) {

            try {

                $validationResults[$profile] =
                    $gotenberg->validatePdf(
                        $tempPdf,
                        $profile
                    );

            } catch (Throwable $e) {

                $validationErrors[$profile] =
                    $e->getMessage();

                error_log(
                    'PDF/UA-Validierungsfehler: '
                    . $profile
                );
            }
        }

    } catch (Throwable $e) {

        $validationErrors['technical'] =
            $e->getMessage();

        error_log(
            'PDF/UA-Validierung konnte nicht durchgeführt werden.'
        );

    } finally {

        // Temporäre PDF-Datei löschen.

        if (
            $tempPdf !== null
            && is_file($tempPdf)
        ) {
            unlink($tempPdf);
        }

        $tempPdf = null;
    }

    // PDF/UA-Validierung statistisch erfassen
$validationMetrics = [];

foreach ($validationProfiles as $profile) {

    $prefix = match ($profile) {
        'PDF/UA-1' => 'ua1',
        'PDF/UA-2' => 'ua2',
        default => null
    };

    if ($prefix === null) {
        continue;
    }

    // Erfolgreich ausgeführte Validierung
    if (isset($validationResults[$profile])) {

        $validation = $validationResults[$profile];

        $validationMetrics[$prefix . '_checks'] = 1;

        if ($validation['compliant'] === true) {
            $validationMetrics[$prefix . '_passed'] = 1;
        } else {
            $validationMetrics[$prefix . '_failed'] = 1;
        }

        $validationMetrics[$prefix . '_violations'] =
            (int) $validation['violationCount'];

    // Technischer Fehler während der Validierung
    } elseif (isset($validationErrors[$profile])) {

        $validationMetrics[$prefix . '_checks'] = 1;
        $validationMetrics[$prefix . '_errors'] = 1;
    }
}

// Alle Validierungskennzahlen gemeinsam speichern
Analytics::record($validationMetrics);


    // --------------------------------------------------
    // Validierungsergebnisse auswerten
    // --------------------------------------------------

    $compliantProfiles = [];

    foreach ($validationResults as $profile => $validation) {

        if ($validation['compliant'] === true) {

            $compliantProfiles[] = $profile;

        }
    }


    // --------------------------------------------------
    // Dateinamen anhand des Prüfergebnisses festlegen
    // --------------------------------------------------

    if (
        in_array('PDF/UA-1', $compliantProfiles, true)
        && in_array('PDF/UA-2', $compliantProfiles, true)
    ) {

        $filename = 'formular-pruefergebnis-unklar.pdf';

    } elseif (
        in_array('PDF/UA-2', $compliantProfiles, true)
    ) {

        $filename = 'formular-ua2-validiert.pdf';

    } elseif (
        in_array('PDF/UA-1', $compliantProfiles, true)
    ) {

        $filename = 'formular-ua1-validiert.pdf';

    } elseif (!empty($validationErrors)) {

        $filename = 'formular-validierung-fehlgeschlagen.pdf';

    } else {

        $filename = 'formular-nicht-konform.pdf';

    }


    // --------------------------------------------------
    // Download vorbereiten
    // --------------------------------------------------

    $downloadContent = $result;
    $downloadFilename = $filename;
    $downloadContentType = 'application/pdf';


    // --------------------------------------------------
    // Optionalen Validierungsbericht und ZIP erstellen
    // --------------------------------------------------

    if ($includeReport) {

        // HTML-Validierungsbericht erzeugen.

        $htmlReport = ValidationReport::render(
            $filename,
            $validationResults,
            $validationErrors
        );


        // ZIP-Archiv mit PDF, HTML und JSON erstellen.

        $downloadContent = DownloadPackage::create(
            $result,
            $filename,
            $htmlReport,
            $validationResults,
            $validationErrors
        );


        // ZIP-Dateinamen festlegen.

        $downloadFilename = pathinfo(
            $filename,
            PATHINFO_FILENAME
        ) . '.zip';

        $downloadContentType = 'application/zip';

        // Erfolgreiche ZIP-Erstellung erfassen
        Analytics::increment('zip_generated');
    }


    // --------------------------------------------------
    // Validierungsstatus im HTTP-Header bereitstellen
    // --------------------------------------------------

    foreach ($validationProfiles as $profile) {

        $headerProfile = str_replace(
            'PDF/UA-',
            'UA',
            $profile
        );

        if (isset($validationResults[$profile])) {

            $validation = $validationResults[$profile];

            $status = $validation['compliant']
                ? 'passed'
                : 'failed';

            header(
                'X-PDF-' . $headerProfile
                . '-Status: ' . $status
            );

            header(
                'X-PDF-' . $headerProfile
                . '-Violations: '
                . (int) $validation['violationCount']
            );

        } else {

            header(
                'X-PDF-' . $headerProfile
                . '-Status: error'
            );
        }
    }


    // --------------------------------------------------
    // Verarbeitungsdauer statistisch erfassen
    // --------------------------------------------------

    $processingTimeMs = (int) round(
        (hrtime(true) - $processingStart) / 1000000
    );

    Analytics::record([
        'processing_time_ms' => $processingTimeMs,
        'processing_count' => 1
    ]);

    // --------------------------------------------------
    // PDF oder ZIP an den Browser übergeben
    // --------------------------------------------------

    header(
        'Content-Type: ' . $downloadContentType
    );

    header(
        'Content-Disposition: attachment; filename="'
        . $downloadFilename
        . '"'
    );

    header(
        'Content-Length: ' . strlen($downloadContent)
    );

    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');

    echo $downloadContent;
    exit;

} catch (Throwable $e) {

    // Technischen Fehler statistisch erfassen
    Analytics::increment('generation_errors');

    http_response_code(500);

    $error = htmlspecialchars(
        $e->getMessage(),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    echo '<!DOCTYPE html>';
    echo '<html lang="de">';
    echo '<head>';
    echo '<meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>Fehler – PDF Form Studio</title>';
    echo '<link rel="stylesheet" href="style.css">';
    echo '</head>';
    echo '<body><main>';
    echo '<h1>PDF konnte nicht erstellt werden</h1>';
    echo '<div class="error" role="alert">';
    echo $error;
    echo '</div>';
    echo '<p><a href="index.php">Zurück zum Formular</a></p>';
    echo '</main></body></html>';
}