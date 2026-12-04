<div class="page-inscription espace-famille">
    @assets
        <script type="module" src="{{ asset('vendor/altcha/fr-fr.js') }}"></script>
        <script type="module" src="{{ asset('vendor/altcha/altcha.min.js') }}"></script>
    @endassets

    <h1>Modifier mes inscriptions</h1>

    @if ($info)
        <div class="alerte alerte--succes" role="status">{{ $info }}</div>
    @endif

    @if (! $connecte && ! $enAttente)
        {{-- Étape 1 : adresse e-mail --}}
        <div class="carte carte--etroite">
            <p>Indiquez l’adresse e-mail donnée lors de l’inscription. Nous vous envoyons un code à 6 chiffres pour voir et corriger vos inscriptions et celles de vos enfants (adresse, mobile, date de naissance, n° AVS…).</p>

            <form wire:submit="demanderCode" novalidate>
                <x-champ nom="email" libelle="Adresse e-mail" type="email" requis maxlength="255" autocomplete="email" autofocus />

                {{-- Champ piège : invisible pour les humains. --}}
                <div class="champ-piege" aria-hidden="true">
                    <label for="champ-site-web">Site web</label>
                    <input id="champ-site-web" type="text" wire:model="site_web" tabindex="-1" autocomplete="off">
                </div>

                <div @class(['champ', 'champ--erreur' => $errors->has('altcha')])
                     x-data x-on:altcha-reinitialiser.window="$refs.altcha?.reset?.()">
                    <div wire:ignore>
                        <altcha-widget x-ref="altcha" challenge="{{ route('altcha.defi') }}" language="fr-fr" name="altcha"
                                       x-on:statechange="$wire.$set('altcha', $event.detail.state === 'verified' ? $event.detail.payload : '', false)"></altcha-widget>
                    </div>
                    @error('altcha') <div class="erreur">{{ $message }}</div> @enderror
                </div>

                <div class="actions">
                    <button type="submit" class="bouton">
                        <span wire:loading.remove wire:target="demanderCode">Recevoir un code</span>
                        <span wire:loading wire:target="demanderCode">Envoi…</span>
                    </button>
                </div>
            </form>
            <p class="discret">Pas encore inscrit·e ? <a href="{{ route('inscription') }}">S’inscrire à un cours</a></p>
        </div>
    @elseif (! $connecte)
        {{-- Étape 2 : code reçu par e-mail --}}
        <div class="carte carte--etroite">
            <p>Si l’adresse <strong>{{ $enAttente }}</strong> correspond à une inscription, nous venons de lui envoyer un code à 6 chiffres, valable {{ \App\Livewire\Inscriptions\EspaceFamille::VALIDITE_CODE_MINUTES }} minutes.</p>

            <form wire:submit="verifierCode" novalidate>
                <x-champ nom="code" libelle="Code reçu par e-mail" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}"
                         maxlength="6" autofocus class="code"
                         x-data x-on:input="$el.value = $el.value.replace(/\D/g, '').slice(0, 6)" />
                <div class="actions">
                    <button type="submit" class="bouton">Continuer</button>
                    <button type="button" class="bouton bouton--secondaire" wire:click="autreAdresse">Autre adresse / nouveau code</button>
                </div>
            </form>
            <p class="discret">Rien reçu ? Regardez dans vos courriers indésirables (spam), ou vérifiez l’adresse : c’est celle donnée lors de l’inscription.</p>
        </div>
    @else
        {{-- Étape 3 : inscriptions de la famille --}}
        <p>Voici vos inscriptions. Vous pouvez corriger vos coordonnées et les informations des gymnastes. Pour annuler une inscription ou annoncer une démission, utilisez le bouton à côté du cours. Pour changer de cours, écrivez-nous depuis la page <a href="{{ route('contact') }}">Contact</a>.</p>

        @foreach ($payeurs as $payeur)
            @php
                $soi = $payeur->participants->contains('est_le_payeur', true);
            @endphp
            <section class="carte" wire:key="payeur-{{ $payeur->id }}">
                @if ($edition === 'payeur-'.$payeur->id)
                    <h2>{{ $soi ? 'Vos coordonnées' : 'Représentant légal' }}</h2>
                    <form wire:submit="enregistrer" novalidate>
                        <div class="grille">
                            <x-champ nom="donnees.prenom" libelle="Prénom" requis maxlength="50" />
                            <x-champ nom="donnees.nom" libelle="Nom" requis maxlength="50" />
                        </div>
                        <div class="grille grille--adresse">
                            <x-champ nom="donnees.rue" libelle="Rue" requis maxlength="60" />
                            <x-champ nom="donnees.numero" libelle="N°" maxlength="10" />
                            <span></span>
                        </div>
                        <div class="grille">
                            <x-champ nom="donnees.npa" libelle="NPA" requis maxlength="10" inputmode="numeric" />
                            <x-champ nom="donnees.localite" libelle="Localité" requis maxlength="40" />
                            <x-champ-liste nom="donnees.pays" libelle="Pays" requis :options="$listePays" />
                        </div>
                        <div class="grille">
                            <x-champ-mobile champ="donnees.mobile" champ-pays="donnees.mobile_pays" :pays="$donnees['mobile_pays'] ?? 'CH'" requis />
                            <x-champ nom="donnees.email" libelle="E-mail" type="email" requis maxlength="255"
                                     aide="Les prochains codes et e-mails du club arriveront à cette adresse." />
                        </div>
                        <div class="actions">
                            <button type="submit" class="bouton">Enregistrer</button>
                            <button type="button" class="bouton bouton--secondaire" wire:click="annuler">Annuler</button>
                        </div>
                    </form>
                @else
                    <div class="espace-famille__entete">
                        <h2>{{ $soi ? 'Vos coordonnées' : 'Représentant légal : '.$payeur->nomComplet() }}</h2>
                        <button type="button" class="bouton bouton--secondaire" wire:click="modifierPayeur({{ $payeur->id }})">✎ Modifier</button>
                    </div>
                    <p>
                        @if ($soi) {{ $payeur->nomComplet() }}<br> @endif
                        {{ $payeur->adresse() ?: '—' }}@if ($payeur->pays && $payeur->pays !== 'CH'), {{ $listePays[$payeur->pays] ?? $payeur->pays }}@endif<br>
                        {{ $payeur->mobile ?? '—' }} · {{ $payeur->email }}
                    </p>
                @endif

                @foreach ($payeur->participants as $participant)
                    <div class="espace-famille__gymnaste" wire:key="participant-{{ $participant->id }}">
                        @if ($edition === 'participant-'.$participant->id)
                            <h3>{{ $participant->nomComplet() }}</h3>
                            <form wire:submit="enregistrer" novalidate>
                                <div class="grille">
                                    <x-champ nom="donnees.prenom" libelle="Prénom" requis maxlength="50" />
                                    <x-champ nom="donnees.nom" libelle="Nom" requis maxlength="50" />
                                </div>
                                <div class="grille">
                                    <x-champ nom="donnees.date_naissance" libelle="Date de naissance" type="date" requis max="{{ now()->toDateString() }}" />
                                    <x-champ nom="donnees.avs" libelle="N° AVS" placeholder="756.1234.5678.97" maxlength="16" inputmode="numeric"
                                             oninput="formaterAvs(this)" onblur="formaterAvs(this)" aide="Sur la carte d’assurance maladie." />
                                </div>
                                <div class="grille">
                                    <x-champ-liste nom="donnees.sexe" libelle="Sexe" requis vide="— Choisir —" :options="\App\Models\Participant::SEXES" />
                                    <x-champ-liste nom="donnees.nationalite" libelle="Nationalité" requis vide="— Choisir —" :options="\App\Models\Participant::NATIONALITES" />
                                    <x-champ-liste nom="donnees.langue_maternelle" libelle="Langue maternelle" requis vide="— Choisir —" :options="\App\Models\Participant::LANGUES" />
                                </div>
                                @unless ($participant->est_le_payeur)
                                    <div class="grille">
                                        <x-champ-mobile champ="donnees.mobile" champ-pays="donnees.mobile_pays" :pays="$donnees['mobile_pays'] ?? 'CH'" libelle="Mobile du/de la gymnaste" aide="Facultatif." />
                                        <x-champ nom="donnees.email" libelle="E-mail du/de la gymnaste" type="email" maxlength="255" aide="Facultatif." />
                                    </div>
                                @endunless
                                <div class="grille">
                                    <x-champ-liste nom="donnees.droit_image" libelle="Publication de photos autorisée" requis vide="— Choisir —" :options="['1' => 'Oui', '0' => 'Non']" />
                                    @unless ($participant->est_le_payeur)
                                        <x-champ-liste nom="donnees.autorisation_soins" libelle="Premiers soins autorisés" requis vide="— Choisir —" :options="['1' => 'Oui', '0' => 'Non']" />
                                    @endunless
                                </div>
                                <div class="actions">
                                    <button type="submit" class="bouton">Enregistrer</button>
                                    <button type="button" class="bouton bouton--secondaire" wire:click="annuler">Annuler</button>
                                </div>
                            </form>
                        @else
                            <div class="espace-famille__entete">
                                <h3>{{ $participant->nomComplet() }} <span class="discret">({{ $participant->date_naissance?->format('d.m.Y') ?? '—' }})</span></h3>
                                <button type="button" class="bouton bouton--secondaire" wire:click="modifierParticipant({{ $participant->id }})">✎ Modifier</button>
                            </div>
                            <ul class="espace-famille__cours">
                                @forelse ($participant->inscriptions as $inscription)
                                    @php
                                        $nouveauStatut = \App\Models\Inscription::DEPARTS[$inscription->statut] ?? null;
                                    @endphp
                                    <li wire:key="inscription-{{ $inscription->id }}">
                                        <div class="espace-famille__inscription">
                                            <span>
                                                {{ $libelleCours($inscription) ?: 'Cours à confirmer' }}
                                                <span class="badge">{{ $inscription->libelleStatut() }}</span>
                                            </span>
                                            @if ($nouveauStatut && $depart !== $inscription->id)
                                                <button type="button" class="bouton bouton--secondaire bouton--petit bouton--avec-icone" wire:click="demanderDepart({{ $inscription->id }})">
                                                    <x-icone :nom="$nouveauStatut === 'demission' ? 'sortie' : 'croix'" :taille="16" />
                                                    {{ $nouveauStatut === 'demission' ? 'Annoncer la démission' : 'Demander l’annulation' }}
                                                </button>
                                            @endif
                                        </div>
                                        @if ($nouveauStatut && $depart === $inscription->id)
                                            <div class="alerte {{ $nouveauStatut === 'demission' ? 'alerte--erreur' : 'alerte--info' }} espace-famille__depart" role="alertdialog" aria-label="Confirmation">
                                                @if ($nouveauStatut === 'demission')
                                                    <p><strong>Annoncer la démission de {{ $participant->prenom }} de ce cours ?</strong></p>
                                                    <p>⚠ Attention : la cotisation pour la période en cours reste due.</p>
                                                @else
                                                    <p><strong>Annuler l’inscription de {{ $participant->prenom }} à ce cours ?</strong></p>
                                                @endif
                                                <p class="discret">Les moniteurs du cours seront informés et vous recevrez une confirmation par e-mail.</p>
                                                <div class="actions">
                                                    <button type="button" class="bouton {{ $nouveauStatut === 'demission' ? 'bouton--danger' : '' }}" wire:click="confirmerDepart">
                                                        {{ $nouveauStatut === 'demission' ? 'Confirmer la démission' : 'Confirmer l’annulation' }}
                                                    </button>
                                                    <button type="button" class="bouton bouton--secondaire" wire:click="annulerDepart">Retour</button>
                                                </div>
                                            </div>
                                        @endif
                                    </li>
                                @empty
                                    <li class="discret">Aucune inscription en cours.</li>
                                @endforelse
                            </ul>
                            @if (! $participant->sexe || ! $participant->nationalite || ! $participant->langue_maternelle || (! $participant->avs && $participant->inscriptions->contains(fn ($i) => $i->cours?->groupe?->categorie === 'jeunesse')))
                                <p class="alerte alerte--info">Il manque des informations (sexe, nationalité, langue maternelle ou n° AVS) : merci de les compléter avec « Modifier ».</p>
                            @endif
                        @endif
                    </div>
                @endforeach
            </section>
        @endforeach

        <div class="actions">
            <button type="button" class="bouton bouton--secondaire" wire:click="terminer">Terminer (se déconnecter)</button>
        </div>
    @endif
</div>
