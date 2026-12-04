{{-- E-mail en TEXTE BRUT (aucun HTML), pour les moniteurs responsables du cours. Jamais de n° AVS. --}}
@php
    $participant = $inscription->participant;
    $payeur = $participant->payeur;
    $demission = $inscription->statut === 'demission';
@endphp
Bonjour,

{!! $demission ? 'Une démission' : 'Une annulation' !!} a été annoncée en ligne par {!! $payeur->nomComplet() !!} (page « Modifier mes inscriptions ») :

Gymnaste : {!! $participant->nomComplet() !!}
Groupe : {!! $inscription->cours?->groupe?->nom ?? '—' !!}
Cours : {!! $libelleCours !!}
Nouveau statut : {!! $inscription->libelleStatut() !!}

@if (! $participant->est_le_payeur)
Représentant légal : {!! $payeur->nomComplet() !!}
@endif
Mobile : {!! $payeur->mobile !!}
E-mail : {!! $payeur->email !!}

Voir l'inscription (connexion nécessaire) :
{!! route('inscriptions.fiche', $inscription->id) !!}

Pour répondre à la famille, répondez simplement à cet e-mail.

FSG Echallens
