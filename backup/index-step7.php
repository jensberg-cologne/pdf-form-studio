<?php

require_once __DIR__ . '/../src/GotenbergClient.php';
require_once __DIR__ . '/../src/FormExtractor.php';
require_once __DIR__ . '/../src/PdfProfile.php';
require_once __DIR__ . '/../src/Analytics.php';

// Seitenaufrufe anonym erfassen
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    Analytics::increment('page_views');
}

$pdf = '/var/www/storage/templates/formular.pdf';

$fields = [];
$error = '';
$templateValidation = null;
$validationError = null;

$pdfProfile = [
    'version' => 'Unbekannt',
    'profile' => null,
    'declared' => false
];

function h(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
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
    $fields = $extractor->extract($pdf);

} catch (Throwable $e) {

    $error = $e->getMessage();

}


// Formularfelder nach Seiten gruppieren.

$pages = [];

foreach ($fields as $index => $field) {

    // PDF-interne Druck- und Reset-Buttons überspringen.
    if ($field['type'] === 'button') {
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

    <p>Automatische HTML-Formulargenerierung</p>

    <h2 class="pdf-document-title">
    <?= h($pdfProfile['title']) ?>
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
                        $value = (string) ($field['value'] ?? '');

                        ?>

                        <div class="form-field <?= $field['type'] === 'checkbox' ? 'full-width' : '' ?>">


                            <!-- Textfelder -->

                            <?php if ($field['type'] === 'text'): ?>

                                <label for="<?= h($id) ?>">

                                    <?= h($label) ?>

                                </label>

                                <input
                                    type="text"
                                    id="<?= h($id) ?>"
                                    name="fields[<?= h($id) ?>]"
                                    value="<?= h($value) ?>"
                                >


                            <!-- Checkboxen und Radiobuttons -->

                            <?php elseif ($field['type'] === 'checkbox'): ?>

                                <fieldset>

                                    <legend>

                                        <?= h($label) ?>

                                    </legend>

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
                    type="reset"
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