<?php

require_once __DIR__ . '/GotenbergClient.php';

class FormExtractor
{
    private function decodeString(string $value): string
    {
        if (str_starts_with($value, 'u:')) {
            return substr($value, 2);
        }

        return $value;
    }

    private function findTooltips(array $data, array &$tooltips): void
    {
        if (
            isset($data['/T'], $data['/TU'])
            && is_string($data['/T'])
            && is_string($data['/TU'])
        ) {
            $name = $this->decodeString($data['/T']);
            $tooltip = $this->decodeString($data['/TU']);

            if (trim($tooltip) !== '') {
                $tooltips[$name] = $tooltip;
            }
        }

        foreach ($data as $value) {
            if (is_array($value)) {
                $this->findTooltips($value, $tooltips);
            }
        }
    }

    public function getTooltips(string $pdf): array
    {
        $command = 'qpdf --json ' . escapeshellarg($pdf);

        $output = [];
        $status = 0;

        exec($command, $output, $status);

        if (!in_array($status, [0, 3], true)) {
            throw new RuntimeException('QPDF konnte die PDF nicht lesen.');
        }

        $data = json_decode(
            implode("\n", $output),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $tooltips = [];

        $this->findTooltips($data, $tooltips);

        return $tooltips;
    }

    public function extract(string $pdf): array
    {
        $gotenberg = new GotenbergClient();

        $fields = $gotenberg->getFormFields($pdf);
        $tooltips = $this->getTooltips($pdf);

        foreach ($fields as &$field) {
            $name = $field['name'];

            $field['tooltip'] = $tooltips[$name] ?? '';

            $field['label'] = $tooltips[$name] ?? $name;
        }

        unset($field);

        return $fields;
    }
}