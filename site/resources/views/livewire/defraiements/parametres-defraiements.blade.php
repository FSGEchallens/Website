<div>
    <p><a href="{{ route('defraiements.controle') }}">← Contrôle des défraiements</a></p>
    <h1>Tarifs des défraiements</h1>
    <p class="discret">Un changement s’applique aux prochaines lignes saisies ; les lignes déjà enregistrées gardent leur tarif.
        Le salaire horaire de chaque moniteur se règle dans sa fiche membre.</p>

    @if ($confirmation)
        <div class="alerte alerte--succes" role="status">{{ $confirmation }}</div>
    @endif

    <p class="discret">
        Paiement des décomptes : la fonction <strong>Caissier-ère</strong> du comité
        ({{ $caisse?->membres->map->nomComplet()->implode(', ') ?: 'personne pour le moment' }}),
        réglée sur la page <a href="{{ route('fonctions.gestion') }}">Comité et commissions</a>.
    </p>

    <section class="carte">
        <form wire:submit="enregistrer" novalidate class="formulaire-lignes">
            <div>
                <x-champ nom="forfait_cours" libelle="Forfait par jour de cours (CHF)" requis inputmode="decimal" />
                <x-champ nom="forfait_arbitrage" libelle="Forfait par jour d’arbitrage (CHF)" requis inputmode="decimal" />
                <x-champ nom="prix_km" libelle="Prix du kilomètre (CHF)" requis inputmode="decimal" />
            </div>
            <div class="actions"><button type="submit" class="bouton">Enregistrer</button></div>
        </form>
    </section>
</div>
