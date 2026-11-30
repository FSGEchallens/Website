<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Création d'un document Word (.docx) simple, sans bibliothèque externe : un titre et un tableau, en A4 paysage
 * (marges 8 mm). Chaque cellule contient des paragraphes, chaque paragraphe des morceaux de texte
 * (gras, couleur). Utilisé par le plan horaire.
 */
class EcrivainDocx
{
    /** A4 paysage en vingtièmes de point (twips) : 297 × 210 mm ; marges de 8 mm. */
    private const LARGEUR_PAGE = 16838;

    private const HAUTEUR_PAGE = 11906;

    private const MARGE = 454;

    /**
     * @param  array<int, string>  $entetes
     * @param  array<int, array<int, array<int, array<int, array{texte: string, gras?: bool, couleur?: string}>>>>  $lignes
     *                                                                                                                       lignes => cellules => paragraphes => morceaux
     */
    public static function ecrireTableau(string $titre, array $entetes, array $lignes, ?string $chemin = null): string
    {
        $chemin ??= tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;

        if ($zip->open($chemin, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossible de créer le document Word.');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            .'</Relationships>');

        $largeurUtile = self::LARGEUR_PAGE - 2 * self::MARGE;
        $largeurColonne = intdiv($largeurUtile, max(1, count($entetes)));
        $bordure = '<w:top w:val="single" w:sz="6" w:color="555555"/><w:left w:val="single" w:sz="6" w:color="555555"/>'
            .'<w:bottom w:val="single" w:sz="6" w:color="555555"/><w:right w:val="single" w:sz="6" w:color="555555"/>'
            .'<w:insideH w:val="single" w:sz="6" w:color="555555"/><w:insideV w:val="single" w:sz="6" w:color="555555"/>';

        $corps = self::paragraphe([['texte' => $titre, 'gras' => true, 'couleur' => '5D9733']], 26, false);
        $corps .= '<w:tbl><w:tblPr><w:tblW w:w="'.$largeurUtile.'" w:type="dxa"/><w:tblLayout w:type="fixed"/>'
            .'<w:tblBorders>'.$bordure.'</w:tblBorders>'
            .'<w:tblCellMar><w:top w:w="40" w:type="dxa"/><w:left w:w="50" w:type="dxa"/><w:bottom w:w="40" w:type="dxa"/><w:right w:w="50" w:type="dxa"/></w:tblCellMar>'
            .'</w:tblPr><w:tblGrid>'.str_repeat('<w:gridCol w:w="'.$largeurColonne.'"/>', count($entetes)).'</w:tblGrid>';

        // Ligne d'en-têtes (fond gris, répétée si le tableau passe sur une 2e page).
        $corps .= '<w:tr><w:trPr><w:tblHeader/><w:cantSplit/></w:trPr>';
        foreach ($entetes as $entete) {
            $corps .= '<w:tc><w:tcPr><w:tcW w:w="'.$largeurColonne.'" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="C4C4C4"/><w:vAlign w:val="center"/></w:tcPr>'
                .self::paragraphe([['texte' => $entete, 'gras' => true]], 20).'</w:tc>';
        }
        $corps .= '</w:tr>';

        foreach ($lignes as $cellules) {
            $corps .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
            foreach ($cellules as $paragraphes) {
                $contenu = implode('', array_map(fn (array $morceaux) => self::paragraphe($morceaux, 16), $paragraphes));
                $corps .= '<w:tc><w:tcPr><w:tcW w:w="'.$largeurColonne.'" w:type="dxa"/></w:tcPr>'.($contenu ?: self::paragraphe([], 16)).'</w:tc>';
            }
            $corps .= '</w:tr>';
        }

        $corps .= '</w:tbl>';

        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$corps
            .'<w:sectPr><w:pgSz w:w="'.self::LARGEUR_PAGE.'" w:h="'.self::HAUTEUR_PAGE.'" w:orient="landscape"/>'
            .'<w:pgMar w:top="'.self::MARGE.'" w:right="'.self::MARGE.'" w:bottom="'.self::MARGE.'" w:left="'.self::MARGE.'" w:header="0" w:footer="0" w:gutter="0"/>'
            .'</w:sectPr></w:body></w:document>');
        $zip->close();

        return $chemin;
    }

    /**
     * @param  array<int, array{texte: string, gras?: bool, couleur?: string}>  $morceaux
     * @param  int  $taille  en demi-points (16 = 8 pt)
     */
    private static function paragraphe(array $morceaux, int $taille, bool $centre = true): string
    {
        $xml = '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="240" w:lineRule="auto"/>'.($centre ? '<w:jc w:val="center"/>' : '').'</w:pPr>';

        foreach ($morceaux as $morceau) {
            $proprietes = '<w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/>'
                .(! empty($morceau['gras']) ? '<w:b/>' : '')
                .(! empty($morceau['couleur']) ? '<w:color w:val="'.$morceau['couleur'].'"/>' : '')
                .'<w:sz w:val="'.$taille.'"/><w:szCs w:val="'.$taille.'"/>';
            $xml .= '<w:r><w:rPr>'.$proprietes.'</w:rPr><w:t xml:space="preserve">'.self::xml($morceau['texte']).'</w:t></w:r>';
        }

        return $xml.'</w:p>';
    }

    private static function xml(string $texte): string
    {
        return htmlspecialchars((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $texte), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
