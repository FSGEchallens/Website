{{-- Page « Le comité » : le comité officiel (5 fonctions des statuts), puis les commissions. --}}
@extends('layouts.app')

@section('titre', 'Le comité')

@section('contenu')
    <div class="barre">
        <h1>Le comité</h1>
        @can('gerer-contenu')
            <a class="bouton bouton--secondaire" href="{{ route('fonctions.gestion') }}">✎ Gérer le comité et les commissions</a>
        @endcan
    </div>

    @php
        $cartesComite = $comite->flatMap(fn ($fonction) => $fonction->membres->map(fn ($membre) => [$fonction, $membre]));
    @endphp

    @if ($cartesComite->isEmpty())
        <p class="discret">La composition du comité sera bientôt publiée.</p>
    @else
        <div class="comite">
            @foreach ($cartesComite as [$fonction, $membre])
                <article class="comite-carte">
                    @include('partials.carte-comite', ['fonction' => $fonction, 'membre' => $membre])
                </article>
            @endforeach
        </div>
    @endif

    @php
        $commissionsOccupees = $commissions->filter(fn ($commission) => $commission->membres->isNotEmpty());
    @endphp

    {{-- Commissions : cartes côte à côte, comme le comité (le nom de la commission est dans chaque carte). --}}
    @if ($commissionsOccupees->isNotEmpty())
        <h2 class="titre-commissions">Les commissions</h2>
        <div class="comite">
            @foreach ($commissionsOccupees as $commission)
                @foreach ($commission->membres as $membre)
                    <article class="comite-carte">
                        @include('partials.carte-comite', ['fonction' => $commission, 'membre' => $membre])
                    </article>
                @endforeach
            @endforeach
        </div>
    @endif
@endsection
