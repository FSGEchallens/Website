{{-- Tarifs : prix de chaque groupe (gestion des cours) + tarifs particuliers et conditions (bloc modifiable par le comité). --}}
@extends('layouts.app')

@section('titre', 'Tarifs')

@section('contenu')
    <nav class="fil-ariane" aria-label="Fil d’Ariane">
        <a href="{{ route('groupes.index') }}">Les groupes</a> <span aria-hidden="true">›</span> Tarifs
    </nav>

    <header class="groupes-entete">
        <h1>Tarifs</h1>
        <p>Cotisations par année scolaire, cours d’essai compris. Hors jours fériés et vacances scolaires.</p>
    </header>

    <div class="tarifs">
        @foreach ($categories as $categorie)
            <section class="carte tarifs__categorie">
                <h2>{{ $categorie['libelle'] }}</h2>
                <table class="tarifs__table">
                    <tbody>
                        @foreach ($categorie['groupes'] as $groupe)
                            <tr>
                                <th scope="row">
                                    <a href="{{ route('groupes.show', $groupe->slug) }}">{{ $groupe->nom }}</a>
                                    @if ($groupe->infos_tarif)
                                        <div class="tarifs__infos">{{ \App\Models\Groupe::texteSimple($groupe->infos_tarif) }}</div>
                                    @endif
                                </th>
                                <td>{{ $groupe->prixFormate() ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endforeach
    </div>

    @if ($bloc)
        <section class="carte">
            @if (auth()->user()?->can('gerer-contenu'))
                <livewire:site.bloc-texte cle="groupes.tarifs" presentation="texte" />
            @else
                @include('partials.bloc-contenu', ['bloc' => $bloc, 'presentation' => 'texte'])
            @endif
        </section>
    @endif

    <p class="actions">
        <a class="bouton" href="{{ config('site.inscription') }}">S’inscrire</a>
    </p>
@endsection
