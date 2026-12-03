<div>
    <div class="barre">
        <h1>{{ $titrePage }}</h1>
        @can('gerer-contenu')
            <div class="actions">
                <button type="button" class="bouton" wire:click="ajouter">{{ $rubrique === 'aide' ? '+ Ajouter un guide' : '+ Ajouter une information' }}</button>
            </div>
        @endcan
    </div>

    @if ($confirmation)
        <div class="alerte alerte--succes" role="status">{{ $confirmation }}</div>
    @endif

    @forelse ($documents as $document)
        <article class="carte document-membre" wire:key="document-{{ $document->id }}">
            <div class="document-membre__texte">
                <h2>{{ $document->titre }}</h2>
                @if ($gestion && $document->roleMinimal() !== \App\Enums\Role::Membre)
                    <p class="discret">Visible par : {{ $niveaux[$document->roleMinimal()->value] ?? '' }}</p>
                @endif
                @if ($document->description)
                    <div class="texte-riche">{!! $document->description !!}</div>
                @endif
                <div class="actions">
                    @if ($document->fichier)
                        <a class="bouton bouton--petit" href="{{ route('documents.fichier', $document) }}" target="_blank" rel="noopener">⬇ Télécharger le PDF</a>
                    @endif
                    @if ($document->lien)
                        <a class="bouton bouton--secondaire bouton--petit" href="{{ $document->lien }}" target="_blank" rel="noopener">Ouvrir le lien</a>
                    @endif
                </div>
            </div>
            @can('gerer-contenu')
                <div class="document-membre__gestion">
                    <button type="button" class="bouton-icone" wire:click="deplacer({{ $document->id }}, -1)" @disabled($loop->first) title="Monter" aria-label="Monter">↑</button>
                    <button type="button" class="bouton-icone" wire:click="deplacer({{ $document->id }}, 1)" @disabled($loop->last) title="Descendre" aria-label="Descendre">↓</button>
                    <x-bouton-icone icone="crayon" titre="Modifier" wire:click="modifier({{ $document->id }})" />
                    <x-bouton-icone icone="croix" titre="Supprimer" danger wire:click="supprimer({{ $document->id }})"
                            wire:confirm="Supprimer « {{ $document->titre }} » ?" />
                </div>
            @endcan
        </article>
    @empty
        <p class="discret">{{ $rubrique === 'aide' ? 'Aucun guide pour le moment.' : 'Aucune information à télécharger pour le moment.' }}</p>
    @endforelse

    @if ($edition !== null)
        <div class="fenetre" role="dialog" aria-modal="true" aria-labelledby="titre-fenetre-document" wire:key="fenetre-document-{{ $edition }}"
             x-data x-on:keydown.escape.window="$wire.annuler()">
            <div class="fenetre__boite fenetre__boite--large">
                <h3 id="titre-fenetre-document">{{ $rubrique === 'aide' ? ($edition ? 'Modifier le guide' : 'Nouveau guide') : ($edition ? 'Modifier l’information' : 'Nouvelle information') }}</h3>
                <form wire:submit="enregistrer" novalidate>
                    <x-champ nom="titre" libelle="Titre" requis placeholder="Ex. Règlement des moniteurs" />

                    <div class="bloc">
                        <label class="libelle-bloc">Descriptif</label>
                        <x-editeur-texte nom="description" :contenu="$description" />
                    </div>

                    <x-champ nom="lien" libelle="Lien (facultatif)" type="url" placeholder="https://…" />

                    <div class="champ">
                        <label for="champ-role_minimal">Visible par</label>
                        <select id="champ-role_minimal" wire:model="role_minimal">
                            @foreach ($niveaux as $valeur => $libelle)
                                <option value="{{ $valeur }}">{{ $libelle }}</option>
                            @endforeach
                        </select>
                        @error('role_minimal') <div class="erreur">{{ $message }}</div> @enderror
                    </div>

                    <fieldset class="groupe" x-data="controleFichiers(20, ['pdf'])" x-on:change.capture="verifier($event)">
                        <legend>Fichier PDF (facultatif)</legend>
                        <div class="logo-groupe-edition">
                            @if ($fichier && ! $errors->has('fichier'))
                                <span>📄 {{ $fichier->getClientOriginalName() }} <span class="badge">nouveau</span></span>
                            @elseif ($documentEdite?->fichier && ! $retirerFichier)
                                <a href="{{ route('documents.fichier', $documentEdite) }}" target="_blank" rel="noopener">📄 {{ $documentEdite->nom_fichier ?: 'PDF actuel' }}</a>
                            @else
                                <span class="discret">Pas de fichier</span>
                            @endif
                            <label class="bouton bouton--secondaire bouton--petit">
                                {{ ($fichier || ($documentEdite?->fichier && ! $retirerFichier)) ? 'Remplacer le PDF' : 'Choisir un PDF' }}
                                <input type="file" wire:model="fichier" accept="application/pdf,.pdf" class="visuellement-cache">
                            </label>
                            @if ($documentEdite?->fichier && ! $fichier && ! $retirerFichier)
                                <button type="button" class="lien lien--danger" wire:click="$set('retirerFichier', true)">Retirer le PDF</button>
                            @endif
                            <span wire:loading wire:target="fichier" class="discret">Envoi en cours…</span>
                        </div>
                        <div class="aide">PDF uniquement, 20 Mo au maximum. Seuls les membres connectés peuvent le télécharger.</div>
                        <div class="erreur" x-show="erreurFichier" x-text="erreurFichier" x-cloak role="alert"></div>
                        @error('fichier') <div class="erreur">{{ $message }}</div> @enderror
                    </fieldset>

                    <div class="actions actions--fenetre">
                        <button type="button" class="bouton bouton--secondaire" wire:click="annuler">Annuler</button>
                        <button type="submit" class="bouton" wire:loading.attr="disabled" wire:target="fichier,enregistrer">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
