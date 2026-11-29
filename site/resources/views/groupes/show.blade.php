{{-- Page publique d'un groupe : présentation, horaires et lieux, moniteurs, tarif. --}}
@extends('layouts.app')

@section('titre', $groupe->nom)

@section('contenu')
    @php
        $nomsSalles = fn (array $ids) => \App\Models\Salle::libellePour($ids, $salles);
        $batimentsDe = fn (array $ids) => $salles->whereIn('id', $ids)->pluck('batiment')->filter()->unique('id')->values();
        $age = \App\Models\Groupe::texteSimple($groupe->age);
    @endphp

    <nav class="fil-ariane" aria-label="Fil d’Ariane">
        <a href="{{ route('groupes.index') }}">Les groupes</a>
        @if ($groupe->libelleCategorie())
            <span aria-hidden="true">›</span> <a href="{{ route('groupes.index') }}#{{ $groupe->categorie }}">{{ $groupe->libelleCategorie() }}</a>
        @endif
    </nav>

    <header class="groupe-entete">
        <div>
            @if ($groupe->libelleCategorie())
                <span class="groupe-entete__categorie">{{ $groupe->libelleCategorie() }}</span>
            @endif
            <h1>{{ $groupe->nom }}</h1>
            <ul class="groupe-entete__faits">
                @if ($age !== '')
                    <li><x-icone nom="age" :taille="18" /> {{ $age }}</li>
                @endif
                @if ($groupe->prixFormate())
                    <li><x-icone nom="tarif" :taille="18" /> {{ $groupe->prixFormate() }} / année scolaire</li>
                @endif
            </ul>
        </div>
        <div class="actions">
            <a class="bouton" href="{{ config('site.inscription') }}">S’inscrire</a>
            @if ($cours->isNotEmpty())
                <a class="bouton bouton--secondaire" href="#horaires">Horaires et lieux</a>
            @endif
        </div>
    </header>

    @can('gerer-cours')
        <p class="groupe-gestion">
            @unless ($groupe->visible) <span class="badge">Groupe masqué : visible seulement par le comité</span> @endunless
            <a href="{{ route('cours.gestion') }}">✎ Modifier ce groupe dans la gestion des groupes</a>
        </p>
    @endcan

    <div class="groupe-page">
        <div class="groupe-page__principal">
            @if ($groupe->description)
                <section class="carte groupe-description texte-riche">{!! $groupe->description !!}</section>
            @endif

            @if ($cours->isNotEmpty())
                <section id="horaires" class="groupe-section">
                    <h2>Horaires et lieux</h2>
                    <div class="groupe-cours">
                        @foreach ($cours as $unCours)
                            <article class="cours-carte">
                                @if ($unCours->nom)
                                    <h3>{{ $unCours->nom }}</h3>
                                @endif

                                @php
                                    // Un cours avec sessions : une ligne par session (salles et moniteurs du cours si la session n'en a pas).
                                    $lignes = $unCours->sessions->isNotEmpty()
                                        ? $unCours->sessions->map(fn ($s) => [
                                            'horaire' => $s->libelleHoraire(),
                                            'salles' => $s->idsSalles() ?: $unCours->idsSalles(),
                                            'moniteurs' => $s->idsMoniteurs() ?: $unCours->idsMoniteurs(),
                                        ])
                                        : collect([['horaire' => $unCours->libelleHoraire(), 'salles' => $unCours->idsSalles(), 'moniteurs' => $unCours->idsMoniteurs()]]);
                                @endphp

                                @foreach ($lignes as $ligne)
                                    <div class="cours-carte__ligne">
                                        @if ($ligne['horaire'])
                                            <p class="cours-carte__horaire"><x-icone nom="horloge" /> {{ $ligne['horaire'] }}</p>
                                        @endif
                                        @if ($ligne['salles'] !== [])
                                            <p class="cours-carte__lieu">
                                                <x-icone nom="lieu" />
                                                <span>
                                                    {{ $nomsSalles($ligne['salles']) }}
                                                    @foreach ($batimentsDe($ligne['salles']) as $batiment)
                                                        <a href="{{ $batiment->urlCarte() }}" target="_blank" rel="noopener" class="cours-carte__carte">Voir sur la carte</a>
                                                    @endforeach
                                                </span>
                                            </p>
                                        @endif
                                        @php($equipe = collect($ligne['moniteurs'])->map(fn ($id) => $membres->firstWhere('id', $id))->filter())
                                        @if ($equipe->isNotEmpty())
                                            <p class="cours-carte__moniteurs">
                                                <x-icone nom="personne" />
                                                <span>{{ $equipe->map->nomComplet()->implode(', ') }}</span>
                                            </p>
                                        @endif
                                    </div>
                                @endforeach

                                @if ($unCours->remarque)
                                    <div class="cours-carte__remarque texte-riche">{!! $unCours->remarque !!}</div>
                                @endif
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($groupe->concours)
                <section class="groupe-section">
                    <h2><x-icone nom="concours" /> Concours et manifestations</h2>
                    <div class="carte texte-riche">{!! $groupe->concours !!}</div>
                </section>
            @endif

            @if ($moniteurs->isNotEmpty())
                <section class="groupe-section">
                    <h2>{{ $moniteurs->count() > 1 ? 'L’équipe' : 'Votre moniteur·trice' }}</h2>
                    <div class="groupe-equipe">
                        @foreach ($moniteurs as $moniteur)
                            <figure class="groupe-equipe__personne">
                                <img src="{{ $moniteur->urlPhoto() }}" alt="" width="96" height="96" loading="lazy">
                                <figcaption>{{ $moniteur->nomComplet() }}</figcaption>
                            </figure>
                        @endforeach
                    </div>
                    <p class="discret">Une question ? Écrivez-nous depuis la page <a href="{{ route('contact') }}">Contact</a>, nous transmettons.</p>
                </section>
            @endif

            @php($batiments = $salles->pluck('batiment')->filter()->unique('id')->values())
            @if ($batiments->isNotEmpty())
                <section class="groupe-section">
                    <h2>{{ $batiments->count() > 1 ? 'Les salles' : 'La salle' }}</h2>
                    <div class="groupe-batiments">
                        @foreach ($batiments as $batiment)
                            <article class="batiment-carte">
                                @if ($batiment->photos)
                                    <img src="{{ $batiment->urlPhoto(0) }}" alt="Photo du bâtiment {{ $batiment->nom }}" loading="lazy">
                                @endif
                                <div class="batiment-carte__texte">
                                    <h3>{{ $batiment->nom }}</h3>
                                    @if ($batiment->adresseComplete())
                                        <p>{{ $batiment->adresseComplete() }}</p>
                                    @endif
                                    @if ($batiment->informations)
                                        <p class="discret">{!! nl2br(e($batiment->informations)) !!}</p>
                                    @endif
                                    <a href="{{ $batiment->urlCarte() }}" target="_blank" rel="noopener"><x-icone nom="lieu" :taille="16" /> Itinéraire sur Google Maps</a>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        <aside class="groupe-page__cote">
            <div class="carte groupe-tarif">
                <h2><x-icone nom="tarif" /> Tarif</h2>
                @if ($groupe->prixFormate())
                    <p class="groupe-tarif__prix">{{ $groupe->prixFormate() }}<span> / année scolaire</span></p>
                @endif
                @if ($groupe->infos_tarif)
                    <div class="texte-riche groupe-tarif__infos">{!! $groupe->infos_tarif !!}</div>
                @endif
                <a class="bouton groupe-tarif__bouton" href="{{ config('site.inscription') }}">S’inscrire</a>
                <a class="discret" href="{{ route('groupes.tarifs') }}">Tous les tarifs et conditions</a>
            </div>

            @if ($groupe->age)
                <div class="carte groupe-info">
                    <h2><x-icone nom="age" /> Âge</h2>
                    <div class="texte-riche">{!! $groupe->age !!}</div>
                </div>
            @endif

            @if ($groupe->prerequis)
                <div class="carte groupe-info">
                    <h2><x-icone nom="prerequis" /> Prérequis</h2>
                    <div class="texte-riche">{!! $groupe->prerequis !!}</div>
                </div>
            @endif
        </aside>
    </div>
@endsection
