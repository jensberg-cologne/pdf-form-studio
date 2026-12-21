<?php

class DownloadPackage
{
    public static function create(
        string $pdfContent,
        string $pdfFilename,
        string $htmlReport,
        array $validationResults,
        array $validationErrors = []
    ): string {

        if (!class_exists('ZipArchive')) {

            throw new RuntimeException(
                'Die PHP-ZIP-Erweiterung ist nicht verfügbar.'
            );
        }

        // JSON-Validierungsbericht erzeugen.

        $jsonReport = json_encode(
            [
                'document' => $pdfFilename,
                'generatedAt' => date(DATE_ATOM),
                'validator' => 'Gotenberg',
                'results' => $validationResults,
                'errors' => $validationErrors
            ],
            JSON_PRETTY_PRINT
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_THROW_ON_ERROR
        );


        // Temporäre ZIP-Datei erstellen.

        $tempZip = tempnam(
            sys_get_temp_dir(),
            'pdf_package_'
        );

        if ($tempZip === false) {

            throw new RuntimeException(
                'Temporäre ZIP-Datei konnte nicht erstellt werden.'
            );
        }

        $zip = new ZipArchive();
        $zipOpened = false;

        try {

            $status = $zip->open(
                $tempZip,
                ZipArchive::CREATE
                | ZipArchive::OVERWRITE
            );

            if ($status !== true) {

                throw new RuntimeException(
                    'ZIP-Archiv konnte nicht geöffnet werden.'
                );
            }

            $zipOpened = true;


            // Ausgefülltes PDF hinzufügen.

            if (!$zip->addFromString(
                basename($pdfFilename),
                $pdfContent
            )) {

                throw new RuntimeException(
                    'PDF konnte nicht zum ZIP hinzugefügt werden.'
                );
            }


            // HTML-Validierungsbericht hinzufügen.

            if (!$zip->addFromString(
                'validierungsbericht.html',
                $htmlReport
            )) {

                throw new RuntimeException(
                    'HTML-Bericht konnte nicht hinzugefügt werden.'
                );
            }


            // JSON-Validierungsbericht hinzufügen.

            if (!$zip->addFromString(
                'validierung.json',
                $jsonReport
            )) {

                throw new RuntimeException(
                    'JSON-Bericht konnte nicht hinzugefügt werden.'
                );
            }


            // ZIP-Archiv abschließen.

            $closed = $zip->close();
            $zipOpened = false;

            if (!$closed) {

                throw new RuntimeException(
                    'ZIP-Archiv konnte nicht gespeichert werden.'
                );
            }


            // ZIP-Datei einlesen.

            $zipContent = file_get_contents($tempZip);

            if ($zipContent === false || $zipContent === '') {

                throw new RuntimeException(
                    'ZIP-Archiv konnte nicht gelesen werden.'
                );
            }

            return $zipContent;

        } finally {

            // Gegebenenfalls ZIP-Archiv schließen.

            if ($zipOpened) {
                $zip->close();
            }


            // Temporäre ZIP-Datei löschen.

            if (is_file($tempZip)) {
                unlink($tempZip);
            }
        }
    }
}