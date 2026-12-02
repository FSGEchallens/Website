{{-- Bouton (ou lien avec « href ») sous forme d'icône, avec infobulle et libellé pour les lecteurs d'écran.
     Ex. <x-bouton-icone icone="crayon" titre="Modifier" wire:click="modifier(3)" />,
         <x-bouton-icone icone="croix" titre="Supprimer" danger wire:click="supprimer(3)" wire:confirm="Supprimer ?" />. --}}
@props(['icone', 'titre', 'danger' => false, 'href' => null, 'taille' => 16])

@php
    $classes = 'bouton-icone bouton-icone--action'.($danger ? ' bouton-icone--danger' : '');
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }} title="{{ $titre }}" aria-label="{{ $titre }}">
        <x-icone :nom="$icone" :taille="$taille" />
    </a>
@else
    <button type="button" {{ $attributes->merge(['class' => $classes]) }} title="{{ $titre }}" aria-label="{{ $titre }}">
        <x-icone :nom="$icone" :taille="$taille" />
    </button>
@endif
