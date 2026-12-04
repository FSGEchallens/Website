{{-- E-mail en TEXTE BRUT (aucun HTML), pour la famille. --}}
@php
    $demission = $inscription->statut === 'demission';
@endphp
Bonjour,

Nous avons bien enregistré {!! $demission ? 'la démission' : 'l\'annulation de l\'inscription' !!} de {!! $inscription->participant->nomComplet() !!} :

Groupe : {!! $inscription->cours?->groupe?->nom ?? '—' !!}
Cours : {!! $libelleCours !!}

Les moniteurs du cours ont été informés.
@if ($demission)

La cotisation pour la période en cours reste due.
@endif

Sportivement,
FSG Echallens
