{{-- E-mail en TEXTE BRUT (aucun HTML). Jamais d'IBAN complet. --}}
@php
    $total = \App\Livewire\Defraiements\FicheDecompte::chf($decompte->total());
    $iban = (string) $decompte->iban;
@endphp
Bonjour,

@if ($avis === 'valide')
Le décompte de défraiement de {!! $decompte->user?->nomComplet() !!} a été validé{!! $decompte->validateurs->isNotEmpty() ? ' par '.$decompte->validateurs->map->nomComplet()->implode(', ') : '' !!}. Il peut être payé.

Décompte : {!! $decompte->titre !!}
Total à verser : {!! $total !!}

Une fois le virement fait, ouvrez le décompte et cliquez sur « Marquer comme payé » (connexion nécessaire) :
@elseif ($avis === 'renvoye')
Votre décompte de défraiement « {!! $decompte->titre !!} » vous a été renvoyé pour correction.

Message du comité :
{!! $decompte->note_controle !!}

Il est de nouveau modifiable : corrigez-le, puis envoyez-le à nouveau au comité :
@else
Votre décompte de défraiement « {!! $decompte->titre !!} » a été payé le {!! $decompte->paye_le?->timezone('Europe/Zurich')->format('d.m.Y H:i') !!}.

Montant versé : {!! $total !!}
@if ($iban !== '')
Sur le compte se terminant par : {!! substr($iban, -4) !!}
@endif

Vous pouvez maintenant jeter les justificatifs originaux. Le décompte reste consultable sur le site :
@endif
{!! route('defraiements.fiche', $decompte) !!}

FSG Echallens
