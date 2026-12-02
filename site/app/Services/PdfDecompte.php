<?php

namespace App\Services;

use App\Livewire\Defraiements\FicheDecompte;
use App\Models\Decompte;
use App\Models\LigneDecompte;
use App\Rules\Iban;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;
use Throwable;

/**
 * PDF d'un décompte de défraiement, pour la comptabilité : récapitulatif (personne, compte, validations, lignes par
 * partie avec sous-totaux, total), puis chaque justificatif sur sa propre page : les images intégrées, les PDF
 * insérés page par page (bibliothèques FPDF + FPDI).
 *
 * Limite de la version gratuite de FPDI : certains PDF récents (« flux de références compressés ») ne peuvent pas
 * être insérés ; une page l'indique alors, et le justificatif reste téléchargeable depuis la fiche.
 */
class PdfDecompte
{
    private const VERT = [93, 151, 51];

    /** Largeurs des colonnes (mm) : date, type, description, quantité, taux, montant = 190 mm. */
    private const COLONNES = [20, 34, 70, 20, 21, 25];

    private Fpdi $pdf;

    public function generer(Decompte $decompte): string
    {
        $decompte->loadMissing(['user', 'lignes', 'validateurs', 'payeur']);
        $this->pdf = new Fpdi('P', 'mm', 'A4');
        $this->pdf->SetTitle($this->t('Décompte '.$decompte->id.' – '.$decompte->user?->nomComplet()));
        $this->pdf->SetAuthor('FSG Echallens');
        $this->pdf->SetMargins(10, 12, 10);
        $this->pdf->SetAutoPageBreak(true, 14);

        $justificatifs = $decompte->lignes->whereNotNull('justificatif')->values();
        $this->recapitulatif($decompte, $justificatifs->pluck('id')->all());

        foreach ($justificatifs as $index => $ligne) {
            $this->justificatif($ligne, $index + 1);
        }

        return $this->pdf->Output('S');
    }

    /**
     * @param  array<int, int>  $idsJustificatifs
     */
    private function recapitulatif(Decompte $decompte, array $idsJustificatifs): void
    {
        $pdf = $this->pdf;
        $pdf->AddPage();

        // Logo de la société en haut à droite (30 mm de large) ; le titre s'arrête avant.
        $logo = public_path('images/FSG-Echallens_logo.png');
        if (is_file($logo)) {
            $pdf->Image($logo, 170, 8, 30);
        }

        $pdf->SetFont('Helvetica', 'B', 14);
        $pdf->SetTextColor(...self::VERT);
        $pdf->Cell(155, 7, $this->t('FSG Echallens – Décompte de défraiement n° '.$decompte->id), 0, 1);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->Cell(155, 5, $this->t($decompte->titre.' · '.$decompte->libelleStatut().' · imprimé le '.now()->timezone('Europe/Zurich')->format('d.m.Y')), 0, 1);
        // Sous le logo (environ 20 mm de haut) avant le tableau des informations.
        $pdf->SetY(max($pdf->GetY() + 3, 30));

        $date = fn ($d) => $d?->timezone('Europe/Zurich')->format('d.m.Y H:i') ?? '—';
        $infos = [
            'Personne' => (string) $decompte->user?->nomComplet(),
            'Compte (IBAN)' => (Iban::formater($decompte->iban) ?? '—').($decompte->titulaire_compte ? ' – '.$decompte->titulaire_compte : ''),
            'Envoyé le' => $date($decompte->envoye_le),
            'Validé par' => $decompte->validateurs->map(fn ($v) => $v->nomComplet().' ('.$date($v->pivot->created_at).')')->implode(', ') ?: '—',
            'Payé le' => $date($decompte->paye_le).($decompte->payeur ? ' ('.$decompte->payeur->nomComplet().')' : ''),
        ];

        foreach ($infos as $libelle => $valeur) {
            $pdf->SetFont('Helvetica', 'B', 9);
            $pdf->Cell(32, 5.5, $this->t($libelle), 'B');
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->Cell(0, 5.5, $this->t(Str::limit($valeur, 110)), 'B', 1);
        }

        $pdf->Ln(5);
        $this->ligneTableau(['Date', 'Type', 'Description', 'Quantité', 'Taux', 'Montant'], 'entete');

        foreach (LigneDecompte::SECTIONS as $titre => $types) {
            $lignes = $decompte->lignes->whereIn('type', $types);

            if ($lignes->isEmpty()) {
                continue;
            }

            $pdf->SetFont('Helvetica', 'B', 9);
            $pdf->SetFillColor(240, 246, 234);
            $pdf->Cell(array_sum(self::COLONNES), 6, $this->t($titre), 0, 1, 'L', true);

            foreach ($lignes as $ligne) {
                $numero = array_search($ligne->id, $idsJustificatifs, true);
                $description = $ligne->libelleDescription().($numero !== false ? ' (justif. n° '.($numero + 1).')' : '');
                $this->ligneTableau([
                    $ligne->date->format('d.m.Y'),
                    $ligne->libelleType(),
                    Str::limit($description, 52),
                    $ligne->libelleQuantite(),
                    FicheDecompte::chf((float) $ligne->taux).($ligne->type === 'cours' ? '/h' : ''),
                    FicheDecompte::chf((float) $ligne->montant),
                ]);
            }

            $this->ligneTableau(['', '', 'Sous-total '.mb_strtolower($titre), '', '', FicheDecompte::chf((float) $lignes->sum('montant'))], 'sous-total');
        }

        $this->ligneTableau(['', '', 'Total à verser', '', '', FicheDecompte::chf($decompte->total())], 'total');

        if ($decompte->envoye_le) {
            $pdf->Ln(4);
            $pdf->SetFont('Helvetica', 'I', 8.5);
            $pdf->MultiCell(0, 4.5, $this->t('Certifié exact par '.$decompte->user?->nomComplet().' lors de l’envoi, le '
                .$decompte->envoye_le->timezone('Europe/Zurich')->format('d.m.Y à H:i').' : heures et frais engagés pour la FSG Echallens, non remboursés par ailleurs.'));
        }
    }

    /**
     * @param  array<int, string>  $valeurs
     */
    private function ligneTableau(array $valeurs, string $style = 'ligne'): void
    {
        $pdf = $this->pdf;
        $pdf->SetFont('Helvetica', $style === 'ligne' ? '' : 'B', $style === 'total' ? 10 : 8.5);
        $bordure = $style === 'total' ? 'T' : 'B';

        if ($style === 'entete') {
            $pdf->SetFillColor(220, 235, 207);
        }

        foreach ($valeurs as $index => $valeur) {
            $alignement = $index >= 3 ? 'R' : 'L';
            $pdf->Cell(self::COLONNES[$index], $style === 'total' ? 7 : 5.5, $this->t($valeur), $bordure, 0, $alignement, $style === 'entete');
        }

        $pdf->Ln();
    }

    private function justificatif(LigneDecompte $ligne, int $numero): void
    {
        $pdf = $this->pdf;
        $disque = Storage::disk(Decompte::DISQUE);
        $titre = 'Justificatif n° '.$numero.' – '.$ligne->date->format('d.m.Y').' – '.$ligne->description.' – '.FicheDecompte::chf((float) $ligne->montant);

        if (! $disque->exists((string) $ligne->justificatif)) {
            $this->pageAvis($titre, 'Fichier introuvable.');

            return;
        }

        $chemin = $disque->path((string) $ligne->justificatif);

        if ($ligne->estImage()) {
            $pdf->AddPage('P');
            $this->titreJustificatif($titre);
            [$largeur, $hauteur] = getimagesize($chemin) ?: [1, 1];
            $echelle = min(190 / $largeur, 250 / $hauteur);
            $pdf->Image($chemin, 10, 24, $largeur * $echelle, $hauteur * $echelle, 'JPG');

            return;
        }

        try {
            $pages = $pdf->setSourceFile($chemin);

            for ($page = 1; $page <= $pages; $page++) {
                $modele = $pdf->importPage($page);
                $taille = $pdf->getTemplateSize($modele);
                $pdf->AddPage($taille['orientation'], [$taille['width'], $taille['height']]);
                $pdf->useTemplate($modele);
                // Bandeau d'identification en haut de chaque page du justificatif.
                $pdf->SetXY(4, 3);
                $pdf->SetFillColor(255, 255, 255);
                $pdf->SetFont('Helvetica', 'B', 8);
                $pdf->SetTextColor(...self::VERT);
                $pdf->Cell(0, 4.5, $this->t(Str::limit($titre, 120).($pages > 1 ? ' (page '.$page.'/'.$pages.')' : '')), 0, 0, 'L', true);
                $pdf->SetTextColor(0, 0, 0);
            }
        } catch (Throwable) {
            $this->pageAvis($titre, 'Ce PDF ne peut pas être inséré automatiquement (format trop récent pour la bibliothèque gratuite). '
                .'Téléchargez-le depuis la fiche du décompte et joignez-le séparément : '.($ligne->justificatif_nom ?: 'justificatif.pdf').'.');
        }
    }

    private function titreJustificatif(string $titre): void
    {
        $this->pdf->SetFont('Helvetica', 'B', 11);
        $this->pdf->SetTextColor(...self::VERT);
        $this->pdf->MultiCell(0, 5.5, $this->t($titre));
        $this->pdf->SetTextColor(0, 0, 0);
    }

    private function pageAvis(string $titre, string $avis): void
    {
        $this->pdf->AddPage('P');
        $this->titreJustificatif($titre);
        $this->pdf->Ln(4);
        $this->pdf->SetFont('Helvetica', '', 10);
        $this->pdf->MultiCell(0, 5.5, $this->t($avis));
    }

    /**
     * Les polices de base de FPDF sont en Windows-1252 (suffisant pour le français : é, à, ’, –, … y sont).
     */
    private function t(string $texte): string
    {
        return (string) iconv('UTF-8', 'windows-1252//TRANSLIT', $texte);
    }
}
