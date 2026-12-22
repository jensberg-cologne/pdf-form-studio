<?php

require_once __DIR__ . '/../src/GotenbergClient.php';
require_once __DIR__ . '/../src/FormExtractor.php';
require_once __DIR__ . '/../src/PdfProfile.php';
require_once __DIR__ . '/../src/Analytics.php';
require_once __DIR__ . '/../src/FieldValidator.php';

// Seitenaufrufe anonym erfassen
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    Analytics::increment('page_views');
}

$pdf = '/var/www/storage/templates/formular.pdf';

header('Cache-Control: no-store');
$formErrors = $formErrors ?? [];
$formValues = $formValues ?? [];
$formErrorMessage = $formErrorMessage ?? '';
$formIncludeReport = $formIncludeReport ?? false;
$retry = $formErrorMessage !== '';
$fields = [];
$error = '';
$templateValidation = null;
$validationError = null;

$pdfProfile = [
    'version' => 'Unbekannt',
    'profile' => null,
    'declared' => false,
    'title' => ''
];

function h(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function fieldAttributes(array $attributes): string
{
    $result = '';
    foreach ($attributes as $name => $value) {
        $result .= ' ' . h($name);
        if ($value !== true) {
            $result .= '="' . h((string) $value) . '"';
        }
    }
    return $result;
}

try {

    if (!is_file($pdf)) {
        throw new RuntimeException(
            'PDF-Vorlage nicht gefunden.'
        );
    }

    // PDF-Version und PDF/UA-Profil erkennen.
    $pdfProfile = PdfProfile::detect($pdf);

    // PDF-Vorlage anhand des deklarierten Profils validieren.
    if ($pdfProfile['declared']) {

        try {

            $gotenberg = new GotenbergClient();

            $templateValidation = $gotenberg->validatePdf(
                $pdf,
                $pdfProfile['profile']
            );

        } catch (Throwable $e) {

            $validationError = $e->getMessage();

        }
    }

    // Formularfelder extrahieren.
    $extractor = new FormExtractor();
    $fields = $retry && isset($originalFields) ? $originalFields : $extractor->extract($pdf);

} catch (Throwable $e) {

    $error = $e->getMessage();

}


// Formularfelder nach Seiten gruppieren.

$pages = [];

foreach ($fields as $index => $field) {

    // PDF-interne Druck- und Reset-Buttons überspringen.
    if ($field['type'] === 'button' || ($field['properties']['htmlType'] ?? '') === 'button') {
        continue;
    }

    $page = $field['pages'][0] ?? 1;

    $field['id'] = 'field_' . $index;

    $pages[$page][] = $field;
}

ksort($pages);

?>
<!DOCTYPE html>
<html lang="de">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>PDF Form Studio</title>

    <link rel="stylesheet" href="style.css">

</head>

<body>

<main>

    <h1>PDF Form Studio</h1>

    <p class="bold">Automatische HTML-Formulargenerierung</p>
    <p>Füllen Sie das Formular gemeinsam mit dem Versicherungsnehmer aus. <br>Tippen Sie anschließend auf den Button, um das ausgefüllte PDF im PDF-Viewer zu öffnen. Dort können Sie es prüfen und speichern.</p>

    <h2 class="pdf-document-title">
    <?= h((string) ($pdfProfile['title'] ?? '')) ?>
    </h2>


    <?php if ($error !== ''): ?>

        <div class="error" role="alert">

            <?= h($error) ?>

        </div>

    <?php else: ?>


        <!-- ==========================================
             Dokumentinformationen
             ========================================== -->

        <div class="document-info">

            <h2>Dokumentinformationen</h2>

            <dl class="document-grid">

                <div>

                    <dt>PDF-Vorlage</dt>

                    <dd>
                        <?= h(basename($pdf)) ?>
                    </dd>

                </div>

                <div>

                    <dt>PDF-Version</dt>

                    <dd>
                        <?= h($pdfProfile['version']) ?>
                    </dd>

                </div>

                <div>

                    <dt>PDF/UA-Profil</dt>

                    <dd>

                        <?php if ($pdfProfile['declared']): ?>

                            <span class="badge badge-blue">

                                <?= h($pdfProfile['profile']) ?>

                            </span>

                        <?php else: ?>

                            <span class="badge badge-yellow">

                                Keine PDF/UA-Kennung

                            </span>

                        <?php endif; ?>

                    </dd>

                </div>

                <div>

                    <dt>Formularfelder</dt>

                    <dd>

                        <?= count($fields) ?>

                    </dd>

                </div>

                <div>

                    <dt>Vorlagenvalidierung</dt>

                    <dd>

                        <?php if ($validationError !== null): ?>

                            <span class="badge badge-red">

                                Prüfung fehlgeschlagen

                            </span>

                        <?php elseif ($templateValidation !== null): ?>

                            <?php if ($templateValidation['compliant']): ?>

                                <span class="badge badge-green">

                                    Maschinenprüfung bestanden

                                </span>

                            <?php else: ?>

                                <span class="badge badge-red">

                                    Nicht konform

                                </span>

                                <br>

                                <small>

                                    <?= (int) $templateValidation['violationCount'] ?>

                                    Regelverstöße

                                </small>

                            <?php endif; ?>

                        <?php else: ?>

                            <span class="badge badge-yellow">

                                Nicht geprüft

                            </span>

                        <?php endif; ?>

                    </dd>

                </div>

            </dl>


            <?php if ($validationError !== null): ?>

                <div class="warning" role="alert">

                    <strong>Fehler bei der Validierung:</strong>

                    <p>

                        <?= h($validationError) ?>

                    </p>

                </div>

            <?php endif; ?>

        </div>


        <!-- ==========================================
             Automatisch generiertes Formular
             ========================================== -->

        <?php if ($retry): ?>
            <div class="error" role="alert" tabindex="-1" id="form-errors">
                <h2><?= h($formErrorMessage) ?></h2>
                <ul>
                <?php foreach ($fields as $i => $f): $key = 'field_' . $i; ?>
                    <?php if (isset($formErrors[$key])): ?>
                        <li><a href="#<?= h($key) ?>_group"><?= h($f['label']) ?>: <?= h($formErrors[$key]) ?></a></li>
                    <?php endif; ?>
                <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form id="reset-form" method="get" action="index.php"></form>

        <form method="post" action="generate.php">

            <?php foreach ($pages as $page => $pageFields): ?>

                <section>

                    <h2>Seite <?= (int) $page ?></h2>

                    <div class="form-grid">

                    <?php foreach ($pageFields as $field): ?>

                        <?php

                        $id = $field['id'];
                        $name = $field['name'];
                        $label = $field['label'];
                        $value = is_scalar($field['value'] ?? null)
                            ? (string) $field['value'] : '';
                        $p = $field['properties'] ?? [];
                        $htmlType = $p['htmlType'] ?? 'text';
                        $supported = ($p['supported'] ?? false) === true;
                        $hidden = !empty($p['hidden']);
                        $readOnly = !empty($p['readOnly']);
                        $required = !empty($p['required']) && !$readOnly;
                        $fieldError = $formErrors[$id] ?? null;
                        if ($retry && $supported && !$hidden && !$readOnly) {
                            $posted = $formValues[$id] ?? ($field['type'] === 'checkbox' ? 'Off' : '');
                            $value = is_string($posted) ? $posted : '';
                        }
                        if ($htmlType === 'password') $value = '';
                        $attrs = [];
                        if ($required) $attrs['required'] = true;
                        if ($readOnly) $attrs['readonly'] = true;
                        $allowed = ['text', 'password', 'textarea', 'number', 'date', 'month', 'time'];
                        if (!in_array($htmlType, $allowed, true)) $supported = false;
                        // Preserve the PDF's original value format until generate.php
                        // can convert native browser date/time and numeric values.
                        $nativeType = $htmlType;
                        if ($htmlType === 'number' && (
                                in_array($p['format'] ?? '', ['currency', 'percent'], true)
                                || in_array($p['separatorStyle'] ?? null, [2, 3, 4], true)
                                || ($p['maxLength'] ?? null) !== null
                            )) {
                            $htmlType = 'text';
                        }
                        if (in_array($htmlType, ['date', 'month', 'time'], true)) {
                            if (!$retry || $readOnly || $hidden || !$supported) $value = FieldValidator::toBrowser($value, $p);
                            if (!FieldValidator::isNativeValue($value, $p)) $htmlType = 'text';
                            elseif ($htmlType === 'time') $attrs['step'] = !empty($p['hasSeconds']) ? 1 : 60;
                        }
                        if (in_array($htmlType, ['text', 'password', 'textarea'], true)) {
                            foreach (['maxLength' => 'maxlength', 'minLength' => 'minlength'] as $key => $attr) {
                                if (isset($p[$key]) && !in_array($nativeType, ['date', 'month', 'time'], true)) $attrs[$attr] = $p[$key];
                            }
                            $attrs['spellcheck'] = !empty($p['spellcheck']) ? 'true' : 'false';
                            if ($htmlType !== 'textarea' && !empty($p['pattern'])) {
                                // Hex escape hyphens for the HTML pattern Unicode v mode.
                                $attrs['pattern'] = str_replace('\\-', '\\x2D', $p['pattern']);
                            }
                        }
                        if ($htmlType === 'number') {
                            foreach (['min', 'max', 'step'] as $key) {
                                if (isset($p[$key])) $attrs[$key] = $p[$key];
                            }
                            $attrs['step'] ??= 'any';
                        }
                        if (!empty($p['inputMode'])) $attrs['inputmode'] = $p['inputMode'];
                        $hints = [];
                        if (!empty($p['validationHint'])) $hints[] = $p['validationHint'];
                        if (!empty($p['dateFormat'])) $hints[] = 'PDF-Datumsformat: ' . $p['dateFormat'];
                        if (!empty($p['timeFormat'])) $hints[] = 'PDF-Uhrzeitformat: ' . $p['timeFormat'];
                        if (in_array($nativeType, ['date', 'month', 'time'], true) && $htmlType === 'text') $hints[] = 'Bitte korrigieren: ' . FieldValidator::nativeFormat($p);
                        if ($nativeType === 'number' && $htmlType === 'text') $hints[] = 'Zahlenformat der PDF-Vorlage beachten.';
                        if ($hints) $attrs['aria-describedby'] = $id . '_hint';
                        if ($fieldError !== null) {
                            $attrs['aria-invalid'] = 'true';
                            $attrs['aria-describedby'] = trim(($attrs['aria-describedby'] ?? '') . ' ' . $id . '_error');
                            // Preserve malformed numeric values which native inputs would discard.
                            if ($htmlType === 'number') {
                                $htmlType = 'text';
                                unset($attrs['min'], $attrs['max'], $attrs['step']);
                            }
                        }
                        if ($hidden): ?>
                            <?php if ($field['type'] === 'text' || $field['type'] === 'checkbox'): ?>
                                <input type="hidden" name="fields[<?= h($id) ?>]" value="<?= h($value) ?>">
                            <?php endif; ?>
                            <?php continue; ?>
                        <?php endif; ?>

                        <div id="<?= h($id) ?>_group" tabindex="-1" class="form-field <?= $field['type'] === 'checkbox' || $htmlType === 'textarea' ? 'full-width' : '' ?>">

                            <?php if ($field['type'] === 'text' && $supported): ?>
                                <label for="<?= h($id) ?>">
                                    <?= h($label) ?><?= $required ? ' (Pflichtfeld)' : '' ?>
                                </label>
                                <?php if ($htmlType === 'textarea'): ?>
                                    <textarea id="<?= h($id) ?>" name="fields[<?= h($id) ?>]" rows="4"<?= fieldAttributes($attrs) ?>><?= h($value) ?></textarea>
                                <?php else: ?>
                                    <input type="<?= h($htmlType) ?>" id="<?= h($id) ?>" name="fields[<?= h($id) ?>]" value="<?= h($value) ?>"<?= fieldAttributes($attrs) ?>>
                                <?php endif; ?>
                                <?php if ($hints): ?>
                                    <small id="<?= h($id) ?>_hint"><?= h(implode(' ', $hints)) ?></small>
                                <?php endif; ?>
                            <?php elseif ($field['type'] === 'text'): ?>
                                <p><?= h($label) ?>: Eingaberegel nicht vollständig unterstützt. Der bisherige Wert bleibt erhalten.</p>
                                <input type="hidden" name="fields[<?= h($id) ?>]" value="<?= h($value) ?>">

                            <!-- Checkboxen und Radiobuttons -->

                            <?php elseif ($field['type'] === 'checkbox'): ?>

                                <fieldset<?= $fieldError !== null ? ' aria-invalid="true" aria-describedby="' . h($id) . '_error"' : '' ?>>

                                    <legend>

                                        <?= h($label) ?>

                                    </legend>

                                    <?php if ($readOnly || !($p['supported'] ?? false)): ?>
                                        <input type="hidden" name="fields[<?= h($id) ?>]" value="<?= h($value) ?>">
                                    <?php endif; ?>
                                    <?php foreach ($field['states'] ?? [] as $i => $state): ?>

                                        <?php

                                        $optionId = $id . '_' . $i;

                                        ?>

                                        <div class="checkbox">

                                            <input

                                                type="<?= count($field['states']) > 1 ? 'radio' : 'checkbox' ?>"

                                                id="<?= h($optionId) ?>"

                                                name="fields[<?= h($id) ?>]"

                                                value="<?= h($state) ?>"

                                                <?= $value === $state ? 'checked' : '' ?>
                                                <?= $readOnly || !($p['supported'] ?? false) ? 'disabled' : ($required ? 'required' : '') ?>

                                            >

                                            <label for="<?= h($optionId) ?>">

                                                <?= h($state) ?>

                                            </label>

                                        </div>

                                    <?php endforeach; ?>

                                </fieldset>


                            <!-- Nicht unterstützte Feldtypen -->

                            <?php else: ?>

                                <p>

                                    <?= h($label) ?>:

                                    Feldtyp <?= h($field['type']) ?>

                                    noch nicht unterstützt.

                                </p>

                            <?php endif; ?>


                            <?php if ($fieldError !== null): ?>
                                <p class="error" id="<?= h($id) ?>_error"><?= h($fieldError) ?></p>
                            <?php endif; ?>
                            <?php foreach ($p['warnings'] ?? [] as $warning): ?>
                                <p class="warning"><?= h((string) $warning) ?></p>
                            <?php endforeach; ?>
                            <small>

                                PDF-Feld: <?= h($name) ?>

                            </small>

                        </div>

                    <?php endforeach; ?>

                    </div>

                </section>

            <?php endforeach; ?>


            <!-- ==========================================
                 Dokument erstellen
                 ========================================== -->

            <div class="form-actions">

                <h2>Dokument erstellen</h2>

                <p>

                    Die eingegebenen Daten werden in das
                    ursprüngliche PDF-Formular übernommen.

                </p>


                <!-- Automatische PDF/UA-Validierung -->

                <div class="status">

                    <strong>

                        Automatische PDF/UA-Validierung

                    </strong>

                    <?php if ($pdfProfile['declared']): ?>

                        <p>

                            Das ausgefüllte PDF wird automatisch
                            gegen <?= h($pdfProfile['profile']) ?>
                            geprüft.

                        </p>

                    <?php else: ?>

                        <p>

                            Das ausgefüllte PDF wird automatisch
                            gegen PDF/UA-1 und PDF/UA-2 geprüft.

                        </p>

                    <?php endif; ?>

                </div>


                <!-- Warnung bei fehlgeschlagener Vorlagenvalidierung -->

                <?php if ($validationError !== null): ?>

                    <div class="warning" role="alert">

                        Die PDF/UA-Konformität der Vorlage
                        konnte nicht überprüft werden.

                    </div>

                <?php elseif (
                    $templateValidation !== null
                    && !$templateValidation['compliant']
                ): ?>

                    <div class="warning" role="alert">

                        Die PDF-Vorlage hat die PDF/UA-Prüfung
                        nicht bestanden.

                    </div>

                <?php endif; ?>


                <!-- Download -->

                <!-- Downloadoptionen -->

                <fieldset class="output-options">

                    <legend>Downloadoptionen</legend>

                    <div class="checkbox">

                        <input
                            type="checkbox"
                            id="validate-pdf"
                            name="validate_pdf"
                            value="1"
                            aria-describedby="download-description"
                            <?= $formIncludeReport ? 'checked' : '' ?>
                        >

                        <label for="validate-pdf">
                            Validierungsbericht mit herunterladen
                        </label>

                    </div>

                    <p id="download-description" class="document-note">

                        Bei aktivierter Auswahl wird ein ZIP-Archiv
                        mit dem ausgefüllten PDF, dem HTML-Prüfbericht
                        und den JSON-Validierungsergebnissen erstellt.

                    </p>

                </fieldset>

                <button type="submit">
                    Dokument herunterladen
                </button>

                <button
                    type="submit"
                    formaction="index.php"
                    formmethod="get"
                    formnovalidate
                    form="reset-form"
                    class="button-secondary"
                >

                    Formular zurücksetzen

                </button>

            </div>

        </form>

    <?php endif; ?>

</main>

</body>
</html>