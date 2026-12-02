<div class="page-decompte">
    <p><a href="{{ route('defraiements.index') }}">← Mes défraiements</a>
        @can('controler-defraiements') · <a href="{{ route('defraiements.controle') }}">Contrôle des défraiements</a> @endcan
    </p>

    <div class="barre">
        @if ($editionTitre)
            <form wire:submit="enregistrerTitre" class="titre-decompte" novalidate x-data x-on:keydown.escape="$wire.annulerTitre()">
                <input type="text" wire:model="titre" maxlength="150" aria-label="Titre du décompte" autofocus>
                <button type="submit" class="bouton bouton--petit">OK</button>
                <button type="button" class="lien" wire:click="annulerTitre">Annuler</button>
                @error('titre') <div class="erreur">{{ $message }}</div> @enderror
            </form>
        @else
            <h1>
                {{ $decompte->titre }}
                @if ($modifiable)
                    <button type="button" class="lien titre-decompte__modifier" wire:click="modifierTitre" title="Modifier le titre">✎ Modifier</button>
                @endif
            </h1>
        @endif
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

    {{-- Ajout d'une ligne (auteur, décompte ouvert) : fenêtre en 2 étapes (choix du type, puis saisie). --}}
    @if ($modifiable && $fenetre !== null)
        @php
            $choixTypes = [
                'cours' => ['Cours donné', 'Durée × salaire horaire'],
                'forfait_cours' => ['Forfait cours', $chf($tarifs['forfait_cours']).' par jour'],
                'forfait_arbitrage' => ['Forfait arbitrage', $chf($tarifs['forfait_arbitrage']).' par jour'],
                'km' => ['Déplacement', $chf($tarifs['km']).' par km'],
                'frais_justifie' => ['Frais avec justificatif', 'Ticket, matériel… (scan ou photo obligatoire)'],
                'frais_simple' => ['Frais sans justificatif', 'Photocopies, petit matériel…'],
            ];
        @endphp
        <div class="fenetre" role="dialog" aria-modal="true" aria-labelledby="titre-ajout" wire:key="fenetre-ajout-{{ $fenetre }}"
             x-data x-on:keydown.escape.window="$wire.fermerAjout()">
            <div class="fenetre__boite fenetre__boite--large">
                @if ($fenetre === 'choix')
                    <h3 id="titre-ajout">Que voulez-vous ajouter ?</h3>
                    <div class="choix-ligne-decompte">
                        @foreach ($choixTypes as $cle => [$libelleChoix, $detailChoix])
                            <button type="button" class="choix-ligne-decompte__bouton" wire:click="choisirType('{{ $cle }}')" wire:key="choix-{{ $cle }}">
                                <strong>{{ $libelleChoix }}</strong>
                                <span class="discret">{{ $detailChoix }}</span>
                            </button>
                        @endforeach
                    </div>
                    <div class="actions">
                        <button type="button" class="bouton bouton--secondaire" wire:click="fermerAjout">Annuler</button>
                    </div>
                @else
                    <h3 id="titre-ajout">{{ $ligneEditee ? 'Modifier : ' : '' }}{{ $choixTypes[$type][0] ?? 'Ajouter' }} <small class="discret">— {{ $choixTypes[$type][1] ?? '' }}</small></h3>
                    <form wire:submit="ajouter" novalidate>
                        <div class="grille">
                    <x-champ nom="date" libelle="Date" type="date" requis />

                    @if ($type === 'cours')
                        <div class="champ">
                            <label for="champ-groupe">Groupe (facultatif)</label>
                            <select id="champ-groupe" wire:model="groupe_id">
                                <option value="">—</option>
                                @foreach ($groupes as $unGroupe)
                                    <option value="{{ $unGroupe->id }}" wire:key="groupe-{{ $unGroupe->id }}">{{ $unGroupe->nom }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="champ">
                            <label for="champ-salaire">Salaire horaire</label>
                            <input id="champ-salaire" type="text" readonly class="lecture-seule"
                                   value="{{ $tarifs['cours'] !== null ? $chf($tarifs['cours']) : 'Pas encore renseigné' }}">
                            <div class="aide">Fixé par le comité dans votre fiche membre.</div>
                        </div>
                        <x-champ nom="minutes" libelle="Durée (minutes)" requis inputmode="numeric" placeholder="90" />
                    @elseif ($type === 'km')
                        <div class="champ">
                            <label for="champ-prix-km">Prix par km</label>
                            <input id="champ-prix-km" type="text" readonly class="lecture-seule" value="{{ $chf($tarifs['km']) }}">
                            <div class="aide">Fixé par le comité.</div>
                        </div>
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
                        <label for="champ-justificatif">Justificatif (scan ou photo) @unless ($ligneEditee)<span aria-hidden="true">*</span>@endunless</label>
                        <input id="champ-justificatif" type="file" wire:model="justificatif" accept="application/pdf,image/jpeg,image/png,image/webp">
                        <div class="aide">
                            PDF ou image, 10 Mo au maximum.
                            @if ($ligneEditee && ($justificatifActuel = $decompte->lignes->firstWhere('id', $ligneEditee)?->justificatif_nom))
                                Justificatif actuel : {{ $justificatifActuel }} (gardé si vous n’en choisissez pas un autre).
                            @endif
                        </div>
                        <span wire:loading wire:target="justificatif" class="discret">Envoi en cours…</span>
                        <div class="erreur" x-show="erreurFichier" x-text="erreurFichier" x-cloak role="alert"></div>
                        @error('justificatif') <div class="erreur">{{ $message }}</div> @enderror
                    </div>
                @endif

                        <div class="actions">
                            <button type="submit" class="bouton" wire:loading.attr="disabled" wire:target="ajouter, justificatif">{{ $ligneEditee ? 'Enregistrer' : 'Ajouter' }}</button>
                            @unless ($ligneEditee)
                                <button type="button" class="bouton bouton--secondaire" wire:click="ouvrirAjout">← Autre choix</button>
                            @endunless
                            <button type="button" class="bouton bouton--secondaire" wire:click="fermerAjout">Annuler</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    @endif

    {{-- Lignes, par partie, avec sous-totaux --}}
    <section class="carte">
        <div class="barre">
            <h2>Détail</h2>
            @if ($modifiable)
                <button type="button" class="bouton" wire:click="ouvrirAjout">+ Ajouter</button>
            @endif
        </div>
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
                                                <span class="actions-ligne">
                                                    <button type="button" class="bouton-icone" wire:click="modifierLigne({{ $ligne->id }})" title="Modifier la ligne" aria-label="Modifier la ligne">
                                                        <x-icone nom="crayon" :taille="16" />
                                                    </button>
                                                    <button type="button" class="bouton-icone bouton-icone--danger" wire:click="supprimerLigne({{ $ligne->id }})"
                                                            wire:confirm="Supprimer cette ligne ?" title="Supprimer la ligne" aria-label="Supprimer la ligne">
                                                        <x-icone nom="croix" :taille="16" />
                                                    </button>
                                                </span>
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
                    <x-champ nom="iban" libelle="IBAN du compte pour le paiement" requis placeholder="CH93 0076 2011 6238 5295 7" maxlength="42" autocomplete="off"
                             modificateur=".live.blur" oninput="formaterIban(this)" spellcheck="false"
                             :aide="$ibanValide ? '✔ IBAN valable.' : 'Sur votre carte bancaire ou dans votre e-banking. Vérifié automatiquement.'" />
                    <x-champ nom="titulaire" libelle="Titulaire du compte" requis maxlength="150" modificateur=".live.blur" />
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
