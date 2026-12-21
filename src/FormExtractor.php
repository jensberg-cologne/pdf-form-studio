<?php

require_once __DIR__ . '/GotenbergClient.php';
require_once __DIR__ . '/FieldProperties.php';

class FormExtractor
{
    private function decodeString(string $value): string
    {
        return str_starts_with($value, 'u:') ? substr($value, 2) : $value;
    }

    private function readPdf(string $pdf): array
    {
        $output = [];
        $status = 0;
        exec('qpdf --json=2 --json-key=qpdf --json-stream-data=none ' . escapeshellarg($pdf), $output, $status);
        if (!in_array($status, [0, 3], true)) {
            throw new RuntimeException('QPDF konnte die PDF nicht lesen.');
        }
        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    private function resolve(mixed $value, array $objects): mixed
    {
        $seen = [];
        while (is_string($value) && preg_match('/^\d+ \d+ R$/D', $value)) {
            if (isset($seen[$value]) || count($seen) >= 64) {
                throw new RuntimeException('Zyklische PDF-Objektreferenz.');
            }
            $seen[$value] = true;
            $entry = $objects['obj:' . $value] ?? null;
            if (!is_array($entry) || !array_key_exists('value', $entry)) {
                throw new RuntimeException('PDF-Objekt nicht auflösbar.');
            }
            $value = $entry['value'];
        }
        return $value;
    }

    private function decodeValue(mixed $value, array $objects, int $depth = 0): mixed
    {
        if ($depth > 32) throw new RuntimeException('PDF-Wert zu tief verschachtelt.');
        $value = $this->resolve($value, $objects);
        if (is_array($value)) {
            foreach ($value as &$item) $item = $this->decodeValue($item, $objects, $depth + 1);
            unset($item);
        } elseif (is_string($value)) {
            if (str_starts_with($value, 'b:')) {
                throw new RuntimeException('Binärer PDF-Text nicht eindeutig dekodierbar.');
            }
            $value = $this->decodeString($value);
        }
        return $value;
    }

    private function script(mixed $value, array $objects, string $pdf): string
    {
        if (is_string($value) && preg_match('/^(\d+) (\d+) R$/D', $value, $m)
            && isset($objects['obj:' . $value]['stream'])) {
            $command = 'qpdf --show-object=' . $m[1] . ',' . $m[2] . ' --filtered-stream-data ' . escapeshellarg($pdf);
            $handle = popen($command, 'r');
            if ($handle === false) throw new RuntimeException('PDF-Skript nicht lesbar.');
            $raw = stream_get_contents($handle, 65537);
            $status = pclose($handle);
            if ($raw === false || strlen($raw) > 65536 || !in_array($status, [0, 3], true)) {
                throw new RuntimeException('PDF-Skript nicht lesbar oder zu groß.');
            }
            if (str_starts_with($raw, "\xFE\xFF") || str_starts_with($raw, "\xFF\xFE")) {
                $encoding = str_starts_with($raw, "\xFE\xFF") ? 'UTF-16BE' : 'UTF-16LE';
                $raw = iconv($encoding, 'UTF-8', substr($raw, 2));
            }
            if (!is_string($raw) || !preg_match('//u', $raw)) throw new RuntimeException('PDF-Skriptkodierung unbekannt.');
            return $raw;
        }
        $value = $this->decodeValue($value, $objects);
        if (!is_string($value) || strlen($value) > 65536) throw new RuntimeException('PDF-Skript ungültig.');
        return $value;
    }

    private function walk(mixed $ref, array $objects, string $pdf, array $inherited, string $prefix, array &$result, int $depth = 0): void
    {
        if ($depth > 64) throw new RuntimeException('PDF-Feldhierarchie zu tief oder zyklisch.');
        $node = $this->resolve($ref, $objects);
        if (!is_array($node)) throw new RuntimeException('Ungültiges PDF-Feld.');
        $name = $prefix;
        if (isset($node['/T'])) {
            $part = $this->decodeValue($node['/T'], $objects);
            if (!is_string($part)) throw new RuntimeException('Ungültiger PDF-Feldname.');
            $name = $prefix === '' ? $part : $prefix . '.' . $part;
        }
        foreach (['/FT','/Ff','/V','/DV','/MaxLen','/Opt'] as $key) {
            if (array_key_exists($key, $node)) $inherited[$key] = $node[$key];
        }
        $children = $this->resolve($node['/Kids'] ?? [], $objects);
        if (!is_array($children)) throw new RuntimeException('Ungültige PDF-Kindfelder.');
        $widgets = [];
        if (($node['/Subtype'] ?? null) === '/Widget') $widgets[] = $node;
        $branches = [];
        foreach ($children as $childRef) {
            $child = $this->resolve($childRef, $objects);
            if (!is_array($child)) throw new RuntimeException('Ungültiges PDF-Kindfeld.');
            if (($child['/Subtype'] ?? null) === '/Widget' && !isset($child['/T'])) $widgets[] = $child;
            else $branches[] = $childRef;
        }
        if ($branches !== []) {
            foreach ($branches as $child) $this->walk($child, $objects, $pdf, $inherited, $name, $result, $depth + 1);
            return;
        }
        if ($name === '') return;
        $raw = [];
        $warnings = [];
        $unsupported = false;
        foreach ($inherited as $key => $value) {
            // Signaturwerte sind komplexe Dictionaries, keine Eingabewerte.
            if (in_array($key, ['/V','/DV'], true) && ($inherited['/FT'] ?? null) === '/Sig') continue;
            try { $raw[$key] = $this->decodeValue($value, $objects); }
            catch (RuntimeException $e) { $warnings[] = $key . ': ' . $e->getMessage(); $unsupported = true; }
        }
        $hidden = $widgets !== [];
        foreach ($widgets as $widget) {
            $flags = (int) $this->resolve($widget['/F'] ?? 0, $objects);
            $hidden = $hidden && (($flags & 34) !== 0);
        }
        $raw['/F'] = $hidden ? 2 : 0;
        $actions = [];
        foreach (array_merge([$node], $widgets) as $source) {
            try {
                $aa = $this->resolve($source['/AA'] ?? [], $objects);
                if (!is_array($aa)) throw new RuntimeException('Ungültige PDF-Aktionen.');
                foreach (['/K','/F','/V','/C'] as $key) {
                    if (!isset($aa[$key])) continue;
                    $action = $this->resolve($aa[$key], $objects);
                    if (!is_array($action) || ($action['/S'] ?? null) !== '/JavaScript' || isset($action['/Next']) || $key === '/C') {
                        throw new RuntimeException('Nicht unterstützte PDF-Aktion ' . $key . '.');
                    }
                    $script = $this->script($action['/JS'] ?? null, $objects, $pdf);
                    if (isset($actions[$key]) && $actions[$key]['/JS'] !== $script) throw new RuntimeException('Widersprüchliche PDF-Aktionen.');
                    $actions[$key] = ['/S' => '/JavaScript', '/JS' => $script];
                    $format = FieldProperties::detectStandardFormat($script);
                    $validation = FieldProperties::detectStandardValidation($script);
                    $valid = match ($key) {
                        '/K' => $format !== null || ($validation['validationType'] ?? null) === 'mask',
                        '/F' => $format !== null || ($validation['validationType'] ?? null) === 'mask',
                        '/V' => ($validation['validationType'] ?? null) === 'range',
                        default => false
                    };
                    if (!$valid) throw new RuntimeException('PDF-Eingaberegel nicht unterstützt: ' . $key . '.');
                }
            } catch (RuntimeException $e) { $warnings[] = $e->getMessage(); $unsupported = true; }
        }
        $raw['/AA'] = $actions;
        $properties = FieldProperties::interpret($raw);
        if ($actions !== [] && ($properties['format'] === null || $properties['password'] || $properties['multiline'])) $unsupported = true;
        foreach ($properties['warnings'] as $warning) {
            if (str_contains($warning, 'Widersprüchliche') || str_contains($warning, 'nicht eindeutig')) $unsupported = true;
        }
        $properties['supported'] = $properties['supported'] && !$unsupported;
        $properties['warnings'] = array_values(array_unique(array_merge($properties['warnings'], $warnings)));
        $tooltip = isset($node['/TU']) ? $this->decodeValue($node['/TU'], $objects) : '';
        if (isset($result[$name])) throw new RuntimeException('Mehrdeutiger PDF-Feldname.');
        $result[$name] = ['tooltip' => is_string($tooltip) ? $tooltip : '', 'properties' => $properties];
    }

    public function analyzeJson(array $data, string $pdf): array
    {
        $objects = $data['qpdf'][1] ?? null;
        if (!is_array($objects)) throw new RuntimeException('QPDF-JSON v2 fehlt.');
        $catalog = $this->resolve($objects['trailer']['value']['/Root'] ?? null, $objects);
        $form = $this->resolve($catalog['/AcroForm'] ?? [], $objects);
        $fields = $this->resolve($form['/Fields'] ?? [], $objects);
        if (!is_array($fields)) throw new RuntimeException('Ungültige AcroForm-Feldliste.');
        $result = [];
        foreach ($fields as $ref) $this->walk($ref, $objects, $pdf, [], '', $result);
        return $result;
    }

    public function getTooltips(string $pdf): array
    {
        $result = [];
        foreach ($this->analyzeJson($this->readPdf($pdf), $pdf) as $name => $field) {
            if (trim($field['tooltip']) !== '') $result[$name] = $field['tooltip'];
        }
        return $result;
    }

    public function extract(string $pdf): array
    {
        $gotenberg = new GotenbergClient();
        $fields = $gotenberg->getFormFields($pdf);
        $metadata = $this->analyzeJson($this->readPdf($pdf), $pdf);
        foreach ($fields as &$field) {
            $name = $field['name'];
            $match = $metadata[$name] ?? null;
            $field['tooltip'] = $match['tooltip'] ?? '';
            $field['label'] = trim($field['tooltip']) !== '' ? $field['tooltip'] : $name;
            $field['properties'] = $match['properties'] ?? array_replace(FieldProperties::defaults(), [
                'supported' => false,
                'warnings' => ['PDF-Feldeigenschaften konnten nicht zugeordnet werden.']
            ]);
        }
        unset($field);
        return $fields;
    }
}
