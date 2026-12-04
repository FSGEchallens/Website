<div>
    <div class="barre">
        <h1>Inscriptions</h1>
        <div class="actions">
            <div class="choix-multiple menu-export" x-data="{ ouvert: false }" x-on:click.outside="ouvert = false" x-on:keydown.escape="ouvert = false">
                <button type="button" class="bouton" x-on:click="ouvert = ! ouvert" :aria-expanded="ouvert" aria-haspopup="true">⭳ Exporter ▾</button>
                <div class="choix-multiple__liste" x-show="ouvert" x-cloak>
                    <a class="menu-export__lien" href="{{ route('inscriptions.export', 'xlsx') }}">Excel (.xlsx)</a>
                    <a class="menu-export__lien" href="{{ route('inscriptions.export', 'csv') }}">CSV (colonnes affichées)</a>
                    @if ($voitTout)
                        <a class="menu-export__lien" href="{{ route('inscriptions.export', 'facturation') }}"
                           title="Lignes cochées (sinon la liste affichée), regroupées par famille">Facturation par famille (Excel)</a>
                        <a class="menu-export__lien" href="{{ route('inscriptions.export', 'subsides') }}">Fichier J+S (importation des personnes, CSV)</a>
                    @endif
                    <a class="menu-export__lien" href="{{ route('inscriptions.export', 'pdf') }}" target="_blank">Liste à imprimer / PDF</a>
                </div>
            </div>
        </div>
    </div>

    <p class="discret">
        {{ $voitTout ? 'Toutes les inscriptions.' : 'Inscriptions des cours dont vous êtes moniteur·trice responsable.' }}
        Les exports reprennent la liste affichée (filtres, colonnes et ordre), ou seulement les lignes cochées s’il y en a.
        Glissez un en-tête de colonne pour la déplacer ; double-cliquez sur une ligne pour l’ouvrir.
    </p>

    @if (session('erreur'))
        <div class="alerte alerte--erreur" role="alert">{{ session('erreur') }}</div>
    @endif
    @if (session('confirmation'))
        <div class="alerte alerte--succes" role="status">{{ session('confirmation') }}</div>
    @endif
    @if ($confirmation)
        <div class="alerte alerte--succes" role="status">{{ $confirmation }}</div>
    @endif
    @error('liste')
        <div class="alerte alerte--erreur" role="alert">{{ $message }}</div>
    @enderror

    <div class="filtres-inscriptions">
        <input type="search" wire:model.live.debounce.400ms="recherche" placeholder="Rechercher partout…" aria-label="Rechercher dans toutes les colonnes">

        <div class="choix-multiple" x-data="{ ouvert: false }" x-on:click.outside="ouvert = false" x-on:keydown.escape="ouvert = false">
            <button type="button" class="choix-multiple__bouton" x-on:click="ouvert = ! ouvert" :aria-expanded="ouvert" aria-haspopup="true">
                <span>Colonnes ({{ count($colonnes) }})</span><span aria-hidden="true">▾</span>
            </button>
            <div class="choix-multiple__liste" x-show="ouvert" x-cloak>
                @foreach ($libelles as $cle => $libelle)
                    <label class="case" wire:key="colonne-{{ $cle }}">
                        <input type="checkbox" @checked(in_array($cle, $colonnes, true)) wire:click="basculerColonne('{{ $cle }}')"> {{ $libelle }}
                    </label>
                @endforeach
                <button type="button" class="lien" wire:click="reinitialiserColonnes">Colonnes par défaut</button>
            </div>
        </div>

        <button type="button" class="bouton bouton--secondaire bouton--petit" wire:click="effacerFiltres">Effacer les filtres</button>
        <span class="discret">{{ $total }} inscription{{ $total > 1 ? 's' : '' }}</span>
    </div>

    @php
        $filtresCaches = array_diff(array_keys(array_filter($filtres) + array_filter($choix)), $colonnes);
    @endphp
    @if ($filtresCaches !== [])
        <div class="alerte alerte--info selection-inscriptions" role="status">
            Filtre actif sur une colonne masquée :
            @foreach ($filtresCaches as $colonne)
                <span class="badge">{{ $libelles[$colonne] }}@if (isset($choix[$colonne])) : {{ implode(', ', $choix[$colonne]) }}@endif</span>
                <button type="button" class="lien" wire:click="viderFiltre('{{ $colonne }}')" aria-label="Retirer le filtre {{ $libelles[$colonne] }}">retirer</button>
            @endforeach
        </div>
    @endif

    @if ($selection !== [])
        <div class="alerte alerte--info selection-inscriptions" role="status">
            <strong>{{ count($selection) }} ligne{{ count($selection) > 1 ? 's' : '' }} sélectionnée{{ count($selection) > 1 ? 's' : '' }}</strong>
            — les exports ne contiendront que celles-ci.
            <button type="button" class="lien" wire:click="viderSelection">Vider la sélection</button>
            <span class="selection-inscriptions__masse">
                <select wire:model="modificationEnMasse" aria-label="Modification des lignes sélectionnées">
                    <option value="">Modifier…</option>
                    <optgroup label="Statut">
                        @foreach (\App\Models\Inscription::STATUTS as $cle => $libelle)
                            <option value="statut:{{ $cle }}">{{ $libelle }}</option>
                        @endforeach
                    </optgroup>
                    <optgroup label="À facturer">
                        {{-- « Oui - spécial » : seulement dans la fiche, avec son info de facturation. --}}
                        @foreach (\Illuminate\Support\Arr::except(\App\Models\Inscription::FACTURATION, ['oui_special']) as $cle => $libelle)
                            <option value="a_facturer:{{ $cle }}">À facturer : {{ $libelle }}</option>
                        @endforeach
                    </optgroup>
                </select>
                <button type="button" class="bouton bouton--petit" wire:click="modifierEnMasse"
                        wire:confirm="Modifier les {{ count($selection) }} ligne(s) sélectionnée(s) ?">Appliquer</button>
            </span>
            @error('modificationEnMasse') <span class="erreur">{{ $message }}</span> @enderror
        </div>
    @endif

    {{-- Chargement (filtres, tri, colonnes) : affiché au milieu de l'écran après 0,2 s d'attente. --}}
    <div class="chargement-page" wire:loading.delay.flex
         wire:target="filtres, choix, recherche, avecTermines, modeNom, modeAdresse, effacerFiltres, viderFiltre, toutCocher, trierPar, trierColonnes, basculerColonne, reinitialiserColonnes, afficherPlus"
         role="status" aria-live="polite">
        <span class="chargement-page__roue" aria-hidden="true"></span>
        <span class="chargement-page__texte">Chargement…</span>
    </div>

    {{-- Paramètres du tableau (roue dentée, en haut à droite du tableau) --}}
    <div class="tableau-outils" x-data="{ parametres: false }" x-on:keydown.escape.window="parametres = false">
        <button type="button" class="bouton-icone" wire:click="$refresh" title="Rafraîchir la liste" aria-label="Rafraîchir la liste"
                wire:loading.class="bouton-icone--tourne" wire:target="$refresh">
            <x-icone nom="rafraichir" :taille="20" />
        </button>
        <button type="button" class="bouton-icone" x-on:click="parametres = true" title="Paramètres du tableau" aria-label="Paramètres du tableau">
            <x-icone nom="parametres" :taille="20" />
        </button>

        <div class="fenetre" role="dialog" aria-modal="true" aria-labelledby="titre-parametres-tableau" x-show="parametres" x-cloak
             x-on:click.self="parametres = false">
            <div class="fenetre__boite">
                <h3 id="titre-parametres-tableau">Paramètres du tableau</h3>

                <fieldset class="parametre-tableau">
                    <legend>Noms et prénoms (gymnaste et représentant légal)</legend>
                    @foreach (\App\Services\ListeInscriptions::MODES_NOM as $mode => [$libelleMode])
                        <label class="case-simple" wire:key="mode-nom-{{ $mode }}">
                            <input type="radio" name="mode-nom" value="{{ $mode }}" wire:model.live="modeNom"> {{ $libelleMode }}
                        </label>
                    @endforeach
                </fieldset>

                <fieldset class="parametre-tableau">
                    <legend>Adresse du représentant légal</legend>
                    @foreach (\App\Services\ListeInscriptions::MODES_ADRESSE as $mode => [$libelleMode])
                        <label class="case-simple" wire:key="mode-adresse-{{ $mode }}">
                            <input type="radio" name="mode-adresse" value="{{ $mode }}" wire:model.live="modeAdresse"> {{ $libelleMode }}
                        </label>
                    @endforeach
                </fieldset>

                <div class="actions">
                    <button type="button" class="bouton" x-on:click="parametres = false">Fermer</button>
                </div>
            </div>
        </div>
    </div>

    <div x-data="defilementDouble" class="defilement-double">
    <div class="defilement-double__haut" x-ref="haut" x-show="visible" x-on:scroll.passive="depuisHaut" aria-hidden="true">
        <div :style="`width: ${largeur}px`"></div>
    </div>
    <div class="tableau-conteneur" x-ref="bas" x-on:scroll.passive="depuisBas">
        <table class="tableau-inscriptions">
            <thead>
                <tr wire:sort="trierColonnes">
                    <th class="colonne-case" wire:sort:ignore>
                        <input type="checkbox" aria-label="Tout sélectionner" title="Tout sélectionner / désélectionner" @checked($toutCoche) wire:click.prevent="basculerSelection">
                    </th>
                    @foreach ($colonnes as $colonne)
                        <th wire:key="entete-{{ $colonne }}" wire:sort:item="{{ $colonne }}" class="entete-deplacable" title="Glisser pour déplacer la colonne">
                            <button type="button" class="lien entete-tri" wire:click="trierPar('{{ $colonne }}')">
                                {{ $libelles[$colonne] }}
                                @if ($tri === $colonne)
                                    <span aria-hidden="true">{{ $sens === 'asc' ? '▲' : '▼' }}</span>
                                @endif
                            </button>
                        </th>
                    @endforeach
                </tr>
                <tr class="ligne-filtres">
                    <th class="colonne-case"></th>
                    @foreach ($colonnes as $colonne)
                        @php
                            $nbChoix = count($choix[$colonne] ?? []);
                        @endphp
                        <th wire:key="filtre-{{ $colonne }}" x-data="filtreColonne('{{ $colonne }}')"
                            x-on:click.outside="fermer($event)" x-on:keydown.escape="fermer()">
                            <div @class(['filtre-champ', 'filtre-champ--actif' => $nbChoix > 0 || ($filtres[$colonne] ?? '') !== ''])>
                                <input type="search" wire:model.live.debounce.300ms="filtres.{{ $colonne }}" x-on:focus="ouvrir()"
                                       aria-label="Filtrer : {{ $libelles[$colonne] }}" placeholder="{{ $nbChoix ? $nbChoix.' choisi'.($nbChoix > 1 ? 's' : '') : 'Filtrer' }}" autocomplete="off">
                                <button type="button" class="filtre-champ__fleche" x-on:click="ouvrir()" aria-label="Liste des valeurs : {{ $libelles[$colonne] }}" tabindex="-1">▾</button>
                            </div>
                            @if ($filtreOuvert === $colonne)
                                <div class="filtre-liste" :style="position" role="group" aria-label="Valeurs : {{ $libelles[$colonne] }}">
                                    <div class="filtre-liste__actions">
                                        <button type="button" class="lien" wire:click="toutCocher('{{ $colonne }}')">Tout cocher</button>
                                        <button type="button" class="lien" wire:click="viderFiltre('{{ $colonne }}')">Vider ce filtre</button>
                                    </div>
                                    <div class="filtre-liste__valeurs">
                                        @forelse ($proposees as $valeur => $nombre)
                                            <label class="case" wire:key="valeur-{{ $colonne }}-{{ md5((string) $valeur) }}">
                                                <input type="checkbox" value="{{ $valeur }}" wire:model.live="choix.{{ $colonne }}">
                                                <span>{{ $valeur }}</span> <span class="discret">({{ $nombre }})</span>
                                            </label>
                                        @empty
                                            <p class="discret">Aucune valeur.</p>
                                        @endforelse
                                        @if ($proposeesEnTrop > 0)
                                            <p class="discret">… et {{ $proposeesEnTrop }} autres : tapez pour affiner.</p>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($lignes as $ligne)
                    <tr wire:key="inscription-{{ $ligne['inscription']->id }}" title="Double-clic pour ouvrir" x-data
                        @class(['ligne-ouvrable', 'ligne-choisie' => in_array($ligne['inscription']->id, $selection, true)])
                        x-on:dblclick="if (! $event.target.closest('input, select, a, button, label')) window.location = '{{ route('inscriptions.fiche', $ligne['inscription']->id) }}'">
                        <td class="colonne-case">
                            <input type="checkbox" value="{{ $ligne['inscription']->id }}" wire:model.live="selection" aria-label="Sélectionner {{ $ligne['valeurs']['prenom'] }} {{ $ligne['valeurs']['nom'] }}">
                            <a href="{{ route('inscriptions.fiche', $ligne['inscription']->id) }}" class="ouvrir-ligne" title="Ouvrir" aria-label="Ouvrir l’inscription">›</a>
                        </td>
                        @foreach ($colonnes as $colonne)
                            <td data-label="{{ $libelles[$colonne] }}" wire:key="cellule-{{ $ligne['inscription']->id }}-{{ $colonne }}">
                                @if ($colonne === 'statut')
                                    {{-- Statut modifiable ici : seulement les changements permis depuis le statut actuel. --}}
                                    <select class="select-cellule" aria-label="Statut de {{ $ligne['valeurs']['prenom'] ?? '' }} {{ $ligne['valeurs']['nom'] ?? '' }}"
                                            wire:change="changerStatut({{ $ligne['inscription']->id }}, $event.target.value)">
                                        @foreach ($ligne['inscription']->statutsPossibles() as $cle => $libelleStatut)
                                            <option value="{{ $cle }}" @selected($cle === $ligne['inscription']->statut)>{{ $libelleStatut }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($colonne === 'a_facturer')
                                    <select class="select-cellule" aria-label="À facturer : {{ $ligne['valeurs']['prenom'] ?? '' }} {{ $ligne['valeurs']['nom'] ?? '' }}"
                                            wire:change="changerFacturation({{ $ligne['inscription']->id }}, $event.target.value)">
                                        @foreach (\App\Models\Inscription::FACTURATION as $cle => $libelleFacturation)
                                            <option value="{{ $cle }}" @selected($cle === $ligne['inscription']->a_facturer)>{{ $libelleFacturation }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($colonne === 'info_facturation' && $ligne['inscription']->a_facturer === 'oui_special')
                                    {{-- Modifiable seulement avec « Oui - spécial » ; enregistré en quittant le champ ou avec Entrée. --}}
                                    <input type="text" class="saisie-cellule" maxlength="255" value="{{ $ligne['inscription']->info_facturation }}"
                                           placeholder="Ex. 2 jumeaux, -40 %" aria-label="Info facturation : {{ $ligne['valeurs']['prenom'] ?? '' }} {{ $ligne['valeurs']['nom'] ?? '' }}"
                                           x-on:keydown.enter.prevent="$el.blur()"
                                           wire:change="changerInfoFacturation({{ $ligne['inscription']->id }}, $event.target.value)">
                                @elseif (in_array($colonne, ['email', 'email_r'], true) && $ligne['valeurs'][$colonne] !== '')
                                    <a href="mailto:{{ $ligne['valeurs'][$colonne] }}">{{ $ligne['valeurs'][$colonne] }}</a>
                                @else
                                    {{ $ligne['valeurs'][$colonne] }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($colonnes) + 1 }}" class="discret">Aucune inscription ne correspond.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>

    <p class="options-liste">
        <label class="case-simple">
            <input type="checkbox" wire:model.live="avecTermines">
            Afficher aussi les démissions et annulations
            @if ($nombreTermines !== null)
                <span class="discret">({{ $nombreTermines }})</span>
            @endif
        </label>
    </p>

    @if ($total > $lignes->count())
        <p><button type="button" class="bouton bouton--secondaire" wire:click="afficherPlus">Afficher plus ({{ $total - $lignes->count() }} restantes)</button></p>
    @endif
</div>
