<?php

namespace App\Livewire\Societe;

use App\Enums\Role;
use App\Livewire\Concerns\TrieParGlisser;
use App\Models\AffectationFonction;
use App\Models\Fonction;
use App\Models\User;
use App\Services\TachesMessagerie;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Comité et commissions (page de gestion).
 *
 * - Comité et administrateur : affectent des membres à chaque fonction (1 à n personnes), changent leur ordre,
 *   les retirent.
 * - Administrateur seulement : crée, renomme, ordonne (glisser-déposer des cartes) et supprime les commissions ; règle l'e-mail de fonction
 *   (aussi pour les 5 fonctions officielles du comité, qui ne peuvent être ni renommées ni supprimées).
 * Tout est inscrit au journal.
 */
#[Title('Comité et commissions')]
class GestionFonctions extends Component
{
    use TrieParGlisser;

    /** Membre choisi dans la liste « + Ajouter » de chaque fonction (fonction => identifiant). */
    public array $aAjouter = [];

    /** Fonction en cours de modification (administrateur) : null, 0 = nouvelle commission, sinon son identifiant. */
    #[Locked]
    public ?int $edition = null;

    public string $nom = '';

    public string $identifiantEmail = '';

    public ?string $confirmation = null;

    public function mount(): void
    {
        $this->authorize('gerer-contenu');
    }

    public function ajouterMembre(int $fonctionId): void
    {
        $this->authorize('gerer-contenu');
        $fonction = Fonction::findOrFail($fonctionId);
        $membre = User::find((int) ($this->aAjouter[$fonctionId] ?? 0));

        if ($membre === null) {
            throw ValidationException::withMessages(['aAjouter.'.$fonctionId => 'Choisissez un membre dans la liste.']);
        }

        AffectationFonction::firstOrCreate(
            ['fonction_id' => $fonction->id, 'user_id' => $membre->id],
            ['ordre' => (int) AffectationFonction::where('fonction_id', $fonction->id)->max('ordre') + 1],
        );

        unset($this->aAjouter[$fonctionId]);
        $this->confirmation = $membre->nomComplet().' : '.$fonction->nom.'.';
    }

    public function retirerMembre(int $fonctionId, int $userId): void
    {
        $this->authorize('gerer-contenu');
        $fonction = Fonction::findOrFail($fonctionId);
        $membre = User::findOrFail($userId);

        AffectationFonction::where('fonction_id', $fonction->id)->where('user_id', $membre->id)->first()?->delete();
        $this->confirmation = $membre->nomComplet().' ne fait plus partie de « '.$fonction->nom.' ».';
    }

    /**
     * Monter (-1) ou descendre (+1) une personne dans sa fonction.
     */
    public function deplacerMembre(int $fonctionId, int $userId, int $sens): void
    {
        $this->authorize('gerer-contenu');
        $ids = Fonction::findOrFail($fonctionId)->membres()->pluck('users.id')->all();
        $position = array_search($userId, $ids, true);
        $cible = $position === false ? false : $position + ($sens < 0 ? -1 : 1);

        if ($position === false || ! isset($ids[$cible])) {
            return;
        }

        [$ids[$position], $ids[$cible]] = [$ids[$cible], $ids[$position]];

        foreach ($ids as $rang => $id) {
            DB::table('fonction_membre')->where('fonction_id', $fonctionId)->where('user_id', $id)->update(['ordre' => $rang + 1]);
        }
    }

    // --- Administrateur : commissions et e-mails de fonction ---

    public function nouvelleCommission(): void
    {
        $this->autoriserAdministrateur();
        $this->reset('nom', 'identifiantEmail');
        $this->resetValidation();
        $this->edition = 0;
    }

    public function modifierFonction(int $id): void
    {
        $this->autoriserAdministrateur();
        $fonction = Fonction::findOrFail($id);
        $this->nom = $fonction->nom;
        $this->identifiantEmail = $fonction->email ? explode('@', $fonction->email)[0] : '';
        $this->resetValidation();
        $this->edition = $fonction->id;
    }

    public function fermer(): void
    {
        $this->edition = null;
        $this->resetValidation();
    }

    public function enregistrerFonction(): void
    {
        $this->autoriserAdministrateur();
        $fonction = $this->edition ? Fonction::findOrFail($this->edition) : new Fonction(['type' => 'commission']);
        $this->identifiantEmail = mb_strtolower(trim(explode('@', $this->identifiantEmail)[0]));

        $this->validate([
            'nom' => $fonction->estOfficielle() ? ['nullable'] : ['required', 'string', 'max:100',
                Rule::unique('fonctions', 'nom')->where('type', 'commission')->ignore($fonction->id)],
            'identifiantEmail' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9](?:[a-z0-9._-]*[a-z0-9])?$/'],
        ], [
            'nom.required' => 'Indiquez le nom de la commission.',
            'nom.unique' => 'Une commission porte déjà ce nom.',
            'identifiantEmail.regex' => 'E-mail : seulement des lettres sans accents, des chiffres, des points ou des tirets (ex. journalisme).',
        ], ['nom' => 'nom', 'identifiantEmail' => 'e-mail']);

        if (! $fonction->estOfficielle()) {
            $fonction->nom = trim($this->nom);
        }

        $fonction->email = $this->identifiantEmail !== '' ? $this->identifiantEmail.'@'.config('app.domaine_email') : null;

        if (! $fonction->exists) {
            $fonction->ordre = (int) Fonction::where('type', 'commission')->max('ordre') + 1;
        }

        $fonction->save();
        $this->edition = null;
        $this->confirmation = '« '.$fonction->nom.' » a été enregistrée.';
    }

    public function supprimerCommission(int $id): void
    {
        $this->autoriserAdministrateur();
        $fonction = Fonction::where('type', 'commission')->withCount('membres')->findOrFail($id);

        // Jamais de données orphelines : on retire d'abord les personnes, une par une.
        if ($fonction->membres_count > 0) {
            $this->confirmation = 'La commission « '.$fonction->nom.' » a encore '.$fonction->membres_count.' personne(s) : retirez-les d’abord.';

            return;
        }

        $fonction->delete();
        $this->confirmation = 'La commission « '.$fonction->nom.' » a été supprimée.';
    }

    /**
     * Glisser-déposer d'une carte de commission (administrateur) : nouvel ordre des commissions.
     */
    public function trierCommissions(string|int $id, int $position): void
    {
        $this->autoriserAdministrateur();
        $ids = $this->placerDansListe(Fonction::commissions()->pluck('id')->all(), (int) $id, $position);

        foreach ($ids as $rang => $idCommission) {
            Fonction::whereKey($idCommission)->update(['ordre' => $rang + 1]);
        }
    }

    public function render(): View
    {
        return view('livewire.societe.gestion-fonctions', [
            'comite' => Fonction::duComite()->with('membres')->get(),
            'commissions' => Fonction::commissions()->with('membres')->get(),
            'listesRoles' => collect(TachesMessagerie::listesParRole())->map(fn (string $role, string $adresse) => [
                'adresse' => $adresse,
                'role' => Role::from($role),
                'membres' => TachesMessagerie::membresDuRole($role),
            ])->values(),
            'membres' => User::whereNull('date_sortie')->orderBy('nom')->orderBy('prenom')->get(['id', 'prenom', 'nom']),
            'administrateur' => auth()->user()->estAdministrateur(),
            'domaine' => config('app.domaine_email'),
            'fonctionEditee' => $this->edition ? Fonction::find($this->edition) : null,
        ]);
    }

    private function autoriserAdministrateur(): void
    {
        abort_unless(auth()->user()->estAdministrateur(), 403);
    }
}
