<div>
    <div class="barre">
        <h1>Ventes en ligne</h1>
        <div class="actions">
            <button type="button" class="bouton" wire:click="ajouter">+ Nouvelle vente</button>
        </div>
    </div>
    <p class="discret">Paiement d’avance par Stripe (TWINT, cartes…). Une commande n’apparaît comme « payée » qu’une fois le paiement confirmé par Stripe.</p>

    @if ($confirmation)
        <div class="alerte alerte--succes" role="status">{{ $confirmation }}</div>
    @endif

    @if ($ventes->isEmpty())
        <p class="discret">Aucune vente pour le moment.</p>
    @else
        <div class="tableau-conteneur">
            <table>
                <thead>
                    <tr><th>Vente</th><th>Prix</th><th>État</th><th>Commandes payées</th><th></th></tr>
                </thead>
                <tbody>
                    @foreach ($ventes as $uneVente)
                        <tr wire:key="vente-{{ $uneVente->id }}" @class(['ligne-choisie' => $vente?->id === $uneVente->id])>
                            <td data-label="Vente"><button type="button" class="lien" wire:click="choisir({{ $uneVente->id }})"><strong>{{ $uneVente->titre }}</strong></button></td>
                            <td data-label="Prix">{{ $uneVente->prixFormate() }}</td>
                            <td data-label="État">
                                @if ($uneVente->estOuverte())
                                    <span class="badge badge--action-creation">ouverte</span>
                                @else
                                    <span class="badge">fermée</span>
                                @endif
                            </td>
                            <td data-label="Commandes payées">{{ $uneVente->commandes_payees }}</td>
                            <td>
                                <a href="{{ route('boutique.vente', $uneVente->slug) }}" target="_blank">Voir la page</a>
                                · <button type="button" class="lien" wire:click="modifier({{ $uneVente->id }})">Modifier</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($vente)
        <section class="carte">
            <div class="barre">
                <h2>Commandes : {{ $vente->titre }}</h2>
                <div class="actions">
                    <a class="bouton bouton--secondaire bouton--petit" href="{{ route('ventes.export', $vente) }}">Exporter (Excel / CSV)</a>
                    <button type="button" class="bouton bouton--petit" wire:click="envoyerLiens" @disabled($liensAEnvoyer === 0)
                            wire:confirm="Envoyer le lien par e-mail à {{ $liensAEnvoyer }} acheteur(s) ?">
                        Envoyer le lien ({{ $liensAEnvoyer }})
                    </button>
                </div>
            </div>
            <p>
                <strong>{{ $totalQuantite }}</strong> pièce(s) payée(s) — total encaissé <strong>{{ \App\Models\Vente::formaterMontant($totalMontant) }}</strong>
                <span class="discret">(avant la commission de Stripe)</span>
            </p>
            <p class="discret">Adresse de la page à partager : {{ route('boutique.vente', $vente->slug) }}</p>
            <label class="case"><input type="checkbox" wire:model.live="afficherEnAttente"> Afficher aussi les paiements non aboutis (en attente)</label>

            <div class="tableau-conteneur">
                <table>
                    <thead>
                        <tr><th>Référence</th><th>Nom</th><th>E-mail</th><th>Qté</th><th>Montant</th><th>Statut</th><th>Lien envoyé</th><th></th></tr>
                    </thead>
                    <tbody>
                        @forelse ($commandes as $commande)
                            <tr wire:key="commande-{{ $commande->id }}">
                                <td data-label="Référence">{{ $commande->reference }}</td>
                                <td data-label="Nom">{{ $commande->nomComplet() }}</td>
                                <td data-label="E-mail">{{ $commande->email }}</td>
                                <td data-label="Qté">{{ $commande->quantite }}</td>
                                <td data-label="Montant">{{ \App\Models\Vente::formaterMontant((float) $commande->montant) }}</td>
                                <td data-label="Statut">
                                    <span @class(['badge', 'badge--action-creation' => $commande->estPayee()])>{{ \App\Models\Commande::STATUTS[$commande->statut] ?? $commande->statut }}</span>
                                    @if ($commande->payee_le) <span class="discret">{{ $commande->payee_le->timezone('Europe/Zurich')->format('d.m.Y') }}</span> @endif
                                </td>
                                <td data-label="Lien envoyé">{{ $commande->lien_envoye_le?->timezone('Europe/Zurich')->format('d.m.Y') ?? '—' }}</td>
                                <td>
                                    @if ($commande->estPayee() && $vente->lien_produit)
                                        <button type="button" class="lien" wire:click="renvoyerLien({{ $commande->id }})"
                                                wire:confirm="Renvoyer le lien à {{ $commande->email }} ?">{{ $commande->lien_envoye_le ? 'Renvoyer' : 'Envoyer' }}</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="discret">Aucune commande payée pour le moment.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if ($edition !== null)
        <div class="fenetre" role="dialog" aria-modal="true" aria-labelledby="titre-fenetre-vente" wire:key="fenetre-vente-{{ $edition }}"
             x-data x-on:keydown.escape.window="$wire.annuler()">
            <div class="fenetre__boite fenetre__boite--large">
                <h3 id="titre-fenetre-vente">{{ $edition ? 'Modifier la vente' : 'Nouvelle vente' }}</h3>
                <form wire:submit="enregistrer" novalidate>
                    <x-champ nom="titre" libelle="Titre" requis placeholder="Ex. Vidéo du spectacle 2027" />

                    <div class="bloc">
                        <label class="libelle-bloc">Description</label>
                        <x-editeur-texte nom="description" :contenu="$description" />
                    </div>

                    <div class="grille">
                        <x-champ nom="prix" libelle="Prix par pièce (CHF)" requis inputmode="decimal" placeholder="Ex. 30" />
                        <x-champ nom="quantite_max" libelle="Quantité maximale par commande" type="number" min="1" max="50" requis />
                        <x-champ nom="date_fin" libelle="Fin des commandes (facultatif)" type="date" />
                    </div>
                    <label class="case"><input type="checkbox" wire:model="ouverte"> Commandes ouvertes (page visible par le public)</label>

                    <fieldset class="groupe">
                        <legend>Lien envoyé aux acheteurs</legend>
                        <x-champ nom="lien_produit" libelle="Lien (ex. vidéo)" type="url" placeholder="https://…"
                                 aide="À remplir quand la vidéo est prête, puis « Envoyer le lien » dans la liste des commandes." />
                        <div @class(['champ', 'champ--erreur' => $errors->has('message_lien')])>
                            <label for="champ-message-lien">Message accompagnant le lien (facultatif)</label>
                            <textarea id="champ-message-lien" rows="3" wire:model="message_lien" placeholder="Ex. Voici la vidéo du spectacle, disponible jusqu’au 31 août."></textarea>
                            @error('message_lien') <div class="erreur">{{ $message }}</div> @enderror
                        </div>
                    </fieldset>

                    <div class="actions actions--fenetre">
                        <button type="button" class="bouton bouton--secondaire" wire:click="annuler">Annuler</button>
                        <button type="submit" class="bouton">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
