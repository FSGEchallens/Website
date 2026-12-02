<div class="page-decompte">
    <p><a href="{{ route('defraiements.index') }}">← Mes défraiements</a>
        @can('controler-defraiements') · <a href="{{ route('defraiements.controle') }}">Contrôle des défraiements</a> @endcan
    </p>

    <div class="barre">
        <h1>{{ $decompte->titre }}</h1>
        <div class="actions">
            <span class="badge badge--decompte-{{ $decompte->statut }}">{{ $decompte->libelleStatut() }}</span>
            <a class="bouton bouton--secondaire bouton--petit" href="{{ route('defraiements.pdf', $decompte) }}" target="_blank">PDF (avec justificatifs)</a>
            @if ($modifiable)
                <button type="button" class="bouton bouton--danger bouton--petit" wire:click="supprimerDecompte"
                        wire:confirm="Supprimer définitivement ce décompte et toutes ses lignes ?">Supprimer le décompte</button>
            @endif
        </div>
    </div>
    <p class="discret">
        {{ $decompte->user?->nomComplet() }}
        @if ($decompte->envoye_le) · envoyé le {{ $decompte->envoye_le->timezone('Europe/Zurich')->format('d.m.Y') }} @endif
        @if ($decompte->paye_le) · payé le {{ $decompte->paye_le->timezone('Europe/Zurich')->format('d.m.Y') }}@if ($decompte->payeur) par {{ $decompte->payeur->nomComplet() }}@endif @endif
    </p>

    @if ($confirmation)
        <div class="alerte alerte--succes" role="status">{{ $confirmation }}</div>
    @endif

    @if ($decompte->note_controle && $decompte->estOuvert())
        <div class="alerte alerte--erreur" role="alert"><strong>À corriger (renvoyé par le comité) :</strong> {{ $decompte->note_controle }}</div>
    @endif

    <div class="alerte alerte--info">
        <strong>Important :</strong> conservez tous les justificatifs originaux (tickets, factures, quittances) jusqu’au paiement du décompte.
    </div>

    {{-- Ajout d'une ligne (auteur, décompte ouvert) --}}
    @if ($modifiable)
        <section class="carte">
            <h2>Ajouter</h2>
            <form wire:submit="ajouter" novalidate>
                <div class="grille">
                    <div class="champ">
                        <label for="champ-type">Type</label>
                        <select id="champ-type" wire:model.live="type">
                            <option value="cours">Cours donné (durée × salaire horaire)</option>
                            <option value="forfait_cours">Forfait cours ({{ $chf($tarifs['forfait_cours']) }} par jour)</option>
                            <option value="forfait_arbitrage">Forfait arbitrage ({{ $chf($tarifs['forfait_arbitrage']) }} par jour)</option>
                            <option value="km">Déplacement ({{ $chf($tarifs['km']) }} par km)</option>
                            <option value="frais_justifie">Frais avec justificatif (ticket, matériel…)</option>
                            <option value="frais_simple">Frais sans justificatif (photocopies, petit matériel…)</option>
                        </select>
                    </div>
                    <x-champ nom="date" libelle="Date" type="date" requis />

                    @if ($type === 'cours')
                        <x-champ nom="minutes" libelle="Durée (minutes)" requis inputmode="numeric" placeholder="90" />
                        <div class="champ">
                            <label for="champ-salaire">Salaire horaire</label>
                            <input id="champ-salaire" type="text" readonly class="lecture-seule"
                                   value="{{ $tarifs['cours'] !== null ? $chf($tarifs['cours']) : 'Pas encore renseigné' }}">
                            <div class="aide">Fixé par le comité dans votre fiche membre.</div>
                        </div>
                        <div class="champ">
                            <label for="champ-groupe">Groupe (facultatif)</label>
                            <select id="champ-groupe" wire:model="groupe_id">
                                <option value="">—</option>
                                @foreach ($groupes as $unGroupe)
                                    <option value="{{ $unGroupe->id }}" wire:key="groupe-{{ $unGroupe->id }}">{{ $unGroupe->nom }}</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif ($type === 'km')
                        <x-champ nom="km" libelle="Kilomètres (total)" requis inputmode="decimal" placeholder="42" />
                    @elseif (in_array($type, ['frais_justifie', 'frais_simple'], true))
                        <x-champ nom="montant" libelle="Montant (CHF)" requis inputmode="decimal" placeholder="12,50" />
                    @endif
                </div>

                <x-champ nom="description"
                         :libelle="match ($type) { 'km' => 'Trajet', 'cours', 'forfait_cours', 'forfait_arbitrage' => 'Précision (facultatif)', default => 'Description' }"
                         :requis="in_array($type, ['km', 'frais_justifie', 'frais_simple'], true)" maxlength="255"
                         :placeholder="match ($type) { 'km' => 'Echallens – Lausanne et retour', 'cours' => 'Ex. Agrès kids, remplacement', 'frais_justifie' => 'Ex. billet de train pour le cours J+S', 'frais_simple' => 'Ex. photocopies', default => '' }" />

                @if ($type === 'frais_justifie')
                    <div @class(['champ', 'champ--erreur' => $errors->has('justificatif')]) x-data="controleFichiers(10, ['pdf', 'jpg', 'jpeg', 'png', 'webp'])" x-on:change.capture="verifier($event)">
                        <label for="champ-justificatif">Justificatif (scan ou photo) <span aria-hidden="true">*</span></label>
                        <input id="champ-justificatif" type="file" wire:model="justificatif" accept="application/pdf,image/jpeg,image/png,image/webp">
                        <div class="aide">PDF ou image, 10 Mo au maximum.</div>
                        <span wire:loading wire:target="justificatif" class="discret">Envoi en cours…</span>
                        <div class="erreur" x-show="erreurFichier" x-text="erreurFichier" x-cloak role="alert"></div>
                        @error('justificatif') <div class="erreur">{{ $message }}</div> @enderror
                    </div>
                @endif

                <div class="actions">
                    <button type="submit" class="bouton" wire:loading.attr="disabled" wire:target="ajouter, justificatif">Ajouter la ligne</button>
                </div>
            </form>
        </section>
    @endif

    {{-- Lignes, par partie, avec sous-totaux --}}
    <section class="carte">
        <h2>Détail</h2>
        @if ($decompte->lignes->isEmpty())
            <p class="discret">Aucune ligne pour le moment.</p>
        @else
            <div class="tableau-conteneur">
                <table class="tableau-decompte">
                    <thead>
                        <tr><th>Date</th><th>Type</th><th>Description</th><th class="nombre">Quantité</th><th class="nombre">Taux</th><th class="nombre">Montant</th><th></th></tr>
                    </thead>
                    @foreach (\App\Models\LigneDecompte::SECTIONS as $titreSection => $types)
                        @php
                            $lignesSection = $decompte->lignes->whereIn('type', $types);
                        @endphp
                        @if ($lignesSection->isNotEmpty())
                            <tbody wire:key="section-{{ $loop->index }}">
                                <tr class="tableau-decompte__section"><th colspan="7">{{ $titreSection }}</th></tr>
                                @foreach ($lignesSection as $ligne)
                                    <tr wire:key="ligne-{{ $ligne->id }}">
                                        <td data-label="Date">{{ $ligne->date->format('d.m.Y') }}</td>
                                        <td data-label="Type">{{ $ligne->libelleType() }}</td>
                                        <td data-label="Description">
                                            {{ $ligne->libelleDescription() }}
                                            @if ($ligne->justificatif)
                                                <br><a href="{{ route('defraiements.justificatif', $ligne) }}" target="_blank">📎 {{ $ligne->justificatif_nom ?: 'Justificatif' }}</a>
                                            @endif
                                        </td>
                                        <td data-label="Quantité" class="nombre">{{ $ligne->libelleQuantite() }}</td>
                                        <td data-label="Taux" class="nombre">{{ $chf((float) $ligne->taux) }}{{ $ligne->type === 'cours' ? ' / h' : '' }}</td>
                                        <td data-label="Montant" class="nombre">{{ $chf((float) $ligne->montant) }}</td>
                                        <td>
                                            @if ($modifiable)
                                                <button type="button" class="lien lien--danger" wire:click="supprimerLigne({{ $ligne->id }})" wire:confirm="Supprimer cette ligne ?">Supprimer</button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                                <tr class="tableau-decompte__sous-total">
                                    <td colspan="5">Sous-total {{ mb_strtolower($titreSection) }}</td>
                                    <td class="nombre">{{ $chf((float) $lignesSection->sum('montant')) }}</td><td></td>
                                </tr>
                            </tbody>
                        @endif
                    @endforeach
                    <tfoot>
                        <tr class="tableau-decompte__total"><td colspan="5">Total à verser</td><td class="nombre">{{ $chf($decompte->total()) }}</td><td></td></tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </section>

    {{-- Envoi (auteur) : IBAN + certification --}}
    @if ($modifiable)
        <section class="carte">
            <h2>Envoyer le décompte</h2>
            <p class="discret">Quand la période est terminée, envoyez le décompte au comité. Il ne sera plus modifiable ensuite.</p>
            <form wire:submit="envoyer" novalidate>
                <div class="grille">
                    <x-champ nom="iban" libelle="IBAN du compte pour le paiement" requis placeholder="CH93 0076 2011 6238 5295 7" maxlength="42" autocomplete="off" />
                    <x-champ nom="titulaire" libelle="Titulaire du compte" requis maxlength="150" />
                </div>
                <div @class(['champ', 'champ--erreur' => $errors->has('certifie')])>
                    <label class="case-simple">
                        <input type="checkbox" wire:model="certifie">
                        <span>Je certifie que les heures et les frais de ce décompte sont exacts, qu’ils ont bien été engagés pour la FSG Echallens
                            et qu’ils ne sont pas remboursés par ailleurs. Je garde les justificatifs originaux jusqu’au paiement. <span aria-hidden="true">*</span></span>
                    </label>
                    @error('certifie') <div class="erreur">{{ $message }}</div> @enderror
                </div>
                @error('envoi') <div class="erreur">{{ $message }}</div> @enderror
                <div class="actions">
                    <button type="submit" class="bouton" wire:confirm="Envoyer le décompte ({{ $chf($decompte->total()) }}) ? Il ne sera plus modifiable.">Envoyer au comité</button>
                </div>
            </form>
        </section>
    @endif

    {{-- Contrôle (comité, caissier·ère) --}}
    @if (! $decompte->estOuvert())
        <section class="carte">
            <h2>Contrôle et paiement</h2>
            <dl class="details">
                <dt>Compte</dt><dd>{{ \App\Rules\Iban::formater($decompte->iban) ?? '—' }}@if ($decompte->titulaire_compte) ({{ $decompte->titulaire_compte }})@endif</dd>
                <dt>Validations</dt>
                <dd>
                    {{ $decompte->validateurs->count() }} / {{ \App\Models\Decompte::VALIDATIONS_REQUISES }}
                    @foreach ($decompte->validateurs as $validateur)
                        <br><span class="discret">✔ {{ $validateur->nomComplet() }}, le {{ $validateur->pivot->created_at?->timezone('Europe/Zurich')->format('d.m.Y') }}</span>
                    @endforeach
                </dd>
            </dl>

            <div class="actions">
                @if ($peutValider)
                    <button type="button" class="bouton" wire:click="valider" wire:confirm="Valider ce décompte ({{ $chf($decompte->total()) }}) ?">✔ Valider</button>
                @endif
                @if ($peutPayer)
                    <button type="button" class="bouton" wire:click="payer" wire:confirm="Le montant de {{ $chf($decompte->total()) }} a-t-il bien été versé ?">Marquer comme payé</button>
                @endif
            </div>

            @if ($peutRenvoyer)
                <form wire:submit="renvoyer" class="renvoi-decompte" novalidate>
                    <div @class(['champ', 'champ--erreur' => $errors->has('note')])>
                        <label for="champ-note">Renvoyer à l’auteur pour correction</label>
                        <textarea id="champ-note" rows="2" wire:model="note" maxlength="1000" placeholder="Ce qu’il faut corriger…"></textarea>
                        @error('note') <div class="erreur">{{ $message }}</div> @enderror
                    </div>
                    <button type="submit" class="bouton bouton--secondaire bouton--petit">Renvoyer pour correction</button>
                </form>
            @endif
        </section>
    @endif
</div>
