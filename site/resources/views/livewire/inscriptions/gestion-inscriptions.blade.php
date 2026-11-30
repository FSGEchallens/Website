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
                        <a class="menu-export__lien" href="{{ route('inscriptions.export', 'subsides') }}">CSV pour les subsides (J+S, canton)</a>
                    @endif
                    <a class="menu-export__lien" href="{{ route('inscriptions.export', 'pdf') }}" target="_blank">Liste à imprimer / PDF</a>
                </div>
            </div>
        </div>
    </div>

    <p class="discret">
        {{ $voitTout ? 'Toutes les inscriptions.' : 'Inscriptions des cours dont vous êtes moniteur·trice responsable.' }}
        Les exports reprennent la liste affichée (filtres, colonnes et ordre). Glissez un en-tête de colonne pour la déplacer.
    </p>

    @if ($confirmation)
        <div class="alerte alerte--succes" role="status">{{ $confirmation }}</div>
    @endif

    <div class="filtres-inscriptions">
        <input type="search" wire:model.live.debounce.400ms="recherche" placeholder="Rechercher partout…" aria-label="Rechercher dans toutes les colonnes">

        <div class="choix-multiple" x-data="{ ouvert: false }" x-on:click.outside="ouvert = false" x-on:keydown.escape="ouvert = false">
            <button type="button" class="choix-multiple__bouton" x-on:click="ouvert = ! ouvert" :aria-expanded="ouvert" aria-haspopup="true">
                <span>Statuts ({{ $statuts === [] ? 'tous' : count($statuts) }})</span><span aria-hidden="true">▾</span>
            </button>
            <div class="choix-multiple__liste" x-show="ouvert" x-cloak>
                @foreach (\App\Models\Inscription::STATUTS as $cle => $libelle)
                    <label class="case" wire:key="statut-{{ $cle }}"><input type="checkbox" value="{{ $cle }}" wire:model.live="statuts"> {{ $libelle }}</label>
                @endforeach
            </div>
        </div>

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
        <span class="discret" wire:loading.remove>{{ $total }} inscription{{ $total > 1 ? 's' : '' }}</span>
        <span class="discret" wire:loading>Mise à jour…</span>
    </div>

    <div class="tableau-conteneur">
        <table class="tableau-inscriptions">
            <thead>
                <tr wire:sort="trierColonnes">
                    @foreach ($colonnes as $colonne)
                        <th wire:key="entete-{{ $colonne }}" wire:sort:item="{{ $colonne }}" class="entete-deplacable" title="Glisser pour déplacer la colonne">
                            <button type="button" class="lien entete-tri" wire:click="trierPar('{{ $colonne }}')" wire:sort:ignore>
                                {{ $libelles[$colonne] }}
                                @if ($tri === $colonne)
                                    <span aria-hidden="true">{{ $sens === 'asc' ? '▲' : '▼' }}</span>
                                @endif
                            </button>
                        </th>
                    @endforeach
                </tr>
                <tr class="ligne-filtres">
                    @foreach ($colonnes as $colonne)
                        <th wire:key="filtre-{{ $colonne }}">
                            <input type="search" wire:model.live.debounce.400ms="filtres.{{ $colonne }}" aria-label="Filtrer : {{ $libelles[$colonne] }}" placeholder="Filtrer">
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($lignes as $ligne)
                    <tr wire:key="inscription-{{ $ligne['inscription']->id }}">
                        @foreach ($colonnes as $colonne)
                            <td data-label="{{ $libelles[$colonne] }}" wire:key="cellule-{{ $ligne['inscription']->id }}-{{ $colonne }}">
                                @if ($colonne === 'statut')
                                    <select aria-label="Statut" wire:change="changerStatut({{ $ligne['inscription']->id }}, $event.target.value)">
                                        @foreach (\App\Models\Inscription::STATUTS as $cle => $libelle)
                                            <option value="{{ $cle }}" @selected($ligne['inscription']->statut === $cle)>{{ $libelle }}</option>
                                        @endforeach
                                    </select>
                                    @if ($ligne['inscription']->a_facturer)
                                        <span class="badge">à facturer</span>
                                    @endif
                                @elseif ($colonne === 'email' && $ligne['valeurs']['email'] !== '')
                                    <a href="mailto:{{ $ligne['valeurs']['email'] }}">{{ $ligne['valeurs']['email'] }}</a>
                                @else
                                    {{ $ligne['valeurs'][$colonne] }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ max(1, count($colonnes)) }}" class="discret">Aucune inscription ne correspond.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($total > $lignes->count())
        <p><button type="button" class="bouton bouton--secondaire" wire:click="afficherPlus">Afficher plus ({{ $total - $lignes->count() }} restantes)</button></p>
    @endif
</div>
