<div>
    <p><a href="{{ route('inscriptions.gestion') }}">← Retour à la liste des inscriptions</a></p>

    <div class="barre">
        <h1>{{ $participant?->nomComplet() ?? 'Inscription' }}</h1>
        <div class="actions">
            @unless ($edition)
                <button type="button" class="bouton bouton--petit" wire:click="modifier">✎ Modifier</button>
                @can('supprimer-inscription')
                    <button type="button" class="bouton bouton--danger bouton--petit" wire:click="supprimer"
                            wire:confirm="Supprimer définitivement cette inscription de {{ $participant?->nomComplet() }} ? (Le participant et son représentant légal sont aussi supprimés s’ils n’ont pas d’autre inscription.)">
                        Supprimer
                    </button>
                @endcan
            @endunless
        </div>
    </div>

    @if ($confirmation)
        <div class="alerte alerte--succes" role="status">{{ $confirmation }}</div>
    @endif

    @if ($edition)
        {{-- Mode modification --}}
        @php
            $listeOuiNon = ['' => '—', '1' => 'Oui', '0' => 'Non'];
        @endphp
        <form wire:submit="enregistrer" novalidate>
            @if ($errors->any())
                <div class="alerte alerte--erreur" role="alert">
                    Les modifications n’ont pas été enregistrées : {{ implode(' ', array_unique($errors->all())) }}
                </div>
            @endif
            <div class="grille fiche-inscription">
                <section class="carte">
                    <h2>Inscription</h2>
                    <div @class(['champ', 'champ--erreur' => $errors->has('inscriptionForm.cours_id')])>
                        <label for="champ-cours">Groupe / cours</label>
                        <select id="champ-cours" wire:model="inscriptionForm.cours_id">
                            @if ($inscription->cours_id === null)
                                <option value="">— Pas encore relié à un cours —</option>
                            @endif
                            @foreach ($coursPossibles->groupBy(fn ($c) => (string) $c->groupe?->nom) as $nomGroupe => $coursDuGroupe)
                                <optgroup label="{{ $nomGroupe ?: 'Sans groupe' }}">
                                    @foreach ($coursDuGroupe as $unCours)
                                        <option value="{{ $unCours->id }}" wire:key="choix-cours-{{ $unCours->id }}">
                                            {{ $unCours->libelle() }}{{ $unCours->actif ? '' : ' (inactif)' }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        @cannot('gerer-cours')
                            <div class="aide">Vous pouvez choisir un autre cours de ce groupe.</div>
                        @endcannot
                        @error('inscriptionForm.cours_id') <div class="erreur">{{ $message }}</div> @enderror
                    </div>
                    <div class="champ">
                        <label for="champ-statut">Statut</label>
                        <select id="champ-statut" wire:model.live="inscriptionForm.statut">
                            @foreach ($inscription->statutsPossibles() as $cle => $libelle)
                                <option value="{{ $cle }}">{{ $libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="champ">
                        <label for="champ-a_facturer">À facturer</label>
                        <select id="champ-a_facturer" wire:model.live="inscriptionForm.a_facturer">
                            @foreach (\App\Models\Inscription::FACTURATION as $cle => $libelle)
                                <option value="{{ $cle }}">{{ $libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if (($inscriptionForm['a_facturer'] ?? '') === 'oui_special')
                        <x-champ nom="inscriptionForm.info_facturation" libelle="Info facturation" maxlength="255"
                                 placeholder="Ex. 1 adulte avec ses 2 jumeaux, -40 %" />
                    @endif
                </section>

                <section class="carte">
                    <h2>Gymnaste</h2>
                    <x-champ nom="gymnaste.prenom" libelle="Prénom" requis maxlength="50" />
                    <x-champ nom="gymnaste.nom" libelle="Nom" requis maxlength="50" />
                    <x-champ nom="gymnaste.date_naissance" libelle="Date de naissance" type="date" />
                    <x-champ-liste nom="gymnaste.sexe" libelle="Sexe" vide="—" :options="\App\Models\Participant::SEXES" />
                    <x-champ-liste nom="gymnaste.nationalite" libelle="Nationalité" vide="—" :options="\App\Models\Participant::NATIONALITES" />
                    <x-champ-liste nom="gymnaste.langue_maternelle" libelle="Langue maternelle" vide="—" :options="\App\Models\Participant::LANGUES" />
                    <x-champ nom="gymnaste.avs" libelle="N° AVS" placeholder="756.1234.5678.97" maxlength="16" inputmode="numeric" oninput="formaterAvs(this)" onblur="formaterAvs(this)" />
                    <x-champ nom="gymnaste.no_fsg" libelle="N° FSG" maxlength="20" />
                    <x-champ-mobile champ="gymnaste.mobile" champ-pays="gymnaste.mobile_pays" :pays="$gymnaste['mobile_pays'] ?? 'CH'" />
                    <x-champ nom="gymnaste.email" libelle="E-mail" type="email" maxlength="255" />
                    @foreach (['droit_image' => 'Droit à l’image', 'autorisation_soins' => 'Autorisation de soins', 'etudiant' => 'Étudiant·e / apprenti·e'] as $champ => $libelle)
                        @if ($champ !== 'autorisation_soins' || ! $participant?->est_le_payeur)
                            <div class="champ">
                                <label for="champ-gymnaste-{{ $champ }}">{{ $libelle }}</label>
                                <select id="champ-gymnaste-{{ $champ }}" wire:model="gymnaste.{{ $champ }}">
                                    @foreach ($listeOuiNon as $valeur => $texte)
                                        <option value="{{ $valeur }}">{{ $texte }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                    @endforeach
                </section>

                <section class="carte">
                    <h2>{{ $participant?->est_le_payeur ? 'Adresse et coordonnées' : 'Représentant légal' }}</h2>
                    @if ($famille->isNotEmpty())
                        <p class="discret">Ces coordonnées sont communes à toute la famille ({{ $famille->count() + 1 }} inscriptions).</p>
                    @endif
                    @unless ($participant?->est_le_payeur)
                        <x-champ nom="representant.prenom" libelle="Prénom" requis maxlength="50" />
                        <x-champ nom="representant.nom" libelle="Nom" requis maxlength="50" />
                    @endunless
                    <x-champ nom="representant.rue" libelle="Rue" maxlength="60" />
                    <x-champ nom="representant.numero" libelle="N°" maxlength="10" />
                    <x-champ nom="representant.npa" libelle="NPA" maxlength="10" />
                    <x-champ nom="representant.localite" libelle="Localité" maxlength="40" />
                    <x-champ-liste nom="representant.pays" libelle="Pays" :options="collect(\App\Support\Indicatifs::liste())->map(fn ($p) => $p['nom'])->all()" />
                    <x-champ-mobile champ="representant.mobile" champ-pays="representant.mobile_pays" :pays="$representant['mobile_pays'] ?? 'CH'" />
                    <x-champ nom="representant.email" libelle="E-mail" type="email" maxlength="255" />
                    @unless ($participant?->est_le_payeur)
                        <x-champ nom="representant.date_naissance" libelle="Date de naissance" type="date" />
                    @endunless
                </section>
            </div>

            <div class="actions">
                <button type="submit" class="bouton">Enregistrer</button>
                <button type="button" class="bouton bouton--secondaire" wire:click="annuler">Annuler</button>
            </div>
        </form>
    @else
        {{-- Mode lecture : un champ par ligne --}}
        <div class="grille fiche-inscription">
            <section class="carte">
                <h2>Inscription</h2>
                <dl class="details">
                    <dt>Groupe</dt><dd>{{ $inscription->cours?->groupe?->nom ?? '—' }}</dd>
                    <dt>Cours</dt>
                    <dd>
                        @if ($inscription->cours)
                            {{ $inscription->cours->libelle() }}
                            @foreach ($inscription->cours->sessions as $session)
                                <br><span class="discret">Session {{ $loop->iteration }} : {{ $session->libelleHoraire() }}</span>
                            @endforeach
                        @else
                            <span class="discret">Pas encore relié à un cours</span>
                        @endif
                    </dd>
                    <dt>Statut</dt><dd>{{ $inscription->libelleStatut() }}</dd>
                    <dt>À facturer</dt><dd>{{ $inscription->libelleFacturation() }}</dd>
                    @if ($inscription->info_facturation)
                        <dt>Info facturation</dt><dd>{{ $inscription->info_facturation }}</dd>
                    @endif
                    <dt>Inscrit le</dt><dd>{{ $inscription->date_inscription?->timezone('Europe/Zurich')->format('d.m.Y à H:i') ?? '—' }}</dd>
                    <dt>Conditions générales</dt><dd>{{ $ouiNon($inscription->conditions_acceptees) }}</dd>
                    <dt>Bénévolat</dt><dd>{{ $ouiNon($inscription->benevolat_accepte) }}</dd>
                    @if ($inscription->remarque)
                        <dt>Remarque</dt><dd>{!! nl2br(e($inscription->remarque)) !!}</dd>
                    @endif
                </dl>
            </section>

            <section class="carte">
                <h2>Gymnaste</h2>
                @if ($participant)
                    <dl class="details">
                        <dt>Prénom</dt><dd>{{ $participant->prenom }}</dd>
                        <dt>Nom</dt><dd>{{ $participant->nom }}</dd>
                        <dt>Naissance</dt>
                        <dd>
                            {{ $participant->date_naissance?->format('d.m.Y') ?? '—' }}
                            @if ($participant->age() !== null)
                                <span class="discret">({{ $participant->age() }} ans{{ $participant->estMineur() ? ', mineur·e' : '' }})</span>
                            @endif
                        </dd>
                        <dt>Sexe</dt><dd>{{ \App\Models\Participant::SEXES[$participant->sexe] ?? '—' }}</dd>
                        <dt>Nationalité</dt><dd>{{ \App\Models\Participant::NATIONALITES[$participant->nationalite] ?? '—' }}</dd>
                        <dt>Langue maternelle</dt><dd>{{ \App\Models\Participant::LANGUES[$participant->langue_maternelle] ?? '—' }}</dd>
                        <dt>N° AVS</dt><dd>{{ $participant->avs ?? '—' }}</dd>
                        <dt>N° FSG</dt><dd>{{ $participant->no_fsg ?? '—' }}</dd>
                        <dt>Mobile</dt><dd>@if ($participant->mobile)<a href="tel:{{ str_replace(' ', '', $participant->mobile) }}">{{ $participant->mobile }}</a>@else — @endif</dd>
                        <dt>E-mail</dt><dd>@if ($participant->email)<a href="mailto:{{ $participant->email }}">{{ $participant->email }}</a>@else — @endif</dd>
                        <dt>Droit à l’image</dt><dd>{{ $ouiNon($participant->droit_image) }}</dd>
                        @unless ($participant->est_le_payeur)
                            <dt>Autorisation de soins</dt><dd>{{ $ouiNon($participant->autorisation_soins) }}</dd>
                        @endunless
                        <dt>Étudiant·e / apprenti·e</dt>
                        <dd>
                            {{ $ouiNon($participant->etudiant) }}
                            @if ($participant->carte_etudiant)
                                · <a href="{{ route('inscriptions.carte', $inscription->id) }}" target="_blank" rel="noopener">Voir la carte</a>
                            @endif
                        </dd>
                    </dl>
                @endif
            </section>

            <section class="carte">
                <h2>{{ $participant?->est_le_payeur ? 'Adresse et coordonnées' : 'Représentant légal' }}</h2>
                @if ($payeur)
                    <dl class="details">
                        @unless ($participant?->est_le_payeur)
                            <dt>Prénom</dt><dd>{{ $payeur->prenom }}</dd>
                            <dt>Nom</dt><dd>{{ $payeur->nom }}</dd>
                        @endunless
                        <dt>Rue</dt><dd>{{ $payeur->rue ?? '—' }}</dd>
                        <dt>N°</dt><dd>{{ $payeur->numero ?? '—' }}</dd>
                        <dt>NPA</dt><dd>{{ $payeur->npa ?? '—' }}</dd>
                        <dt>Localité</dt><dd>{{ $payeur->localite ?? '—' }}</dd>
                        <dt>Pays</dt><dd>{{ \App\Support\Indicatifs::liste()[$payeur->pays ?: 'CH']['nom'] ?? $payeur->pays }}</dd>
                        <dt>Mobile</dt><dd>@if ($payeur->mobile)<a href="tel:{{ str_replace(' ', '', $payeur->mobile) }}">{{ $payeur->mobile }}</a>@else — @endif</dd>
                        <dt>E-mail</dt><dd>@if ($payeur->email)<a href="mailto:{{ $payeur->email }}">{{ $payeur->email }}</a>@else — @endif</dd>
                        @unless ($participant?->est_le_payeur)
                            <dt>Naissance</dt><dd>{{ $payeur->date_naissance?->format('d.m.Y') ?? '—' }}</dd>
                        @endunless
                    </dl>
                @endif
            </section>
        </div>
    @endif

    <section class="carte">
        <h2>Historique du statut et de la facturation</h2>
        @if ($historique->isEmpty())
            <p class="discret">Aucun changement enregistré pour le moment.</p>
        @else
            <div class="tableau-conteneur">
                <table>
                    <thead><tr><th>Date</th><th>Auteur</th><th>Changement</th><th>De</th><th>À</th></tr></thead>
                    <tbody>
                        @foreach ($historique as $changement)
                            <tr wire:key="historique-{{ $changement->id }}">
                                <td data-label="Date">{{ $changement->created_at?->timezone('Europe/Zurich')->format('d.m.Y H:i') }}</td>
                                <td data-label="Auteur">{{ $changement->auteur ?? 'Automatique' }}</td>
                                <td data-label="Changement">{{ $changement->libelleChamp() }}</td>
                                <td data-label="De">{{ $changement->libelleValeur($changement->avant) }}</td>
                                <td data-label="À">{{ $changement->libelleValeur($changement->apres) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if ($famille->isNotEmpty())
        <section class="carte">
            <h2>Autres inscriptions de la famille (même représentant légal)</h2>
            <div class="tableau-conteneur">
                <table>
                    <thead><tr><th>Prénom</th><th>Nom</th><th>Groupe / cours</th><th>Statut</th><th>Inscrit le</th></tr></thead>
                    <tbody>
                        @foreach ($famille as $autre)
                            <tr wire:key="famille-{{ $autre->id }}">
                                <td data-label="Prénom"><a href="{{ route('inscriptions.fiche', $autre->id) }}">{{ $autre->participant?->prenom }}</a></td>
                                <td data-label="Nom">{{ $autre->participant?->nom }}</td>
                                <td data-label="Groupe / cours">{{ $autre->cours ? $autre->cours->groupe?->nom.' – '.$autre->cours->libelle() : '—' }}</td>
                                <td data-label="Statut">{{ $autre->libelleStatut() }}</td>
                                <td data-label="Inscrit le">{{ $autre->date_inscription?->timezone('Europe/Zurich')->format('d.m.Y H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
