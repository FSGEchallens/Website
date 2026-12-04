<?php

namespace App\Http\Controllers;

use App\Models\Inscription;
use App\Models\Participant;
use App\Services\ListeInscriptions;
use App\Support\EcrivainXlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

/**
 * Exports de la liste des inscriptions, telle qu'elle est affichée dans la gestion (filtres, colonnes et ordre
 * gardés en session). Si des lignes sont cochées, seules celles-ci sont exportées ; s'il n'y a personne à exporter,
 * retour à la liste avec un message :
 * - xlsx : Excel ;
 * - csv : colonnes affichées (UTF-8 avec BOM, point-virgule, lisible par Excel) ;
 * - facturation : Excel regroupé par famille, avec un total par famille (comité et administrateur) ;
 * - subsides : fichier d'importation des personnes de Jeunesse+Sport (comité et administrateur) ;
 * - pdf : liste à imprimer (le navigateur l'enregistre en PDF).
 */
class ExportInscriptionsController extends Controller
{
    /**
     * Importation de personnes J+S (« person_JA_FR.csv », notice de l'OFSPO du 26.07.2024) : en-tête obligatoire,
     * colonnes ni supprimées ni déplacées, en-tête => longueur maximale (0 = pas de valeur fournie par le site).
     */
    public const COLONNES_JS = [
        'N° PERSONNEL' => 9, 'NOM' => 50, 'PRENOM' => 50, 'DATE DE NAISSANCE' => 10, 'SEXE' => 8, 'N_AVS' => 16,
        'PEID' => 12, 'NATIONALITE' => 6, 'LANGUE MATERNELLE' => 6, 'RUE' => 60, 'NUMERO' => 10, 'NPA' => 10,
        'LOCALITE' => 40, 'PAYS' => 3,
    ];

    /** J+S n'accepte que 200 personnes par fichier : au-delà, plusieurs fichiers dans un ZIP. */
    public const PERSONNES_PAR_FICHIER_JS = 200;

    public function __invoke(Request $request, string $format, ListeInscriptions $liste): Response
    {
        $user = $request->user();
        abort_if(in_array($format, ['subsides', 'facturation'], true) && ! $liste->voitTout($user), 403);

        $vue = session(ListeInscriptions::CLE_SESSION, []);
        $colonnes = array_values(array_intersect($vue['colonnes'] ?? array_keys(ListeInscriptions::COLONNES), array_keys(ListeInscriptions::COLONNES)));
        $selection = array_values(array_map('intval', (array) ($vue['selection'] ?? [])));
        $lignes = $liste->lignes($user, (array) ($vue['filtres'] ?? []), (array) ($vue['choix'] ?? []), (string) ($vue['recherche'] ?? ''),
            (string) ($vue['tri'] ?? 'date'), (string) ($vue['sens'] ?? 'desc'), $selection !== [] ? $selection : null,
            (bool) ($vue['avec_termines'] ?? false));

        // Personne à exporter (aucune ligne cochée et liste filtrée vide) : retour à la liste avec un message.
        if ($lignes->isEmpty()) {
            return redirect()->route('inscriptions.gestion')
                ->with('erreur', 'Il n’y a aucune inscription à exporter : cochez des lignes, ou modifiez les filtres pour que la liste ne soit pas vide.');
        }

        $entetes = array_map(fn ($colonne) => ListeInscriptions::COLONNES[$colonne], $colonnes);
        $tableau = $lignes->map(fn (array $ligne) => array_map(fn ($colonne) => $ligne['valeurs'][$colonne] ?? '', $colonnes))->all();
        $nom = 'inscriptions-'.now()->format('Y-m-d');

        return match ($format) {
            'xlsx' => response()->download(EcrivainXlsx::ecrire($entetes, $tableau, 'Inscriptions'), $nom.'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(),
            'csv' => $this->csv($entetes, $tableau, $nom.'.csv'),
            'subsides' => $this->fichierJs($lignes),
            'facturation' => $this->facturation($lignes->map(fn (array $ligne) => $ligne['inscription'])->filter(fn (Inscription $i) => $i->participant?->payeur !== null)),
            'pdf' => response()->view('inscriptions.liste-impression', ['entetes' => $entetes, 'tableau' => $tableau]),
            default => abort(404),
        };
    }

    /**
     * Facturation : les mêmes inscriptions que les autres exports (lignes cochées, sinon la liste filtrée), triées par famille (représentant légal), une ligne par inscription avec
     * le tarif annuel du groupe. Chaque famille commence par une ligne en gras (coordonnées, nombre d'inscriptions,
     * somme des tarifs « À facturer » avant rabais), suivie de son détail regroupé (plan Excel, boutons + / −).
     *
     * @param  Collection<int, Inscription>  $inscriptions
     */
    private function facturation(Collection $inscriptions): Response
    {
        $liste = app(ListeInscriptions::class);
        $familles = $inscriptions->groupBy(fn (Inscription $inscription) => $inscription->participant->payeur_id)
            ->sortBy(fn (Collection $groupe) => Str::lower(Str::ascii($groupe->first()->participant->payeur->nom.' '.$groupe->first()->participant->payeur->prenom)));

        $lignes = [];
        $totaux = [];
        $details = [];
        $numero = 0;

        foreach ($familles as $inscriptions) {
            $payeur = $inscriptions->first()->participant->payeur;
            $inscriptions = $inscriptions->sortBy(fn (Inscription $i) => [$i->participant->date_naissance?->timestamp ?? 0, $i->id]);
            $aFacturer = $inscriptions->filter(fn (Inscription $i) => $i->estAFacturer());

            // Ligne de la famille (en gras), au-dessus de son détail : coordonnées et total.
            $totaux[] = count($lignes);
            $lignes[] = [++$numero, trim($payeur->nom.' '.$payeur->prenom), trim($payeur->rue.' '.$payeur->numero), (string) $payeur->npa,
                (string) $payeur->localite, $payeur->pays ?: 'CH', (string) $payeur->email, (string) $payeur->mobile,
                $inscriptions->count().' inscription(s), '.$aFacturer->count().' à facturer', '', '', '', '', '',
                round((float) $aFacturer->sum(fn (Inscription $i) => (float) $i->cours?->groupe?->prix), 2)];

            // Détail : une ligne par inscription, regroupée sous la ligne de la famille.
            foreach ($inscriptions as $inscription) {
                $participant = $inscription->participant;
                $prix = $inscription->cours?->groupe?->prix;
                $details[] = count($lignes);
                $lignes[] = [$numero, '', '', '', '', '', '', '', trim($participant->nom.' '.$participant->prenom),
                    $participant->date_naissance?->format('d.m.Y') ?? '', $liste->libelleCours($inscription), $inscription->libelleStatut(),
                    $inscription->libelleFacturation(), (string) $inscription->info_facturation, $prix === null ? '' : (float) $prix];
            }
        }

        $entetes = ['N° famille', 'Représentant légal', 'Rue et n°', 'NPA', 'Localité', 'Pays', 'E-mail', 'Mobile', 'Gymnaste',
            'Naissance', 'Groupe / cours', 'Statut', 'À facturer', 'Info facturation', 'Tarif (CHF)'];

        return response()->download(EcrivainXlsx::ecrire($entetes, $lignes, 'Facturation', null, $totaux, $details),
            'facturation-'.now()->format('Y-m-d').'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
            ->deleteFileAfterSend();
    }

    /**
     * Fichier J+S : une ligne par gymnaste (même s'il suit plusieurs cours), dans l'ordre de la liste.
     *
     * @param  Collection<int, array{inscription: Inscription, valeurs: array<string, string>}>  $lignes
     */
    private function fichierJs(Collection $lignes): Response
    {
        $personnes = $lignes->map(fn (array $ligne) => $ligne['inscription']->participant)->filter()->unique('id')->values();
        $tableau = $personnes->map(fn (Participant $participant) => self::ligneJs($participant))->all();
        $entetes = array_keys(self::COLONNES_JS);
        $nom = 'JS-personnes-'.now()->format('Y-m-d');
        $paquets = array_chunk($tableau, self::PERSONNES_PAR_FICHIER_JS);

        if (count($paquets) <= 1) {
            return $this->csv($entetes, $tableau, $nom.'.csv');
        }

        $chemin = tempnam(sys_get_temp_dir(), 'js');
        $zip = new ZipArchive;
        abort_unless($zip->open($chemin, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 500);

        foreach ($paquets as $numero => $paquet) {
            $zip->addFromString($nom.'-'.($numero + 1).'.csv', self::contenuCsv($entetes, $paquet));
        }

        $zip->close();

        return response()->download($chemin, $nom.'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /**
     * Valeurs d'un gymnaste au format J+S, coupées à la longueur maximale de chaque colonne.
     * Adresse : celle du représentant légal (domicile de l'enfant), ou de l'adulte inscrit lui-même.
     *
     * @return array<int, string>
     */
    public static function ligneJs(Participant $participant): array
    {
        $payeur = $participant->payeur;
        $valeurs = [
            'N° PERSONNEL' => '',
            'NOM' => $participant->nom,
            'PRENOM' => $participant->prenom,
            'DATE DE NAISSANCE' => $participant->date_naissance?->format('d.m.Y'),
            'SEXE' => $participant->sexe,
            'N_AVS' => $participant->avs,
            'PEID' => '',
            'NATIONALITE' => $participant->nationalite,
            'LANGUE MATERNELLE' => $participant->langue_maternelle,
            'RUE' => $payeur?->rue,
            'NUMERO' => $payeur?->numero,
            'NPA' => $payeur?->npa,
            'LOCALITE' => $payeur?->localite,
            'PAYS' => $payeur ? ($payeur->pays ?: 'CH') : '',
        ];

        return array_map(fn (string $colonne) => mb_substr(trim((string) $valeurs[$colonne]), 0, self::COLONNES_JS[$colonne]),
            array_keys(self::COLONNES_JS));
    }

    /**
     * @param  array<int, string>  $entetes
     * @param  array<int, array<int, string>>  $tableau
     */
    private function csv(array $entetes, array $tableau, string $nomFichier): Response
    {
        return response()->streamDownload(function () use ($entetes, $tableau): void {
            echo self::contenuCsv($entetes, $tableau);
        }, $nomFichier, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * CSV en UTF-8 avec BOM, séparé par des points-virgules (lisible par Excel et accepté par J+S).
     *
     * @param  array<int, string>  $entetes
     * @param  array<int, array<int, string>>  $tableau
     */
    private static function contenuCsv(array $entetes, array $tableau): string
    {
        $sortie = fopen('php://temp', 'w+');
        fwrite($sortie, "\xEF\xBB\xBF");
        fputcsv($sortie, $entetes, ';', '"', '');

        foreach ($tableau as $ligne) {
            // Une valeur commençant par = + - @ serait prise pour une formule par Excel.
            fputcsv($sortie, array_map(fn ($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'".$v : $v, $ligne), ';', '"', '');
        }

        rewind($sortie);
        $contenu = (string) stream_get_contents($sortie);
        fclose($sortie);

        return $contenu;
    }
}
