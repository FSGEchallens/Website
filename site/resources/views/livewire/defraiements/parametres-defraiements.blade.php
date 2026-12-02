<div>
    <p><a href="{{ route('defraiements.controle') }}">← Contrôle des défraiements</a></p>
    <h1>Tarifs des défraiements</h1>
    <p class="discret">Un changement s’applique aux prochaines lignes saisies ; les lignes déjà enregistrées gardent leur tarif.
        Le salaire horaire de chaque moniteur se règle dans sa fiche membre.</p>

    @if ($confirmation)
        <div class="alerte alerte--succes" role="status">{{ $confirmation }}</div>
    @endif

    <section class="carte">
        <form wire:submit="enregistrer" novalidate>
            <div class="grille">
                <x-champ nom="forfait_cours" libelle="Forfait par jour de cours (CHF)" requis inputmode="decimal" />
                <x-champ nom="forfait_arbitrage" libelle="Forfait par jour d’arbitrage (CHF)" requis inputmode="decimal" />
                <x-champ nom="prix_km" libelle="Prix du kilomètre (CHF)" requis inputmode="decimal" />
            </div>
            <div @class(['champ', 'champ--erreur' => $errors->has('caissier_id')])>
                <label for="champ-caissier">Caissier·ère (marque les décomptes comme payés)</label>
                <select id="champ-caissier" wire:model="caissier_id">
                    <option value="">— Personne (seul l’administrateur peut payer) —</option>
                    @foreach ($membres as $membre)
                        <option value="{{ $membre->id }}" wire:key="caissier-{{ $membre->id }}">{{ $membre->nom }} {{ $membre->prenom }}</option>
                    @endforeach
                </select>
                @error('caissier_id') <div class="erreur">{{ $message }}</div> @enderror
            </div>
            <div class="actions"><button type="submit" class="bouton">Enregistrer</button></div>
        </form>
    </section>
</div>
