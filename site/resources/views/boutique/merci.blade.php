{{-- Retour après le paiement Stripe. --}}
@extends('layouts.app')

@section('titre', 'Votre commande')

@section('contenu')
    <section class="carte boutique-merci">
        @if ($commande->estPayee())
            <h1>Merci pour votre commande !</h1>
            <p>Votre paiement de <strong>{{ \App\Models\Vente::formaterMontant((float) $commande->montant) }}</strong> a bien été reçu.</p>
            <p>Une confirmation a été envoyée à <strong>{{ $commande->email }}</strong>. Vous recevrez le lien de « {{ $commande->vente->titre }} » par e-mail dès qu’il sera disponible.</p>
        @else
            <h1>Paiement en cours de confirmation</h1>
            <p>Nous attendons la confirmation de votre paiement. Vous recevrez un e-mail à <strong>{{ $commande->email }}</strong> dès qu’il sera confirmé.</p>
            <p class="discret">Si vous avez annulé le paiement, la commande n’est pas enregistrée : vous pouvez <a href="{{ route('boutique.vente', $commande->vente->slug) }}">recommencer</a>.</p>
        @endif
        <p class="discret">Référence de la commande : {{ $commande->reference }}</p>
        <p><a class="bouton" href="{{ route('accueil') }}">Retour à l’accueil</a></p>
    </section>
@endsection