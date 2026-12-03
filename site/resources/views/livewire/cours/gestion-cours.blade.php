<div>
    @php
        $parId = $membres->keyBy('id');
        $noms = fn (array $ids) => collect($ids)->map(fn ($id) => $parId->get($id)?->nomComplet())->filter()->implode(', ');
        $sallesParId = $salles->keyBy('id');
        // Dans l'arbre : acronymes des salles (ex. CC3 + CC4), plus courts que « bâtiment – salle ».
        $nomsSalles = fn (array $ids) => \App\Models\Salle::acronymesPour($ids, $salles);
    @endphp

    <div class="barre">
        <h1>Groupes</h1>
        <div class="actions">
            <button type="button" class="bouton bouton--secondaire bouton--petit" x-data
                    x-on:click="document.querySelectorAll('[data-arbre]').forEach(e => e.dispatchEvent(new CustomEvent('tout', { detail: true })))">Tout déplier</button>
            <button type="button" class="bouton bouton--secondaire bouton--petit" x-data
                    x-on:click="document.querySelectorAll('[data-arbre]').forEach(e => e.dispatchEvent(new CustomEvent('tout', { detail: false })))">Tout replier</button>
            <button type="button" class="bouton" wire:click="nouveauGroupe">+ Nouveau groupe</button>
        </div>
    </div>

    <p class="discret">
        Un <strong>groupe</strong> correspond à une page du site (description, âge, tarif). Il contient des <strong>cours</strong>
        (en général un par créneau hebdomadaire). Un cours qui a plusieurs entraînements par semaine est découpé en <strong>sessions</strong> ;
        la salle et les moniteurs d’une session sont ceux du cours s’ils ne sont pas indiqués.
    </p>

    @if ($confirmation)
        <div class="alerte alerte--succes" role="status">{{ $confirmation }}</div>
    @endif

    <div class="arbre">
        @forelse ($groupes as $groupe)
            <div class="arbre__groupe" wire:key="groupe-{{ $groupe->id }}" data-arbre
                 x-data="{ ouvert: sessionStorage.getItem('arbre-g-{{ $groupe->id }}') === '1' }"
                 x-effect="sessionStorage.setItem('arbre-g-{{ $groupe->id }}', ouvert ? '1' : '0')"
                 x-on:tout="ouvert = $event.detail">
                <div @class(['arbre__ligne', 'arbre__ligne--groupe', 'arbre__ligne--masquee' => ! $groupe->visible])>
                    <button type="button" class="arbre__plus" x-on:click="ouvert = ! ouvert" :aria-expanded="ouvert"
                            x-text="ouvert ? '−' : '+'" aria-label="Afficher les cours de {{ $groupe->nom }}">+</button>
                    <div class="arbre__texte">
                        <strong>{{ $groupe->nom }}</strong>
                        @if ($groupe->libelleCategorie()) <span class="badge">{{ $groupe->libelleCategorie() }}</span> @endif
                        @unless ($groupe->visible) <span class="badge">masqué</span> @endunless
                        <span class="arbre__details">
                            {{ collect([trim(html_entity_decode(strip_tags((string) $groupe->age))), $groupe->prix !== null ? 'CHF '.rtrim(rtrim(number_format((float) $groupe->prix, 2, '.', ''), '0'), '.') : null, $groupe->cours->count().' cours'])->filter()->implode(' · ') }}
                        </span>
                    </div>
                    <div class="arbre__actions">
                        <button type="button" class="bouton-icone" wire:click="deplacer('groupe', {{ $groupe->id }}, -1)" @disabled($loop->first) title="Monter" aria-label="Monter">↑</button>
                        <button type="button" class="bouton-icone" wire:click="deplacer('groupe', {{ $groupe->id }}, 1)" @disabled($loop->last) title="Descendre" aria-label="Descendre">↓</button>
                        <x-bouton-icone icone="crayon" titre="Modifier" wire:click="modifierGroupe({{ $groupe->id }})" />
                        <button type="button" class="lien" wire:click="nouveauCours({{ $groupe->id }})" x-on:click="ouvert = true">+ Cours</button>
                        <x-bouton-icone icone="croix" titre="Supprimer" danger wire:click="supprimer('groupe', {{ $groupe->id }})"
                                wire:confirm="Supprimer le groupe « {{ $groupe->nom }} » ?" />
                    </div>
                </div>

                <div class="arbre__enfants" x-show="ouvert" x-cloak>
                    @forelse ($groupe->cours as $cours)
                        <div class="arbre__cours" wire:key="cours-{{ $cours->id }}" data-arbre
                             x-data="{ ouvert: sessionStorage.getItem('arbre-c-{{ $cours->id }}') === '1' }"
                             x-effect="sessionStorage.setItem('arbre-c-{{ $cours->id }}', ouvert ? '1' : '0')"
                             x-on:tout.stop="ouvert = $event.detail">
                            <div @class(['arbre__ligne', 'arbre__ligne--masquee' => ! $cours->actif])>
                                @if ($cours->sessions->isNotEmpty())
                                    <button type="button" class="arbre__plus" x-on:click="ouvert = ! ouvert" :aria-expanded="ouvert"
                                            x-text="ouvert ? '−' : '+'" aria-label="Afficher les sessions">+</button>
                                @else
                                    <span class="arbre__plus arbre__plus--vide" aria-hidden="true"></span>
                                @endif
                                <div class="arbre__texte">
                                    <strong>{{ $cours->nom ?: ($cours->libelleHoraire() ?? ($cours->sessions->isNotEmpty() ? $cours->sessions->count().' sessions par semaine' : 'Horaire à compléter')) }}</strong>
                                    @if ($cours->nom && $cours->libelleHoraire()) <span>{{ $cours->libelleHoraire() }}</span> @endif
                                    @unless ($cours->actif) <span class="badge">inactif</span> @endunless
                                    <span class="arbre__details">
                                        {{ collect([$nomsSalles($cours->idsSalles()), $noms($cours->idsMoniteurs()), $cours->idsAides() !== [] ? 'Aides : '.$noms($cours->idsAides()) : null, trim(html_entity_decode(strip_tags((string) $cours->remarque)))])->filter()->implode(' · ') }}
                                    </span>
                                </div>
                                <div class="arbre__actions">
                                    <button type="button" class="bouton-icone" wire:click="deplacer('cours', {{ $cours->id }}, -1)" @disabled($loop->first) title="Monter" aria-label="Monter">↑</button>
                                    <button type="button" class="bouton-icone" wire:click="deplacer('cours', {{ $cours->id }}, 1)" @disabled($loop->last) title="Descendre" aria-label="Descendre">↓</button>
                                    <x-bouton-icone icone="crayon" titre="Modifier" wire:click="modifierCours({{ $cours->id }})" />
                                    <button type="button" class="lien" wire:click="nouvelleSession({{ $cours->id }})" x-on:click="ouvert = true">+ Session</button>
                                    <x-bouton-icone icone="croix" titre="Supprimer" danger wire:click="supprimer('cours', {{ $cours->id }})"
                                            wire:confirm="Supprimer ce cours ?" />
                                </div>
                            </div>

                            @if ($cours->sessions->isNotEmpty())
                                <div class="arbre__enfants" x-show="ouvert" x-cloak>
                                    @foreach ($cours->sessions as $session)
                                        <div class="arbre__ligne arbre__ligne--session" wire:key="session-{{ $session->id }}">
                                            <span class="arbre__plus arbre__plus--vide" aria-hidden="true"></span>
                                            <div class="arbre__texte">
                                                <strong>{{ $session->libelleHoraire() }}</strong>
                                                <span class="arbre__details">
                                                    {{ collect([
                                                        $session->idsSalles() !== [] ? $nomsSalles($session->idsSalles()) : ($cours->idsSalles() !== [] ? $nomsSalles($cours->idsSalles()).' (comme le cours)' : null),
                                                        $session->idsMoniteurs() !== [] ? $noms($session->idsMoniteurs()) : ($cours->idsMoniteurs() !== [] ? $noms($cours->idsMoniteurs()).' (comme le cours)' : null),
                                                        $session->idsAides() !== [] ? 'Aides : '.$noms($session->idsAides()) : ($cours->idsAides() !== [] ? 'Aides : '.$noms($cours->idsAides()).' (comme le cours)' : null),
                                                        trim(html_entity_decode(strip_tags((string) $session->remarque))),
                                                    ])->filter()->implode(' · ') }}
                                                </span>
                                            </div>
                                            <div class="arbre__actions">
                                                <button type="button" class="bouton-icone" wire:click="deplacer('session', {{ $session->id }}, -1)" @disabled($loop->first) title="Monter" aria-label="Monter">↑</button>
                                                <button type="button" class="bouton-icone" wire:click="deplacer('session', {{ $session->id }}, 1)" @disabled($loop->last) title="Descendre" aria-label="Descendre">↓</button>
                                                <x-bouton-icone icone="crayon" titre="Modifier" wire:click="modifierSession({{ $session->id }})" />
                                                <x-bouton-icone icone="croix" titre="Supprimer" danger wire:click="supprimer('session', {{ $session->id }})"
                                                        wire:confirm="Supprimer cette session ?" />
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="discret arbre__vide">Aucun cours pour le moment.</p>
                    @endforelse
                </div>
            </div>
        @empty
            <p class="discret">Aucun groupe pour le moment.</p>
        @endforelse
    </div>

    @if ($type !== null)
        <div class="fenetre" role="dialog" aria-modal="true" aria-labelledby="titre-fenetre-cours" wire:key="fenetre-{{ $type }}-{{ $editionId }}"
             x-data x-on:keydown.escape.window="$wire.fermer()">
            <div class="fenetre__boite fenetre__boite--large">
                <h3 id="titre-fenetre-cours">
                    @if ($type === 'groupe')
                        {{ $editionId ? 'Modifier le groupe' : 'Nouveau groupe' }}
                    @elseif ($type === 'cours')
                        {{ $editionId ? 'Modifier le cours' : 'Nouveau cours' }} @if ($parent) <small>— {{ $parent->nom }}</small> @endif
                    @else
                        {{ $editionId ? 'Modifier la session' : 'Nouvelle session' }} @if ($parent) <small>— {{ $parent->libelle() }}</small> @endif
                    @endif
                </h3>

                <form wire:submit="enregistrer" novalidate>
                    @if ($type === 'groupe')
                        <div class="grille">
                            <x-champ nom="donnees.nom" libelle="Nom" requis placeholder="Ex. Agrès kids plaisir" />
                            <div @class(['champ', 'champ--erreur' => $errors->has('donnees.categorie')])>
                                <label for="champ-categorie">Catégorie (pour le menu) <span aria-hidden="true">*</span></label>
                                <select id="champ-categorie" wire:model="donnees.categorie">
                                    @foreach (\App\Models\Groupe::CATEGORIES as $valeur => $libelle)
                                        <option value="{{ $valeur }}">{{ $libelle }}</option>
                                    @endforeach
                                </select>
                                @error('donnees.categorie') <div class="erreur">{{ $message }}</div> @enderror
                            </div>
                        </div>

                        <div class="bloc">
                            <label class="libelle-bloc">Description</label>
                            <x-editeur-texte nom="donnees.description" :contenu="$donnees['description'] ?? ''" />
                        </div>

                        {{-- Photos qui défilent sur la page du groupe --}}
                        <fieldset class="groupe" x-data="controleFichiers(15, ['jpg', 'jpeg', 'png', 'webp'])" x-on:change.capture="verifier($event)">
                            @php $nombrePhotos = count($photosGroupe) + count($nouvellesPhotosGroupe); @endphp
                            <legend>Photos de la page ({{ $nombrePhotos }} / {{ \App\Models\Groupe::PHOTOS_MAX }})</legend>
                            @if ($nombrePhotos > 0)
                                {{-- Glisser-déposer pour changer l'ordre (les flèches restent pour le clavier et les petits écrans). --}}
                                <div class="galerie-edition galerie-edition--triable" wire:sort="trierPhotosGroupe">
                                    @foreach ($photosGroupe as $index => $nom)
                                        @php $indexBase = array_search($nom, $groupeEdite?->photos ?? [], true); @endphp
                                        <figure wire:key="photo-groupe-{{ $nom }}" wire:sort:item="{{ $nom }}" title="Glissez pour changer l'ordre">
                                            @if ($indexBase !== false)
                                                <img src="{{ $groupeEdite->urlPhoto($indexBase, miniature: true) }}" alt="Photo {{ $index + 1 }}">
                                            @endif
                                            <figcaption>
                                                <button type="button" class="bouton-icone" wire:sort:ignore wire:click="deplacerPhotoGroupe({{ $index }}, -1)" @disabled($loop->first) title="Vers la gauche" aria-label="Déplacer vers la gauche">←</button>
                                                <button type="button" class="bouton-icone" wire:sort:ignore wire:click="deplacerPhotoGroupe({{ $index }}, 1)" @disabled($loop->last) title="Vers la droite" aria-label="Déplacer vers la droite">→</button>
                                                <x-bouton-icone icone="croix" titre="Retirer" danger wire:sort:ignore wire:click="retirerPhotoGroupe({{ $index }})" />
                                            </figcaption>
                                        </figure>
                                    @endforeach
                                </div>
                                <div class="galerie-edition">
                                    @foreach ($nouvellesPhotosGroupe as $index => $fichier)
                                        <figure wire:key="nouvelle-photo-groupe-{{ $index }}" class="galerie-edition__nouvelle">
                                            @if (! $errors->has('nouvellesPhotosGroupe.'.$index))
                                                <img src="{{ $fichier->temporaryUrl() }}" alt="Nouvelle photo {{ $index + 1 }}">
                                            @endif
                                            <figcaption>
                                                <span class="badge">nouvelle</span>
                                                <x-bouton-icone icone="croix" titre="Retirer" danger wire:click="retirerNouvellePhotoGroupe({{ $index }})" />
                                            </figcaption>
                                        </figure>
                                    @endforeach
                                </div>
                            @endif
                            @if ($nombrePhotos < \App\Models\Groupe::PHOTOS_MAX)
                                <label class="bouton bouton--secondaire bouton--petit">
                                    {{ count($nouvellesPhotosGroupe) ? 'Choisir d’autres photos' : 'Ajouter des photos' }}
                                    <input type="file" wire:model="nouvellesPhotosGroupe" multiple accept="image/jpeg,image/png,image/webp" class="visuellement-cache">
                                </label>
                            @endif
                            <span wire:loading wire:target="nouvellesPhotosGroupe" class="discret">Envoi en cours…</span>
                            {{-- Le délai ne sert que s'il y a au moins 2 photos qui défilent. --}}
                            @if ($nombrePhotos > 1)
                            <div class="reglage-delai">
                                <label for="champ-delai-diaporama">Délai du diaporama : <strong>{{ $delaiDiaporama }} s</strong> par photo</label>
                                <input id="champ-delai-diaporama" type="range" min="{{ \App\Models\Groupe::DELAI_MIN }}" max="{{ \App\Models\Groupe::DELAI_MAX }}" step="1" wire:model.live="delaiDiaporama">
                                @error('delaiDiaporama') <div class="erreur">{{ $message }}</div> @enderror
                            </div>
                            @endif
                            <div class="aide">Elles défilent en haut de la page du groupe ; glissez-déposez-les pour changer leur ordre. JPEG, PNG ou WebP, 15 Mo au maximum chacune.</div>
                            <div class="erreur" x-show="erreurFichier" x-text="erreurFichier" x-cloak role="alert"></div>
                            @error('nouvellesPhotosGroupe') <div class="erreur">{{ $message }}</div> @enderror
                            @error('nouvellesPhotosGroupe.*') <div class="erreur">{{ $message }}</div> @enderror
                        </fieldset>

                        {{-- Logo facultatif (ex. Parents-enfants) --}}
                        <fieldset class="groupe" x-data="controleFichiers(5, ['png', 'jpg', 'jpeg', 'webp'])" x-on:change.capture="verifier($event)">
                            <legend>Logo (facultatif)</legend>
                            <div class="logo-groupe-edition">
                                @if ($logoGroupe && ! $errors->has('logoGroupe'))
                                    <img src="{{ $logoGroupe->temporaryUrl() }}" alt="Aperçu du logo">
                                @elseif ($groupeEdite?->logo && ! $retirerLogo)
                                    <img src="{{ $groupeEdite->urlLogo() }}" alt="Logo actuel">
                                @else
                                    <span class="discret">Pas de logo</span>
                                @endif
                                <label class="bouton bouton--secondaire bouton--petit">
                                    {{ ($logoGroupe || ($groupeEdite?->logo && ! $retirerLogo)) ? 'Changer le logo' : 'Choisir un logo' }}
                                    <input type="file" wire:model="logoGroupe" accept="image/png,image/jpeg,image/webp" class="visuellement-cache">
                                </label>
                                @if ($groupeEdite?->logo && ! $logoGroupe && ! $retirerLogo)
                                    <button type="button" class="lien lien--danger" wire:click="$set('retirerLogo', true)">Retirer le logo</button>
                                @endif
                            </div>
                            <div class="aide">PNG avec fond transparent idéalement, 5 Mo au maximum.</div>
                            <div class="erreur" x-show="erreurFichier" x-text="erreurFichier" x-cloak role="alert"></div>
                            @error('logoGroupe') <div class="erreur">{{ $message }}</div> @enderror
                        </fieldset>

                        <div class="bloc">
                            <label class="libelle-bloc">Âge</label>
                            <x-editeur-texte nom="donnees.age" :contenu="$donnees['age'] ?? ''" />
                        </div>

                        <div class="bloc">
                            <label class="libelle-bloc">Prérequis</label>
                            <x-editeur-texte nom="donnees.prerequis" :contenu="$donnees['prerequis'] ?? ''" />
                        </div>

                        <div class="bloc">
                            <label class="libelle-bloc">Concours et manifestations</label>
                            <x-editeur-texte nom="donnees.concours" :contenu="$donnees['concours'] ?? ''" />
                        </div>

                        <div class="grille">
                            <x-champ nom="donnees.prix" libelle="Prix par année scolaire (CHF)" type="number" min="0" step="0.05" />
                        </div>

                        <div class="bloc">
                            <label class="libelle-bloc">Informations du tarif</label>
                            <x-editeur-texte nom="donnees.infos_tarif" :contenu="$donnees['infos_tarif'] ?? ''" />                        </div>

                        <label class="case"><input type="checkbox" wire:model="donnees.visible"> Afficher ce groupe sur le site</label>
                    @else
                        @if ($type === 'cours')
                            <x-champ nom="donnees.nom" libelle="Nom du cours (facultatif)" aide="Sinon, c’est l’horaire qui est affiché." />
                        @endif

                        {{-- Un cours qui a des sessions n'a pas d'horaire propre : jour et heures se saisissent dans chaque session. --}}
                        @if ($type === 'cours' && $nombreSessions > 0)
                            <p class="alerte alerte--info">
                                Ce cours a <strong>{{ $nombreSessions }} sessions</strong> par semaine : le jour et les horaires se saisissent dans chaque session
                                (bouton « Modifier » de la session dans la liste).
                            </p>
                        @else
                        <div class="grille grille--trois">
                            <div @class(['champ', 'champ--erreur' => $errors->has('donnees.jour')])>
                                <label for="champ-jour">Jour @if ($type === 'session')<span aria-hidden="true">*</span>@endif</label>
                                <select id="champ-jour" wire:model="donnees.jour">
                                    <option value="">—</option>
                                    @foreach (\App\Models\Cours::JOURS as $numero => $jour)
                                        <option value="{{ $numero }}">{{ $jour }}</option>
                                    @endforeach
                                </select>
                                @error('donnees.jour') <div class="erreur">{{ $message }}</div> @enderror
                            </div>
                            <x-champ nom="donnees.heure_debut" libelle="Début" type="time" :requis="$type === 'session'" />
                            <x-champ nom="donnees.heure_fin" libelle="Fin" type="time" :requis="$type === 'session'" />
                        </div>
                        @if ($type === 'cours')
                            <div class="aide">Laissez le jour et les heures vides si le cours a plusieurs sessions par semaine.</div>
                        @endif
                        @endif

                        @php
                            $choisies = array_map('intval', $donnees['salles'] ?? []);
                            $resume = $choisies !== [] ? \App\Models\Salle::libellePour($choisies, $salles) : null;
                            $heritees = $type === 'session' && $parent && $parent->idsSalles() !== [] ? \App\Models\Salle::libellePour($parent->idsSalles(), $salles) : null;
                        @endphp
                        <div @class(['champ', 'champ--erreur' => $errors->has('donnees.salles') || $errors->has('donnees.salles.*')])>
                            <label id="libelle-salles">Salles</label>
                            <div class="choix-multiple" x-data="{ ouvert: false }" x-on:click.outside="if (! $event.target.closest('.fenetre--alerte')) ouvert = false" x-on:keydown.escape.stop="ouvert = false">
                                <button type="button" class="choix-multiple__bouton" x-on:click="ouvert = ! ouvert" :aria-expanded="ouvert"
                                        aria-haspopup="true" aria-labelledby="libelle-salles">
                                    <span>{{ $resume ?? ($heritees ? 'Comme le cours : '.$heritees : '— Choisir —') }}</span>
                                    <span aria-hidden="true">▾</span>
                                </button>
                                <div class="choix-multiple__liste" x-show="ouvert" x-cloak>
                                    @forelse ($salles->groupBy(fn ($s) => $s->batiment?->nom ?? 'Sans bâtiment') as $nomBatiment => $sallesDuBatiment)
                                        <div class="choix-multiple__groupe" role="group" aria-label="{{ $nomBatiment }}">
                                            <div class="choix-multiple__titre">{{ $nomBatiment }}</div>
                                            @foreach ($sallesDuBatiment as $salle)
                                                <label class="case" wire:key="choix-salle-{{ $salle->id }}">
                                                    <input type="checkbox" value="{{ $salle->id }}" wire:model.live="donnees.salles"> {{ $salle->nom }}
                                                </label>
                                            @endforeach
                                        </div>
                                    @empty
                                        <p class="discret">Aucune salle : ajoutez-en dans « Bâtiments et salles ».</p>
                                    @endforelse
                                </div>
                            </div>
                            @if ($type === 'session')
                                <div class="aide">Sans salle cochée, ce sont celles du cours.</div>
                            @endif
                            @if ($sallesRefusees !== [])
                                <div class="fenetre fenetre--alerte" role="alertdialog" aria-modal="true" aria-labelledby="titre-refus-salles"
                                     x-data x-init="$nextTick(() => $refs.ok.focus())" x-on:keydown.escape.stop="$wire.confirmerRefusSalles()">
                                    <div class="fenetre__boite">
                                        <h3 id="titre-refus-salles">Salle d’un autre bâtiment</h3>
                                        <p>
                                            Les salles d’un cours doivent être dans le même bâtiment.
                                            « {{ \App\Models\Salle::libellePour($sallesRefusees, $salles) }} » va être décochée.
                                        </p>
                                        <div class="actions actions--fenetre">
                                            <button type="button" class="bouton" x-ref="ok" wire:click="confirmerRefusSalles">OK</button>
                                        </div>
                                    </div>
                                </div>
                            @endif
                            @error('donnees.salles') <div class="erreur" role="alert">{{ $message }}</div> @enderror
                            @error('donnees.salles.*') <div class="erreur" role="alert">{{ $message }}</div> @enderror
                        </div>

                        <fieldset class="groupe">
                            <legend>Moniteurs</legend>
                            @if (($donnees['moniteurs'] ?? []) === [])
                                <p class="discret">
                                    @if ($type === 'session' && $parent && $parent->idsMoniteurs() !== [])
                                        Aucun : ce sont ceux du cours ({{ $noms($parent->idsMoniteurs()) }}).
                                    @else
                                        Aucun moniteur choisi.
                                    @endif
                                </p>
                            @else
                                {{-- Glisser-déposer (ou flèches) pour l'ordre des moniteurs, repris sur la page publique. --}}
                                <ul class="liste-moniteurs liste-moniteurs--triable" wire:sort="trierMoniteurs">
                                    @foreach ($donnees['moniteurs'] as $index => $id)
                                        <li wire:key="moniteur-{{ $id }}" wire:sort:item="{{ $id }}">
                                            <span class="liste-moniteurs__poignee" aria-hidden="true" title="Glissez pour changer l'ordre">⠿</span>
                                            <button type="button" class="bouton-icone" wire:sort:ignore wire:click="deplacerMoniteur({{ $index }}, -1)" @disabled($loop->first) title="Monter" aria-label="Monter">↑</button>
                                            <button type="button" class="bouton-icone" wire:sort:ignore wire:click="deplacerMoniteur({{ $index }}, 1)" @disabled($loop->last) title="Descendre" aria-label="Descendre">↓</button>
                                            <span class="liste-moniteurs__nom">{{ $parId->get($id)?->nomComplet() ?? $moniteursPossibles->firstWhere('id', $id)?->nomComplet() ?? 'Membre introuvable' }}</span>
                                            <label class="case liste-moniteurs__principal" wire:sort:ignore>
                                                <input type="checkbox" value="{{ $id }}" wire:model.live="donnees.principaux"> Principal
                                            </label>
                                            <button type="button" class="lien lien--danger" wire:sort:ignore wire:click="retirerMoniteur({{ $index }})">retirer</button>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                            <div class="ajout-moniteur">
                                <select wire:model="moniteurAAjouter" aria-label="Moniteur à ajouter">
                                    <option value="">— Ajouter un moniteur —</option>
                                    @foreach ($moniteursPossibles as $possible)
                                        @unless (in_array($possible->id, $donnees['moniteurs'] ?? [], true))
                                            <option value="{{ $possible->id }}">{{ $possible->nom }} {{ $possible->prenom }}</option>
                                        @endunless
                                    @endforeach
                                </select>
                                <button type="button" class="bouton bouton--secondaire bouton--petit" wire:click="ajouterMoniteur">Ajouter</button>
                            </div>
                            <div class="aide">Tous les membres de la société sont proposés. Cochez « Principal » pour le ou les moniteurs principaux (plusieurs possibles). Glissez-déposez (ou ↑ ↓) pour l’ordre d’affichage.</div>
                            @error('donnees.moniteurs.*') <div class="erreur">{{ $message }}</div> @enderror
                        </fieldset>

                        <fieldset class="groupe">
                            <legend>Aide-moniteurs</legend>
                            @if (($donnees['aides'] ?? []) === [])
                                <p class="discret">
                                    @if ($type === 'session' && $parent && $parent->idsAides() !== [])
                                        Aucun : ce sont ceux du cours ({{ $noms($parent->idsAides()) }}).
                                    @else
                                        Aucun aide-moniteur choisi.
                                    @endif
                                </p>
                            @else
                                <ul class="liste-moniteurs">
                                    @foreach ($donnees['aides'] as $index => $id)
                                        <li wire:key="aide-{{ $id }}">
                                            <span class="liste-moniteurs__nom">{{ $parId->get($id)?->nomComplet() ?? $moniteursPossibles->firstWhere('id', $id)?->nomComplet() ?? 'Membre introuvable' }}</span>
                                            <button type="button" class="lien lien--danger" wire:click="retirerAide({{ $index }})">retirer</button>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                            <div class="ajout-moniteur">
                                <select wire:model="aideAAjouter" aria-label="Aide-moniteur à ajouter">
                                    <option value="">— Ajouter un aide-moniteur —</option>
                                    @foreach ($moniteursPossibles as $possible)
                                        @unless (in_array($possible->id, $donnees['aides'] ?? [], true) || in_array($possible->id, $donnees['moniteurs'] ?? [], true))
                                            <option value="{{ $possible->id }}">{{ $possible->nom }} {{ $possible->prenom }}</option>
                                        @endunless
                                    @endforeach
                                </select>
                                <button type="button" class="bouton bouton--secondaire bouton--petit" wire:click="ajouterAide">Ajouter</button>
                            </div>
                            <div class="aide">Ils ne sont pas affichés sur la page publique du groupe (souvent des jeunes). Ils apparaissent dans le plan horaire et sur leur fiche.</div>
                            @error('donnees.aides.*') <div class="erreur">{{ $message }}</div> @enderror
                        </fieldset>

                        <div class="bloc">
                            <label class="libelle-bloc">Remarque affichée</label>
                            <x-editeur-texte nom="donnees.remarque" :contenu="$donnees['remarque'] ?? ''" />
                            <div class="aide">Ex. COMPLET pour 2026-2027 (en rouge avec les couleurs de l’éditeur).</div>
                        </div>

                        @if ($type === 'cours')
                            <label class="case"><input type="checkbox" wire:model="donnees.actif"> Cours actif</label>
                        @endif
                    @endif

                    <div class="actions actions--fenetre">
                        <button type="button" class="bouton bouton--secondaire" wire:click="fermer">Annuler</button>
                        <button type="submit" class="bouton" wire:loading.attr="disabled">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
