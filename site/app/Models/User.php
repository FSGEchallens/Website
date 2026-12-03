<?php

namespace App\Models;

use App\Enums\Civilite;
use App\Enums\Role;
use App\Models\Concerns\Journalise;
use App\Models\Concerns\MajusculeInitiale;
use App\Notifications\LienMotDePasse;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

/**
 * Membre de la société.
 *
 * `email` = e-mail société (identifiant de connexion, facultatif).
 * `avs` est chiffré dans la base avec la clé APP_KEY.
 */
#[Fillable([
    'civilite', 'prenom', 'nom',
    'rue', 'numero', 'npa', 'localite', 'mobile', 'email_prive',
    'login', 'email', 'email_societe', 'avs', 'date_naissance', 'date_entree', 'date_sortie',
    'afficher_mobile',
])]
#[Hidden(['password', 'remember_token', 'avs', 'code_connexion'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Journalise, MajusculeInitiale, Notifiable;

    /** Champs qui commencent toujours par une majuscule. */
    public const CHAMPS_MAJUSCULE = ['prenom', 'nom', 'rue', 'localite'];

    public function libelleJournal(): string
    {
        return 'Membre « '.$this->nomComplet().' »';
    }

    /**
     * @return array<string, string>
     */
    public static function libellesChampsJournal(): array
    {
        return [
            'civilite' => 'Titre', 'prenom' => 'Prénom', 'nom' => 'Nom', 'rue' => 'Rue', 'numero' => 'N°',
            'npa' => 'Code postal', 'localite' => 'Localité', 'mobile' => 'Mobile', 'email_prive' => 'E-mail privé',
            'photo' => 'Photo', 'login' => 'Login', 'email' => 'E-mail société', 'email_societe' => 'E-mail de société', 'role' => 'Autorisation', 'avs' => 'N° AVS',
            'date_naissance' => 'Date de naissance', 'date_entree' => 'Date d\'entrée', 'date_sortie' => 'Date de sortie',
            'afficher_mobile' => 'Afficher le mobile', 'password' => 'Mot de passe',
        ];
    }

    /**
     * Données liées à ce membre (règle du site : jamais de données orphelines). Vide = la fiche peut être supprimée
     * (ex. un doublon créé par erreur).
     *
     * @return array<int, string>
     */
    /**
     * Cours actifs que ce membre donne (comme moniteur du cours ou d'une de ses sessions), triés par groupe :
     * le cours, les sessions qu'il donne (vide = cours sans sessions), s'il en est responsable (« Principal ») et s'il
     * n'y est qu'aide-moniteur.
     *
     * @return Collection<int, array{cours: Cours, sessions: Collection<int, SessionCours>, responsable: bool, aide: bool}>
     */
    public function coursDonnes(): Collection
    {
        return Cours::with(['groupe', 'sessions'])->where('actif', true)->get()
            ->map(function (Cours $cours): ?array {
                if ($cours->sessions->isEmpty()) {
                    $moniteur = in_array($this->id, $cours->idsMoniteurs(), true);

                    return $moniteur || in_array($this->id, $cours->idsAides(), true)
                        ? ['cours' => $cours, 'sessions' => collect(), 'responsable' => $cours->estMoniteurPrincipal($this->id), 'aide' => ! $moniteur]
                        : null;
                }

                $sessions = $cours->sessions->filter(fn (SessionCours $s) => in_array($this->id, $s->idsMoniteursEffectifs(), true)
                    || in_array($this->id, $s->idsAidesEffectifs(), true))->values();

                if ($sessions->isEmpty()) {
                    return null;
                }

                $responsable = $sessions->contains(fn (SessionCours $s) => $s->idsMoniteurs() !== []
                    ? $s->estMoniteurPrincipal($this->id)
                    : $cours->estMoniteurPrincipal($this->id));
                $moniteur = $sessions->contains(fn (SessionCours $s) => in_array($this->id, $s->idsMoniteursEffectifs(), true));

                return ['cours' => $cours, 'sessions' => $sessions, 'responsable' => $responsable, 'aide' => ! $moniteur];
            })
            ->filter()
            ->sortBy(fn (array $ligne) => sprintf('%05d-%05d-%05d', $ligne['cours']->groupe?->ordre ?? 0, $ligne['cours']->groupe_id, $ligne['cours']->ordre ?? 0))
            ->values();
    }

    public function donneesLiees(): array
    {
        $cours = Cours::all()->filter(fn (Cours $c) => in_array($this->id, [...$c->idsMoniteurs(), ...$c->idsAides()], true))->count()
            + SessionCours::all()->filter(fn (SessionCours $s) => in_array($this->id, [...$s->idsMoniteurs(), ...$s->idsAides()], true))->count();

        return array_values(array_filter([
            $this->fonctions()->exists() ? 'fait partie du comité ou d’une commission' : null,
            $cours > 0 ? 'moniteur ou aide-moniteur de '.$cours.' cours ou session(s)' : null,
            SalaireHoraire::where('user_id', $this->id)->exists() ? 'a des salaires horaires' : null,
            Decompte::where('user_id', $this->id)->orWhere('paye_par', $this->id)->exists() ? 'a des notes de frais' : null,
            DB::table('validations_decompte')->where('user_id', $this->id)->exists() ? 'a validé des notes de frais' : null,
            TacheMessagerie::where('fait_par', $this->id)->exists() ? 'a validé des tâches e-mail (VTX)' : null,
        ]));
    }

    /**
     * Salaire horaire valable à une date (historique `salaires_horaires`), ou null.
     */
    public function salaireHoraireAu(CarbonInterface|string $date): ?float
    {
        $salaire = SalaireHoraire::pour($this->id, $date);

        return $salaire === null ? null : (float) $salaire->montant;
    }

    /**
     * Fonctions au comité et dans les commissions (page « Le comité »).
     *
     * @return BelongsToMany<Fonction, $this>
     */
    public function fonctions(): BelongsToMany
    {
        return $this->belongsToMany(Fonction::class, 'fonction_membre')->withPivot('ordre')->withTimestamps()
            ->orderByRaw("case type when 'comite' then 0 else 1 end")->orderBy('fonctions.ordre');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'civilite' => Civilite::class,
            'role' => Role::class,
            'avs' => 'encrypted',
            'date_naissance' => 'date',
            'date_entree' => 'date',
            'date_sortie' => 'date',
            'afficher_mobile' => 'boolean',
            'email_societe' => 'boolean',
            'code_connexion_expire_le' => 'datetime',
            'derniere_connexion_le' => 'datetime',
        ];
    }

    /**
     * Crée un nouveau code de connexion à 6 chiffres (stocké haché) et le renvoie en clair pour l'e-mail.
     */
    public function genererCodeConnexion(): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $this->forceFill([
            'code_connexion' => Hash::make($code),
            'code_connexion_expire_le' => now()->addMinutes((int) config('auth.code_connexion.validite_minutes')),
            'code_connexion_tentatives' => 0,
        ])->save();

        return $code;
    }

    public function aUnCodeConnexionValide(): bool
    {
        return $this->code_connexion !== null
            && $this->code_connexion_expire_le?->isFuture()
            && $this->code_connexion_tentatives < (int) config('auth.code_connexion.tentatives_max');
    }

    /**
     * Vérifie le code saisi. Chaque essai compte ; le code est effacé dès qu'il a servi.
     */
    public function verifierCodeConnexion(string $code): bool
    {
        if (! $this->aUnCodeConnexionValide()) {
            return false;
        }

        $this->increment('code_connexion_tentatives');

        if (! Hash::check(trim($code), $this->code_connexion)) {
            return false;
        }

        $this->effacerCodeConnexion();

        return true;
    }

    public function effacerCodeConnexion(): void
    {
        $this->forceFill([
            'code_connexion' => null,
            'code_connexion_expire_le' => null,
            'code_connexion_tentatives' => 0,
        ])->save();
    }

    /**
     * Un membre créé sans login (imports, commandes) reçoit la partie avant le @ de son e-mail société.
     */
    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            $domaine = '@'.mb_strtolower((string) config('app.domaine_email'));
            $email = mb_strtolower((string) $user->email);

            if ($user->login === null && $email !== '') {
                $login = explode('@', $email)[0];

                if (! static::where('login', $login)->whereKeyNot($user->getKey())->exists()) {
                    $user->login = $login;
                    $user->email_societe = str_ends_with($email, $domaine);
                }
            }
        });
    }

    /**
     * Retrouve un membre d'après ce qu'il a saisi pour se connecter : son login, ou son e-mail société.
     */
    public static function parLogin(string $saisie): ?self
    {
        $saisie = mb_strtolower(trim($saisie));

        if ($saisie === '') {
            return null;
        }

        return str_contains($saisie, '@')
            ? static::where('email', $saisie)->whereNotNull('login')->first()
            : static::where('login', $saisie)->first();
    }

    /**
     * Les liens « mot de passe » sont rattachés au login (tables password_reset_tokens et invitation_tokens).
     */
    public function getEmailForPasswordReset(): string
    {
        return (string) $this->login;
    }

    /**
     * Adresse des e-mails du site au membre (code de connexion, liens) : l'e-mail société, sinon l'e-mail privé.
     */
    public function routeNotificationForMail(): ?string
    {
        return $this->email ?: $this->email_prive;
    }

    /**
     * E-mail « mot de passe oublié » en français.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new LienMotDePasse($token, invitation: false));
    }

    /**
     * Envoie au membre un lien (valable 7 jours) pour choisir son premier mot de passe.
     */
    public function envoyerInvitation(): void
    {
        if ($this->login === null || $this->routeNotificationForMail() === null) {
            return;
        }

        $token = Password::broker('invitations')->createToken($this);

        $this->notify(new LienMotDePasse($token, invitation: true));
    }

    /**
     * Le membre a-t-il au moins ce niveau d'autorisation ? (Tient compte de l'aperçu de niveau du webmaster.)
     */
    public function aAuMoins(Role $role): bool
    {
        return $this->roleEffectif()->auMoins($role);
    }

    public function peutGererLesMembres(): bool
    {
        return $this->aAuMoins(Role::Comite);
    }

    public function estAdministrateur(): bool
    {
        return $this->roleEffectif() === Role::Administrateur;
    }

    /**
     * Niveau réellement enregistré dans la base.
     */
    public function roleReel(): Role
    {
        return $this->role ?? Role::Membre;
    }

    /**
     * Niveau utilisé pour les droits et l'affichage : le niveau réel, ou le niveau choisi
     * dans l'aperçu (« voir le site comme… ») par le compte webmaster, pour lui seul.
     */
    public function roleEffectif(): Role
    {
        $apercu = $this->roleEnApercu();

        return $apercu ?? $this->roleReel();
    }

    /**
     * Niveau d'aperçu actif pour ce compte, ou null.
     */
    public function roleEnApercu(): ?Role
    {
        if (! $this->peutChangerDeNiveau() || ! app()->bound('session') || auth()->id() !== $this->getKey()) {
            return null;
        }

        $apercu = Role::tryFrom((string) session('apercu_niveau'));

        // On ne peut que descendre de niveau, jamais monter.
        return $apercu !== null && $apercu !== $this->roleReel() && $this->roleReel()->auMoins($apercu) ? $apercu : null;
    }

    /**
     * Seul le compte webmaster (administrateur) peut voir le site comme un autre niveau.
     */
    public function peutChangerDeNiveau(): bool
    {
        return $this->roleReel() === Role::Administrateur
            && $this->email !== null
            && mb_strtolower($this->email) === mb_strtolower((string) config('app.compte_apercu_niveaux'));
    }

    /**
     * @param  Builder<User>  $query
     */
    public function scopeAvecRole(Builder $query, Role $role): void
    {
        $query->where('role', $role->value);
    }

    /**
     * Adresse de la photo : la photo importée, sinon l'image par défaut selon le titre.
     */
    public function urlPhoto(): string
    {
        if ($this->photo !== null) {
            return route('membres.photo', ['membre' => $this, 'v' => substr(md5((string) $this->updated_at), 0, 8)]);
        }

        return self::urlPhotoParDefaut($this->civilite);
    }

    public static function urlPhotoParDefaut(?Civilite $civilite): string
    {
        return asset('images/avatars/'.($civilite === Civilite::Madame ? 'femme' : 'homme').'.png');
    }

    public function nomComplet(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    public function estActif(): bool
    {
        return $this->date_sortie === null || $this->date_sortie->isFuture();
    }

    /**
     * Recherche simple sur le prénom, le nom, la localité et les e-mails.
     *
     * @param  Builder<User>  $query
     */
    public function scopeRecherche(Builder $query, ?string $terme): void
    {
        $terme = trim((string) $terme);

        if ($terme === '') {
            return;
        }

        $query->where(function (Builder $q) use ($terme): void {
            foreach (['prenom', 'nom', 'localite', 'email', 'email_prive'] as $colonne) {
                $q->orWhere($colonne, 'like', '%'.$terme.'%');
            }
        });
    }
}
