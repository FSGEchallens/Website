<?php

namespace App\Livewire\Site;

use App\Mail\MessageContact;
use App\Services\Altcha;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Formulaire de contact, protégé contre le spam SANS service externe :
 * - captcha ALTCHA (« Je ne suis pas un robot », petit calcul fait par le navigateur), à usage unique ;
 * - champ piège invisible (rempli par les robots) ;
 * - délai minimal avant l'envoi (les robots envoient instantanément) ;
 * - limite d'envois par adresse IP ;
 * - refus des messages contenant beaucoup de liens.
 */
class FormulaireContact extends Component
{
    public const DELAI_MINIMUM_SECONDES = 3;

    public const ENVOIS_MAX = 3;

    public const LIENS_MAX = 2;

    public string $prenom = '';

    public string $nom = '';

    public string $email = '';

    public string $sujet = '';

    public string $message = '';

    /** Champ piège : invisible pour les humains, rempli par les robots. */
    public string $site_web = '';

    /** Réponse du captcha ALTCHA (remplie par le widget une fois la vérification faite). */
    public string $altcha = '';

    public bool $envoye = false;

    public function mount(): void
    {
        session()->put('contact.debut', now()->timestamp);
    }

    public function envoyer(Altcha $captcha): void
    {
        $this->validate([
            'prenom' => ['required', 'string', 'max:80', 'not_regex:/[\r\n<>]/'],
            'nom' => ['required', 'string', 'max:80', 'not_regex:/[\r\n<>]/'],
            'email' => ['required', 'email', 'max:255'],
            'sujet' => ['required', 'string', 'max:150', 'not_regex:/[\r\n]/'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'altcha' => ['required', 'string', 'max:2000'],
        ], [
            'altcha.required' => 'Cochez la case « Je ne suis pas un robot » et attendez qu’elle affiche « Vérifié ».',
            'prenom.not_regex' => 'Le prénom contient des caractères non autorisés.',
            'nom.not_regex' => 'Le nom contient des caractères non autorisés.',
            'sujet.not_regex' => 'Le sujet ne doit tenir que sur une ligne.',
            'message.min' => 'Le message est trop court.',
        ], [
            'prenom' => 'prénom', 'email' => 'adresse e-mail', 'sujet' => 'sujet', 'message' => 'message',
        ]);

        // Robot : le champ piège est rempli. On fait comme si tout s'était bien passé, sans rien envoyer.
        if ($this->site_web !== '') {
            $this->terminer();

            return;
        }

        if (now()->timestamp - (int) session('contact.debut', 0) < self::DELAI_MINIMUM_SECONDES) {
            throw ValidationException::withMessages(['message' => 'Envoi trop rapide. Patientez quelques secondes puis réessayez.']);
        }

        if (! $captcha->verifier($this->altcha)) {
            $this->reset('altcha');
            $this->dispatch('altcha-reinitialiser');

            throw ValidationException::withMessages(['altcha' => 'La vérification « Je ne suis pas un robot » a échoué ou a expiré. Cochez à nouveau la case.']);
        }

        if (preg_match_all('#(https?://|www\.)#i', $this->message) > self::LIENS_MAX) {
            throw ValidationException::withMessages(['message' => 'Votre message contient trop de liens. Retirez-en quelques-uns.']);
        }

        $cleLimite = 'contact:'.request()->ip();

        if (RateLimiter::tooManyAttempts($cleLimite, self::ENVOIS_MAX)) {
            $minutes = (int) ceil(RateLimiter::availableIn($cleLimite) / 60);

            throw ValidationException::withMessages(['message' => "Vous avez déjà envoyé plusieurs messages. Réessayez dans {$minutes} minute(s)."]);
        }

        RateLimiter::hit($cleLimite, 10 * 60);

        // La solution du captcha ne pourra plus resservir.
        $captcha->verifier($this->altcha, consommer: true);

        Mail::to($this->destinataire())->send(new MessageContact([
            'prenom' => trim($this->prenom),
            'nom' => trim($this->nom),
            'email' => trim($this->email),
            'sujet' => trim($this->sujet),
            'message' => trim($this->message),
            'contexte' => $this->contexteMessage(),
        ]));

        $this->terminer();
    }

    /**
     * Adresse qui reçoit le message (jamais affichée sur le site).
     */
    protected function destinataire(): string
    {
        return (string) config('site.email_contact');
    }

    /**
     * Précision ajoutée en tête de l'e-mail (ex. « Message pour … depuis la page du groupe … »).
     */
    protected function contexteMessage(): ?string
    {
        return null;
    }

    public function nouveauMessage(): void
    {
        $this->envoye = false;
        session()->put('contact.debut', now()->timestamp);
    }

    protected function terminer(): void
    {
        $this->reset('prenom', 'nom', 'email', 'sujet', 'message', 'site_web', 'altcha');
        $this->resetErrorBag();
        $this->envoye = true;
        session()->forget('contact.debut');
    }

    public function render(): View
    {
        return view('livewire.site.formulaire-contact');
    }
}
