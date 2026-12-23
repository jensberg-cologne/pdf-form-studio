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

    /**
     * Formularfelder mit Gotenberg in die PDF-Seiten einbrennen.
     * Danach sind die Felder nicht mehr interaktiv.
     */
    public function flattenPdf(string $pdfContent): string
    {
        if (!str_starts_with($pdfContent, '%PDF-')) {
            throw new RuntimeException(
                'Ungültige PDF-Daten für Flatten.'
            );
        }

        $input = tempnam(sys_get_temp_dir(), 'flatten_input_');

        if ($input === false) {
            throw new RuntimeException(
                'Temporäre PDF-Datei konnte nicht erstellt werden.'
            );
        }

        try {
            $writtenBytes = file_put_contents($input, $pdfContent);

            if ($writtenBytes !== strlen($pdfContent)) {
                throw new RuntimeException(
                    'PDF konnte nicht vollständig gespeichert werden.'
                );
            }

            $result = $this->request(
                '/forms/pdf/flatten-form',
                [
                    'files' => new CURLFile(
                        $input,
                        'application/pdf',
                        'formular.pdf'
                    )
                ]
            );

            if (!str_starts_with($result, '%PDF-')) {
                throw new RuntimeException(
                    'Gotenberg hat keine gültige PDF-Antwort geliefert.'
                );
            }

            return $result;
        } finally {
            if (is_file($input)) {
                unlink($input);
            }
        }
    }

    public function validatePdf(
        string $pdf,
        string $profile
    ): array {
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
