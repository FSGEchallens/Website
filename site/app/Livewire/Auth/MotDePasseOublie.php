<?php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Demande d'un lien de réinitialisation. Le message est toujours le même,
 * que le compte existe ou non, pour ne pas révéler qui est membre.
 */
#[Title('Mot de passe oublié')]
class MotDePasseOublie extends Component
{
    /** Login, ou e-mail société complet. */
    public string $login = '';

    public bool $envoye = false;

    public function envoyerLien(): void
    {
        $this->validate(['login' => ['required', 'string', 'max:255']], attributes: ['login' => 'login']);

        $cleLimite = 'mot-de-passe-oublie:'.request()->ip();

        if (! RateLimiter::tooManyAttempts($cleLimite, 5)) {
            RateLimiter::hit($cleLimite, 15 * 60);
            $user = User::parLogin($this->login);

            if ($user !== null) {
                Password::broker('users')->sendResetLink(['login' => $user->login]);
            }
        }

        $this->envoye = true;
    }

    public function render(): View
    {
        return view('livewire.auth.mot-de-passe-oublie');
    }
}
