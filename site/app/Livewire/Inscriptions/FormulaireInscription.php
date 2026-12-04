<?php

namespace App\Livewire\Inscriptions;

use App\Livewire\Site\DocumentConditions;
use App\Mail\ConfirmationInscription;
use App\Mail\NouvelleInscription;
use App\Models\Cours;
use App\Models\Groupe;
use App\Models\Inscription;
use App\Models\Participant;
use App\Models\Payeur;
use App\Models\Salle;
use App\Rules\NumeroAvs;
use App\Services\Altcha;
use App\Support\Indicatifs;
use App\Support\NumeroMobile;
use App\Support\TraitementImage;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Formulaire public d'inscription à un cours (reprend celui de l'ancien site), enregistré dans les tables
 * payeurs / participants / inscriptions avec le statut « Nouvelle ».
 *
 * Règles selon la catégorie du groupe :
 * - parents-enfants : l'enfant + un parent (représentant légal), sans n° AVS ;
 * - jeunesse : l'enfant + son représentant légal, n° AVS obligatoire (subventions J+S) ;
 * - adulte (dès 16 ans) : la personne elle-même si elle a 18 ans ou plus, sinon avec son représentant légal ;
 *   n° AVS facultatif.
 *
 * Anti-spam sans service externe : captcha ALTCHA (à usage unique), champ piège, délai minimal, 5 envois
 * par 10 minutes et par adresse IP. Après l'envoi : e-mail de confirmation au représentant (ou à l'adulte) et
 * information aux moniteurs responsables du cours (sans n° AVS).
 *
 * Un représentant déjà connu (même e-mail, prénom et nom) est réutilisé, sans écraser ses coordonnées
 * (le formulaire est public) : seuls les champs vides sont complétés.
 */
#[Title('Inscription')]
class FormulaireInscription extends Component
{
    use WithFileUploads;

    public const DELAI_MINIMUM_SECONDES = 3;

    public const ENVOIS_MAX = 5;

    public const MAJORITE = 18;

    public string $groupe_id = '';

    public string $cours_id = '';

    // Gymnaste
    public string $g_prenom = '';

    public string $g_nom = '';

    public string $g_naissance = '';

    public string $g_avs = '';

    /** Sexe, nationalité et langue maternelle : demandés par Jeunesse+Sport (pas pour le parents-enfants). */
    public string $g_sexe = '';

    public string $g_nationalite = 'CH';

    public string $g_langue = 'FR';

    public string $g_mobile = '';

    public string $g_mobile_pays = 'CH';

    public string $g_email = '';

    public string $g_droit_image = '';

    public string $g_soins = '';

    public bool $g_etudiant = false;

    /** Photo ou PDF de la carte d'apprenti·e / étudiant·e (obligatoire si la case est cochée). */
    public ?TemporaryUploadedFile $g_carte = null;

    // Représentant légal, ou coordonnées de l'adulte inscrit lui-même
    public string $r_prenom = '';

    public string $r_nom = '';

    public string $r_naissance = '';

    public string $r_mobile = '';

    public string $r_mobile_pays = 'CH';

    public string $r_email = '';

    /** L'e-mail saisi une 2e fois, contre les fautes de frappe (sans tenir compte des majuscules). */
    public string $r_email_confirmation = '';

    public string $r_rue = '';

    public string $r_numero = '';

    public string $r_npa = '';

    public string $r_localite = '';

    public string $r_pays = 'CH';

    public string $remarque = '';

    public bool $conditions = false;

    public bool $benevolat = false;

    /** Champ piège : invisible pour les humains, rempli par les robots. */
    public string $site_web = '';

    /** Réponse du captcha ALTCHA. */
    public string $altcha = '';

    /** Récapitulatif affiché après l'envoi. */
    public ?array $envoi = null;

    public function mount(): void
    {
        $slug = (string) request()->query('groupe', '');
        $groupe = $slug !== '' ? $this->groupes()->firstWhere('slug', $slug) : null;

        if ($groupe !== null) {
            $this->groupe_id = (string) $groupe->id;
            $this->choisirCoursUnique();
        }

        session()->put('inscription.debut', now()->timestamp);
    }

    public function updatedGroupeId(): void
    {
        $this->cours_id = '';
        $this->choisirCoursUnique();
        $this->resetValidation(['groupe_id', 'cours_id']);
    }

    public function envoyer(Altcha $captcha): void
    {
        $this->resetValidation();
        $groupe = $this->groupe();
        $categorie = $groupe?->categorie;
        $soi = $this->estAdulteSeul();
        $avecAvs = $categorie !== 'parents-enfants';

        $regles = [
            'groupe_id' => ['required', Rule::in($this->groupes()->pluck('id')->map(fn ($id) => (string) $id)->all())],
            'cours_id' => ['required', Rule::in($this->coursDuGroupe()->pluck('id')->map(fn ($id) => (string) $id)->all())],
            'g_prenom' => ['required', 'string', 'max:50', 'not_regex:/[<>\r\n]/'],
            'g_nom' => ['required', 'string', 'max:50', 'not_regex:/[<>\r\n]/'],
            'g_naissance' => ['required', 'date', 'before:today', 'after:'.now()->subYears(100)->toDateString()],
            'g_avs' => $categorie === 'jeunesse' ? ['required', new NumeroAvs] : ($avecAvs ? ['nullable', new NumeroAvs] : ['nullable']),
            'g_sexe' => $avecAvs ? ['required', Rule::in(array_keys(Participant::SEXES))] : ['nullable'],
            'g_nationalite' => $avecAvs ? ['required', Rule::in(array_keys(Participant::NATIONALITES))] : ['nullable'],
            'g_langue' => $avecAvs ? ['required', Rule::in(array_keys(Participant::LANGUES))] : ['nullable'],
            'g_mobile' => ['nullable', 'string', 'max:30'],
            'g_mobile_pays' => ['required', Rule::in(array_keys(Indicatifs::liste()))],
            'g_email' => ['nullable', 'email', 'max:255'],
            'g_droit_image' => ['required', Rule::in(['oui', 'non'])],
            'g_soins' => $soi ? ['nullable'] : ['required', Rule::in(['oui', 'non'])],
            'g_carte' => $soi && $this->g_etudiant
                ? ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp', 'mimetypes:application/pdf,image/jpeg,image/png,image/webp']
                : ['nullable'],
            'r_prenom' => $soi ? ['nullable'] : ['required', 'string', 'max:100', 'not_regex:/[<>\r\n]/'],
            'r_nom' => $soi ? ['nullable'] : ['required', 'string', 'max:100', 'not_regex:/[<>\r\n]/'],
            'r_naissance' => ['nullable', 'date', 'before:today', 'after:'.now()->subYears(110)->toDateString()],
            'r_mobile' => ['required', 'string', 'max:30'],
            'r_mobile_pays' => ['required', Rule::in(array_keys(Indicatifs::liste()))],
            'r_email' => ['required', 'email', 'max:255'],
            'r_email_confirmation' => ['required', function (string $attribut, mixed $valeur, \Closure $echec): void {
                if (mb_strtolower(trim((string) $valeur)) !== mb_strtolower(trim($this->r_email))) {
                    $echec('Les deux adresses e-mail ne sont pas identiques. Vérifiez-les.');
                }
            }],
            'r_rue' => ['required', 'string', 'max:60'],
            'r_numero' => ['nullable', 'string', 'max:10'],
            'r_npa' => ['required', 'string', 'max:10'],
            'r_localite' => ['required', 'string', 'max:40'],
            'r_pays' => ['required', Rule::in(array_keys(Indicatifs::liste()))],
            'remarque' => ['nullable', 'string', 'max:1000'],
            'conditions' => ['accepted'],
            'benevolat' => ['accepted'],
            'altcha' => ['required', 'string', 'max:2000'],
        ];

        $this->validate($regles, [
            'groupe_id.required' => 'Choisissez un groupe.',
            'cours_id.required' => 'Choisissez un cours.',
            'cours_id.in' => 'Choisissez un cours de la liste.',
            'g_avs.required' => 'Le n° AVS est obligatoire pour ce cours (subventions Jeunesse+Sport). Il figure sur la carte d’assurance maladie.',
            'g_droit_image.required' => 'Indiquez si les photos sont autorisées.',
            'g_sexe.required' => 'Indiquez le sexe.',
            'g_soins.required' => 'Indiquez si les soins sont autorisés.',
            'r_email_confirmation.required' => 'Saisissez une deuxième fois votre adresse e-mail.',
            'g_carte.required' => 'Ajoutez une photo (ou un PDF) de votre carte d’apprenti·e ou d’étudiant·e.',
            'g_carte.mimes' => 'La carte doit être une photo (JPG, PNG, WebP) ou un PDF.',
            'g_carte.mimetypes' => 'La carte doit être une photo (JPG, PNG, WebP) ou un PDF.',
            'g_carte.max' => 'La carte ne doit pas dépasser 10 Mo.',
            'conditions.accepted' => 'Vous devez accepter les conditions générales.',
            'benevolat.accepted' => 'Merci de prendre connaissance de l’engagement bénévole.',
            'altcha.required' => 'Cochez la case « Je ne suis pas un robot » et attendez qu’elle affiche « Vérifié ».',
        ], [
            'g_prenom' => 'prénom', 'g_nom' => 'nom', 'g_naissance' => 'date de naissance', 'g_email' => 'e-mail',
            'r_prenom' => 'prénom', 'r_nom' => 'nom', 'r_naissance' => 'date de naissance', 'r_mobile' => 'mobile',
            'r_email' => 'e-mail', 'r_rue' => 'rue', 'r_npa' => 'NPA', 'r_localite' => 'localité', 'r_pays' => 'pays', 'g_nationalite' => 'nationalité', 'g_langue' => 'langue maternelle', 'remarque' => 'message',
        ]);

        $mobileRepresentant = NumeroMobile::normaliser($this->r_mobile, $this->r_mobile_pays)
            ?? throw ValidationException::withMessages(['r_mobile' => 'Ce numéro de mobile n’est pas valable. Vérifiez le pays choisi et le nombre de chiffres.']);
        $mobileGymnaste = $this->g_mobile === '' ? null : (NumeroMobile::normaliser($this->g_mobile, $this->g_mobile_pays)
            ?? throw ValidationException::withMessages(['g_mobile' => 'Ce numéro de mobile n’est pas valable. Vérifiez le pays choisi et le nombre de chiffres.']));

        // Robot : le champ piège est rempli. On fait comme si tout s'était bien passé, sans rien enregistrer.
        if ($this->site_web !== '') {
            $this->envoi = ['email' => $this->r_email, 'prenom' => $this->g_prenom, 'cours' => ''];

            return;
        }

        if (now()->timestamp - (int) session('inscription.debut', 0) < self::DELAI_MINIMUM_SECONDES) {
            throw ValidationException::withMessages(['altcha' => 'Envoi trop rapide. Patientez quelques secondes puis réessayez.']);
        }

        if (! $captcha->verifier($this->altcha)) {
            $this->reset('altcha');
            $this->dispatch('altcha-reinitialiser');

            throw ValidationException::withMessages(['altcha' => 'La vérification « Je ne suis pas un robot » a échoué ou a expiré. Cochez à nouveau la case.']);
        }

        $cleLimite = 'inscription:'.request()->ip();

        if (RateLimiter::tooManyAttempts($cleLimite, self::ENVOIS_MAX)) {
            $minutes = (int) ceil(RateLimiter::availableIn($cleLimite) / 60);

            throw ValidationException::withMessages(['altcha' => "Vous avez déjà envoyé plusieurs inscriptions. Réessayez dans {$minutes} minute(s)."]);
        }

        $cours = $this->coursDuGroupe()->firstWhere('id', (int) $this->cours_id);
        $inscription = DB::transaction(fn () => $this->enregistrer($cours, $soi, $avecAvs, $mobileRepresentant, $mobileGymnaste));

        RateLimiter::hit($cleLimite, 10 * 60);
        $captcha->verifier($this->altcha, consommer: true);
        $this->envoyerEmails($inscription);

        $this->envoi = [
            'email' => $inscription->participant->payeur->email,
            'prenom' => $inscription->participant->prenom,
            'cours' => $this->libelleCours($cours),
        ];
    }

    /**
     * Inscrire une autre personne (frère, sœur…) : les coordonnées du représentant légal sont gardées.
     */
    public function nouvelleInscription(): void
    {
        $this->reset('cours_id', 'g_prenom', 'g_avs', 'g_sexe', 'g_nationalite', 'g_langue', 'g_mobile', 'g_mobile_pays', 'g_email', 'g_naissance', 'g_droit_image', 'g_soins', 'g_etudiant', 'g_carte',
            'remarque', 'conditions', 'benevolat', 'site_web', 'altcha', 'envoi');
        $this->resetValidation();
        session()->put('inscription.debut', now()->timestamp);
    }

    public function render(): View
    {
        $groupe = $this->groupe();

        return view('livewire.inscriptions.formulaire-inscription', [
            'groupes' => $this->groupes(),
            'groupe' => $groupe,
            'cours' => $this->coursDuGroupe(),
            'libelleCours' => fn (Cours $cours) => $this->libelleCours($cours),
            'adulteSeul' => $this->estAdulteSeul(),
            // Version du PDF des conditions générales (date de mise en ligne), pour le lien ; null s'il n'y en a pas.
            'conditionsPdf' => DocumentConditions::existe() ? Storage::disk(DocumentConditions::DISQUE)->lastModified(DocumentConditions::CHEMIN) : null,
            'mineurCoursAdulte' => $groupe?->categorie === 'adulte' && ! $this->estAdulteSeul() && $this->age() !== null,
        ]);
    }

    /**
     * L'adulte s'inscrit lui-même : cours adulte et 18 ans ou plus (date de naissance saisie).
     */
    private function estAdulteSeul(): bool
    {
        $age = $this->age();

        return $this->groupe()?->categorie === 'adulte' && ($age === null || $age >= self::MAJORITE);
    }

    private function age(): ?int
    {
        try {
            return $this->g_naissance === '' ? null : Carbon::parse($this->g_naissance)->age;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return Collection<int, Groupe>
     */
    private function groupes(): Collection
    {
        return once(fn () => Groupe::where('visible', true)
            ->whereHas('cours', fn ($q) => $q->where('actif', true))
            ->dansLOrdre()->get());
    }

    private function groupe(): ?Groupe
    {
        return $this->groupe_id === '' ? null : $this->groupes()->firstWhere('id', (int) $this->groupe_id);
    }

    /**
     * @return Collection<int, Cours>
     */
    private function coursDuGroupe(): Collection
    {
        $groupe = $this->groupe();

        return $groupe === null ? collect() : $groupe->cours()->where('actif', true)->with('sessions')->get();
    }

    private function choisirCoursUnique(): void
    {
        $cours = $this->coursDuGroupe();

        if ($cours->count() === 1) {
            $this->cours_id = (string) $cours->first()->id;
        }
    }

    /**
     * Jour, horaire et bâtiment : « Mardi 17:45–18:45 (Echallens, Court-Champ 3-4) » ; pour un cours à
     * sessions, les sessions jointes par « + ». Page publique : pas d'acronyme (usage interne), pas de remarque (ex. COMPLET).
     */
    private function libelleCours(?Cours $cours): string
    {
        if ($cours === null) {
            return '';
        }

        $salles = once(fn () => Salle::with('batiment')->get());
        $avecSalle = fn (?string $horaire, array $idsSalles) => $horaire === null ? null
            : $horaire.(($lieu = collect($idsSalles)->map(fn ($id) => $salles->firstWhere('id', $id)?->batiment?->nom)->filter()->unique()->implode(' / ')) ? ' ('.$lieu.')' : '');

        $libelle = $cours->sessions->isNotEmpty()
            ? $cours->sessions->map(fn ($session) => $avecSalle($session->libelleHoraire(), $session->idsSalles() ?: $cours->idsSalles()))->filter()->implode(' + ')
            : $avecSalle($cours->libelleHoraire(), $cours->idsSalles());

        return $libelle ?: ($cours->nom ?: 'Horaire à venir');
    }

    private function enregistrer(Cours $cours, bool $soi, bool $avecAvs, string $mobileRepresentant, ?string $mobileGymnaste): Inscription
    {
        $texte = fn (string $valeur) => ($valeur = trim($valeur)) === '' ? null : $valeur;
        $email = mb_strtolower(trim($this->r_email));
        $prenomR = $soi ? $this->g_prenom : $this->r_prenom;
        $nomR = $soi ? $this->g_nom : $this->r_nom;

        $coordonnees = [
            'mobile' => $mobileRepresentant, 'email' => $email,
            'rue' => $texte($this->r_rue), 'numero' => $texte($this->r_numero), 'npa' => $texte($this->r_npa),
            'localite' => $texte($this->r_localite), 'pays' => $this->r_pays,
            'date_naissance' => $soi ? $this->g_naissance : $texte($this->r_naissance),
        ];

        $payeur = Payeur::where('email', $email)->where('prenom', trim($prenomR))->where('nom', trim($nomR))->first();

        if ($payeur === null) {
            $payeur = Payeur::create(['prenom' => trim($prenomR), 'nom' => trim($nomR)] + $coordonnees);
        } else {
            // Formulaire public : on complète seulement ce qui manque, sans écraser les coordonnées connues.
            $payeur->fill(array_filter($coordonnees, fn ($valeur, $champ) => $valeur !== null && blank($payeur->getAttribute($champ)), ARRAY_FILTER_USE_BOTH))->save();
        }

        $details = [
            'avs' => $avecAvs && trim($this->g_avs) !== '' ? NumeroAvs::formater($this->g_avs) : null,
            'sexe' => $avecAvs ? $this->g_sexe : null,
            'nationalite' => $avecAvs ? $this->g_nationalite : null,
            'langue_maternelle' => $avecAvs ? $this->g_langue : null,
            'mobile' => $soi ? null : $mobileGymnaste,
            'email' => $soi ? null : $texte(mb_strtolower($this->g_email)),
            'droit_image' => $this->g_droit_image === 'oui',
            'autorisation_soins' => $soi ? null : $this->g_soins === 'oui',
            'etudiant' => $soi ? $this->g_etudiant : null,
        ];

        $participant = Participant::where('payeur_id', $payeur->id)->where('prenom', trim($this->g_prenom))
            ->where('nom', trim($this->g_nom))->whereDate('date_naissance', $this->g_naissance)->first();

        if ($participant === null) {
            $participant = Participant::create([
                'payeur_id' => $payeur->id, 'est_le_payeur' => $soi, 'prenom' => trim($this->g_prenom), 'nom' => trim($this->g_nom),
                'date_naissance' => $this->g_naissance,
            ] + $details);
        } else {
            // Autorisations : le dernier choix compte. Autres champs : complétés s'ils manquent.
            $participant->fill(['droit_image' => $details['droit_image'], 'autorisation_soins' => $details['autorisation_soins'] ?? $participant->autorisation_soins]
                + array_filter($details, fn ($valeur, $champ) => $valeur !== null && blank($participant->getAttribute($champ)), ARRAY_FILTER_USE_BOTH))->save();
        }

        if ($soi && $this->g_etudiant && $this->g_carte !== null) {
            $this->enregistrerCarte($participant);
        }

        $deja = $participant->inscriptions()->where('cours_id', $cours->id)->whereIn('statut', Inscription::STATUTS_ACTIFS)->exists();

        if ($deja) {
            throw ValidationException::withMessages(['cours_id' => $participant->prenom.' est déjà inscrit·e à ce cours. Pour une question, utilisez la page Contact.']);
        }

        return Inscription::create([
            'participant_id' => $participant->id,
            'cours_id' => $cours->id,
            'statut' => 'nouvelle',
            'a_facturer' => 'non',
            'date_inscription' => now(),
            'remarque' => $texte($this->remarque),
            'conditions_acceptees' => true,
            'benevolat_accepte' => true,
        ])->load('participant.payeur', 'cours.groupe', 'cours.sessions');
    }

    /**
     * Carte d'apprenti·e / étudiant·e : image réduite (2000 px) et réencodée en JPEG sans EXIF/GPS ; PDF contrôlé
     * (« %PDF- ») et gardé tel quel. Une ancienne carte est archivée au journal puis remplacée.
     */
    private function enregistrerCarte(Participant $participant): void
    {
        $source = $this->g_carte->getRealPath();
        $estPdf = str_starts_with((string) file_get_contents($source, false, null, 0, 5), '%PDF-');

        if (strtolower($this->g_carte->getClientOriginalExtension()) === 'pdf' && ! $estPdf) {
            throw ValidationException::withMessages(['g_carte' => 'Ce fichier n’est pas un PDF valide.']);
        }

        $contenu = $estPdf ? (string) file_get_contents($source) : TraitementImage::versJpeg($source, 2000, 'g_carte', 85);
        $chemin = Participant::DOSSIER_CARTES.'/'.$participant->id.'-'.Str::random(20).($estPdf ? '.pdf' : '.jpg');
        $disque = Storage::disk(Participant::DISQUE_CARTES);
        $ancien = $participant->carte_etudiant;

        if ($ancien && $disque->exists($ancien)) {
            $participant->archiverFichier('carte_etudiant', Participant::DISQUE_CARTES, $ancien);
            $disque->delete($ancien);
        }

        $disque->put($chemin, $contenu);
        $participant->update(['carte_etudiant' => $chemin, 'etudiant' => true]);
    }

    private function envoyerEmails(Inscription $inscription): void
    {
        $libelle = $this->libelleCours($inscription->cours);

        Mail::to($inscription->participant->payeur->email)->send(new ConfirmationInscription($inscription, $libelle));

        // Un e-mail par moniteur responsable : les adresses privées ne sont jamais montrées aux autres.
        foreach ($inscription->adressesMoniteursResponsables() as $adresse) {
            Mail::to($adresse)->send(new NouvelleInscription($inscription, $libelle));
        }
    }
}
