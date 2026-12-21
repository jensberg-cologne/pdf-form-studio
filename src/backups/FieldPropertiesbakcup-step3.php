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

            'decimalPlaces' => null,
            'separatorStyle' => null,
            'negativeStyle' => null,
            'currencySymbol' => null,
            'currencyPrepend' => false,
            'inputMode' => null,
            'numeric' => false,

            'dateFormat' => null,
            'timeFormat' => null,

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

                    $detected = self::detectNumericFormat(
                        $script
                    );

                    if ($detected !== null) {

                        $numericFormats[$actionKey] =
                            $detected;

                    } elseif (preg_match(
                        '/AF(?:Number|Percent)_/',
                        $script
                    ) === 1) {

                        $properties['warnings'][] =
                            'Zahlenformat konnte nicht '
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
                        'Widersprüchliche numerische '
                        . 'PDF-Feldeigenschaften.';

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
                                'Numerische Formatierung '
                                . 'ohne erkannte Eingaberegel.';
                        }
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

}
