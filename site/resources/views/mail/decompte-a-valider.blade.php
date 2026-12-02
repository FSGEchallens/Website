{{-- E-mail en TEXTE BRUT (aucun HTML), pour le comité. Jamais d'IBAN. --}}
Bonjour,

{!! $decompte->user?->nomComplet() !!} vient d'envoyer un décompte de défraiement à valider :

Décompte : {!! $decompte->titre !!}
Total : {!! \App\Livewire\Defraiements\FicheDecompte::chf($decompte->total()) !!}
Envoyé le : {!! $decompte->envoye_le?->timezone('Europe/Zurich')->format('d.m.Y à H:i') !!}

Ouvrir le décompte pour le contrôler et le valider (connexion nécessaire) :
{!! route('defraiements.fiche', $decompte) !!}

Un seul membre du comité doit le valider. Si quelqu'un l'a déjà fait, le décompte apparaît comme « Validé – à payer ».

FSG Echallens
