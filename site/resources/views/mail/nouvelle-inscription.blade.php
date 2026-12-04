{{-- E-mail en TEXTE BRUT (aucun HTML), pour les moniteurs responsables du cours. Jamais de n° AVS. --}}
@php
    $participant = $inscription->participant;
    $payeur = $participant->payeur;
@endphp
Bonjour,

Nouvelle inscription en ligne pour votre cours :

Groupe : {!! $inscription->cours->groupe->nom !!}
Cours : {!! $libelleCours !!}

Gymnaste : {!! $participant->nomComplet() !!}, né·e le {!! $participant->date_naissance?->format('d.m.Y') !!}@if ($participant->age() !== null) ({!! $participant->age() !!} ans)@endif

Photos autorisées : {!! $participant->droit_image ? 'oui' : 'non' !!}
@if (! $participant->est_le_payeur)
Soins autorisés : {!! $participant->autorisation_soins ? 'oui' : 'non' !!}
Représentant légal : {!! $payeur->nomComplet() !!}
@endif
Adresse : {!! $payeur->adresse() ?: '—' !!}@if ($payeur->pays && $payeur->pays !== 'CH'), {!! \App\Support\Indicatifs::liste()[$payeur->pays]['nom'] ?? $payeur->pays !!}@endif

Mobile : {!! $payeur->mobile !!}
E-mail : {!! $payeur->email !!}
@if ($inscription->remarque)

Message pour le moniteur :
{!! $inscription->remarque !!}
@endif

Voir l'inscription (connexion nécessaire) :
{!! route('inscriptions.fiche', $inscription->id) !!}

Pour répondre à la famille, répondez simplement à cet e-mail.

FSG Echallens
