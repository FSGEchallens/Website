<div class="page-inscription">
    @assets
        <script type="module" src="{{ asset('vendor/altcha/fr-fr.js') }}"></script>
        <script type="module" src="{{ asset('vendor/altcha/altcha.min.js') }}"></script>
    @endassets

    <h1>Inscription à un cours</h1>

    @can('gerer-contenu')
        <livewire:site.document-conditions />
    @endcan

    @if ($envoi)
        <div class="carte">
            <div class="alerte alerte--succes" role="status">
                <strong>Merci ! L’inscription de {{ $envoi['prenom'] }} est enregistrée.</strong>
                @if ($envoi['cours']) <br>Cours : {{ $envoi['cours'] }}. @endif
                <br>Un e-mail de confirmation a été envoyé à {{ $envoi['email'] }}. Les moniteurs du cours vous contacteront.
            </div>
            <div class="actions">
                <button type="button" class="bouton" wire:click="nouvelleInscription">Inscrire une autre personne</button>
                <a class="bouton bouton--secondaire" href="{{ route('accueil') }}">Retour à l’accueil</a>
            </div>
            <p class="discret">« Inscrire une autre personne » garde les coordonnées du représentant légal (pratique pour un frère ou une sœur).</p>
        </div>
    @else
        <p>Remplissez ce formulaire pour vous inscrire, ou inscrire votre enfant, à un cours. Les champs marqués d’une <span aria-hidden="true">*</span> sont obligatoires.</p>

        <form wire:submit="envoyer" novalidate>
            {{-- 1. Le cours --}}
            <section class="carte">
                <h2>1. Le cours</h2>
                <div class="grille">
                    <div @class(['champ', 'champ--erreur' => $errors->has('groupe_id')])>
                        <label for="champ-groupe">Groupe <span aria-hidden="true">*</span></label>
                        <select id="champ-groupe" wire:model.live="groupe_id">
                            <option value="">— Choisir un groupe —</option>
                            @foreach ($groupes->groupBy(fn ($g) => $g->libelleCategorie() ?? 'Autres') as $categorie => $groupesDeLaCategorie)
                                <optgroup label="{{ $categorie }}">
                                    @foreach ($groupesDeLaCategorie as $unGroupe)
                                        <option value="{{ $unGroupe->id }}" wire:key="groupe-{{ $unGroupe->id }}">{{ $unGroupe->nom }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        @if ($groupe)
                            <div class="aide">
                                @if ($groupe->age) {{ trim(html_entity_decode(strip_tags($groupe->age))) }} · @endif
                                <a href="{{ route('groupes.show', $groupe->slug) }}" target="_blank">Voir la page du groupe</a>
                            </div>
                        @endif
                        @error('groupe_id') <div class="erreur">{{ $message }}</div> @enderror
                    </div>

                    @if ($groupe)
                        <div @class(['champ', 'champ--erreur' => $errors->has('cours_id')])>
                            <label for="champ-cours">Cours <span aria-hidden="true">*</span></label>
                            <select id="champ-cours" wire:model="cours_id">
                                @if ($cours->count() > 1)
                                    <option value="">— Choisir un cours —</option>
                                @endif
                                @foreach ($cours as $unCours)
                                    <option value="{{ $unCours->id }}" wire:key="cours-{{ $unCours->id }}">{{ $libelleCours($unCours) }}</option>
                                @endforeach
                            </select>
                            @error('cours_id') <div class="erreur">{{ $message }}</div> @enderror
                        </div>
                    @endif
                </div>
            </section>

            @if ($groupe)
                {{-- 2. Le/la gymnaste --}}
                <section class="carte">
                    <h2>2. {{ $adulteSeul ? 'Vous (le/la gymnaste)' : 'Le/la gymnaste' }}</h2>
                    <div class="grille">
                        <x-champ nom="g_prenom" libelle="Prénom" requis maxlength="50" autocomplete="{{ $adulteSeul ? 'given-name' : 'off' }}" />
                        <x-champ nom="g_nom" libelle="Nom" requis maxlength="50" autocomplete="{{ $adulteSeul ? 'family-name' : 'off' }}" />
                        <x-champ nom="g_naissance" libelle="Date de naissance" type="date" requis modificateur=".live" max="{{ now()->toDateString() }}" />
                        @if ($groupe->categorie !== 'parents-enfants')
                            <x-champ nom="g_avs" libelle="N° AVS" :requis="$groupe->categorie === 'jeunesse'" placeholder="756.1234.5678.97" maxlength="16" inputmode="numeric" oninput="formaterAvs(this)" onblur="formaterAvs(this)"
                                     aide="Il figure sur la carte d’assurance maladie. {{ $groupe->categorie === 'jeunesse' ? 'Obligatoire pour les subventions Jeunesse+Sport.' : 'Facultatif.' }}" />
                        @endif
                    </div>

                    @if ($groupe->categorie !== 'parents-enfants')
                        {{-- Demandés par Jeunesse+Sport pour les subventions --}}
                        <div class="grille">
                            <x-champ-liste nom="g_sexe" libelle="Sexe" requis vide="— Choisir —" :options="\App\Models\Participant::SEXES" />
                            <x-champ-liste nom="g_nationalite" libelle="Nationalité" requis :options="\App\Models\Participant::NATIONALITES" />
                            <x-champ-liste nom="g_langue" libelle="Langue maternelle" requis :options="\App\Models\Participant::LANGUES" />
                        </div>
                    @endif

                    @if ($groupe->categorie === 'adulte' && $mineurCoursAdulte)
                        <div class="alerte alerte--info">Moins de 18 ans : merci d’indiquer aussi un représentant légal ci-dessous.</div>
                    @endif

                    @unless ($adulteSeul)
                        <div class="grille">
                            <x-champ-mobile champ="g_mobile" champ-pays="g_mobile_pays" :pays="$g_mobile_pays" libelle="Mobile du/de la gymnaste" aide="Facultatif." />
                            <x-champ nom="g_email" libelle="E-mail du/de la gymnaste" type="email" maxlength="255" aide="Facultatif." />
                        </div>
                    @endunless

                    <fieldset @class(['champ', 'choix-oui-non', 'champ--erreur' => $errors->has('g_droit_image')])>
                        <legend>Photos : j’autorise la publication de photos de {{ $adulteSeul ? 'moi' : 'mon enfant' }} (site, réseaux sociaux du club) <span aria-hidden="true">*</span></legend>
                        <label class="case-simple"><input type="radio" value="oui" wire:model="g_droit_image"> Oui</label>
                        <label class="case-simple"><input type="radio" value="non" wire:model="g_droit_image"> Non</label>
                        @error('g_droit_image') <div class="erreur">{{ $message }}</div> @enderror
                    </fieldset>

                    @if ($adulteSeul)
                        <label class="case-simple"><input type="checkbox" wire:model.live="g_etudiant"> Je suis apprenti·e ou étudiant·e</label>
                        @if ($g_etudiant)
                            <div @class(['champ', 'champ--erreur' => $errors->has('g_carte')]) x-data="controleFichiers(10, ['pdf', 'jpg', 'jpeg', 'png', 'webp'])" x-on:change.capture="verifier($event)">
                                <label for="champ-carte">Photo de votre carte d’apprenti·e ou d’étudiant·e <span aria-hidden="true">*</span></label>
                                <input id="champ-carte" type="file" wire:model="g_carte" accept="image/jpeg,image/png,image/webp,application/pdf">
                                <div class="aide">Photo ou PDF, 10 Mo au maximum. Elle n’est visible que par le comité et les moniteurs responsables du cours.</div>
                                <span wire:loading wire:target="g_carte" class="discret">Envoi en cours…</span>
                                @if ($g_carte && ! $errors->has('g_carte'))
                                    <span class="discret" wire:loading.remove wire:target="g_carte">✔ {{ $g_carte->getClientOriginalName() }}</span>
                                @endif
                                <div class="erreur" x-show="erreurFichier" x-text="erreurFichier" x-cloak role="alert"></div>
                                @error('g_carte') <div class="erreur">{{ $message }}</div> @enderror
                            </div>
                        @endif
                    @else
                        <fieldset @class(['champ', 'choix-oui-non', 'champ--erreur' => $errors->has('g_soins')])>
                            <legend>Soins : en cas d’urgence, j’autorise les moniteurs à faire donner les premiers soins <span aria-hidden="true">*</span></legend>
                            <label class="case-simple"><input type="radio" value="oui" wire:model="g_soins"> Oui</label>
                            <label class="case-simple"><input type="radio" value="non" wire:model="g_soins"> Non</label>
                            @error('g_soins') <div class="erreur">{{ $message }}</div> @enderror
                        </fieldset>
                    @endif
                </section>

                {{-- 3. Représentant légal, ou coordonnées de l'adulte --}}
                <section class="carte">
                    <h2>3. {{ $adulteSeul ? 'Vos coordonnées' : 'Représentant légal' }}</h2>
                    <p class="discret">{{ $adulteSeul ? 'Adresse de facturation.' : 'Parent ou représentant légal ; c’est aussi l’adresse de facturation.' }}</p>
                    @unless ($adulteSeul)
                        <div class="grille">
                            <x-champ nom="r_prenom" libelle="Prénom" requis maxlength="50" autocomplete="given-name" />
                            <x-champ nom="r_nom" libelle="Nom" requis maxlength="50" autocomplete="family-name" />
                            <x-champ nom="r_naissance" libelle="Date de naissance" type="date" max="{{ now()->toDateString() }}" aide="Facultatif." />
                        </div>
                    @endunless
                    <div class="grille grille--adresse">
                        <x-champ nom="r_rue" libelle="Rue" requis maxlength="60" autocomplete="address-line1" />
                        <x-champ nom="r_numero" libelle="N°" maxlength="10" />
                        <span></span>
                    </div>
                    <div class="grille">
                        <x-champ nom="r_npa" libelle="NPA" requis maxlength="10" inputmode="numeric" autocomplete="postal-code" />
                        <x-champ nom="r_localite" libelle="Localité" requis maxlength="40" autocomplete="address-level2" />
                        <x-champ-liste nom="r_pays" libelle="Pays" requis :options="collect(\App\Support\Indicatifs::liste())->map(fn ($p) => $p['nom'])->all()" />
                    </div>
                    <div class="grille">
                        <x-champ-mobile champ="r_mobile" champ-pays="r_mobile_pays" :pays="$r_mobile_pays" requis />
                        <span></span>
                    </div>
                    <div class="grille">
                        <x-champ nom="r_email" libelle="E-mail" type="email" requis maxlength="255" autocomplete="email" aide="La confirmation d’inscription y sera envoyée." />
                        <x-champ nom="r_email_confirmation" libelle="Confirmez l’e-mail" type="email" requis maxlength="255" autocomplete="off" onpaste="return false"
                                 aide="Saisissez-le une deuxième fois, pour éviter une faute de frappe." />
                    </div>
                </section>

                {{-- 4. Message et engagements --}}
                <section class="carte">
                    <h2>4. Message et engagements</h2>
                    <div @class(['champ', 'champ--erreur' => $errors->has('remarque')])>
                        <label for="champ-remarque">Message pour le moniteur</label>
                        <textarea id="champ-remarque" rows="3" wire:model="remarque" maxlength="1000" placeholder="Facultatif : allergies, informations utiles, questions…"></textarea>
                        @error('remarque') <div class="erreur">{{ $message }}</div> @enderror
                    </div>

                    <div @class(['champ', 'champ--erreur' => $errors->has('conditions')])>
                        <label class="case-simple">
                            <input type="checkbox" wire:model="conditions">
                            <span>J’ai lu et j’accepte les
                                @if ($conditionsPdf)
                                    <a href="{{ route('inscription.conditions', ['v' => $conditionsPdf]) }}" target="_blank">conditions générales (PDF)</a>
                                @else
                                    <a href="{{ route('groupes.index') }}#tarifs" target="_blank">tarifs et conditions générales</a>
                                @endif. <span aria-hidden="true">*</span></span>
                        </label>
                        @error('conditions') <div class="erreur">{{ $message }}</div> @enderror
                    </div>

                    <div @class(['champ', 'champ--erreur' => $errors->has('benevolat')])>
                        <label class="case-simple">
                            <input type="checkbox" wire:model="benevolat">
                            <span>Notre société de gym ne peut fonctionner sans l’implication de chacun : je suis prêt·e à donner un coup de main
                                lors des manifestations du club (soirée, concours…) et pour les ventes (sponsoring, billets de tombola,
                                fondues, etc.). <span aria-hidden="true">*</span></span>
                        </label>
                        @error('benevolat') <div class="erreur">{{ $message }}</div> @enderror
                    </div>

                    <p class="discret">
                        Protection des données : ces informations servent uniquement à la gestion des cours, à la facturation et aux
                        subventions (Jeunesse+Sport et canton). Elles sont accessibles au comité et aux moniteurs du cours, et ne sont
                        jamais publiées.
                    </p>

                    {{-- Champ piège : caché aux humains (et aux lecteurs d'écran), les robots le remplissent. --}}
                    <div class="champ-piege" aria-hidden="true">
                        <label for="champ-site_web">Ne pas remplir ce champ</label>
                        <input id="champ-site_web" type="text" wire:model="site_web" tabindex="-1" autocomplete="off">
                    </div>

                    {{-- Captcha ALTCHA : le navigateur fait un petit calcul, puis transmet la preuve au formulaire. --}}
                    <div @class(['champ', 'champ--erreur' => $errors->has('altcha')])
                         x-data
                         x-on:altcha-reinitialiser.window="$refs.altcha?.reset?.()">
                        <div wire:ignore>
                            <altcha-widget x-ref="altcha" challenge="{{ route('altcha.defi') }}" language="fr-fr" name="altcha"
                                           x-on:statechange="$wire.$set('altcha', $event.detail.state === 'verified' ? $event.detail.payload : '', false)"></altcha-widget>
                        </div>
                        @error('altcha') <div class="erreur">{{ $message }}</div> @enderror
                    </div>

                    @if ($errors->any())
                        <div class="alerte alerte--erreur" role="alert">Certaines informations sont manquantes ou incorrectes : voir les messages en rouge.</div>
                    @endif

                    <div class="actions">
                        <button type="submit" class="bouton">
                            <span wire:loading.remove wire:target="envoyer">Envoyer l’inscription</span>
                            <span wire:loading wire:target="envoyer">Envoi…</span>
                        </button>
                    </div>
                </section>
            @endif
        </form>
    @endif
</div>
