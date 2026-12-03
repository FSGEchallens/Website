<div x-data="protectionModifications" x-on:input="marquerModifie()" x-on:change="marquerModifie()" x-on:submit="avantEnregistrement()">
    <div class="barre">
        <h1>{{ $membre ? $membre->nomComplet() : 'Nouveau membre' }}</h1>
    </div>

    <form wire:submit="enregistrer" novalidate>
        <fieldset class="verrouillable" @disabled(! $enEdition)>
            <legend class="visuellement-cache">Fiche membre</legend>

            <section class="carte">
                <h2>Identité</h2>
                <div class="identite">
                    <x-champ-photo :url="$urlApercu" :a-une-photo="$aUnePhoto" :modifiable="$enEdition"
                                   :alt="'Photo de '.(trim($prenom.' '.$nom) ?: 'ce membre')" />

                    <div class="grille">
                        <div @class(['champ', 'champ--erreur' => $errors->has('civilite')])>
                            <label for="champ-civilite">Titre <span aria-hidden="true">*</span></label>
                            <select id="champ-civilite" wire:model.live="civilite" required>
                                @if ($civilite === '')
                                    <option value="" disabled selected>— choisir —</option>
                                @endif
                                @foreach ($civilites as $option)
                                    <option value="{{ $option->value }}" @selected($civilite === $option->value)>{{ $option->libelle() }}</option>
                                @endforeach
                            </select>
                            @error('civilite') <div class="erreur">{{ $message }}</div> @enderror
                        </div>
                        <x-champ nom="prenom" libelle="Prénom" requis autocomplete="off" />
                        <x-champ nom="nom" libelle="Nom" requis autocomplete="off" />
                    </div>
                </div>
            </section>

            <section class="carte">
                <h2>Données privées</h2>
                <p class="discret">Jamais affichées publiquement, sauf le mobile si la case ci-dessous est cochée. Le n° AVS est chiffré dans la base de données.</p>
                <div class="grille">
                    <x-champ nom="rue" libelle="Rue" />
                    <x-champ nom="numero" libelle="N°" />
                    <x-champ nom="npa" libelle="Code postal" inputmode="numeric" />
                    <x-champ nom="localite" libelle="Localité" />
                    <x-champ-mobile requis :pays="$mobile_pays" />
                    <x-champ nom="email_prive" libelle="E-mail privé" type="email" requis />
                    <x-champ nom="avs" libelle="N° AVS" placeholder="756.1234.5678.97" autocomplete="off" maxlength="16" inputmode="numeric" oninput="formaterAvs(this)" onblur="formaterAvs(this)" />
                    <x-champ nom="date_naissance" libelle="Date de naissance" type="date" />
                </div>
            </section>

            <section class="carte">
                <h2>Société</h2>
                <div class="grille grille--societe">
                    <div @class(['champ', 'champ--erreur' => $errors->has('login')])>
                        <label for="champ-login">Login</label>
                        <input id="champ-login" type="text" wire:model="login" placeholder="prenom.nom"
                               autocomplete="off" autocapitalize="none" spellcheck="false"
                               x-on:input="$el.value = $el.value.toLowerCase()">
                        <div class="aide">Sert à se connecter. Sans login, le membre ne peut pas se connecter.</div>
                        @error('login') <div class="erreur">{{ $message }}</div> @enderror
                    </div>
                    <div class="champ">
                        <label class="case"><input type="checkbox" wire:model="email_societe"> E-mail de société</label>
                        <input type="text" readonly class="lecture-seule" x-show="$wire.email_societe" aria-label="E-mail de société"
                               x-bind:value="(($wire.login || 'login').split('@')[0].trim().toLowerCase()) + '{{ '@'.\App\Livewire\Membres\FicheMembre::domaineEmail() }}'">
                        @if ($emailHorsDomaine)
                            <div class="aide" x-show="! $wire.email_societe">Adresse actuelle : <strong>{{ $emailHorsDomaine }}</strong>. Elle est conservée tant que la case n’est pas cochée.</div>
                        @endif
                        <div class="aide" x-show="! $wire.email_societe">Sans e-mail de société, les e-mails du site (code de connexion…) partent à l’e-mail privé.</div>
                    </div>
                    <x-champ nom="date_entree" libelle="Date d'entrée" type="date" />
                    <x-champ nom="date_sortie" libelle="Date de sortie" type="date" aide="Laisser vide tant que la personne est membre." />
                </div>
            </section>

            <section class="carte">
                <h2>Autorisation <span aria-hidden="true">*</span></h2>
                <p class="discret">Chaque niveau a aussi les droits des niveaux précédents.</p>
                <div class="grille" role="radiogroup" aria-label="Autorisation">
                    @foreach ($tousLesRoles as $option)
                        <label class="case" wire:key="role-{{ $option->value }}">
                            <input type="radio" wire:model="role" value="{{ $option->value }}"
                                   @disabled($option === \App\Enums\Role::Administrateur && auth()->user()->cannot('attribuer-role-administrateur'))>
                            <span><strong>{{ $option->libelle() }}</strong><br><span class="discret">{{ $option->description() }}</span></span>
                        </label>
                    @endforeach
                </div>
                @error('role') <div class="champ"><div class="erreur">{{ $message }}</div></div> @enderror
            </section>

            <section class="carte">
                <h2>Affichage sur le site</h2>
                <div class="grille">
                    <label class="case"><input type="checkbox" wire:model="afficher_mobile"> Afficher le mobile</label>
                </div>
            </section>

            {{-- Comité et commissions : affectations gérées sur la page « Comité et commissions ». --}}
            <section class="carte">
                <h2>Comité et commissions</h2>
                @if ($fonctions->isEmpty())
                    <p class="discret">Aucune fonction au comité ni dans une commission.</p>
                @else
                    <p>
                        @foreach ($fonctions as $fonction)
                            <span class="badge {{ $fonction->estOfficielle() ? 'badge--comite' : '' }}">{{ $fonction->nom }}</span>
                        @endforeach
                    </p>
                @endif
                <p class="discret"><a href="{{ route('fonctions.gestion') }}">Gérer le comité et les commissions</a></p>
            </section>
        </fieldset>

        @if ($enEdition)
            <div class="actions bloc">
                <button type="submit" class="bouton" wire:loading.attr="disabled" wire:target="photo,enregistrer">
                    <span wire:loading.remove wire:target="enregistrer">Enregistrer</span>
                    <span wire:loading wire:target="enregistrer">Enregistrement…</span>
                </button>
                <button type="button" class="bouton bouton--secondaire" x-on:click="oublier()" wire:click="annuler">Annuler</button>
            </div>
            <p class="discret">* champ obligatoire</p>
        @endif
    </form>

    @if ($membre)
        <x-cours-donnes :membre="$membre" />
    @endif

    {{-- Salaire horaire : tableau des dates de validité (pour tous les membres, comité et administrateur compris). --}}
    @if ($membre)
        @can('modifier-membre', $membre)
            {{-- Enregistré à part : ne compte pas comme une modification de la fiche (pas d'alerte en quittant). --}}
            <section class="carte" x-on:input.stop x-on:change.stop>
                <livewire:membres.salaires-horaires :membre="$membre" :key="'salaires-'.$membre->id" />
            </section>
        @endcan
    @endif

    @if ($membre?->login)
        <section class="carte">
            <h2>Compte de connexion</h2>
            <p class="discret">
                {{ $membre->password ? 'Mot de passe choisi' : 'Mot de passe pas encore choisi' }}
                · Dernière connexion : {{ $membre->derniere_connexion_le?->format('d.m.Y à H:i') ?? 'jamais' }}
            </p>
            <button type="button" class="bouton bouton--secondaire" wire:click="envoyerLienMotDePasse"
                    wire:confirm="Envoyer à {{ $membre->routeNotificationForMail() }} un lien pour choisir son mot de passe ?">
                Envoyer un lien pour choisir le mot de passe
            </button>
        </section>
    @endif

    {{-- Administrateur : supprimer une fiche sans données liées (ex. doublon). --}}
    @if ($membre && auth()->user()->estAdministrateur() && $membre->id !== auth()->id())
        <section class="carte zone-danger">
            <h2>Supprimer cette fiche</h2>
            <p class="discret">Seulement pour une fiche créée par erreur (doublon). Un membre qui part reçoit plutôt une date de sortie.
                La suppression est refusée si la fiche est liée à des données (comité, cours, salaires, notes de frais…).</p>
            <button type="button" class="bouton bouton--danger" wire:click="supprimerMembre"
                    wire:confirm="Supprimer définitivement la fiche de {{ $membre->nomComplet() }} ?">Supprimer ce membre</button>
            @error('suppression') <div class="erreur" role="alert">{{ $message }}</div> @enderror
        </section>
    @endif

    <p><a href="{{ route('membres.index') }}">← Retour à la liste des membres</a></p>
</div>
