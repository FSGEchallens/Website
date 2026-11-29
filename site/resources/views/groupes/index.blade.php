{{-- Les groupes : vue d'ensemble par catégorie (Parents-enfants, Jeunesse, Adulte), puis tarifs et conditions. --}}
@extends('layouts.app')

@section('titre', 'Les groupes')

@section('contenu')
    <header class="groupes-entete">
        <h1>Les groupes</h1>
        <p>Du baby gym aux adultes, trouvez le cours qui vous convient. Chaque groupe propose des cours d’essai.</p>
        <div class="actions">
            <a class="bouton" href="{{ config('site.inscription') }}">S’inscrire</a>
            <a class="bouton bouton--secondaire" href="#tarifs">Tarifs et conditions</a>
        </div>
    </header>

    @if ($categories->count() > 1)
        <nav class="groupes-onglets" aria-label="Catégories">
            @foreach ($categories as $categorie)
                <a href="#{{ $categorie['cle'] }}">{{ $categorie['libelle'] }}</a>
            @endforeach
            @if ($blocTarifs)
                <a href="#tarifs">Tarifs et conditions</a>
            @endif
        </nav>
    @endif

    @forelse ($categories as $categorie)
        <section class="groupes-categorie" id="{{ $categorie['cle'] }}">
            <h2>{{ $categorie['libelle'] }}</h2>
            <div class="groupes-grille">
                @foreach ($categorie['groupes'] as $groupe)
                    @php($horaires = $groupe->cours->map(fn ($c) => \App\Http\Controllers\GroupeController::resumeHoraire($c))->filter())
                    <a class="groupe-carte" href="{{ route('groupes.show', $groupe->slug) }}">
                        <h3>{{ $groupe->nom }}</h3>
                        @if ($groupe->age)
                            <p class="groupe-carte__ligne"><x-icone nom="age" :taille="16" /> {{ \App\Models\Groupe::texteSimple($groupe->age) }}</p>
                        @endif
                        @if ($horaires->isNotEmpty())
                            <p class="groupe-carte__ligne"><x-icone nom="horloge" :taille="16" />
                                {{ $horaires->first() }}@if ($horaires->count() > 1) <span class="discret">+ {{ $horaires->count() - 1 }} autre(s)</span>@endif
                            </p>
                        @endif
                        <span class="groupe-carte__pied">
                            @if ($groupe->prix !== null)
                                <span class="groupe-carte__prix">{{ $groupe->prixFormate() }}<small> / an</small></span>
                            @endif
                            <span class="groupe-carte__suite">Découvrir <x-icone nom="fleche" :taille="16" /></span>
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @empty
        <p class="discret">Les groupes seront bientôt présentés ici.</p>
    @endforelse

    {{-- Tarifs : le prix de chaque groupe est sur sa carte ; ici, les tarifs particuliers et les conditions. --}}
    @if ($blocTarifs)
        <section class="groupes-categorie" id="tarifs">
            <h2>Tarifs et conditions</h2>
            <p class="discret">Cotisations par année scolaire, indiquées sur chaque groupe ci-dessus. Hors jours fériés et vacances scolaires.</p>
            <div class="carte">
                @if (auth()->user()?->can('gerer-contenu'))
                    <livewire:site.bloc-texte cle="groupes.tarifs" presentation="texte" />
                @else
                    @include('partials.bloc-contenu', ['bloc' => $blocTarifs, 'presentation' => 'texte'])
                @endif
            </div>
            <p class="actions"><a class="bouton" href="{{ config('site.inscription') }}">S’inscrire</a></p>
        </section>
    @endif
@endsection
