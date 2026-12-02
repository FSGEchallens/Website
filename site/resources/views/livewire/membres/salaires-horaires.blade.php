<div class="salaires-horaires">
    <div class="barre">
        <h3>Salaire horaire</h3>
        @unless ($lectureSeule)
            <button type="button" class="bouton bouton--petit" wire:click="ouvrirAjout">+ Nouveau salaire</button>
        @endunless
    </div>

    @if ($confirmation)
        <div class="alerte alerte--succes" role="status">{{ $confirmation }}</div>
    @endif

    <p class="discret">
        @if ($actuel)
            Aujourd’hui : <strong>CHF {{ $actuel->montant }} / heure</strong>.
        @else
            Pas de salaire horaire valable aujourd’hui.
        @endif
        Les défraiements utilisent le salaire valable à la date de chaque cours.
    </p>

    @if ($salaires->isNotEmpty())
        <div class="tableau-conteneur">
            <table>
                <thead><tr><th>Valable dès</th><th class="nombre">CHF / heure</th><th>Motif</th>@unless ($lectureSeule)<th></th>@endunless</tr></thead>
                <tbody>
                    @foreach ($salaires as $salaire)
                        <tr wire:key="salaire-{{ $salaire->id }}" @class(['ligne-choisie' => $actuel?->id === $salaire->id])>
                            <td data-label="Valable dès">{{ $salaire->valable_des->format('d.m.Y') }}</td>
                            <td data-label="CHF / heure" class="nombre">{{ $salaire->montant }}</td>
                            <td data-label="Motif">{{ $salaire->motif }}</td>
                            @unless ($lectureSeule)
                                <td class="actions-ligne">
                                    <x-bouton-icone icone="crayon" titre="Modifier" wire:click="modifier({{ $salaire->id }})" />
                                    <x-bouton-icone icone="croix" titre="Supprimer" danger wire:click="supprimer({{ $salaire->id }})"
                                                    wire:confirm="Supprimer le salaire valable dès le {{ $salaire->valable_des->format('d.m.Y') }} ?" />
                                </td>
                            @endunless
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($ajout)
        <div class="fenetre" role="dialog" aria-modal="true" aria-labelledby="titre-salaire" x-data x-on:keydown.escape.window="$wire.fermer()">
            <div class="fenetre__boite">
                <h3 id="titre-salaire">{{ $salaireEdite ? 'Modifier le salaire horaire' : 'Nouveau salaire horaire' }}</h3>
                <form wire:submit="ajouter" novalidate>
                    <div class="grille">
                        <x-champ nom="valable_des" libelle="Valable dès le" type="date" requis />
                        <x-champ nom="montant" libelle="Montant (CHF / heure)" requis inputmode="decimal" placeholder="25.00" />
                    </div>
                    <div @class(['champ', 'champ--erreur' => $errors->has('motif')])>
                        <label for="champ-motif-salaire">Motif <span aria-hidden="true">*</span></label>
                        <textarea id="champ-motif-salaire" rows="2" wire:model="motif" maxlength="500" placeholder="Ex. brevet J+S obtenu, nouvelle saison…"></textarea>
                        @error('motif') <div class="erreur">{{ $message }}</div> @enderror
                    </div>
                    <p class="discret">Le salaire précédent reste valable jusqu’à la veille de cette date.</p>
                    <div class="actions">
                        <button type="submit" class="bouton">Enregistrer</button>
                        <button type="button" class="bouton bouton--secondaire" wire:click="fermer">Annuler</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
