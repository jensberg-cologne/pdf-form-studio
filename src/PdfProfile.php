<?php

class PdfProfile
{
    public static function detect(string $pdf): array
    {
        if (!is_file($pdf)) {
            throw new RuntimeException(
                'PDF-Datei nicht gefunden.'
            );
        }

        $command = 'qpdf --json '
            . escapeshellarg($pdf);

        $output = [];
        $status = 0;

        exec($command, $output, $status);

        if (!in_array($status, [0, 3], true)) {
            throw new RuntimeException(
                'PDF-Struktur konnte nicht gelesen werden.'
            );
        }

        $data = json_decode(
            implode("\n", $output),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $version = $data['qpdf'][0]['pdfversion'] ?? 'Unbekannt';

        $objects = $data['qpdf'][1] ?? [];

        $profile = null;
        $metadataRef = null;
        $title = null;


        // --------------------------------------------------
        // Dokumentkatalog und Metadatenreferenz suchen
        // --------------------------------------------------

        foreach ($objects as $object) {

            $value = $object['value'] ?? [];

            if (($value['/Type'] ?? '') === '/Catalog') {

                $metadataRef = $value['/Metadata'] ?? null;

                break;
            }
        }


        // --------------------------------------------------
        // XMP-Metadaten extrahieren
        // --------------------------------------------------

        if (
            is_string($metadataRef) &&
            preg_match('/^(\d+) (\d+) R$/', $metadataRef, $matches)
        ) {

            $objectId = $matches[1] . ',' . $matches[2];

            $command = 'qpdf --show-object='
                . escapeshellarg($objectId)
                . ' --filtered-stream-data '
                . escapeshellarg($pdf);

            $xml = shell_exec($command);

            if (is_string($xml) && trim($xml) !== '') {

                $dom = new DOMDocument();

                if (@$dom->loadXML($xml, LIBXML_NONET)) {

                    $xpath = new DOMXPath($dom);


                    // --------------------------------------------------
                    // XML-Namespaces registrieren
                    // --------------------------------------------------

                    $xpath->registerNamespace(
                        'pdfuaid',
                        'http://www.aiim.org/pdfua/ns/id/'
                    );

                    $xpath->registerNamespace(
                        'dc',
                        'http://purl.org/dc/elements/1.1/'
                    );

                    $xpath->registerNamespace(
                        'rdf',
                        'http://www.w3.org/1999/02/22-rdf-syntax-ns#'
                    );


                    // --------------------------------------------------
                    // PDF/UA-Profil erkennen
                    // --------------------------------------------------

                    $nodes = $xpath->query(
                        '//pdfuaid:part | //@pdfuaid:part'
                    );

                    if ($nodes !== false && $nodes->length > 0) {

                        $part = trim(
                            $nodes->item(0)->nodeValue
                        );

                        $profile = match ($part) {
                            '1' => 'PDF/UA-1',
                            '2' => 'PDF/UA-2',
                            default => null
                        };
                    }


                    // --------------------------------------------------
                    // Dokumententitel aus XMP auslesen
                    // --------------------------------------------------

                    $title = trim(
                        (string) $xpath->evaluate(
                            'string(//dc:title/rdf:Alt/rdf:li[@xml:lang="x-default"][1])'
                        )
                    );


                    // Alternativen XMP-Titel verwenden.

                    if ($title === '') {

                        $title = trim(
                            (string) $xpath->evaluate(
                                'string(//dc:title/rdf:Alt/rdf:li[1])'
                            )
                        );
                    }


                    // Einfachen XMP-Titel berücksichtigen.

                    if ($title === '') {

                        $title = trim(
                            (string) $xpath->evaluate(
                                'string(//dc:title[not(*)][1])'
                            )
                        );
                    }
                }
            }
        }


        // --------------------------------------------------
        // Alternativ: PDF-Info-Dictionary auslesen
        // --------------------------------------------------

        if ($title === null || $title === '') {

            $infoRef =
                $objects['trailer']['value']['/Info'] ?? null;

            if (is_string($infoRef)) {

                $infoObject =
                    $objects['obj:' . $infoRef]['value'] ?? [];

                $infoTitle = $infoObject['/Title'] ?? null;

                if (
                    is_string($infoTitle) &&
                    str_starts_with($infoTitle, 'u:')
                ) {

                    $title = trim(
                        substr($infoTitle, 2)
                    );
                }
            }
        }


        // --------------------------------------------------
        // Ersatztext bei fehlendem Dokumententitel
        // --------------------------------------------------

        if ($title === null || $title === '') {

            $title = 'Kein Dokumententitel hinterlegt';
        }


        // --------------------------------------------------
        // Dokumentinformationen zurückgeben
        // --------------------------------------------------

        return [
            'version' => $version,
            'profile' => $profile,
            'declared' => $profile !== null,
            'title' => $title
        ];
    }
}