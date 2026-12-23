<?php

class GotenbergClient
{
    private string $baseUrl;

    public function __construct()
    {
        $this->baseUrl = getenv('GOTENBERG_URL')
            ?: 'http://gotenberg:3000';
    }

    public function request(string $route, array $data): string
    {
        $ch = curl_init($this->baseUrl . $route);

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $data,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120
        ]);

        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);

        curl_close($ch);

        if ($response === false || $status !== 200) {
            throw new RuntimeException(
                "Gotenberg-Fehler ($status): $error $response"
            );
        }

        return $response;
    }

    public function getFormFields(string $pdf): array
    {
        $response = $this->request('/forms/pdf/form', [
            'files' => new CURLFile($pdf, 'application/pdf')
        ]);

        $data = json_decode(
            $response,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        return array_values($data)[0] ?? [];
    }

    public function fillForm(string $pdf, array $fields): string
    {
        $response = $this->request('/forms/pdf/set-form', [
            'files' => new CURLFile($pdf, 'application/pdf'),

            'fields' => json_encode(
                (object) $fields,
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            )
        ]);

        if (!str_starts_with($response, '%PDF-')) {
            throw new RuntimeException(
                'Gotenberg hat keine gültige PDF-Antwort geliefert.'
            );
        }

        return $response;
    }


    // ==================================================
    // PDF FLATTEN
    // ==================================================

    public function flattenPdf(string $pdfContent): string
    {
        if (!str_starts_with($pdfContent, '%PDF-')) {
            throw new RuntimeException(
                'Ungültige PDF-Daten für Flatten.'
            );
        }

        $input = null;
        $output = null;

        try {

            // Temporäre Dateien erstellen.

            $input = tempnam(
                sys_get_temp_dir(),
                'flatten_input_'
            );

            $output = tempnam(
                sys_get_temp_dir(),
                'flatten_output_'
            );

            if ($input === false || $output === false) {
                throw new RuntimeException(
                    'Temporäre Flatten-Dateien konnten nicht erstellt werden.'
                );
            }


            // PDF temporär speichern.

            $writtenBytes = file_put_contents(
                $input,
                $pdfContent
            );

            if ($writtenBytes !== strlen($pdfContent)) {
                throw new RuntimeException(
                    'PDF konnte nicht vollständig gespeichert werden.'
                );
            }


            // PDF mit QPDF verflachen.

            $command =
                'qpdf '
                . '--generate-appearances '
                . '--flatten-annotations=all '
                . escapeshellarg($input)
                . ' '
                . escapeshellarg($output)
                . ' 2>&1';

            $commandOutput = [];
            $exitCode = 0;

            exec(
                $command,
                $commandOutput,
                $exitCode
            );


            // Ergebnis überprüfen.

            if ($exitCode !== 0) {
                throw new RuntimeException(
                    'PDF-Flatten fehlgeschlagen: '
                    . implode("\n", $commandOutput)
                );
            }


            // Verflachtes PDF einlesen.

            $result = file_get_contents($output);

            if (
                $result === false ||
                !str_starts_with($result, '%PDF-')
            ) {
                throw new RuntimeException(
                    'Flatten hat kein gültiges PDF erzeugt.'
                );
            }

            return $result;

        } finally {

            // Temporäre Dateien löschen.

            if (
                is_string($input) &&
                is_file($input)
            ) {
                unlink($input);
            }

            if (
                is_string($output) &&
                is_file($output)
            ) {
                unlink($output);
            }
        }
    }


    // ==================================================
    // PDF/UA-VALIDIERUNG
    // ==================================================

    public function validatePdf(
        string $pdf,
        string $profile
    ): array
    {
        if (!is_file($pdf)) {
            throw new RuntimeException(
                'PDF-Datei nicht gefunden.'
            );
        }

        if (!in_array(
            $profile,
            ['PDF/UA-1', 'PDF/UA-2'],
            true
        )) {
            throw new RuntimeException(
                'Ungültiges PDF/UA-Prüfprofil.'
            );
        }

        $response = $this->request(
            '/forms/pdf/validate',
            [
                'files' => new CURLFile(
                    $pdf,
                    'application/pdf',
                    'formular.pdf'
                ),
                'profile' => $profile
            ]
        );

        $data = json_decode(
            $response,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $result = $data['formular.pdf'] ?? null;

        if (
            !is_array($result) ||
            !isset($result['compliant']) ||
            !is_bool($result['compliant']) ||
            ($result['profile'] ?? null) !== $profile ||
            !isset($result['violations']) ||
            !is_array($result['violations'])
        ) {
            throw new RuntimeException(
                'Ungültige Antwort des PDF/UA-Validators.'
            );
        }

        return [
            'profile' => $result['profile'],
            'compliant' => $result['compliant'],
            'violationCount' => count($result['violations']),
            'violations' => $result['violations']
        ];
    }
}