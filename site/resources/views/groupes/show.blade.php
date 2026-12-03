{{-- Page publique d'un groupe : photos, présentation, une fiche par cours (horaires, salle, moniteurs), tarif. --}}
@extends('layouts.app')

@section('titre', $groupe->nom)

@section('contenu')
    @php
        $nomsSalles = fn (array $ids) => \App\Models\Salle::libellePour($ids, $salles);
        $batimentsDe = fn (array $ids) => $salles->whereIn('id', $ids)->pluck('batiment')->filter()->unique('id')->values();
        $equipeDe = fn (array $ids) => collect($ids)->map(fn ($id) => $membres->firstWhere('id', $id))->filter()->values();
        $age = \App\Models\Groupe::texteSimple($groupe->age);
    @endphp

    <nav class="fil-ariane" aria-label="Fil d’Ariane">
        <a href="{{ route('groupes.index') }}">Les groupes</a>
        @if ($groupe->libelleCategorie())
            <span aria-hidden="true">›</span> <a href="{{ route('groupes.index') }}#{{ $groupe->categorie }}">{{ $groupe->libelleCategorie() }}</a>
        @endif
    </nav>

    <header @class(['groupe-entete', 'groupe-entete--logo' => $groupe->logo])>
        @if ($groupe->logo)
            <img class="groupe-entete__logo" src="{{ $groupe->urlLogo() }}" alt="Logo {{ $groupe->nom }}">
        @endif
        <div class="groupe-entete__texte">
            @if ($groupe->libelleCategorie())
                <span class="groupe-entete__categorie">{{ $groupe->libelleCategorie() }}</span>
            @endif
            <h1>{{ $groupe->nom }}</h1>
            <ul class="groupe-entete__faits">
                @if ($age !== '')
                    <li><x-icone nom="age" :taille="18" /> {{ $age }}</li>
                @endif
            </ul>
        </div>
    </header>

    @can('modifier-page-groupe', $groupe)
        <p class="groupe-gestion">
            @unless ($groupe->visible) <span class="badge">Groupe masqué : visible seulement par le comité</span> @endunless
            <a href="{{ route('groupes.edition', $groupe) }}">✎ Modifier la page (textes et photos)</a>
            @can('gerer-cours')
                <a href="{{ route('cours.gestion') }}">Gestion des groupes (nom, prix, horaires…)</a>
            @endcan
        </p>
    @endcan

    <div class="groupe-page">
        <div class="groupe-page__principal">
            @if ($groupe->photos)
                @php $nombrePhotos = count($groupe->photos); @endphp
                <div class="carrousel" x-data="carrousel({{ $nombrePhotos }}, {{ $groupe->delai_diaporama ?? 5 }})" x-on:mouseenter="arreter()" x-on:mouseleave="demarrer()"
                     x-on:touchstart.passive="debutGlisser($event)" x-on:touchend="finGlisser($event)"
                     x-on:keydown.left="precedente()" x-on:keydown.right="suivante()" tabindex="0"
                     role="region" aria-roledescription="carrousel" aria-label="Photos du groupe {{ $groupe->nom }}">
                    {{-- Chaque photo est affichée en entier (pas coupée) ; le fond est la même photo, floutée. --}}
                    @foreach ($groupe->photos as $index => $photo)
                        <div @class(['carrousel__photo', 'visible' => $index === 0]) :class="{ visible: index === {{ $index }} }">
                            <img class="carrousel__fond" src="{{ $groupe->urlPhoto($index, miniature: true) }}" alt="" aria-hidden="true"
                                 @if ($index > 0) loading="lazy" @endif>
                            <img class="carrousel__image" src="{{ $groupe->urlPhoto($index) }}" alt="Photo {{ $index + 1 }} sur {{ $nombrePhotos }} du groupe {{ $groupe->nom }}"
                                 @if ($index > 0) loading="lazy" @endif>
                        </div>
                    @endforeach
                    @if ($nombrePhotos > 1)
                        <button type="button" class="carrousel__fleche carrousel__fleche--gauche" x-on:click="precedente(); demarrer()" aria-label="Photo précédente">‹</button>
                        <button type="button" class="carrousel__fleche carrousel__fleche--droite" x-on:click="suivante(); demarrer()" aria-label="Photo suivante">›</button>
                        <div class="carrousel__points">
                            @foreach ($groupe->photos as $index => $photo)
                                <button type="button" :class="{ actif: index === {{ $index }} }" x-on:click="aller({{ $index }}); demarrer()"
                                        aria-label="Photo {{ $index + 1 }}"></button>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif

            @if ($groupe->description || $groupe->logos_presentation)
                <section class="groupe-section">
                    <h2>Présentation</h2>
                    <div class="carte groupe-description">
                        @if ($groupe->description)
                            <div class="texte-riche">{!! $groupe->description !!}</div>
                        @endif
                        @if ($groupe->logos_presentation)
                            <div class="groupe-logos">
                                @foreach ($groupe->logos_presentation as $index => $logo)
                                    <img src="{{ $groupe->urlLogoPresentation($index) }}" alt="Logo {{ $index + 1 }}" loading="lazy">
                                @endforeach
                            </div>
                        @endif
                    </div>
                </section>
            @endif

            @if ($cours->isNotEmpty())
                <section id="cours" class="groupe-section">
                    <h2><x-icone nom="horloge" /> {{ $cours->count() > 1 ? 'Les cours' : 'Le cours' }}</h2>

                    @foreach ($cours as $unCours)
                        @php
                            // Une ligne par session (ou une seule ligne) ; salles et moniteurs de la session, sinon ceux du cours.
                            $lignes = $unCours->sessions->isNotEmpty()
                                ? $unCours->sessions->values()->map(fn ($s, $i) => [
                                    'session' => 'Session '.($i + 1),
                                    'horaire' => $s->libelleHoraire(),
                                    'salles' => $s->idsSalles() ?: $unCours->idsSalles(),
                                    'moniteurs' => $s->idsMoniteurs() ?: $unCours->idsMoniteurs(),
                                    'principaux' => $s->idsMoniteurs() !== [] ? $s->idsMoniteursPrincipaux() : $unCours->idsMoniteursPrincipaux(),
                                    'aides' => $s->idsAides() ?: $unCours->idsAides(),
                                ])
                                : collect([['session' => null, 'horaire' => $unCours->libelleHoraire(), 'salles' => $unCours->idsSalles(), 'moniteurs' => $unCours->idsMoniteurs(), 'principaux' => $unCours->idsMoniteursPrincipaux(), 'aides' => $unCours->idsAides()]]);

                            // Mêmes salles et mêmes moniteurs pour toutes les sessions : affichés une seule fois.
                            $commun = $lignes->unique(fn ($l) => implode(',', $l['salles']).'|'.implode(',', $l['moniteurs']).'|'.implode(',', $l['aides']))->count() === 1;
                            $blocs = $commun
                                ? collect([['horaires' => $lignes->filter(fn ($l) => $l['horaire']), 'salles' => $lignes->first()['salles'], 'moniteurs' => $lignes->first()['moniteurs'], 'principaux' => $lignes->first()['principaux'], 'aides' => $lignes->first()['aides']]])
                                : $lignes->map(fn ($l) => ['horaires' => collect([$l])->filter(fn ($x) => $x['horaire']), 'salles' => $l['salles'], 'moniteurs' => $l['moniteurs'], 'principaux' => $l['principaux'], 'aides' => $l['aides']]);
                        @endphp

                        <article class="cours-fiche">
                            @if ($unCours->nom || $unCours->sessions->count() > 1)
                                <div class="cours-fiche__entete">
                                    @if ($unCours->nom)
                                        <h3 class="cours-fiche__titre">{{ $unCours->nom }}</h3>
                                    @endif
                                    @if ($unCours->sessions->count() > 1)
                                        <span class="cours-fiche__nb-sessions">{{ $unCours->sessions->count() }} entraînements par semaine</span>
                                        {{-- Plusieurs sessions : la remarque (ex. COMPLET) concerne tout le cours, elle va dans l'en-tête. --}}
                                        @if ($unCours->remarque)
                                            <div class="cours-fiche__remarque texte-riche">{!! $unCours->remarque !!}</div>
                                        @endif
                                    @endif
                                </div>
                            @endif

                            @foreach ($blocs as $bloc)
                                <div class="cours-fiche__bloc">
                                    {{-- Jour et horaire, avec la remarque (ex. COMPLET) juste à côté. --}}
                                    @php $remarqueIci = $loop->first && $unCours->remarque && $unCours->sessions->count() <= 1; @endphp
                                    @if ($bloc['horaires']->isNotEmpty() || $remarqueIci)
                                        <div class="cours-fiche__quand">
                                            @if ($bloc['horaires']->isNotEmpty())
                                                <ul class="cours-fiche__horaires">
                                                    @foreach ($bloc['horaires'] as $ligne)
                                                        <li>
                                                            @if ($ligne['session'])
                                                                <span class="cours-fiche__session">{{ $ligne['session'] }}</span>
                                                            @endif
                                                            <x-icone nom="horloge" :taille="18" /> {{ $ligne['horaire'] }}
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            @endif
                                            @if ($remarqueIci)
                                                <div class="cours-fiche__remarque texte-riche">{!! $unCours->remarque !!}</div>
                                            @endif
                                        </div>
                                    @endif

                                    <div class="cours-fiche__details">
                                        @if ($bloc['salles'] !== [])
                                            <div class="cours-fiche__lieu">
                                                @foreach ($batimentsDe($bloc['salles']) as $batiment)
                                                    @if ($batiment->photos)
                                                        <img src="{{ $batiment->urlPhoto(0, miniature: true) }}" alt="" loading="lazy">
                                                    @endif
                                                    <div>
                                                        <p class="cours-fiche__etiquette"><x-icone nom="lieu" :taille="16" /> Lieu</p>
                                                        <p class="cours-fiche__salle">{{ $nomsSalles($bloc['salles']) }}</p>
                                                        @if ($batiment->adresseComplete())
                                                            <p class="discret">{{ $batiment->adresseComplete() }}</p>
                                                        @endif
                                                        @if ($batiment->informations)
                                                            <p class="discret">{!! nl2br(e($batiment->informations)) !!}</p>
                                                        @endif
                                                        <a href="{{ $batiment->urlCarte() }}" target="_blank" rel="noopener">Voir sur la carte</a>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif

                                        @php
                                            // Responsables (cochés « Principal ») d'abord, puis les autres moniteurs, chacun sous son sous-titre.
                                            $equipe = $equipeDe($bloc['moniteurs']);
                                            $responsables = $equipe->filter(fn ($m) => in_array($m->id, $bloc['principaux'], true))->values();
                                            $autres = $equipe->reject(fn ($m) => in_array($m->id, $bloc['principaux'], true))->values();
                                            $sousGroupes = $responsables->isEmpty()
                                                ? [['titre' => $equipe->count() > 1 ? 'Moniteurs' : 'Moniteur·trice', 'membres' => $equipe]]
                                                : array_filter([
                                                    ['titre' => $responsables->count() > 1 ? 'Moniteurs responsables' : 'Moniteur·trice responsable', 'membres' => $responsables],
                                                    ['titre' => $autres->count() > 1 ? 'Moniteurs' : 'Moniteur·trice', 'membres' => $autres],
                                                ], fn ($g) => $g['membres']->isNotEmpty());
                                            // Aide-moniteurs en dernier.
                                            $aides = $equipeDe($bloc['aides']);
                                            if ($aides->isNotEmpty()) {
                                                $sousGroupes[] = ['titre' => $aides->count() > 1 ? 'Aide-moniteurs' : 'Aide-moniteur·trice', 'membres' => $aides, 'contact' => false];
                                            }
                                        @endphp
                                        @if ($equipe->isNotEmpty() || $aides->isNotEmpty())
                                            <div class="cours-fiche__equipe">
                                                @foreach ($sousGroupes as $sousGroupe)
                                                <p class="cours-fiche__etiquette"><x-icone nom="personne" :taille="16" /> {{ $sousGroupe['titre'] }}</p>
                                                @foreach ($sousGroupe['membres'] as $moniteur)
                                                    <div class="cours-fiche__moniteur">
                                                        <img src="{{ $moniteur->urlPhoto() }}" alt="" width="56" height="56" loading="lazy">
                                                        <div>
                                                            <strong>{{ $moniteur->nomComplet() }}</strong>
                                                            {{-- Mobile seulement si le moniteur a choisi de l'afficher (texte simple, sans lien). --}}
                                                            @if ($moniteur->afficher_mobile && $moniteur->mobile)
                                                                <span class="cours-fiche__mobile">{{ $moniteur->mobile }}</span>
                                                            @endif
                                                            {{-- E-mail société seulement (l'e-mail privé n'est jamais affiché). --}}
                                                            @if ($moniteur->email)
                                                                <span class="cours-fiche__mobile">{{ $moniteur->email }}</span>
                                                            @endif
                                                            {{-- Pas de « Écrire un message » pour les aide-moniteurs. --}}
                                                            @if (($sousGroupe['contact'] ?? true) && ($moniteur->email_prive || $moniteur->email))
                                                                <button type="button" class="lien" x-data
                                                                        x-on:click="Livewire.dispatch('ecrire-moniteur', { id: {{ $moniteur->id }} })">Écrire un message</button>
                                                            @endif
                                                        </div>
                                                    </div>
                                                @endforeach
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </article>
                    @endforeach
                </section>
            @endif

            @if ($groupe->concours)
                <section class="groupe-section">
                    <h2><x-icone nom="concours" /> Concours et manifestations</h2>
                    <div class="carte texte-riche">{!! $groupe->concours !!}</div>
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
                <a class="bouton groupe-tarif__bouton" href="{{ route('inscription', ['groupe' => $groupe->slug]) }}">S’inscrire</a>
            </div>

            @if ($groupe->prerequis)
                <div class="carte groupe-info">
                    <h2><x-icone nom="prerequis" /> Prérequis</h2>
                    <div class="texte-riche">{!! $groupe->prerequis !!}</div>
                </div>
            @endif
        </aside>
    </div>

    {{-- « Écrire un message » au moniteur : formulaire anti-spam, l'adresse n'est jamais affichée. --}}
    <livewire:site.contact-moniteur :groupe-id="$groupe->id" />
    <script type="module" src="{{ asset('vendor/altcha/fr-fr.js') }}"></script>
    <script type="module" src="{{ asset('vendor/altcha/altcha.min.js') }}"></script>
@endsection
