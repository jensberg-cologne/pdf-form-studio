<?php

declare(strict_types=1);

/**
 * Interpretiert standardisierte PDF-Feldeigenschaften
 * für die automatische HTML-Formulargenerierung.
 */
final class FieldProperties
{
    /**
     * PDF-Feldtypen.
     */
    public const TYPE_TEXT = '/Tx';
    public const TYPE_BUTTON = '/Btn';
    public const TYPE_CHOICE = '/Ch';
    public const TYPE_SIGNATURE = '/Sig';

    /**
     * Allgemeine PDF-Feldflags.
     */
    public const FLAG_READ_ONLY = 1 << 0;
    public const FLAG_REQUIRED = 1 << 1;
    public const FLAG_NO_EXPORT = 1 << 2;

    /**
     * Flags für Textfelder.
     */
    public const FLAG_MULTILINE = 1 << 12;
    public const FLAG_PASSWORD = 1 << 13;
    public const FLAG_FILE_SELECT = 1 << 20;
    public const FLAG_DO_NOT_SPELL_CHECK = 1 << 22;
    public const FLAG_DO_NOT_SCROLL = 1 << 23;
    public const FLAG_COMB = 1 << 24;
    public const FLAG_RICH_TEXT = 1 << 25;

    /**
     * Flags für Schaltflächen und Auswahlfelder.
     */
    public const FLAG_NO_TOGGLE_TO_OFF = 1 << 14;
    public const FLAG_RADIO = 1 << 15;
    public const FLAG_PUSHBUTTON = 1 << 16;
    public const FLAG_COMBO = 1 << 17;
    public const FLAG_EDIT = 1 << 18;
    public const FLAG_SORT = 1 << 19;
    public const FLAG_MULTI_SELECT = 1 << 21;
    public const FLAG_RADIOS_IN_UNISON = 1 << 25;
    public const FLAG_COMMIT_ON_SEL_CHANGE = 1 << 26;

    /**
     * PDF-Annotationsflags.
     */
    public const ANNOTATION_INVISIBLE = 1 << 0;
    public const ANNOTATION_HIDDEN = 1 << 1;
    public const ANNOTATION_PRINT = 1 << 2;
    public const ANNOTATION_NO_VIEW = 1 << 5;

    /**
     * Erstellt ein neutrales Eigenschaftsmodell.
     */
    public static function defaults(): array
    {
        return [
            'pdfType' => null,
            'htmlType' => 'text',

            'flags' => 0,
            'annotationFlags' => 0,

            'required' => false,
            'readOnly' => false,
            'hidden' => false,
            'noExport' => false,

            'multiline' => false,
            'password' => false,
            'comb' => false,
            'spellcheck' => true,

            'maxLength' => null,
            'minLength' => null,

            'min' => null,
            'max' => null,
            'step' => null,
            'pattern' => null,
            'mask' => null,
            'validationType' => null,
            'validationRules' => [],
            'validationHint' => null,

            'decimalPlaces' => null,
            'separatorStyle' => null,
            'negativeStyle' => null,
            'currencySymbol' => null,
            'currencyPrepend' => false,
            'inputMode' => null,
            'numeric' => false,

            'dateFormat' => null,
            'timeFormat' => null,
            'phpDateFormat' => null,
            'phpTimeFormat' => null,

            'hasDate' => false,
            'hasTime' => false,
            'hasSeconds' => false,
            'hasAmPm' => false,

            'multiple' => false,
            'editable' => false,

            'options' => [],

            'value' => null,
            'defaultValue' => null,

            'format' => null,

            'supported' => true,
            'warnings' => []
        ];
    }

    /**
     * Prüft, ob ein bestimmtes PDF-Flag gesetzt ist.
     */
    public static function hasFlag(
        int $flags,
        int $flag
    ): bool {
        return ($flags & $flag) === $flag;
    }

    /**
     * Normalisiert einen PDF-Feldtyp.
     */
    public static function normalizePdfType(
        mixed $type
    ): ?string {
        if (!is_string($type)) {
            return null;
        }

        return match ($type) {
            '/Tx', 'Tx', 'text' =>
                self::TYPE_TEXT,

            '/Btn', 'Btn', 'button',
            'checkbox', 'radio' =>
                self::TYPE_BUTTON,

            '/Ch', 'Ch', 'choice',
            'select', 'dropdown', 'listbox' =>
                self::TYPE_CHOICE,

            '/Sig', 'Sig', 'signature' =>
                self::TYPE_SIGNATURE,

            default => null
        };
    }

    /**
     * Normalisiert eine nichtnegative Ganzzahl.
     */
    public static function normalizeInteger(
        mixed $value
    ): ?int {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        if (
            is_string($value)
            && preg_match('/^[0-9]+$/D', $value) === 1
        ) {
            $digits = ltrim($value, '0');

            if ($digits === '') {
                return 0;
            }

            $maximum = (string) PHP_INT_MAX;

            if (
                strlen($digits) > strlen($maximum)
                || (
                    strlen($digits) === strlen($maximum)
                    && strcmp($digits, $maximum) > 0
                )
            ) {
                return null;
            }

            return (int) $digits;
        }

        return null;
    }


    /**
     * Interpretiert die Standard-Eigenschaften
     * eines aufgelösten PDF-Formularfeldes.
     */
    public static function interpret(array $field): array
    {
        $properties = self::defaults();

        // PDF-Feldtyp und Flags normalisieren.

        $type = self::normalizePdfType(
            $field['/FT'] ?? null
        );

        $flags = self::normalizeInteger(
            $field['/Ff'] ?? 0
        ) ?? 0;

        $annotationFlags = self::normalizeInteger(
            $field['/F'] ?? 0
        ) ?? 0;

        $properties['pdfType'] = $type;
        $properties['flags'] = $flags;
        $properties['annotationFlags'] = $annotationFlags;

        // Allgemeine Feldeigenschaften.

        $properties['required'] = self::hasFlag(
            $flags,
            self::FLAG_REQUIRED
        );

        $properties['readOnly'] = self::hasFlag(
            $flags,
            self::FLAG_READ_ONLY
        );

        $properties['noExport'] = self::hasFlag(
            $flags,
            self::FLAG_NO_EXPORT
        );

        // Sichtbarkeit des Widgets.

        $properties['hidden'] =
            self::hasFlag(
                $annotationFlags,
                self::ANNOTATION_HIDDEN
            )
            || self::hasFlag(
                $annotationFlags,
                self::ANNOTATION_NO_VIEW
            );

        // Aktueller Wert und Vorgabewert.
        // Die PDF-spezifische Dekodierung folgt später.

        $properties['value'] = $field['/V'] ?? null;

        $properties['defaultValue'] =
            $field['/DV'] ?? null;

        // Feldtypspezifische Eigenschaften.

        switch ($type) {

            case self::TYPE_TEXT:

                $properties['htmlType'] = 'text';

                $properties['multiline'] = self::hasFlag(
                    $flags,
                    self::FLAG_MULTILINE
                );

                $properties['password'] = self::hasFlag(
                    $flags,
                    self::FLAG_PASSWORD
                );

                $properties['comb'] = self::hasFlag(
                    $flags,
                    self::FLAG_COMB
                );

                $properties['spellcheck'] = !self::hasFlag(
                    $flags,
                    self::FLAG_DO_NOT_SPELL_CHECK
                );

                $maxLength = self::normalizeInteger(
                    $field['/MaxLen'] ?? null
                );

                if ($maxLength !== null && $maxLength > 0) {
                    $properties['maxLength'] = $maxLength;
                }

                if ($properties['multiline']) {
                    $properties['htmlType'] = 'textarea';
                }

                if ($properties['password']) {
                    $properties['htmlType'] = 'password';
                    $properties['spellcheck'] = false;
                }

                if (
                    $properties['multiline']
                    && $properties['password']
                ) {
                    $properties['supported'] = false;

                    $properties['warnings'][] =
                        'Mehrzeiliges Passwortfeld '
                        . 'wird nicht unterstützt.';
                }

                if (self::hasFlag(
                    $flags,
                    self::FLAG_FILE_SELECT
                )) {
                    $properties['supported'] = false;

                    $properties['warnings'][] =
                        'PDF-Dateiauswahlfelder '
                        . 'werden nicht unterstützt.';
                }

                if (self::hasFlag(
                    $flags,
                    self::FLAG_RICH_TEXT
                )) {
                    $properties['warnings'][] =
                        'Rich-Text-Formatierung wird '
                        . 'nicht vollständig unterstützt.';
                }

                if (
                    $properties['comb']
                    && (
                        $properties['maxLength'] === null
                        || $properties['multiline']
                        || $properties['password']
                        || self::hasFlag(
                            $flags,
                            self::FLAG_FILE_SELECT
                        )
                    )
                ) {
                    $properties['comb'] = false;

                    $properties['warnings'][] =
                        'Ungültige Comb-Feldeigenschaften.';
                }

                break;

            case self::TYPE_BUTTON:

                if (self::hasFlag(
                    $flags,
                    self::FLAG_PUSHBUTTON
                )) {
                    $properties['htmlType'] = 'button';
                    $properties['supported'] = false;

                    $properties['warnings'][] =
                        'PDF-Schaltflächen werden '
                        . 'nicht ausgeführt.';

                } elseif (self::hasFlag(
                    $flags,
                    self::FLAG_RADIO
                )) {
                    $properties['htmlType'] = 'radio';

                } else {
                    $properties['htmlType'] = 'checkbox';
                }

                break;

            case self::TYPE_CHOICE:

                $properties['htmlType'] = 'select';

                $isCombo = self::hasFlag(
                    $flags,
                    self::FLAG_COMBO
                );

                $properties['editable'] =
                    $isCombo
                    && self::hasFlag(
                        $flags,
                        self::FLAG_EDIT
                    );

                $properties['multiple'] =
                    !$isCombo
                    && self::hasFlag(
                        $flags,
                        self::FLAG_MULTI_SELECT
                    );

                if ($properties['editable']) {
                    $properties['htmlType'] = 'combobox';
                }

                if (
                    isset($field['/Opt'])
                    && is_array($field['/Opt'])
                ) {
                    $properties['options'] = $field['/Opt'];
                }

                break;

            case self::TYPE_SIGNATURE:

                $properties['htmlType'] = 'signature';
                $properties['supported'] = false;

                $properties['warnings'][] =
                    'Digitale PDF-Signaturfelder '
                    . 'werden nicht unterstützt.';

                break;

            default:

                $properties['supported'] = false;

                $properties['warnings'][] =
                    'Unbekannter PDF-Feldtyp.';

                break;
        }


        // Standard-Zahlenformate automatisch erkennen.
        //
        // /K = Keystroke-Aktion
        // /F = Formatierungsaktion

        if (
            $properties['pdfType'] === self::TYPE_TEXT
            && $properties['supported']
            && !$properties['password']
            && !$properties['multiline']
        ) {

            $actions = $field['/AA'] ?? [];

            if (is_array($actions)) {

                $numericFormats = [];

                foreach (['/K', '/F'] as $actionKey) {

                    $action = $actions[$actionKey] ?? null;

                    if (!is_array($action)) {
                        continue;
                    }

                    if (($action['/S'] ?? null) !== '/JavaScript') {
                        continue;
                    }

                    $script = $action['/JS'] ?? null;

                    if (!is_string($script)) {
                        continue;
                    }

                    $detected = self::detectStandardFormat(
                        $script
                    );

                    if ($detected !== null) {

                        $numericFormats[$actionKey] =
                            $detected;

                    } elseif (preg_match(
                        '/AF(?:Number|Percent|Date|Time)_/',
                        $script
                    ) === 1) {

                        $properties['warnings'][] =
                            'Standard-Eingabeformat konnte nicht '
                            . 'eindeutig interpretiert werden.';
                    }
                }

                $keystroke = $numericFormats['/K'] ?? null;
                $formatting = $numericFormats['/F'] ?? null;

                if (
                    $keystroke !== null
                    && $formatting !== null
                    && $keystroke !== $formatting
                ) {

                    $properties['warnings'][] =
                        'Widersprüchliche '
                        . 'PDF-Eingabeformate.';

                } else {

                    $numericFormat =
                        $keystroke ?? $formatting;

                    if ($numericFormat !== null) {

                        $properties = array_replace(
                            $properties,
                            $numericFormat
                        );

                        if ($keystroke === null) {
                            $properties['warnings'][] =
                                'PDF-Formatierung '
                                . 'ohne erkannte Eingaberegel.';
                        }
                    }
                }
            }
        }
        
        // Standard-Validierungsregeln erkennen.
        //
        // /V = Validierungsaktion
        // /K = Keystroke-Aktion
        // /F = Formatierungsaktion

        if (
            $properties['pdfType'] === self::TYPE_TEXT
            && $properties['supported']
            && !$properties['password']
            && !$properties['multiline']
        ) {

            $actions = $field['/AA'] ?? [];

            if (is_array($actions)) {

                $maskApplied = false;

                foreach (['/K', '/F', '/V'] as $actionKey) {

                    $action = $actions[$actionKey] ?? null;

                    if (!is_array($action)) {
                        continue;
                    }

                    if (
                        ($action['/S'] ?? null)
                        !== '/JavaScript'
                    ) {
                        continue;
                    }

                    $script = $action['/JS'] ?? null;

                    if (!is_string($script)) {
                        continue;
                    }

                    $validation =
                        self::detectStandardValidation(
                            $script
                        );

                    if ($validation === null) {

                        if (preg_match(
                            '/AF(?:Range|Special)_/',
                            $script
                        ) === 1) {

                            $properties['warnings'][] =
                                'Standard-Validierungsregel '
                                . 'konnte nicht erkannt werden.';
                        }

                        continue;
                    }

                    $type = $validation['validationType'];

                    // Wertebereiche nur aus /V übernehmen.

                    if ($type === 'range') {

                        if ($actionKey !== '/V') {

                            $properties['warnings'][] =
                                'Wertebereich ausserhalb '
                                . 'der Validierungsaktion.';

                            continue;
                        }

                        if (
                            $properties['hasDate']
                            || $properties['hasTime']
                            || $maskApplied
                        ) {

                            $properties['warnings'][] =
                                'Wertebereich widerspricht '
                                . 'dem erkannten Feldformat.';

                            $properties['supported'] = false;

                            continue;
                        }

                        $properties['min'] =
                            $validation['min'];

                        $properties['max'] =
                            $validation['max'];

                        $properties['validationType'] =
                            'range';

                        $properties['validationRules'] =
                            array_merge(
                                $properties['validationRules'],
                                $validation['validationRules']
                            );

                        // Wertebereich ohne Zahlenformat:
                        // Dezimalzahlen bleiben erlaubt.

                        if (!$properties['numeric']) {

                            $properties['htmlType'] = 'number';
                            $properties['numeric'] = true;
                            $properties['format'] = 'number';
                            $properties['step'] = 'any';
                            $properties['inputMode'] = 'decimal';
                        }

                        continue;
                    }

                    // Eingabemasken aus /K übernehmen.

                    if ($type === 'mask') {

                        if ($actionKey !== '/K') {

                            if (
                                $maskApplied
                                && $properties['mask']
                                    !== $validation['mask']
                            ) {

                                $properties['warnings'][] =
                                    'Widerspruechliche '
                                    . 'Eingabemasken.';

                                $properties['supported'] = false;

                            } elseif (!$maskApplied) {

                                $properties['warnings'][] =
                                    'Spezialformat ohne '
                                    . 'erkannte Eingabemaske.';
                            }

                            continue;
                        }

                        if (
                            $properties['numeric']
                            || $properties['hasDate']
                            || $properties['hasTime']
                        ) {

                            $properties['warnings'][] =
                                'Eingabemaske widerspricht '
                                . 'dem erkannten Feldformat.';

                            $properties['supported'] = false;

                            continue;
                        }

                        $originalMaxLength =
                            $properties['maxLength'];

                        $maskLength =
                            $validation['maxLength'];

                        if (
                            $originalMaxLength !== null
                            && $originalMaxLength < $maskLength
                        ) {

                            $properties['warnings'][] =
                                'Eingabemaske ueberschreitet '
                                . 'die maximale Feldlaenge.';

                            $properties['supported'] = false;

                            continue;
                        }

                        $properties = array_replace(
                            $properties,
                            $validation
                        );

                        $maskApplied = true;
                    }
                }
            }
        }

        return $properties;
    }


    /**
     * Erkennt bekannte Acrobat-Zahlenformate.
     *
     * JavaScript wird ausschließlich als Text analysiert.
     */
    public static function detectNumericFormat(
        string $script
    ): ?array {

        $script = trim($script);

        // QPDF-Kennzeichnung für Unicode-Strings entfernen.

        if (str_starts_with($script, 'u:')) {
            $script = substr($script, 2);
        }

        // Standard-Zahlen- und Währungsformate.

        $numberPattern = <<<'REGEX'
~^\s*AFNumber_(?:Format|Keystroke)\s*\(\s*(\d{1,2})\s*,\s*([0-4])\s*,\s*([0-3])\s*,\s*([01])\s*,\s*(["'])([^"'\\\r\n]*)\5\s*,\s*(true|false)\s*\)\s*;?\s*$~u
REGEX;

        if (preg_match(
            $numberPattern,
            $script,
            $matches
        ) === 1) {

            $decimals = (int) $matches[1];
            $currency = $matches[6];

            if ($decimals > 15) {
                return null;
            }

            return [
                'htmlType' => 'number',

                'numeric' => true,

                'format' => $currency !== ''
                    ? 'currency'
                    : 'number',

                'decimalPlaces' => $decimals,

                'step' => self::numericStep($decimals),

                'inputMode' => $decimals === 0
                    ? 'numeric'
                    : 'decimal',

                'separatorStyle' => (int) $matches[2],

                'negativeStyle' => (int) $matches[3],

                'currencySymbol' => $currency !== ''
                    ? $currency
                    : null,

                'currencyPrepend' =>
                    $matches[7] === 'true'
            ];
        }

        // Standard-Prozentformate.

        $percentPattern = <<<'REGEX'
~^\s*AFPercent_(?:Format|Keystroke)\s*\(\s*(\d{1,2})\s*,\s*([0-4])\s*\)\s*;?\s*$~
REGEX;

        if (preg_match(
            $percentPattern,
            $script,
            $matches
        ) === 1) {

            $decimals = (int) $matches[1];

            if ($decimals > 15) {
                return null;
            }

            return [
                'htmlType' => 'number',

                'numeric' => true,

                'format' => 'percent',

                'decimalPlaces' => $decimals,

                'step' => self::numericStep($decimals),

                'inputMode' => $decimals === 0
                    ? 'numeric'
                    : 'decimal',

                'separatorStyle' => (int) $matches[2],

                'currencySymbol' => '%',

                'currencyPrepend' => false
            ];
        }

        return null;
    }

    /**
     * Berechnet die numerische HTML-Schrittweite
     * ohne Gleitkomma-Rundungsfehler.
     */
    private static function numericStep(
        int $decimals
    ): string {

        if ($decimals <= 0) {
            return '1';
        }

        return '0.'
            . str_repeat('0', $decimals - 1)
            . '1';
    }


    /**
     * Erkennt standardisierte Acrobat-Datumsformate.
     */
    public static function detectDateFormat(
        string $script
    ): ?array {

        $script = trim($script);

        if (str_starts_with($script, 'u:')) {
            $script = trim(substr($script, 2));
        }

        $pattern = <<<'REGEX'
~^\s*AFDate_(?:Format|Keystroke)Ex\s*\(\s*(["'])([^"'\r\n\\]*)\1\s*\)\s*;?\s*$~u
REGEX;

        if (preg_match(
            $pattern,
            $script,
            $matches
        ) !== 1) {
            return null;
        }

        $format = $matches[2];

        if ($format === '' || strlen($format) > 64) {
            return null;
        }

        // Acrobat-Formatbestandteile in PHP übersetzen.

        $tokens = [
            'yyyy' => 'Y',
            'yy'   => 'y',

            'mmmm' => 'F',
            'mmm'  => 'M',
            'mm'   => 'm',
            'm'    => 'n',

            'dd'   => 'd',
            'd'    => 'j'
        ];

        preg_match_all(
            '/yyyy|yy|mmmm|mmm|mm|m|dd|d|./u',
            $format,
            $parts
        );

        $phpFormat = '';

        $counts = [
            'year' => 0,
            'month' => 0,
            'day' => 0
        ];

        foreach ($parts[0] as $part) {

            if (isset($tokens[$part])) {

                $phpFormat .= $tokens[$part];

                if (str_starts_with($part, 'y')) {
                    $counts['year']++;
                }

                if (str_starts_with($part, 'm')) {
                    $counts['month']++;
                }

                if (str_starts_with($part, 'd')) {
                    $counts['day']++;
                }

            } elseif (in_array(
                $part,
                ['.', '/', '-', ' ', ','],
                true
            )) {

                $phpFormat .= $part;

            } else {

                // Unbekannter Formatbestandteil.

                return null;
            }
        }

        // Doppelte oder unvollständige Bestandteile
        // nicht automatisch interpretieren.

        if (
            $counts['year'] !== 1
            || $counts['month'] !== 1
            || $counts['day'] > 1
        ) {
            return null;
        }

        $htmlType = $counts['day'] === 1
            ? 'date'
            : 'month';

        return [
            'htmlType' => $htmlType,

            'format' => $htmlType,

            'dateFormat' => $format,

            'phpDateFormat' => $phpFormat,

            'hasDate' => true,

            'hasTime' => false,

            'inputMode' => null
        ];
    }


    /**
     * Erkennt standardisierte Acrobat-Uhrzeitformate.
     */
    public static function detectTimeFormat(
        string $script
    ): ?array {

        $script = trim($script);

        if (str_starts_with($script, 'u:')) {
            $script = trim(substr($script, 2));
        }

        $pattern = <<<'REGEX'
~^\s*AFTime_(?:Format|Keystroke)Ex\s*\(\s*(["'])([^"'\r\n\\]*)\1\s*\)\s*;?\s*$~u
REGEX;

        if (preg_match(
            $pattern,
            $script,
            $matches
        ) !== 1) {
            return null;
        }

        $format = $matches[2];

        $formats = [
            'HH:MM'      => 'H:i',
            'H:MM'       => 'G:i',

            'HH:MM:ss'   => 'H:i:s',
            'H:MM:ss'    => 'G:i:s',

            'hh:MM tt'   => 'h:i a',
            'h:MM tt'    => 'g:i a',

            'hh:MM:ss tt' => 'h:i:s a',
            'h:MM:ss tt'  => 'g:i:s a'
        ];

        if (!isset($formats[$format])) {
            return null;
        }

        $hasSeconds = str_contains(
            $format,
            'ss'
        );

        $hasAmPm = str_contains(
            $format,
            'tt'
        );

        return [
            'htmlType' => 'time',

            'format' => 'time',

            'timeFormat' => $format,

            'phpTimeFormat' => $formats[$format],

            'hasDate' => false,

            'hasTime' => true,

            'hasSeconds' => $hasSeconds,

            'hasAmPm' => $hasAmPm,

            'step' => $hasSeconds
                ? '1'
                : '60',

            'inputMode' => null
        ];
    }


    /**
     * Übersetzt ältere Acrobat-Formatfunktionen
     * in die entsprechenden Ex-Funktionen.
     */
    private static function normalizeLegacyFormat(
        string $script
    ): string {

        $script = trim($script);

        if (str_starts_with($script, 'u:')) {
            $script = trim(substr($script, 2));
        }

        $pattern = <<<'REGEX'
~^\s*AF(Date|Time)_(Format|Keystroke)\s*\(\s*(\d{1,2})\s*\)\s*;?\s*$~
REGEX;

        if (preg_match(
            $pattern,
            $script,
            $matches
        ) !== 1) {
            return $script;
        }

        $type = $matches[1];
        $action = $matches[2];
        $index = (int) $matches[3];

        $dateFormats = [
            0 => 'm/d',
            1 => 'm/d/yy',
            2 => 'mm/dd/yy',
            3 => 'mm/yy',
            4 => 'd-mmm',
            5 => 'd-mmm-yy',
            6 => 'dd-mmm-yy',
            7 => 'yy-mm-dd',
            8 => 'mmm-yy',
            9 => 'mmmm-yy',
            10 => 'mmm d, yyyy',
            11 => 'mmmm d, yyyy'
        ];

        $timeFormats = [
            0 => 'HH:MM',
            1 => 'h:MM tt',
            2 => 'HH:MM:ss',
            3 => 'h:MM:ss tt'
        ];

        $formats = $type === 'Date'
            ? $dateFormats
            : $timeFormats;

        if (!isset($formats[$index])) {
            return $script;
        }

        return 'AF'
            . $type
            . '_'
            . $action
            . 'Ex("'
            . $formats[$index]
            . '");';
    }


    /**
     * Erkennt unterstützte Standard-Eingabeformate.
     */
    public static function detectStandardFormat(
        string $script
    ): ?array {

        $script = self::normalizeLegacyFormat(
            $script
        );

        return self::detectNumericFormat($script)
            ?? self::detectDateFormat($script)
            ?? self::detectTimeFormat($script);
    }


    /**
     * Erkennt standardisierte numerische Wertebereiche.
     */
    public static function detectRangeValidation(
        string $script
    ): ?array {

        $script = trim($script);

        if (str_starts_with($script, 'u:')) {
            $script = trim(substr($script, 2));
        }

        $pattern = <<<'REGEX'
~^\s*AFRange_Validate\s*\(\s*(true|false)\s*,\s*([+-]?(?:\d+(?:\.\d+)?|\.\d+))\s*,\s*(true|false)\s*,\s*([+-]?(?:\d+(?:\.\d+)?|\.\d+))\s*\)\s*;?\s*$~
REGEX;

        if (preg_match(
            $pattern,
            $script,
            $matches
        ) !== 1) {
            return null;
        }

        $hasMin = $matches[1] === 'true';
        $hasMax = $matches[3] === 'true';

        $min = $hasMin
            ? (float) $matches[2]
            : null;

        $max = $hasMax
            ? (float) $matches[4]
            : null;

        if (
            ($min !== null && !is_finite($min))
            || ($max !== null && !is_finite($max))
        ) {
            return null;
        }

        if (
            $min !== null
            && $max !== null
            && $min > $max
        ) {
            return null;
        }

        return [
            'validationType' => 'range',

            'min' => $min,
            'max' => $max,

            'validationRules' => [
                [
                    'type' => 'range',
                    'min' => $min,
                    'max' => $max
                ]
            ]
        ];
    }


    /**
     * Erkennt standardisierte Acrobat-Eingabemasken.
     */
    public static function detectMaskValidation(
        string $script
    ): ?array {

        $script = trim($script);

        if (str_starts_with($script, 'u:')) {
            $script = trim(substr($script, 2));
        }

        $pattern = <<<'REGEX'
~^\s*AFSpecial_KeystrokeEx\s*\(\s*(["'])([^"'\r\n\\]*)\1\s*\)\s*;?\s*$~u
REGEX;

        if (preg_match(
            $pattern,
            $script,
            $matches
        ) !== 1) {
            return null;
        }

        $mask = $matches[2];

        if ($mask === '' || strlen($mask) > 128) {
            return null;
        }

        $characters = str_split($mask);

        $regex = '';

        $onlyDigits = true;

        foreach ($characters as $character) {

            switch ($character) {

                case '9':
                    $regex .= '[0-9]';
                    break;

                case 'A':
                    $regex .= '[A-Za-z]';
                    $onlyDigits = false;
                    break;

                case 'O':
                    $regex .= '[A-Za-z0-9]';
                    $onlyDigits = false;
                    break;

                case 'X':
                    $regex .= '.';
                    $onlyDigits = false;
                    break;

                case '-':
                case '/':
                case '.':
                case ' ':
                case '(':
                case ')':
                case '+':

                    $regex .= preg_quote(
                        $character,
                        '/'
                    );

                    $onlyDigits = false;
                    break;

                default:

                    // Unbekannte Maskenzeichen
                    // nicht automatisch interpretieren.

                    return null;
            }
        }

        return [
            'htmlType' => 'text',

            'format' => 'mask',

            'mask' => $mask,

            'pattern' => $regex,

            'minLength' => strlen($mask),

            'maxLength' => strlen($mask),

            'inputMode' => $onlyDigits
                ? 'numeric'
                : 'text',

            'validationType' => 'mask',

            'validationHint' =>
                'Erwartetes Eingabeformat: ' . $mask,

            'validationRules' => [
                [
                    'type' => 'mask',
                    'mask' => $mask,
                    'pattern' => $regex
                ]
            ]
        ];
    }


    /**
     * Erkennt vordefinierte Acrobat-Spezialformate.
     */
    public static function detectSpecialValidation(
        string $script
    ): ?array {

        $script = trim($script);

        if (str_starts_with($script, 'u:')) {
            $script = trim(substr($script, 2));
        }

        $pattern = <<<'REGEX'
~^\s*AFSpecial_(?:Format|Keystroke)\s*\(\s*([0-3])\s*\)\s*;?\s*$~
REGEX;

        if (preg_match(
            $pattern,
            $script,
            $matches
        ) !== 1) {
            return null;
        }

        $formats = [
            0 => [
                'mask' => '99999',
                'hint' => 'Fuenfstellige US-Postleitzahl'
            ],
            1 => [
                'mask' => '99999-9999',
                'hint' => 'US-Postleitzahl mit Erweiterung'
            ],
            2 => [
                'mask' => '(999) 999-9999',
                'hint' => 'US-Telefonnummer'
            ],
            3 => [
                'mask' => '999-99-9999',
                'hint' => 'US-Sozialversicherungsnummer'
            ]
        ];

        $special = $formats[(int) $matches[1]];

        $result = self::detectMaskValidation(
            'AFSpecial_KeystrokeEx("'
            . $special['mask']
            . '");'
        );

        if ($result === null) {
            return null;
        }

        $result['format'] = 'special';

        $result['validationHint'] =
            $special['hint'];

        return $result;
    }


    /**
     * Erkennt unterstützte Standard-Validierungsregeln.
     */
    public static function detectStandardValidation(
        string $script
    ): ?array {

        return self::detectRangeValidation($script)
            ?? self::detectMaskValidation($script)
            ?? self::detectSpecialValidation($script);
    }

}
