<?php

namespace App\Livewire\Inscriptions;

use App\Mail\CodeFamille;
use App\Mail\ConfirmationDepart;
use App\Mail\DepartInscription;
use App\Models\Inscription;
use App\Models\Participant;
use App\Models\Payeur;
use App\Rules\NumeroAvs;
use App\Services\Altcha;
use App\Services\FusionFamilles;
use App\Services\Journal;
use App\Services\ListeInscriptions;
use App\Support\Indicatifs;
use App\Support\NumeroMobile;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * « Modifier mes inscriptions » (menu Inscription), sans compte : la personne donne son e-mail, reçoit un code à
 * 6 chiffres, puis voit et modifie les inscriptions dont elle est le représentant légal (ses enfants) ou qu'elle a
 * faites pour elle-même. Le statut, le cours et la facturation restent au moniteur et au comité.
 *
 * Sécurité : ALTCHA + champ piège + limites par IP et par e-mail pour l'envoi du code ; on n'indique jamais si
 * l'adresse est connue ; code haché, valable 10 min, 5 essais ; accès gardé en session 30 min (identifiants des
 * représentants légaux trouvés à la connexion), session régénérée.
 */
#[Title('Modifier mes inscriptions')]
class EspaceFamille extends Component
{
    public const CLE_SESSION = 'espace_famille';

    public const VALIDITE_CODE_MINUTES = 10;

    public const ESSAIS_MAX = 5;

    public const DUREE_ACCES_MINUTES = 30;

    public string $email = '';

    public string $code = '';

    public string $site_web = '';

    public string $altcha = '';

    public ?string $info = null;

    /** Fiche en cours de modification : « payeur-12 » ou « participant-34 ». */
    public ?string $edition = null;

    /** @var array<string, string> */
    public array $donnees = [];

    /** Inscription dont l'annulation ou la démission attend la confirmation. */
    public ?int $depart = null;

    public function mount(): void
    {
        session()->put(self::CLE_SESSION.'.debut', now()->timestamp);
    }

    public function demanderCode(Altcha $captcha): void
    {
        $this->email = mb_strtolower(trim($this->email));
        $this->validate(
            ['email' => ['required', 'email', 'max:255'], 'altcha' => ['required', 'string', 'max:2000']],
            ['altcha.required' => 'Cochez la case « Je ne suis pas un robot » et attendez qu’elle affiche « Vérifié ».'],
            ['email' => 'adresse e-mail'],
        );

        if ($this->site_web === '') {
            if (! $captcha->verifier($this->altcha)) {
                $this->reset('altcha');
                $this->dispatch('altcha-reinitialiser');

                throw ValidationException::withMessages(['altcha' => 'La vérification « Je ne suis pas un robot » a échoué ou a expiré. Cochez à nouveau la case.']);
            }

            foreach (['famille-ip:'.request()->ip() => 5, 'famille-email:'.sha1($this->email) => 3] as $cle => $maximum) {
                if (RateLimiter::tooManyAttempts($cle, $maximum)) {
                    $minutes = (int) ceil(RateLimiter::availableIn($cle) / 60);

                    throw ValidationException::withMessages(['email' => "Plusieurs codes ont déjà été demandés. Réessayez dans {$minutes} minute(s)."]);
                }
            }

            foreach (['famille-ip:'.request()->ip(), 'famille-email:'.sha1($this->email)] as $cle) {
                RateLimiter::hit($cle, 10 * 60);
            }

            $captcha->verifier($this->altcha, consommer: true);
            $this->envoyerCode();
        }

        // Toujours la même réponse : on ne révèle pas si l'adresse est connue.
        session()->put(self::CLE_SESSION.'.attente', ['email' => $this->email, 'debut' => now()->timestamp]);
        $this->reset('code', 'altcha');
        $this->info = null;
    }

    public function verifierCode(): void
    {
        $this->code = substr((string) preg_replace('/\D/', '', $this->code), 0, 6);
        $this->validate(['code' => ['required', 'digits:6']], ['code.digits' => 'Le code doit contenir 6 chiffres.']);

        $email = $this->emailEnAttente();

        if ($email === null) {
            $this->recommencer();

            return;
        }

        $cle = self::cleCode($email);
        $attente = Cache::get($cle);

        if (! is_array($attente) || $attente['essais'] >= self::ESSAIS_MAX) {
            $this->reset('code');

            throw ValidationException::withMessages(['code' => 'Ce code a expiré ou a été trop souvent mal saisi. Demandez un nouveau code.']);
        }

        if (! Hash::check($this->code, $attente['hash'])) {
            $attente['essais']++;
            Cache::put($cle, $attente, now()->addMinutes(self::VALIDITE_CODE_MINUTES));
            $this->reset('code');

            throw ValidationException::withMessages(['code' => 'Code incorrect.']);
        }

        Cache::forget($cle);
        session()->regenerate();
        session()->put(self::CLE_SESSION.'.acces', ['payeurs' => self::payeursDeLEmail($email)->pluck('id')->all(), 'debut' => now()->timestamp]);
        session()->forget(self::CLE_SESSION.'.attente');
        $this->reset('code', 'email');
    }

    public function autreAdresse(): void
    {
        session()->forget(self::CLE_SESSION.'.attente');
        $this->reset('code', 'info');
        $this->resetErrorBag();
    }

    public function terminer(): void
    {
        session()->forget(self::CLE_SESSION);
        $this->reset('edition', 'donnees', 'email', 'code');
        $this->info = 'Vous êtes déconnecté·e. À bientôt !';
    }

    public function modifierPayeur(int $id): void
    {
        $payeur = $this->payeurs()->firstWhere('id', $id) ?? abort(403);
        ['pays' => $paysMobile, 'numero' => $mobile] = NumeroMobile::separer($payeur->mobile);

        $this->donnees = [
            'prenom' => (string) $payeur->prenom, 'nom' => (string) $payeur->nom, 'rue' => (string) $payeur->rue,
            'numero' => (string) $payeur->numero, 'npa' => (string) $payeur->npa, 'localite' => (string) $payeur->localite,
            'pays' => $payeur->pays ?: 'CH', 'mobile' => $payeur->mobile ? $mobile : '', 'mobile_pays' => $paysMobile,
            'email' => (string) $payeur->email,
        ];
        $this->ouvrir('payeur-'.$id);
    }

    public function modifierParticipant(int $id): void
    {
        $participant = $this->participant($id);
        ['pays' => $paysMobile, 'numero' => $mobile] = NumeroMobile::separer($participant->mobile);
        $ouiNon = fn (?bool $valeur) => $valeur === null ? '' : ($valeur ? '1' : '0');

        $this->donnees = [
            'prenom' => (string) $participant->prenom, 'nom' => (string) $participant->nom,
            'date_naissance' => (string) $participant->date_naissance?->format('Y-m-d'),
            'sexe' => (string) $participant->sexe, 'nationalite' => (string) $participant->nationalite,
            'langue_maternelle' => (string) $participant->langue_maternelle, 'avs' => (string) $participant->avs,
            'mobile' => $participant->mobile ? $mobile : '', 'mobile_pays' => $paysMobile, 'email' => (string) $participant->email,
            'droit_image' => $ouiNon($participant->droit_image), 'autorisation_soins' => $ouiNon($participant->autorisation_soins),
        ];
        $this->ouvrir('participant-'.$id);
    }

    public function annuler(): void
    {
        $this->reset('edition', 'donnees');
        $this->resetErrorBag();
    }

    public function enregistrer(): void
    {
        [$type, $id] = array_pad(explode('-', (string) $this->edition, 2), 2, '0');
        $type === 'payeur' ? $this->enregistrerPayeur((int) $id) : $this->enregistrerParticipant((int) $id);
    }

    private function enregistrerPayeur(int $id): void
    {
        $payeur = $this->payeurs()->firstWhere('id', $id) ?? abort(403);
        $soi = $payeur->participants->contains('est_le_payeur', true);

        $d = $this->valider([
            'prenom' => ['required', 'string', 'max:50', 'not_regex:/[<>\r\n]/'],
            'nom' => ['required', 'string', 'max:50', 'not_regex:/[<>\r\n]/'],
            'rue' => ['required', 'string', 'max:60'],
            'numero' => ['nullable', 'string', 'max:10'],
            'npa' => ['required', 'string', 'max:10'],
            'localite' => ['required', 'string', 'max:40'],
            'pays' => ['required', Rule::in(array_keys(Indicatifs::liste()))],
            'mobile' => ['required', 'string', 'max:30'],
            'mobile_pays' => ['required', Rule::in(array_keys(Indicatifs::liste()))],
            'email' => ['required', 'email', 'max:255'],
        ]);

        $mobile = NumeroMobile::normaliser($d['mobile'], $d['mobile_pays'])
            ?? throw ValidationException::withMessages(['donnees.mobile' => 'Ce numéro de mobile n’est pas valable. Vérifiez le pays choisi et le nombre de chiffres.']);

        Journal::avecAuteur($payeur->nomComplet(), fn () => DB::transaction(function () use ($payeur, $d, $mobile, $soi): void {
            $payeur->update([
                'prenom' => trim($d['prenom']), 'nom' => trim($d['nom']), 'rue' => trim($d['rue']), 'numero' => $this->texte($d['numero'] ?? null),
                'npa' => trim($d['npa']), 'localite' => trim($d['localite']), 'pays' => $d['pays'], 'mobile' => $mobile,
                'email' => mb_strtolower(trim($d['email'])),
            ]);

            // Adulte inscrit lui-même : un seul nom (celui du gymnaste).
            if ($soi) {
                $payeur->participants()->where('est_le_payeur', true)->each(fn (Participant $p) => $p->update(['prenom' => $payeur->prenom, 'nom' => $payeur->nom]));
            }
        }));

        // Même personne déjà enregistrée avec cette adresse (ex. faute de frappe corrigée) : cette fiche est fusionnée
        // dans celle qui existait déjà. Par sécurité, l'accès n'est pas étendu à l'autre fiche : la personne se
        // reconnecte avec l'adresse corrigée (le code prouve qu'elle la possède).
        $fusion = app(FusionFamilles::class);
        $existante = $fusion->doublonsDe($payeur->fresh())->first();

        if ($existante !== null) {
            Journal::avecAuteur($payeur->nomComplet(), fn () => $fusion->fusionnerPayeurs($existante, $payeur));
            session()->forget(self::CLE_SESSION);
            session()->regenerate();
            $this->reset('edition', 'donnees', 'depart', 'code');
            $this->email = mb_strtolower(trim($d['email']));
            $this->info = 'Vos coordonnées ont été enregistrées. Une autre inscription existait déjà avec cette adresse e-mail : elles ont été regroupées. '
                .'Pour voir toutes vos inscriptions, demandez un nouveau code avec cette adresse.';

            return;
        }

        $this->fermer('Vos coordonnées ont été enregistrées.');
    }

    private function enregistrerParticipant(int $id): void
    {
        $participant = $this->participant($id);

        $d = $this->valider([
            'prenom' => ['required', 'string', 'max:50', 'not_regex:/[<>\r\n]/'],
            'nom' => ['required', 'string', 'max:50', 'not_regex:/[<>\r\n]/'],
            'date_naissance' => ['required', 'date', 'before:today', 'after:'.now()->subYears(100)->toDateString()],
            'sexe' => ['required', Rule::in(array_keys(Participant::SEXES))],
            'nationalite' => ['required', Rule::in(array_keys(Participant::NATIONALITES))],
            'langue_maternelle' => ['required', Rule::in(array_keys(Participant::LANGUES))],
            'avs' => ['nullable', 'string', 'max:20'],
            'mobile' => ['nullable', 'string', 'max:30'],
            'mobile_pays' => ['required', Rule::in(array_keys(Indicatifs::liste()))],
            'email' => ['nullable', 'email', 'max:255'],
            'droit_image' => ['required', Rule::in(['0', '1'])],
            'autorisation_soins' => $participant->est_le_payeur ? ['nullable'] : ['required', Rule::in(['0', '1'])],
        ]);

        $avs = $this->texte($d['avs'] ?? null);
        if ($avs !== null && $avs !== $participant->avs) {
            Validator::make(['donnees' => ['avs' => $avs]], ['donnees.avs' => [new NumeroAvs]], [], ['donnees.avs' => 'n° AVS'])->validate();
            $avs = NumeroAvs::formater($avs);
        }

        $mobile = null;
        if (($d['mobile'] ?? '') !== '') {
            $mobile = NumeroMobile::normaliser($d['mobile'], $d['mobile_pays'])
                ?? throw ValidationException::withMessages(['donnees.mobile' => 'Ce numéro de mobile n’est pas valable. Vérifiez le pays choisi et le nombre de chiffres.']);
        }

        Journal::avecAuteur($participant->payeur->nomComplet(), fn () => DB::transaction(function () use ($participant, $d, $avs, $mobile): void {
            $participant->update([
                'prenom' => trim($d['prenom']), 'nom' => trim($d['nom']), 'date_naissance' => $d['date_naissance'],
                'sexe' => $d['sexe'], 'nationalite' => $d['nationalite'], 'langue_maternelle' => $d['langue_maternelle'],
                'avs' => $avs,
                'mobile' => $participant->est_le_payeur ? $participant->mobile : $mobile,
                'email' => $participant->est_le_payeur ? $participant->email : $this->texte(mb_strtolower((string) ($d['email'] ?? ''))),
                'droit_image' => $d['droit_image'] === '1',
                'autorisation_soins' => $participant->est_le_payeur ? $participant->autorisation_soins : $d['autorisation_soins'] === '1',
            ]);

            // Adulte inscrit lui-même : nom et date de naissance identiques sur ses coordonnées.
            if ($participant->est_le_payeur) {
                $participant->payeur->update(['prenom' => $participant->prenom, 'nom' => $participant->nom, 'date_naissance' => $participant->date_naissance]);
            }
        }));

        // Le même enfant enregistré deux fois dans la famille (après une correction) : fiches regroupées.
        Journal::avecAuteur($participant->payeur->nomComplet(), fn () => app(FusionFamilles::class)->fusionnerGymnastes($participant->payeur));

        $this->fermer('Les informations de '.$participant->prenom.' ont été enregistrées.');
    }

    /**
     * Ouvre la confirmation d'un départ (annulation ou démission) pour une inscription de la famille.
     */
    public function demanderDepart(int $id): void
    {
        $inscription = $this->inscriptionDeLaFamille($id);
        abort_unless(array_key_exists($inscription->statut, Inscription::DEPARTS), 403);
        $this->reset('edition', 'donnees');
        $this->depart = $id;
        $this->info = null;
    }

    public function annulerDepart(): void
    {
        $this->depart = null;
    }

    /**
     * Confirmé : nouvelle / en attente / à l'essai => Annulée ; inscrit / en arrêt => Démission.
     * Inscrit à l'historique (« Famille (en ligne) »), e-mails aux moniteurs responsables et à la famille.
     */
    public function confirmerDepart(ListeInscriptions $liste): void
    {
        if ($this->depart === null) {
            return;
        }

        $inscription = $this->inscriptionDeLaFamille($this->depart);
        $nouveau = Inscription::DEPARTS[$inscription->statut] ?? abort(403);

        $inscription->changerStatut($nouveau);
        Journal::avecAuteur($inscription->participant->payeur->nomComplet(), fn () => $inscription->save());

        $inscription->load('participant.payeur', 'cours.groupe', 'cours.sessions');
        $libelle = $liste->libelleCours($inscription) ?: 'cours à confirmer';

        foreach ($inscription->adressesMoniteursResponsables() as $adresse) {
            Mail::to($adresse)->send(new DepartInscription($inscription, $libelle));
        }

        if ($inscription->participant->payeur->email) {
            Mail::to($inscription->participant->payeur->email)->send(new ConfirmationDepart($inscription, $libelle));
        }

        $this->depart = null;
        $this->info = $nouveau === 'demission'
            ? 'La démission de '.$inscription->participant->prenom.' est enregistrée. Les moniteurs sont informés et vous recevez une confirmation par e-mail.'
            : 'L’inscription de '.$inscription->participant->prenom.' est annulée. Les moniteurs sont informés et vous recevez une confirmation par e-mail.';
    }

    public function render(ListeInscriptions $liste): View
    {
        $payeurs = $this->payeurs();

        return view('livewire.inscriptions.espace-famille', [
            'connecte' => $payeurs !== null,
            'enAttente' => $payeurs === null ? $this->emailEnAttente() : null,
            'payeurs' => $payeurs ?? collect(),
            'libelleCours' => fn (Inscription $inscription) => $liste->libelleCours($inscription),
            'listePays' => collect(Indicatifs::liste())->map(fn (array $pays) => $pays['nom'])->all(),
        ]);
    }

    /**
     * Représentants légaux auxquels la personne a accès (null si pas connecté·e ou accès expiré), avec leurs
     * gymnastes et inscriptions : actives, et annulées ou démissions depuis moins d'un an.
     *
     * @return Collection<int, Payeur>|null
     */
    private function payeurs(): ?Collection
    {
        $acces = session(self::CLE_SESSION.'.acces');

        if (! is_array($acces) || now()->timestamp - ($acces['debut'] ?? 0) > self::DUREE_ACCES_MINUTES * 60) {
            return null;
        }

        return Payeur::whereKey($acces['payeurs'] ?? [])->orderBy('id')->with(['participants' => fn ($q) => $q->orderBy('date_naissance'),
            'participants.inscriptions' => fn ($q) => $q->where(fn ($q) => $q
                ->whereIn('statut', Inscription::STATUTS_ACTIFS)
                // Annulées et démissions : seulement depuis moins d'un an (date prise dans l'historique du statut).
                ->orWhere(fn ($q) => $q->whereIn('statut', Inscription::STATUTS_TERMINES)->whereHas('historique', fn ($h) => $h
                    ->where('champ', 'statut')->whereColumn('historique_inscriptions.apres', 'inscriptions.statut')
                    ->where('created_at', '>=', now()->subYear()))))
                ->with('cours.groupe', 'cours.sessions')->orderByDesc('date_inscription')])->get();
    }

    private function inscriptionDeLaFamille(int $id): Inscription
    {
        return $this->payeurs()?->flatMap->participants->flatMap->inscriptions->firstWhere('id', $id) ?? abort(403);
    }

    private function participant(int $id): Participant
    {
        return $this->payeurs()?->flatMap->participants->firstWhere('id', $id) ?? abort(403);
    }

    /**
     * @return Collection<int, Payeur>
     */
    private static function payeursDeLEmail(string $email): Collection
    {
        return Payeur::whereRaw('LOWER(email) = ?', [$email])->whereHas('participants.inscriptions')->get();
    }

    private function envoyerCode(): void
    {
        if (self::payeursDeLEmail($this->email)->isEmpty()) {
            return;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put(self::cleCode($this->email), ['hash' => Hash::make($code), 'essais' => 0], now()->addMinutes(self::VALIDITE_CODE_MINUTES));
        Mail::to($this->email)->send(new CodeFamille($code));
    }

    private static function cleCode(string $email): string
    {
        return 'famille-code:'.sha1($email);
    }

    private function emailEnAttente(): ?string
    {
        $attente = session(self::CLE_SESSION.'.attente');

        return is_array($attente) && now()->timestamp - ($attente['debut'] ?? 0) <= self::VALIDITE_CODE_MINUTES * 60 ? $attente['email'] : null;
    }

    private function recommencer(): void
    {
        session()->forget(self::CLE_SESSION.'.attente');
        $this->reset('code');
        $this->info = 'Votre demande a expiré. Indiquez à nouveau votre adresse e-mail.';
    }

    private function ouvrir(string $edition): void
    {
        $this->edition = $edition;
        $this->depart = null;
        $this->info = null;
        $this->resetErrorBag();
    }

    private function fermer(string $message): void
    {
        $this->reset('edition', 'donnees');
        $this->info = $message;
    }

    /**
     * @param  array<string, mixed>  $regles
     * @return array<string, string|null>
     */
    private function valider(array $regles): array
    {
        $prefixees = collect($regles)->mapWithKeys(fn ($regle, $champ) => ['donnees.'.$champ => $regle])->all();
        $noms = ['prenom' => 'prénom', 'nom' => 'nom', 'date_naissance' => 'date de naissance', 'rue' => 'rue', 'npa' => 'NPA',
            'localite' => 'localité', 'mobile' => 'mobile', 'email' => 'e-mail', 'sexe' => 'sexe', 'nationalite' => 'nationalité',
            'langue_maternelle' => 'langue maternelle', 'droit_image' => 'photos', 'autorisation_soins' => 'soins', 'avs' => 'n° AVS'];

        return Validator::make(['donnees' => $this->donnees], $prefixees, [],
            collect($noms)->mapWithKeys(fn ($nom, $champ) => ['donnees.'.$champ => $nom])->all())->validate()['donnees'];
    }

    private function texte(?string $valeur): ?string
    {
        return ($valeur = trim((string) $valeur)) === '' ? null : $valeur;
    }
}
