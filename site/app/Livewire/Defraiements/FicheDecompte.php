<?php

namespace App\Livewire\Defraiements;

use App\Enums\Role;
use App\Mail\AvisDecompte;
use App\Mail\DecompteAValider;
use App\Models\Decompte;
use App\Models\Fonction;
use App\Models\Groupe;
use App\Models\LigneDecompte;
use App\Models\Parametre;
use App\Models\User;
use App\Rules\Iban;
use App\Support\TraitementImage;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Fiche d'un décompte de défraiement.
 *
 * - Auteur, tant que le décompte est ouvert : ajoute des lignes (cours donné = minutes × salaire horaire valable à la date du cours,
 *   forfait cours / arbitrage, kilomètres × prix du km, frais avec justificatif obligatoire, frais sans justificatif),
 *   en supprime, puis l'envoie (il n'est alors plus modifiable).
 * - Comité : valide (2 personnes différentes, jamais l'auteur) ou renvoie pour correction (avec une note).
 * - Caissier·ère : marque le décompte validé comme payé.
 * Les taux sont copiés dans chaque ligne au moment de la saisie. Tout est inscrit au journal.
 */
#[Title('Décompte de défraiement')]
class FicheDecompte extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $decompteId;

    public string $type = 'cours';

    /** Fenêtre d'ajout : null (fermée), « choix » (type de ligne) ou « saisie » (formulaire du type choisi). */
    public ?string $fenetre = null;

    /** Ligne en cours de modification (null = ajout d'une nouvelle ligne). */
    #[Locked]
    public ?int $ligneEditee = null;

    public string $date = '';

    /** Durée d'un cours donné, en minutes. */
    public string $minutes = '';

    /** Groupe du cours donné (à titre informatif). */
    public string $groupe_id = '';

    public string $km = '';

    public string $montant = '';

    public string $description = '';

    public ?TemporaryUploadedFile $justificatif = null;

    public string $note = '';

    /** Modification du titre (auteur, tant que le décompte n'est pas envoyé). */
    public bool $editionTitre = false;

    public string $titre = '';

    /** Compte pour le paiement, demandé à l'envoi (pré-rempli avec celui du décompte précédent). */
    public string $iban = '';

    public string $titulaire = '';

    /** « Je certifie que ces frais sont exacts… » : obligatoire pour envoyer. */
    public bool $certifie = false;

    public ?string $confirmation = null;

    public function mount(Decompte $decompte): void
    {
        $this->authorize('voir-decompte', $decompte);
        $this->decompteId = $decompte->id;
        $this->date = now()->toDateString();

        $precedent = Decompte::where('user_id', $decompte->user_id)->whereNotNull('titulaire_compte')->latest('envoye_le')->first();
        $this->iban = (string) Iban::formater($decompte->iban ?? $precedent?->iban);
        $this->titulaire = (string) ($decompte->titulaire_compte ?? $precedent?->titulaire_compte ?? $decompte->user?->nomComplet());
    }

    /**
     * IBAN vérifié dès qu'on quitte le champ (format et clé de contrôle), remis en forme et enregistré tout de suite
     * dans le décompte ouvert (il reste après un rechargement de la page et figure sur le PDF).
     */
    public function updatedIban(): void
    {
        $this->resetValidation('iban');

        if (trim($this->iban) === '') {
            return;
        }

        $this->validateOnly('iban', ['iban' => ['string', 'max:42', new Iban]]);
        $this->iban = (string) Iban::formater($this->iban);
        $this->enregistrerCompte(['iban' => Iban::nettoyer($this->iban)]);
    }

    public function updatedTitulaire(): void
    {
        $this->resetValidation('titulaire');
        $this->validateOnly('titulaire', ['titulaire' => ['required', 'string', 'max:150', 'not_regex:/[<>\r\n]/']], [], ['titulaire' => 'titulaire du compte']);
        $this->enregistrerCompte(['titulaire_compte' => trim($this->titulaire)]);
    }

    /**
     * @param  array<string, string>  $valeurs
     */
    private function enregistrerCompte(array $valeurs): void
    {
        $decompte = $this->decompteModifiable();
        $decompte->fill($valeurs);

        if ($decompte->isDirty()) {
            $decompte->save();
        }
    }

    public function modifierTitre(): void
    {
        $this->titre = $this->decompteModifiable()->titre;
        $this->resetValidation('titre');
        $this->editionTitre = true;
    }

    public function enregistrerTitre(): void
    {
        $decompte = $this->decompteModifiable();
        $this->validate(['titre' => ['required', 'string', 'max:150']], ['titre.required' => 'Indiquez un titre.'], ['titre' => 'titre']);

        $decompte->update(['titre' => trim($this->titre)]);
        $this->editionTitre = false;
        $this->confirmation = 'Le titre a été modifié.';
    }

    public function annulerTitre(): void
    {
        $this->editionTitre = false;
        $this->resetValidation('titre');
    }

    public function ouvrirAjout(): void
    {
        $this->decompteModifiable();
        $this->reset('minutes', 'km', 'montant', 'description', 'justificatif', 'groupe_id', 'ligneEditee');
        $this->date = now()->toDateString();
        $this->resetValidation();
        $this->confirmation = null;
        $this->fenetre = 'choix';
    }

    /**
     * Modifier une ligne : même fenêtre que l'ajout, remplie avec ses valeurs (le type ne change pas).
     */
    public function modifierLigne(int $id): void
    {
        $ligne = $this->decompteModifiable()->lignes()->findOrFail($id);
        $nombre = fn ($valeur) => rtrim(rtrim(number_format((float) $valeur, 2, '.', ''), '0'), '.');

        $this->reset('minutes', 'km', 'montant', 'justificatif');
        $this->ligneEditee = $ligne->id;
        $this->type = $ligne->type;
        $this->date = $ligne->date->toDateString();
        $this->description = (string) $ligne->description;
        $this->groupe_id = (string) ($ligne->groupe_id ?? '');
        match ($ligne->type) {
            'cours' => $this->minutes = $nombre($ligne->quantite),
            'km' => $this->km = $nombre($ligne->quantite),
            'frais_justifie', 'frais_simple' => $this->montant = number_format((float) $ligne->montant, 2, '.', ''),
            default => null,
        };
        $this->resetValidation();
        $this->confirmation = null;
        $this->fenetre = 'saisie';
    }

    public function choisirType(string $type): void
    {
        abort_unless(array_key_exists($type, LigneDecompte::TYPES), 404);
        $this->type = $type;
        $this->resetValidation();
        $this->fenetre = 'saisie';
    }

    public function fermerAjout(): void
    {
        $this->fenetre = null;
        $this->ligneEditee = null;
        $this->resetValidation();
    }

    /**
     * Ajoute une ligne, ou enregistre la ligne modifiée (elle garde son tarif d'origine).
     */
    public function ajouter(): void
    {
        $decompte = $this->decompteModifiable();
        $existante = $this->ligneEditee !== null ? $decompte->lignes()->findOrFail($this->ligneEditee) : null;

        if ($existante !== null) {
            $this->type = $existante->type;
        }
        $this->resetValidation();
        $this->confirmation = null;
        // Les nombres peuvent être saisis avec une virgule (1,5 h).
        [$this->minutes, $this->km, $this->montant] = array_map(fn ($v) => str_replace([',', ' ', '\''], ['.', '', ''], trim($v)), [$this->minutes, $this->km, $this->montant]);

        $this->validate([
            'type' => ['required', Rule::in(array_keys(LigneDecompte::TYPES))],
            'date' => ['required', 'date', 'after:'.now()->subYears(2)->toDateString(), 'before_or_equal:'.now()->addYear()->toDateString()],
            'description' => [in_array($this->type, ['km', 'frais_justifie', 'frais_simple'], true) ? 'required' : 'nullable', 'string', 'max:255'],
            'minutes' => $this->type === 'cours' ? ['required', 'integer', 'min:5', 'max:720'] : ['nullable'],
            'groupe_id' => ['nullable', 'integer', 'exists:groupes,id'],
            'km' => $this->type === 'km' ? ['required', 'numeric', 'min:1', 'max:5000'] : ['nullable'],
            'montant' => in_array($this->type, ['frais_justifie', 'frais_simple'], true) ? ['required', 'numeric', 'min:0.05', 'max:10000'] : ['nullable'],
            // En modification, le justificatif déjà enregistré est gardé si on n'en choisit pas un autre.
            'justificatif' => $this->type === 'frais_justifie'
                ? [$existante?->justificatif ? 'nullable' : 'required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp', 'mimetypes:application/pdf,image/jpeg,image/png,image/webp']
                : ['nullable'],
        ], [
            'justificatif.required' => 'Ajoutez le scan ou la photo du justificatif (ticket, facture…).',
            'minutes.required' => 'Indiquez la durée du cours en minutes (ex. 90).',
            'minutes.integer' => 'Indiquez la durée en minutes entières (ex. 90).',
            'km.required' => 'Indiquez le nombre total de kilomètres.',
            'description.required' => $this->type === 'km' ? 'Indiquez le trajet (ex. Echallens – Lausanne et retour).' : 'Indiquez de quoi il s’agit.',
        ], [
            'minutes' => 'durée', 'km' => 'kilomètres', 'montant' => 'montant', 'justificatif' => 'justificatif',
        ]);

        // Tarif : celui du moment pour une nouvelle ligne ; une ligne modifiée garde le sien.
        $tarif = fn (float $actuel) => $existante !== null ? (float) $existante->taux : $actuel;
        [$quantite, $taux] = match ($this->type) {
            // Cours donné : salaire horaire valable à la date du cours (aussi quand la ligne est modifiée).
            'cours' => [(float) $this->minutes, $this->salaireHoraire($decompte, $this->date)],
            'forfait_cours' => [1.0, $tarif(Parametre::nombre('defraiement.forfait_cours', 20))],
            'forfait_arbitrage' => [1.0, $tarif(Parametre::nombre('defraiement.forfait_arbitrage', 30))],
            'km' => [(float) $this->km, $tarif(Parametre::nombre('defraiement.prix_km', 0.7))],
            default => [1.0, (float) $this->montant],
        };

        $ligne = $existante ?? new LigneDecompte;
        $ligne->fill([
            'decompte_id' => $decompte->id,
            'type' => $this->type,
            'groupe_id' => $this->type === 'cours' && $this->groupe_id !== '' ? (int) $this->groupe_id : null,
            'date' => $this->date,
            'description' => trim($this->description) ?: null,
            'quantite' => $quantite,
            'taux' => $taux,
            // Cours donné : minutes / 60 × salaire horaire.
            'montant' => round($this->type === 'cours' ? $quantite / 60 * $taux : $quantite * $taux, 2),
        ]);

        if ($this->type === 'frais_justifie' && $this->justificatif !== null) {
            // Nouveau justificatif : l'ancien est archivé dans le journal (restaurable), puis effacé.
            $ancien = $ligne->justificatif;
            if ($ancien) {
                $ligne->archiverFichier('justificatif', Decompte::DISQUE, $ancien);
            }
            [$ligne->justificatif, $ligne->justificatif_nom] = $this->enregistrerJustificatif($decompte);
            if ($ancien) {
                Storage::disk(Decompte::DISQUE)->delete($ancien);
            }
        }

        $modifiee = $existante !== null;
        $ligne->save();
        $this->confirmation = $ligne->libelleType().($modifiee ? ' modifié' : ' ajouté').' : '.self::chf((float) $ligne->montant).'.';
        $this->reset('minutes', 'km', 'montant', 'description', 'justificatif', 'groupe_id', 'ligneEditee');
        $this->fenetre = null;
    }

    public function supprimerLigne(int $id): void
    {
        $decompte = $this->decompteModifiable();
        $ligne = $decompte->lignes()->findOrFail($id);

        if ($ligne->justificatif) {
            $ligne->archiverFichier('justificatif', Decompte::DISQUE, $ligne->justificatif);
            Storage::disk(Decompte::DISQUE)->delete($ligne->justificatif);
        }

        $ligne->delete();
        $this->confirmation = 'La ligne a été supprimée.';
    }

    /**
     * Supprimer tout le décompte (auteur, tant qu'il n'est pas envoyé au comité). Les justificatifs sont archivés
     * dans le journal avant d'être effacés.
     */
    public function supprimerDecompte(): void
    {
        $decompte = $this->decompte();
        abort_unless($decompte->peutEtreSupprimePar(auth()->user()), 403);

        $decompte->supprimerAvecJustificatifs();
        session()->flash('confirmation', 'Le décompte « '.$decompte->titre.' » a été supprimé.');
        $this->redirectRoute($decompte->user_id === auth()->id() ? 'defraiements.index' : 'defraiements.controle');
    }

    public function envoyer(): void
    {
        $decompte = $this->decompteModifiable();

        if (! $decompte->lignes()->exists()) {
            throw ValidationException::withMessages(['envoi' => 'Ajoutez au moins une ligne avant d’envoyer le décompte.']);
        }

        $this->validate([
            'iban' => ['required', 'string', 'max:42', new Iban],
            'titulaire' => ['required', 'string', 'max:150', 'not_regex:/[<>\r\n]/'],
            'certifie' => ['accepted'],
        ], [
            'iban.required' => 'Indiquez l’IBAN du compte sur lequel le montant doit être versé.',
            'certifie.accepted' => 'Cochez la case pour certifier que ces frais sont exacts.',
        ], ['titulaire' => 'titulaire du compte']);

        $decompte->update([
            'statut' => 'envoye', 'envoye_le' => now(), 'note_controle' => null,
            'iban' => Iban::nettoyer($this->iban), 'titulaire_compte' => trim($this->titulaire),
        ]);
        $this->iban = (string) Iban::formater($this->iban);
        $this->prevenirLeComite($decompte->fresh(['user', 'lignes']));
        $this->confirmation = 'Le décompte a été envoyé au comité pour contrôle. Il n’est plus modifiable.';
    }

    public function valider(): void
    {
        $decompte = $this->decompte();
        $this->authorize('gerer-defraiements');

        if ($decompte->statut !== 'envoye' || $decompte->user_id === auth()->id() || $decompte->validateurs->contains('id', auth()->id())) {
            abort(403);
        }

        DB::transaction(function () use ($decompte): void {
            $decompte->validateurs()->attach(auth()->id());

            if ($decompte->validateurs()->count() >= Decompte::VALIDATIONS_REQUISES) {
                $decompte->update(['statut' => 'valide', 'valide_le' => now()]);
            }
        });

        if ($decompte->fresh()->statut === 'valide') {
            $this->prevenirLaCaisse($decompte->fresh(['user', 'lignes', 'validateurs']));
        }

        $this->confirmation = $decompte->fresh()->statut === 'valide'
            ? 'Décompte validé : il peut être payé.'
            : 'Votre validation est enregistrée. Il faut encore la validation d’un autre membre du comité.';
    }

    public function renvoyer(): void
    {
        $decompte = $this->decompte();
        $this->authorize('gerer-defraiements');
        // Seulement avant la validation : un décompte validé part au paiement.
        abort_unless($decompte->statut === 'envoye', 403);

        $this->validate(['note' => ['required', 'string', 'max:1000']], ['note.required' => 'Expliquez ce qu’il faut corriger.']);

        DB::transaction(function () use ($decompte): void {
            $decompte->validateurs()->detach();
            $decompte->update(['statut' => 'ouvert', 'envoye_le' => null, 'valide_le' => null, 'note_controle' => trim($this->note)]);
        });

        $this->reset('note');
        $this->prevenirLAuteur($decompte->fresh(['user', 'lignes']), 'renvoye');
        $this->confirmation = 'Le décompte a été renvoyé à son auteur pour correction (il a été prévenu par e-mail).';
    }

    public function payer(): void
    {
        $decompte = $this->decompte();
        $this->authorize('payer-defraiements');
        abort_unless($decompte->statut === 'valide', 403);

        $decompte->update(['statut' => 'paye', 'paye_le' => now(), 'paye_par' => auth()->id()]);
        $this->prevenirLAuteur($decompte->fresh(['user', 'lignes']), 'paye');
        $this->confirmation = 'Le décompte est marqué comme payé (son auteur a été prévenu par e-mail).';
    }

    public function render(): View
    {
        $decompte = $this->decompte();
        $moi = auth()->user();

        return view('livewire.defraiements.fiche-decompte', [
            'decompte' => $decompte,
            'modifiable' => $decompte->estOuvert() && $decompte->user_id === $moi->id,
            'peutValider' => $decompte->statut === 'envoye' && $decompte->user_id !== $moi->id
                && Gate::allows('gerer-defraiements') && ! $decompte->validateurs->contains('id', $moi->id),
            'peutRenvoyer' => $decompte->statut === 'envoye' && Gate::allows('gerer-defraiements'),
            'peutPayer' => $decompte->statut === 'valide' && Gate::allows('payer-defraiements'),
            'tarifs' => [
                'cours' => $this->date !== '' ? $decompte->user?->salaireHoraireAu($this->date) : null,
                'forfait_cours' => Parametre::nombre('defraiement.forfait_cours', 20),
                'forfait_arbitrage' => Parametre::nombre('defraiement.forfait_arbitrage', 30),
                'km' => Parametre::nombre('defraiement.prix_km', 0.7),
            ],
            'chf' => fn (float $montant) => self::chf($montant),
            'groupes' => Groupe::dansLOrdre()->get(['id', 'nom']),
            'ibanValide' => trim($this->iban) !== '' && Iban::valide($this->iban),
        ]);
    }

    public static function chf(float $montant): string
    {
        return 'CHF '.number_format($montant, 2, '.', '\'');
    }

    private function decompte(): Decompte
    {
        $decompte = Decompte::with(['user', 'lignes', 'validateurs', 'payeur'])->findOrFail($this->decompteId);
        $this->authorize('voir-decompte', $decompte);

        return $decompte;
    }

    /**
     * Seul l'auteur modifie son décompte, et seulement tant qu'il est ouvert.
     */
    private function decompteModifiable(): Decompte
    {
        $decompte = $this->decompte();
        abort_unless($decompte->estOuvert() && $decompte->user_id === auth()->id(), 403);

        return $decompte;
    }

    /**
     * E-mail à chaque personne qui peut valider (comité et administrateur, membres actuels), sauf l'auteur.
     * Un e-mail par personne : les adresses ne sont jamais montrées aux autres.
     */
    private function prevenirLeComite(Decompte $decompte): void
    {
        User::whereIn('role', [Role::Comite->value, Role::Administrateur->value])
            ->whereNull('date_sortie')
            ->whereKeyNot($decompte->user_id)
            ->get()
            ->map(fn (User $membre) => $membre->email ?: $membre->email_prive)
            ->filter()
            ->unique()
            ->each(fn (string $adresse) => Mail::to($adresse)->send(new DecompteAValider($decompte)));
    }

    /**
     * Décompte validé : e-mail aux personnes de la fonction Caissier-ère du comité (à défaut, aux administrateurs).
     */
    private function prevenirLaCaisse(Decompte $decompte): void
    {
        $caisse = Fonction::where('cle', 'caisse')->first()?->membres()->whereNull('date_sortie')->get() ?? collect();
        $destinataires = $caisse->isNotEmpty() ? $caisse : User::where('role', Role::Administrateur->value)->whereNull('date_sortie')->get();

        $destinataires->map(fn (User $membre) => $membre->email ?: $membre->email_prive)->filter()->unique()
            ->each(fn (string $adresse) => Mail::to($adresse)->send(new AvisDecompte($decompte, 'valide')));
    }

    /**
     * Décompte renvoyé pour correction ou payé : e-mail à son auteur.
     */
    private function prevenirLAuteur(Decompte $decompte, string $avis): void
    {
        $adresse = $decompte->user?->email ?: $decompte->user?->email_prive;

        if ($adresse) {
            Mail::to($adresse)->send(new AvisDecompte($decompte, $avis));
        }
    }

    private function salaireHoraire(Decompte $decompte, string $date): float
    {
        $salaire = $decompte->user?->salaireHoraireAu($date);

        if ($salaire === null || $salaire <= 0) {
            throw ValidationException::withMessages(['minutes' => 'Aucun salaire horaire n’est enregistré pour le '
                .Carbon::parse($date)->format('d.m.Y').' : demandez au comité de l’ajouter dans votre fiche membre.']);
        }

        return $salaire;
    }

    /**
     * Image : réduite (2000 px) et réencodée en JPEG sans EXIF/GPS. PDF : contrôlé (« %PDF- ») et gardé tel quel.
     *
     * @return array{0: string, 1: string}
     */
    private function enregistrerJustificatif(Decompte $decompte): array
    {
        $fichier = $this->justificatif;
        $source = $fichier->getRealPath();
        $estPdf = str_starts_with((string) file_get_contents($source, false, null, 0, 5), '%PDF-');

        if (strtolower($fichier->getClientOriginalExtension()) === 'pdf' && ! $estPdf) {
            throw ValidationException::withMessages(['justificatif' => 'Ce fichier n’est pas un PDF valide.']);
        }

        $contenu = $estPdf ? (string) file_get_contents($source) : TraitementImage::versJpeg($source, 2000, 'justificatif', 85);
        $chemin = $decompte->dossier().'/'.Str::random(24).($estPdf ? '.pdf' : '.jpg');
        Storage::disk(Decompte::DISQUE)->put($chemin, $contenu);

        return [$chemin, Str::limit($fichier->getClientOriginalName(), 250, '')];
    }
}
