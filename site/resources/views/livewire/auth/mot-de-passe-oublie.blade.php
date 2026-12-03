<div class="carte carte--etroite">
    <h1>Mot de passe oublié</h1>

    @if ($envoye)
        <div class="alerte alerte--succes" role="status">
            Si un compte existe pour ce login, un e-mail avec un lien pour choisir un nouveau mot de passe vient d'être envoyé.
            Le lien est valable 60 minutes. Pensez à regarder dans vos courriers indésirables (spam).
        </div>
        <p><a href="{{ route('login') }}">Retour à la connexion</a></p>
    @else
        <p>Indiquez votre login : nous vous enverrons un lien pour choisir un nouveau mot de passe.</p>

        <form wire:submit="envoyerLien" novalidate>
            <x-champ nom="login" libelle="Login" autocomplete="username" autofocus aide="Par exemple prenom.nom (votre e-mail société complet fonctionne aussi)." />

            <div class="actions">
                <button type="submit" class="bouton">Envoyer le lien</button>
                <a href="{{ route('login') }}" class="bouton bouton--secondaire">Annuler</a>
            </div>
        </form>
    @endif
</div>
