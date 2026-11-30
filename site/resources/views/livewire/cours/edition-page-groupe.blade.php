<div x-data="protectionModifications" x-on:input="marquerModifie()" x-on:change="marquerModifie()" x-on:submit="avantEnregistrement()">
    <div class="barre">
        <h1>Page « {{ $groupe->nom }} »</h1>
        <div class="actions">
            <a class="bouton bouton--secondaire" href="{{ route('groupes.show', $groupe->slug) }}">Voir la page</a>
        </div>
    </div>
    <p class="discret">Le nom, le prix, la catégorie et les horaires sont gérés par le comité.</p>

    <form wire:submit="enregistrer" novalidate>
        <section class="carte">
            <div class="bloc">
                <label class="libelle-bloc">Sous-titre (âge)</label>
                <x-editeur-texte nom="age" :contenu="$age" />
                <div class="aide">Affiché sous le nom du groupe, par exemple « Dès 2½ ans, jusqu’à l’entrée à l’école ».</div>
            </div>

            <div class="bloc">
                <label class="libelle-bloc">Présentation</label>
                <x-editeur-texte nom="description" :contenu="$description" />
            </div>

            {{-- Logos affichés sous le texte de présentation (labels, partenaires…) --}}
            <fieldset class="groupe" x-data="controleFichiers(5, ['png', 'jpg', 'jpeg', 'webp'])" x-on:change.capture="verifier($event)">
                @php $nombreLogos = count($logos) + count($nouveauxLogos); @endphp
                <legend>Logos sous la présentation ({{ $nombreLogos }} / {{ \App\Models\Groupe::LOGOS_PRESENTATION_MAX }})</legend>
                @if ($nombreLogos > 0)
                    {{-- Glisser-déposer pour changer l'ordre (les flèches restent pour le clavier et les petits écrans). --}}
                    <div class="logos-edition galerie-edition--triable" wire:sort="trierLogos">
                        @foreach ($logos as $index => $nom)
                            @php $indexBase = array_search($nom, $groupe->logos_presentation ?? [], true); @endphp
                            <figure wire:key="logo-{{ $nom }}" wire:sort:item="{{ $nom }}" title="Glissez pour changer l'ordre">
                                @if ($indexBase !== false)
                                    <img src="{{ $groupe->urlLogoPresentation($indexBase) }}" alt="Logo {{ $index + 1 }}">
                                @endif
                                <figcaption>
                                    <button type="button" class="bouton-icone" wire:sort:ignore wire:click="deplacerLogo({{ $index }}, -1)" @disabled($loop->first) title="Vers la gauche" aria-label="Déplacer vers la gauche">←</button>
                                    <button type="button" class="bouton-icone" wire:sort:ignore wire:click="deplacerLogo({{ $index }}, 1)" @disabled($loop->last) title="Vers la droite" aria-label="Déplacer vers la droite">→</button>
                                    <button type="button" class="lien lien--danger" wire:sort:ignore wire:click="retirerLogo({{ $index }})" x-on:click="marquerModifie()">Retirer</button>
                                </figcaption>
                            </figure>
                        @endforeach
                    </div>
                    <div class="logos-edition">
                        @foreach ($nouveauxLogos as $index => $fichier)
                            <figure wire:key="nouveau-logo-{{ $index }}" class="galerie-edition__nouvelle">
                                @if (! $errors->has('nouveauxLogos.'.$index))
                                    <img src="{{ $fichier->temporaryUrl() }}" alt="Nouveau logo {{ $index + 1 }}">
                                @endif
                                <figcaption>
                                    <span class="badge">nouveau</span>
                                    <button type="button" class="lien lien--danger" wire:click="retirerNouveauLogo({{ $index }})">Retirer</button>
                                </figcaption>
                            </figure>
                        @endforeach
                    </div>
                @endif
                @if ($nombreLogos < \App\Models\Groupe::LOGOS_PRESENTATION_MAX)
                    <label class="bouton bouton--secondaire bouton--petit">
                        Ajouter des logos
                        <input type="file" wire:model="nouveauxLogos" multiple accept="image/png,image/jpeg,image/webp" class="visuellement-cache">
                    </label>
                @endif
                <span wire:loading wire:target="nouveauxLogos" class="discret">Envoi en cours…</span>
                <div class="aide">Affichés sous le texte de présentation. PNG avec fond transparent idéalement, 5 Mo au maximum chacun.</div>
                <div class="erreur" x-show="erreurFichier" x-text="erreurFichier" x-cloak role="alert"></div>
                @error('nouveauxLogos') <div class="erreur">{{ $message }}</div> @enderror
                @error('nouveauxLogos.*') <div class="erreur">{{ $message }}</div> @enderror
            </fieldset>

            <div class="bloc">
                <label class="libelle-bloc">Prérequis</label>
                <x-editeur-texte nom="prerequis" :contenu="$prerequis" />
            </div>

            <div class="bloc">
                <label class="libelle-bloc">Concours et manifestations</label>
                <x-editeur-texte nom="concours" :contenu="$concours" />
            </div>
        </section>

        <section class="carte">
            <fieldset class="groupe" x-data="controleFichiers(15, ['jpg', 'jpeg', 'png', 'webp'])" x-on:change.capture="verifier($event)">
                @php $nombrePhotos = count($photos) + count($nouvellesPhotos); @endphp
                <legend>Photos qui défilent ({{ $nombrePhotos }} / {{ \App\Models\Groupe::PHOTOS_MAX }})</legend>
                @if ($nombrePhotos > 0)
                    {{-- Glisser-déposer pour changer l'ordre (les flèches restent pour le clavier et les petits écrans). --}}
                    <div class="galerie-edition galerie-edition--triable" wire:sort="trierPhotos">
                        @foreach ($photos as $index => $nom)
                            @php $indexBase = array_search($nom, $groupe->photos ?? [], true); @endphp
                            <figure wire:key="photo-{{ $nom }}" wire:sort:item="{{ $nom }}" title="Glissez pour changer l'ordre">
                                @if ($indexBase !== false)
                                    <img src="{{ $groupe->urlPhoto($indexBase, miniature: true) }}" alt="Photo {{ $index + 1 }}">
                                @endif
                                <figcaption>
                                    <button type="button" class="bouton-icone" wire:sort:ignore wire:click="deplacerPhoto({{ $index }}, -1)" @disabled($loop->first) title="Vers la gauche" aria-label="Déplacer vers la gauche">←</button>
                                    <button type="button" class="bouton-icone" wire:sort:ignore wire:click="deplacerPhoto({{ $index }}, 1)" @disabled($loop->last) title="Vers la droite" aria-label="Déplacer vers la droite">→</button>
                                    <button type="button" class="lien lien--danger" wire:sort:ignore wire:click="retirerPhoto({{ $index }})" x-on:click="marquerModifie()">Retirer</button>
                                </figcaption>
                            </figure>
                        @endforeach
                    </div>
                    <div class="galerie-edition">
                        @foreach ($nouvellesPhotos as $index => $fichier)
                            <figure wire:key="nouvelle-{{ $index }}" class="galerie-edition__nouvelle">
                                @if (! $errors->has('nouvellesPhotos.'.$index))
                                    <img src="{{ $fichier->temporaryUrl() }}" alt="Nouvelle photo {{ $index + 1 }}">
                                @endif
                                <figcaption>
                                    <span class="badge">nouvelle</span>
                                    <button type="button" class="lien lien--danger" wire:click="retirerNouvellePhoto({{ $index }})">Retirer</button>
                                </figcaption>
                            </figure>
                        @endforeach
                    </div>
                @endif
                @if ($nombrePhotos < \App\Models\Groupe::PHOTOS_MAX)
                    <label class="bouton bouton--secondaire bouton--petit">
                        {{ count($nouvellesPhotos) ? 'Choisir d’autres photos' : 'Ajouter des photos' }}
                        <input type="file" wire:model="nouvellesPhotos" multiple accept="image/jpeg,image/png,image/webp" class="visuellement-cache">
                    </label>
                @endif
                <span wire:loading wire:target="nouvellesPhotos" class="discret">Envoi en cours…</span>
                {{-- Le délai ne sert que s'il y a au moins 2 photos qui défilent. --}}
                @if ($nombrePhotos > 1)
                <div class="reglage-delai">
                    <label for="champ-delai-diaporama">Délai du diaporama : <strong>{{ $delai_diaporama }} s</strong> par photo</label>
                    <input id="champ-delai-diaporama" type="range" min="{{ \App\Models\Groupe::DELAI_MIN }}" max="{{ \App\Models\Groupe::DELAI_MAX }}" step="1" wire:model.live="delai_diaporama">
                    @error('delai_diaporama') <div class="erreur">{{ $message }}</div> @enderror
                </div>
                @endif
                <div class="aide">
                    Glissez-déposez les photos pour changer leur ordre : la première s’affiche en premier. JPEG, PNG ou WebP, 15 Mo au maximum chacune ; le format paysage rend le mieux.
                    Seulement des photos pour lesquelles les parents ont donné leur accord.
                </div>
                <div class="erreur" x-show="erreurFichier" x-text="erreurFichier" x-cloak role="alert"></div>
                @error('nouvellesPhotos') <div class="erreur">{{ $message }}</div> @enderror
                @error('nouvellesPhotos.*') <div class="erreur">{{ $message }}</div> @enderror
            </fieldset>
        </section>

        <div class="actions bloc">
            <button type="submit" class="bouton" wire:loading.attr="disabled" wire:target="nouvellesPhotos,nouveauxLogos,enregistrer">Enregistrer</button>
            <a class="bouton bouton--secondaire" href="{{ route('groupes.show', $groupe->slug) }}" x-on:click="oublier()">Annuler</a>
        </div>
    </form>
</div>
