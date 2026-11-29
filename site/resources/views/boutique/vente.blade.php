{{-- Page d'une vente en ligne (ex. vidéo du spectacle) : texte, prix, formulaire de commande, paiement d'avance. --}}
@extends('layouts.app')

@section('titre', $vente->titre)

@section('contenu')
    <header class="groupes-entete">
        <h1>{{ $vente->titre }}</h1>
        <p>{{ $vente->prixFormate() }} — paiement d’avance en ligne (TWINT, carte de crédit…)</p>
    </header>

    @unless ($vente->ouverte)
        <div class="alerte alerte--erreur" role="status">Aperçu pour le comité : cette vente n’est pas encore ouverte au public.</div>
    @endunless

    @if ($annule)
        <div class="alerte alerte--erreur" role="status">Le paiement a été annulé : votre commande n’est pas enregistrée. Vous pouvez recommencer ci-dessous.</div>
    @endif

    <div class="groupe-page">
        <div class="groupe-page__principal">
            @if ($vente->description || $vente->photo)
                <div class="carte">
                    @if ($vente->description)
                        <div class="texte-riche">{!! $vente->description !!}</div>
                    @endif
                    @if ($vente->photo)
                        <img class="boutique-photo" src="{{ $vente->urlPhoto() }}" alt="{{ $vente->titre }}">
                    @endif
                </div>
            @endif
        </div>

        <aside class="groupe-page__cote">
            @if ($vente->estOuverte())
                <livewire:boutique.formulaire-commande :vente-id="$vente->id" />
            @else
                <div class="carte">
                    <h2>Commandes fermées</h2>
                    <p class="discret">Les commandes ne sont pas ouvertes pour le moment.</p>
                </div>
            @endif
        </aside>
    </div>
@endsection