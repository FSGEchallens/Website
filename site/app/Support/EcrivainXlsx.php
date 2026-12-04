<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Création d'un fichier Excel (.xlsx) simple, sans bibliothèque externe : une feuille, une ligne d'en-têtes
 * en gras et figée, des cellules texte. Suffisant pour les exports (inscriptions…).
 */
class EcrivainXlsx
{
    /**
     * Écrit le fichier et renvoie son chemin (fichier temporaire si aucun chemin n'est donné).
     *
     * @param  array<int, string>  $entetes
     * @param  iterable<int, array<int, string|int|float|null>>  $lignes
     * @param  array<int, int>  $lignesEnGras  Index (à partir de 0) des lignes à écrire en gras (ex. totaux).
     * @param  array<int, int>  $lignesDetail  Index des lignes de détail, regroupées (plan Excel, boutons + / −) sous
     *                                         la ligne qui les précède (ligne de synthèse au-dessus du détail).
     */
    public static function ecrire(array $entetes, iterable $lignes, string $nomFeuille = 'Feuille 1', ?string $chemin = null,
        array $lignesEnGras = [], array $lignesDetail = []): string
    {
        $chemin ??= tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;

        if ($zip->open($chemin, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossible de créer le fichier Excel.');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.self::xml(mb_substr(str_replace(['/', '\\', '?', '*', '[', ']', ':'], ' ', $nomFeuille), 0, 31)).'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border/></borders>'
            .'<cellStyleXfs count="1"><xf/></cellStyleXfs>'
            .'<cellXfs count="2"><xf/><xf fontId="1" applyFont="1"/></cellXfs>'
            .'</styleSheet>');

        $feuille = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .($lignesDetail !== [] ? '<sheetPr><outlinePr summaryBelow="0"/></sheetPr>' : '')
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .($lignesDetail !== [] ? '<sheetFormatPr defaultRowHeight="15" outlineLevelRow="1"/>' : '')
            .'<sheetData>'.self::ligne(1, $entetes, 1);
        $numero = 1;

        foreach ($lignes as $index => $ligne) {
            $feuille .= self::ligne(++$numero, array_values($ligne), in_array($index, $lignesEnGras, true) ? 1 : 0,
                in_array($index, $lignesDetail, true) ? 1 : 0);
        }

        $feuille .= '</sheetData>'.($entetes !== [] ? '<autoFilter ref="A1:'.self::colonne(count($entetes) - 1).max(1, $numero).'"/>' : '').'</worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $feuille);
        $zip->close();

        return $chemin;
    }

    /**
     * @param  array<int, string|int|float|null>  $valeurs
     */
    private static function ligne(int $numero, array $valeurs, int $style = 0, int $niveauPlan = 0): string
    {
        $xml = '<row r="'.$numero.'"'.($niveauPlan > 0 ? ' outlineLevel="'.$niveauPlan.'"' : '').'>';

        foreach ($valeurs as $index => $valeur) {
            $reference = self::colonne($index).$numero;
            $attributStyle = $style ? ' s="'.$style.'"' : '';

            if (is_int($valeur) || is_float($valeur)) {
                $xml .= '<c r="'.$reference.'"'.$attributStyle.'><v>'.$valeur.'</v></c>';
            } elseif ($valeur !== null && $valeur !== '') {
                $xml .= '<c r="'.$reference.'"'.$attributStyle.' t="inlineStr"><is><t xml:space="preserve">'.self::xml((string) $valeur).'</t></is></c>';
            }
        }

        return $xml.'</row>';
    }

    /** Lettre(s) de colonne : 0 => A, 26 => AA. */
    private static function colonne(int $index): string
    {
        $lettres = '';

        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $lettres = chr(65 + ($index - 1) % 26).$lettres;
        }

        return $lettres;
    }

    private static function xml(string $texte): string
    {
        // Retire les caractères de contrôle interdits en XML.
        return htmlspecialchars((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $texte), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
