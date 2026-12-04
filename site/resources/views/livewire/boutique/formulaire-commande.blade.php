<div class="carte boutique-commande">
    <h2>Commander</h2>
    <p class="groupe-tarif__prix">{{ $vente->prixFormate() }}<span> / pièce</span></p>

    <form wire:submit="commander" novalidate>
        <div class="grille">
            <x-champ nom="prenom" libelle="Prénom" requis autocomplete="given-name" />
            <x-champ nom="nom" libelle="Nom" requis autocomplete="family-name" />
        </div>
        <x-champ nom="email" libelle="Adresse e-mail" type="email" requis autocomplete="email"
                 aide="La confirmation puis le lien seront envoyés à cette adresse." />
        <x-champ nom="email_confirmation" libelle="Confirmez l’adresse e-mail" type="email" requis autocomplete="off"
                 onpaste="return false" aide="Saisissez-la une deuxième fois, pour éviter une faute de frappe." />

        <div @class(['champ', 'champ--erreur' => $errors->has('quantite')])>
            <label for="champ-quantite">Quantité <span aria-hidden="true">*</span></label>
            <select id="champ-quantite" wire:model.live="quantite">
                @for ($i = 1; $i <= $vente->quantite_max; $i++)
                    <option value="{{ $i }}">{{ $i }}</option>
                @endfor
            </select>
            @error('quantite') <div class="erreur">{{ $message }}</div> @enderror
        </div>

        {{-- Champ piège : caché aux humains (et aux lecteurs d'écran), les robots le remplissent. --}}
        <div class="champ-piege" aria-hidden="true">
            <label for="champ-site_web">Ne pas remplir ce champ</label>
            <input id="champ-site_web" type="text" wire:model="site_web" tabindex="-1" autocomplete="off">
        </div>

        <p class="boutique-commande__total">Total : <strong>{{ \App\Models\Vente::formaterMontant((float) $vente->prix * max(1, (int) $quantite)) }}</strong></p>

        <button type="submit" class="bouton groupe-tarif__bouton" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="commander">Payer maintenant</span>
            <span wire:loading wire:target="commander">Ouverture du paiement…</span>
        </button>
        <p class="discret">Vous serez redirigé vers la page de paiement sécurisée. Vos données de paiement ne passent pas par notre site.</p>
    </form>
</div>