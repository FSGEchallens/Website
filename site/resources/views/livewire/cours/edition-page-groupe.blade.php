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
                    <div class="galerie-edition">
                        @foreach ($photos as $index => $nom)
                            @php $indexBase = array_search($nom, $groupe->photos ?? [], true); @endphp
                            <figure wire:key="photo-{{ $nom }}">
                                @if ($indexBase !== false)
                                    <img src="{{ $groupe->urlPhoto($indexBase, miniature: true) }}" alt="Photo {{ $index + 1 }}">
                                @endif
                                <figcaption>
                                    <button type="button" class="bouton-icone" wire:click="deplacerPhoto({{ $index }}, -1)" @disabled($loop->first) title="Vers la gauche" aria-label="Déplacer vers la gauche">←</button>
                                    <button type="button" class="bouton-icone" wire:click="deplacerPhoto({{ $index }}, 1)" @disabled($loop->last) title="Vers la droite" aria-label="Déplacer vers la droite">→</button>
                                    <button type="button" class="lien lien--danger" wire:click="retirerPhoto({{ $index }})" x-on:click="marquerModifie()">Retirer</button>
                                </figcaption>
                            </figure>
                        @endforeach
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
                <div class="aide">
                    JPEG, PNG ou WebP, 15 Mo au maximum chacune ; le format paysage rend le mieux. La première photo s’affiche en premier.
                    Seulement des photos pour lesquelles les parents ont donné leur accord.
                </div>
                <div class="erreur" x-show="erreurFichier" x-text="erreurFichier" x-cloak role="alert"></div>
                @error('nouvellesPhotos') <div class="erreur">{{ $message }}</div> @enderror
                @error('nouvellesPhotos.*') <div class="erreur">{{ $message }}</div> @enderror
            </fieldset>
        </section>

        <div class="actions bloc">
            <button type="submit" class="bouton" wire:loading.attr="disabled" wire:target="nouvellesPhotos,enregistrer">Enregistrer</button>
            <a class="bouton bouton--secondaire" href="{{ route('groupes.show', $groupe->slug) }}" x-on:click="oublier()">Annuler</a>
        </div>
    </form>
</div>
