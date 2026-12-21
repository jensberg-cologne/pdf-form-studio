<?php
declare(strict_types=1);

final class FieldInputException extends RuntimeException {
    public function __construct(string $message, public array $errors = []) { parent::__construct($message); }
}

final class FieldValidator
{
    private static function fail(string $message): never
    {
        throw new FieldInputException($message);
    }

    public static function collect(array $fields, array $submitted): array
    {
        $result = [];
        $errors = [];
        foreach ($fields as $index => $field) {
            $p = $field['properties'] ?? [];
            $type = $field['type'];
            if ($type === 'button' || ($p['htmlType'] ?? '') === 'button') continue;
            // Omit protected and unsupported fields: retain template values.
            if (!($p['supported'] ?? false) || !empty($p['hidden']) || !empty($p['readOnly'])) continue;
            if (!in_array($type, ['text', 'checkbox'], true)) continue;
            $id = 'field_' . $index;
            $value = $submitted[$id] ?? ($type === 'checkbox' ? 'Off' : '');
            try {
                if (!is_string($value)) self::fail('Ungültiger Eingabewert.');
                if ($type === 'checkbox') {
                    if (!in_array($value, array_merge($field['states'] ?? [], ['Off']), true)) self::fail('Ungültige Auswahl.');
                    if (!empty($p['required']) && $value === 'Off') self::fail('Bitte eine Auswahl treffen.');
                } else {
                    $value = self::text($value, $p);
                }
            } catch (FieldInputException $e) {
                $errors[$id] = $e->getMessage();
                continue;
            }
            $result[$field['name']] = $value;
        }
        if ($errors) throw new FieldInputException('Bitte korrigieren Sie Ihre Eingaben.', $errors);
        return $result;
    }

    public static function text(string $value, array $p): string
    {
        if (preg_match('//u', $value) !== 1 || str_contains($value, "\0")) self::fail('Ungültige Zeichen.');
        if (($p['htmlType'] ?? '') === 'textarea') $value = str_replace(["\r\n", "\r"], "\n", $value);
        elseif (str_contains($value, "\r") || str_contains($value, "\n")) self::fail('Zeilenumbrüche sind nicht erlaubt.');
        if (trim($value) === '') {
            if (!empty($p['required'])) self::fail('Bitte das Pflichtfeld ausfüllen.');
            return '';
        }
        if (!empty($p['hasDate']) || !empty($p['hasTime'])) {
            $native = self::nativeFormat($p);
            $format = $p['phpDateFormat'] ?? $p['phpTimeFormat'] ?? '';
            $date = self::parse($value, $native);
            if (!$date || $format === '') self::fail('Ungültiges Datum oder ungültige Uhrzeit. Erwartet: ' . $native);
            $value = $date->format($format);
        }
        $length = strlen(iconv('UTF-8', 'UTF-16LE', $value)) / 2;
        if (isset($p['maxLength']) && $length > $p['maxLength']) self::fail('Zu viele Zeichen.');
        if (isset($p['minLength']) && $length < $p['minLength']) self::fail('Zu wenige Zeichen.');
        if (!empty($p['pattern']) && preg_match('~\\A(?:' . str_replace('~', '\\~', $p['pattern']) . ')\\z~u', $value) !== 1) self::fail('Eingabe entspricht nicht dem erwarteten Muster.');
        if (!empty($p['numeric'])) return self::number($value, $p);
        return $value;
    }

    public static function nativeFormat(array $p): string
    {
        return match ($p['htmlType'] ?? '') {
            'date' => 'Y-m-d', 'month' => 'Y-m',
            'time' => !empty($p['hasSeconds']) ? 'H:i:s' : 'H:i',
            default => '',
        };
    }

    private static function parse(string $value, string $format): ?DateTimeImmutable
    {
        if ($format === '' || str_contains($value, "\0")) return null;
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        return $date && ($errors === false || (!$errors['warning_count'] && !$errors['error_count']))
            && strcasecmp($date->format($format), $value) === 0 && (int)$date->format('Y') > 0 ? $date : null;
    }

    public static function toBrowser(string $value, array $p): string
    {
        $format = $p['phpDateFormat'] ?? $p['phpTimeFormat'] ?? '';
        $native = self::nativeFormat($p);
        if ($value === '' || $native === '') return $value;
        $date = self::parse($value, $format);
        return $date ? $date->format($native) : $value;
    }

    public static function isNativeValue(string $value, array $p): bool
    {
        return $value === '' || self::parse($value, self::nativeFormat($p)) !== null;
    }

    private static function number(string $value, array $p): string
    {
        $s = trim($value);
        $symbol = $p['currencySymbol'] ?? '';
        if ($symbol !== '') {
            if (!empty($p['currencyPrepend']) && str_starts_with($s, $symbol)) $s = trim(substr($s, strlen($symbol)));
            elseif (empty($p['currencyPrepend']) && str_ends_with($s, $symbol)) $s = trim(substr($s, 0, -strlen($symbol)));
        }
        $comma = in_array($p['separatorStyle'] ?? null, [2,3,4], true);
        $sep = $comma ? ',' : '.';
        // Accept ungrouped decimal input only; avoid ambiguous thousands separators.
        $rx = '/^[+-]?[0-9]+(?:' . preg_quote($sep, '/') . '([0-9]+))?$/D';
        if (!preg_match($rx, $s, $m)) self::fail('Bitte eine Zahl ohne Tausendertrennzeichen eingeben (Dezimaltrennzeichen: ' . $sep . ').');
        if (isset($p['decimalPlaces']) && strlen($m[1] ?? '') > $p['decimalPlaces']) self::fail('Zu viele Nachkommastellen.');
        $n = (float) str_replace(',', '.', $s);
        if (!is_finite($n)) self::fail('Zahl außerhalb des unterstützten Bereichs.');
        if (isset($p['min']) && $n < $p['min']) self::fail('Minimalwert: ' . $p['min']);
        if (isset($p['max']) && $n > $p['max']) self::fail('Maximalwert: ' . $p['max']);
        // Keep the PDF input convention, not a floating-point reformatted value.
        return $value;
    }
}
