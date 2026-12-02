{{-- Carte d'une personne du comité ou d'une commission : photo ronde, fonction, nom, e-mail de fonction
     (sinon e-mail société), mobile seulement si la personne l'a choisi. --}}
<img src="{{ $membre->urlPhoto() }}" alt="{{ $membre->nomComplet() }}" loading="lazy" width="120" height="120">
<div class="comite-carte__fonction">{{ $fonction->nom }}</div>
<div class="comite-carte__nom">{{ $membre->nomComplet() }}</div>
@if ($fonction->emailPour($membre))
    <div><a href="mailto:{{ $fonction->emailPour($membre) }}">{{ $fonction->emailPour($membre) }}</a></div>
@endif
@if ($membre->afficher_mobile && $membre->mobile)
    <div>{{ $membre->mobile }}</div>
@endif
