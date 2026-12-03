<?php

namespace App\Livewire\Membres;

use App\Enums\Civilite;
use App\Enums\Role;
use App\Livewire\Concerns\GerePhotoMembre;
use App\Models\TacheMessagerie;
use App\Models\User;
use App\Rules\NumeroAvs;
use App\Services\PhotoMembre;
use App\Support\NumeroMobile;
use App\Validation\ReglesMembre;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Création et modification d'une fiche membre (comité / webmaster).
 * Une fiche existante s'ouvre verrouillée : il faut cliquer sur « Modifier » pour la changer.
 */
class FicheMembre extends Component
{
    use GerePhotoMembre;

    public ?User $membre = null;

    public bool $enEdition = false;

    public string $civilite = '';

    public string $prenom = '';

    public string $nom = '';

    public string $rue = '';

    public string $numero = '';

    public string $npa = '';

    public string $localite = '';

    public string $mobile = '';

    /** Pays de l'indicatif du mobile (code ISO, Suisse par défaut). */
    public string $mobile_pays = 'CH';

    public string $email_prive = '';

    /** Identifiant de connexion (ex. prenom.nom). */
    public string $login = '';

    /** Case « E-mail de société » : l'adresse est alors login@gymechallens.ch. */
    public bool $email_societe = false;

    /** Ancienne adresse société qui n'est pas @gymechallens.ch : conservée tant que la case n'est pas cochée. */
    #[Locked]
    public ?string $emailHorsDomaine = null;

    public string $avs = '';

    public string $date_naissance = '';

    public string $date_entree = '';

    public string $date_sortie = '';

    public bool $afficher_mobile = false;

    public string $role = '';

    public function mount(?User $membre = null): void
    {
        if ($membre === null || ! $membre->exists) {
            $this->authorize('gerer-membres');
            $this->date_entree = now()->toDateString();
            $this->role = Role::Membre->value;
            $this->enEdition = true;

            return;
        }

        $this->authorize('modifier-membre', $membre);
        $this->membre = $membre;
        $this->remplir($membre);
        // Ouverte depuis la liste des membres (crayon) : directement en modification.
        $this->enEdition = true;
    }

    /**
     * Annuler : retour à la liste des membres, sans enregistrer.
     */
    public function annuler(): void
    {
        $this->redirectRoute('membres.index', navigate: false);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'civilite' => ['required', Rule::enum(Civilite::class)],
            'prenom' => ['required', 'string', 'max:100'],
            'nom' => ['required', 'string', 'max:100'],
            ...ReglesMembre::coordonnees(),
            'avs' => ['nullable', 'string', new NumeroAvs],
            'date_naissance' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'login' => ['nullable', 'required_if_accepted:email_societe', 'string', 'max:64', 'regex:/^[a-z0-9](?:[a-z0-9._-]*[a-z0-9])?$/',
                Rule::unique('users', 'login')->ignore($this->membre?->getKey())],
            'email_societe' => ['boolean'],
            'date_entree' => ['nullable', 'date'],
            'date_sortie' => ['nullable', 'date', 'after_or_equal:date_entree'],
            ...ReglesMembre::affichage(),
            'role' => ['required', Rule::enum(Role::class)],
            ...$this->reglesPhoto(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            ...ReglesMembre::attributs(),
            'civilite' => 'titre',
            'login' => 'login',
            'avs' => 'n° AVS',
            'date_naissance' => 'date de naissance',
            'date_entree' => 'date d\'entrée',
            'date_sortie' => 'date de sortie',
            'role' => 'autorisation',
            'photo' => 'photo',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            ...ReglesMembre::messages(),
            'date_naissance.before' => 'La date de naissance doit être dans le passé.',
            'date_naissance.after' => 'La date de naissance n\'est pas plausible.',
            'date_sortie.after_or_equal' => 'La date de sortie ne peut pas être avant la date d\'entrée.',
            'login.regex' => 'Utilisez seulement des lettres sans accents, des chiffres, des points, des tirets ou des tirets bas (par exemple prenom.nom).',
            'login.required_if_accepted' => 'Indiquez le login : l’e-mail de société en dépend.',
            'login.unique' => 'Ce login est déjà utilisé par un autre membre.',
            ...$this->messagesPhoto(),
        ];
    }

    public static function domaineEmail(): string
    {
        return (string) config('app.domaine_email');
    }

    /**
     * Adresse société : login@domaine si la case est cochée, sinon l'ancienne adresse hors domaine conservée.
     */
    private function emailSociete(?string $login, bool $emailSociete): ?string
    {
        if ($emailSociete && $login !== null) {
            return $login.'@'.self::domaineEmail();
        }

        return $this->emailHorsDomaine;
    }

    public function enregistrer(PhotoMembre $photos): void
    {
        if (! $this->enEdition) {
            return;
        }

        $this->autoriserModification();

        // Si une adresse complète a été collée, on ne garde que la partie avant le @ (en minuscules).
        $this->login = mb_strtolower(trim(explode('@', $this->login)[0]));

        $donnees = $this->validate();

        $role = Role::from($donnees['role']);
        $this->verifierRoleAdministrateur($role);

        $donnees = ReglesMembre::nettoyer($donnees);
        $donnees['avs'] = NumeroAvs::formater($donnees['avs']);
        $donnees['login'] = $donnees['login'] ?? null;
        $donnees['email_societe'] = (bool) $donnees['email_societe'];
        $donnees['email'] = $this->emailSociete($donnees['login'], $donnees['email_societe']);

        if ($donnees['email'] !== null && User::where('email', $donnees['email'])->whereKeyNot($this->membre?->getKey())->exists()) {
            throw ValidationException::withMessages([
                'login' => 'L\'adresse '.$donnees['email'].' est déjà utilisée par un autre membre.',
            ]);
        }

        $estNouveau = $this->membre === null;
        $membre = $this->membre ?? new User;

        DB::transaction(function () use ($membre, $donnees, $role, $photos): void {
            $membre->fill($donnees)->forceFill(['role' => $role]);
            $membre->save();
            $this->appliquerPhoto($membre, $photos);
        });

        $message = $estNouveau
            ? 'Le membre '.$membre->nomComplet().' a été créé.'
            : 'La fiche de '.$membre->nomComplet().' a été enregistrée.';

        if ($estNouveau && $membre->login !== null) {
            $membre->envoyerInvitation();
            $message .= ' Un e-mail lui a été envoyé pour choisir son mot de passe.';
        }

        session()->flash('message', $message);

        $this->redirectRoute('membres.index', navigate: false);
    }

    /**
     * Renvoie au membre le lien (valable 7 jours) pour choisir son mot de passe.
     */
    /**
     * Supprimer la fiche (administrateur seulement, ex. un doublon créé par erreur) : refusé si des données y sont
     * liées (règle du site : jamais de données orphelines ; un membre qui part reçoit une date de sortie).
     */
    public function supprimerMembre(PhotoMembre $photos): void
    {
        abort_unless(auth()->user()->estAdministrateur() && $this->membre !== null, 403);
        $membre = $this->membre->fresh();

        if ($membre->id === auth()->id()) {
            $this->addError('suppression', 'Vous ne pouvez pas supprimer votre propre fiche.');

            return;
        }

        if ($membre->roleReel() === Role::Administrateur && User::where('role', Role::Administrateur->value)->count() <= 1) {
            $this->addError('suppression', 'Il doit toujours rester au moins un administrateur.');

            return;
        }

        $liees = $membre->donneesLiees();

        if ($liees !== []) {
            $this->addError('suppression', 'Cette fiche ne peut pas être supprimée : elle '.implode(', ', $liees).'. Retirez d’abord ces liens, ou donnez-lui plutôt une date de sortie.');

            return;
        }

        $nom = $membre->nomComplet();
        DB::transaction(function () use ($membre, $photos): void {
            // Ses tâches e-mail en attente (ex. « créer la boîte ») n'ont plus lieu d'être.
            TacheMessagerie::enAttente()->where('user_id', $membre->id)->update(['statut' => 'annulee']);
            $photos->supprimer($membre);
            $membre->delete();
        });

        session()->flash('message', 'La fiche de '.$nom.' a été supprimée.');
        $this->redirectRoute('membres.index', navigate: false);
    }

    public function envoyerLienMotDePasse(): void
    {
        $this->autoriserModification();

        if ($this->membre?->login === null) {
            $this->addError('login', 'Ce membre n\'a pas de login enregistré.');

            return;
        }

        $this->membre->envoyerInvitation();

        session()->flash('message', 'Un lien pour choisir son mot de passe a été envoyé à '.$this->membre->routeNotificationForMail().'.');

        $this->redirectRoute('membres.edit', $this->membre, navigate: false);
    }

    private function remplir(User $membre): void
    {
        $this->fill([
            'civilite' => $membre->civilite?->value ?? '',
            'prenom' => $membre->prenom,
            'nom' => $membre->nom,
            'rue' => (string) $membre->rue,
            'numero' => (string) $membre->numero,
            'npa' => (string) $membre->npa,
            'localite' => (string) $membre->localite,
            'mobile' => NumeroMobile::separer($membre->mobile)['numero'],
            'mobile_pays' => NumeroMobile::separer($membre->mobile)['pays'],
            'email_prive' => (string) $membre->email_prive,
            'login' => (string) $membre->login,
            'email_societe' => (bool) $membre->email_societe,
            'emailHorsDomaine' => $this->emailHorsDomaine($membre->email),
            'avs' => (string) $membre->avs,
            'date_naissance' => (string) $membre->date_naissance?->toDateString(),
            'date_entree' => (string) $membre->date_entree?->toDateString(),
            'date_sortie' => (string) $membre->date_sortie?->toDateString(),
            'afficher_mobile' => (bool) $membre->afficher_mobile,
            'role' => ($membre->role ?? Role::Membre)->value,
        ]);
    }

    /**
     * Ancienne adresse société qui n'est pas @domaine (null sinon).
     */
    private function emailHorsDomaine(?string $email): ?string
    {
        return $email !== null && ! str_ends_with(mb_strtolower($email), '@'.self::domaineEmail()) ? $email : null;
    }

    private function autoriserModification(): void
    {
        $this->membre === null
            ? $this->authorize('gerer-membres')
            : $this->authorize('modifier-membre', $this->membre);
    }

    /**
     * Seul un administrateur peut donner ou retirer l'autorisation Administrateur,
     * et il doit toujours en rester au moins un.
     */
    private function verifierRoleAdministrateur(Role $nouveauRole): void
    {
        $estAdministrateur = $this->membre?->estAdministrateur() ?? false;
        $seraAdministrateur = $nouveauRole === Role::Administrateur;

        if ($seraAdministrateur === $estAdministrateur) {
            return;
        }

        if (! auth()->user()->can('attribuer-role-administrateur')) {
            throw ValidationException::withMessages([
                'role' => 'Seul un administrateur peut donner ou retirer l\'autorisation Administrateur.',
            ]);
        }

        if ($estAdministrateur && User::avecRole(Role::Administrateur)->count() <= 1) {
            throw ValidationException::withMessages([
                'role' => 'Il doit toujours rester au moins un administrateur.',
            ]);
        }
    }

    public function render(): View
    {
        return view('livewire.membres.fiche-membre', [
            'civilites' => Civilite::cases(),
            'tousLesRoles' => Role::cases(),
            'urlApercu' => $this->urlApercuPhoto($this->membre, Civilite::tryFrom($this->civilite)),
            'aUnePhoto' => $this->aUnePhoto($this->membre),
            'fonctions' => $this->membre?->fonctions()->get() ?? collect(),
        ])->title($this->membre ? $this->membre->nomComplet() : 'Nouveau membre');
    }
}
