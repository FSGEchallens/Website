<div>
    <div class="barre">
        <h1>Comité et commissions</h1>
        <div class="actions">
            <a class="bouton bouton--secondaire" href="{{ route('societe.comite') }}" target="_blank">Voir la page « Le comité »</a>
        </div>
    </div>
    <p class="discret">
        Le comité officiel compte 5 fonctions fixées par les statuts. Les commissions sont créées par l’administrateur.
        Chaque fonction peut avoir une ou plusieurs personnes ; sans e-mail de fonction, c’est l’e-mail société de la personne qui est affiché.
    </p>

    @if ($confirmation)
        <div class="alerte alerte--succes" role="status">{{ $confirmation }}</div>
    @endif

    @foreach (['Comité' => $comite, 'Commissions' => $commissions] as $titreSection => $fonctions)
        <div class="barre titre-fonctions">
            <h2>{{ $titreSection }}</h2>
            @if ($titreSection === 'Commissions' && $administrateur)
                <button type="button" class="bouton" wire:click="nouvelleCommission">+ Nouvelle commission</button>
            @endif
        </div>
        @if ($fonctions->isEmpty())
            <p class="discret">Aucune commission pour le moment.</p>
        @endif
        @if ($titreSection === 'Commissions' && $administrateur && $fonctions->count() > 1)
            <p class="discret">Glissez une carte pour changer l’ordre des commissions (il est repris sur la page « Le comité »).</p>
        @endif
        <div class="grille fonctions"
             @if ($titreSection === 'Commissions' && $administrateur) wire:sort="trierCommissions" @endif>
            @foreach ($fonctions as $fonction)
                <section class="carte fonction" wire:key="fonction-{{ $fonction->id }}"
                         @if (! $fonction->estOfficielle() && $administrateur) wire:sort:item="{{ $fonction->id }}" @endif>
                    <div class="fonction__entete">
                        <div>
                            <h3>{{ $fonction->nom }}</h3>
                            <div class="discret">{{ $fonction->email ?? 'Pas d’e-mail de fonction' }}</div>
                        </div>
                        @if ($administrateur)
                            <span class="actions-ligne" wire:sort:ignore>
                                <x-bouton-icone icone="crayon" :titre="$fonction->estOfficielle() ? 'Modifier l’e-mail' : 'Modifier'" wire:click="modifierFonction({{ $fonction->id }})" />
                                @unless ($fonction->estOfficielle())
                                    <x-bouton-icone icone="croix" titre="Supprimer" danger wire:click="supprimerCommission({{ $fonction->id }})"
                                                    wire:confirm="Supprimer la commission « {{ $fonction->nom }} » ? Les personnes en sont retirées." />
                                @endunless
                            </span>
                        @endif
                    </div>

                    <ul class="fonction__membres" wire:sort:ignore>
                        @forelse ($fonction->membres as $membre)
                            <li wire:key="fonction-{{ $fonction->id }}-membre-{{ $membre->id }}">
                                <span>{{ $membre->prenom }} {{ $membre->nom }}</span>
                                <span class="actions-ligne">
                                    @if ($fonction->membres->count() > 1)
                                        <x-bouton-icone icone="fleche-haut" titre="Monter" wire:click="deplacerMembre({{ $fonction->id }}, {{ $membre->id }}, -1)" :disabled="$loop->first" />
                                        <x-bouton-icone icone="fleche-bas" titre="Descendre" wire:click="deplacerMembre({{ $fonction->id }}, {{ $membre->id }}, 1)" :disabled="$loop->last" />
                                    @endif
                                    <x-bouton-icone icone="croix" titre="Retirer" danger wire:click="retirerMembre({{ $fonction->id }}, {{ $membre->id }})"
                                                    wire:confirm="Retirer {{ $membre->prenom }} {{ $membre->nom }} de « {{ $fonction->nom }} » ?" />
                                </span>
                            </li>
                        @empty
                            <li class="discret">Personne pour le moment.</li>
                        @endforelse
                    </ul>

                    <form wire:submit="ajouterMembre({{ $fonction->id }})" class="fonction__ajout" wire:sort:ignore>
                        <select wire:model="aAjouter.{{ $fonction->id }}" aria-label="Membre à ajouter à {{ $fonction->nom }}">
                            <option value="">— Ajouter un membre —</option>
                            @foreach ($membres as $membre)
                                @unless ($fonction->membres->contains('id', $membre->id))
                                    <option value="{{ $membre->id }}">{{ $membre->nom }} {{ $membre->prenom }}</option>
                                @endunless
                            @endforeach
                        </select>
                        <button type="submit" class="bouton bouton--petit">Ajouter</button>
                    </form>
                    @error('aAjouter.'.$fonction->id) <div class="erreur">{{ $message }}</div> @enderror
                </section>
            @endforeach
        </div>
    @endforeach

    {{-- Listes de distribution remplies d'après le rôle (lecture seule : le rôle se change dans la fiche membre). --}}
    <div class="barre titre-fonctions"><h2>Listes de distribution par rôle</h2></div>
    <p class="discret">Remplies automatiquement avec les membres actuels qui ont ce rôle (le rôle se change dans la fiche membre).</p>
    <div class="grille fonctions">
        @foreach ($listesRoles as $liste)
            <section class="carte fonction" wire:key="liste-{{ $liste['adresse'] }}">
                <div class="fonction__entete">
                    <div>
                        <h3>{{ $liste['role']->libelle() }}</h3>
                        <div class="discret">{{ $liste['adresse'] }}</div>
                    </div>
                    <span class="badge badge--{{ $liste['role']->value }}">{{ $liste['membres']->count() }}</span>
                </div>
                <ul class="fonction__membres">
                    @forelse ($liste['membres'] as $membre)
                        <li wire:key="liste-{{ $liste['adresse'] }}-{{ $membre->id }}"><span>{{ $membre->prenom }} {{ $membre->nom }}</span></li>
                    @empty
                        <li class="discret">Personne pour le moment.</li>
                    @endforelse
                </ul>
            </section>
        @endforeach
    </div>

    {{-- Fenêtre de l'administrateur : nom de la commission et e-mail de fonction --}}
    @if ($edition !== null && $administrateur)
        <div class="fenetre" role="dialog" aria-modal="true" aria-labelledby="titre-fonction" x-data x-on:keydown.escape.window="$wire.fermer()">
            <div class="fenetre__boite">
                <h3 id="titre-fonction">{{ $edition === 0 ? 'Nouvelle commission' : ($fonctionEditee?->estOfficielle() ? $fonctionEditee->nom : 'Modifier la commission') }}</h3>
                <form wire:submit="enregistrerFonction" novalidate>
                    @unless ($fonctionEditee?->estOfficielle())
                        <x-champ nom="nom" libelle="Nom de la commission" requis maxlength="100" placeholder="Ex. Journalisme, Events, Coach J+S…" />
                    @else
                        <p class="discret">Fonction officielle du comité (statuts) : seul l’e-mail de fonction se modifie.</p>
                    @endunless
                    <div @class(['champ', 'champ--erreur' => $errors->has('identifiantEmail')])>
                        <label for="champ-identifiantEmail">E-mail de fonction (facultatif)</label>
                        <div class="groupe-email">
                            <input id="champ-identifiantEmail" type="text" wire:model="identifiantEmail" placeholder="journalisme"
                                   autocomplete="off" autocapitalize="none" spellcheck="false">
                            <span class="groupe-email__domaine">{{ '@'.$domaine }}</span>
                        </div>
                        <div class="aide">Affiché sur la page « Le comité » à la place de l’e-mail société des personnes.</div>
                        @error('identifiantEmail') <div class="erreur">{{ $message }}</div> @enderror
                    </div>
                    <div class="actions">
                        <button type="submit" class="bouton">Enregistrer</button>
                        <button type="button" class="bouton bouton--secondaire" wire:click="fermer">Annuler</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
