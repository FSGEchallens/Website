<?php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as RegleMotDePasse;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Choix d'un nouveau mot de passe depuis le lien reçu par e-mail
 * (mot de passe oublié ou invitation d'un nouveau membre).
 */
class NouveauMotDePasse extends Component
{
    #[Locked]
    public string $token = '';

    #[Locked]
    public bool $invitation = false;

    /** Vient du lien reçu par e-mail : non modifiable. */
    #[Locked]
    public string $login = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token, bool $invitation = false): void
    {
        $this->token = $token;
        $this->invitation = $invitation || request()->routeIs('bienvenue');
        // Les anciens liens contenaient l'e-mail société : on retrouve le login correspondant.
        $saisie = (string) (request()->query('login') ?? request()->query('email', ''));
        $this->login = str_contains($saisie, '@') ? (string) User::parLogin($saisie)?->login : mb_strtolower(trim($saisie));
    }

    public function enregistrer(): void
    {
        if ($this->login === '') {
            throw ValidationException::withMessages([
                'password' => 'Ce lien est incomplet. Ouvrez-le à nouveau depuis l\'e-mail reçu, ou demandez un nouveau lien avec « Mot de passe oublié ».',
            ]);
        }

        $this->validate([
            'password' => ['required', RegleMotDePasse::defaults()],
            'password_confirmation' => ['required', 'same:password'],
        ], [
            'password_confirmation.required' => 'Veuillez confirmer le mot de passe.',
            'password_confirmation.same' => 'Les deux mots de passe ne sont pas identiques.',
        ], ['password' => 'mot de passe']);

        $statut = Password::broker($this->invitation ? 'invitations' : 'users')->reset(
            [
                'login' => $this->login,
                'password' => $this->password,
                'token' => $this->token,
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            },
        );

        if ($statut !== Password::PASSWORD_RESET) {
            $this->reset('password', 'password_confirmation');

            throw ValidationException::withMessages([
                'password' => 'Ce lien n\'est plus valable ou ne correspond pas à ce login. Demandez un nouveau lien avec « Mot de passe oublié ».',
            ]);
        }

        session()->flash('message', 'Votre mot de passe a été enregistré. Vous pouvez maintenant vous connecter.');

        $this->redirectRoute('login');
    }

    public function render(): View
    {
        return view('livewire.auth.nouveau-mot-de-passe')
            ->title($this->invitation ? 'Bienvenue' : 'Nouveau mot de passe');
    }
}
