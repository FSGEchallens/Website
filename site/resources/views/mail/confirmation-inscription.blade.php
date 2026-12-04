{{-- E-mail en TEXTE BRUT (aucun HTML) : affichage sans échappement, pour garder les apostrophes et accents lisibles. --}}
@php
    $participant = $inscription->participant;
    $payeur = $participant->payeur;
@endphp
Bonjour {!! $payeur->prenom !!},

Merci ! Nous avons bien reçu l'inscription de {!! $participant->nomComplet() !!} :

Groupe : {!! $inscription->cours->groupe->nom !!}
Cours : {!! $libelleCours !!}
Date de naissance : {!! $participant->date_naissance?->format('d.m.Y') !!}
Photos autorisées : {!! $participant->droit_image ? 'oui' : 'non' !!}
@if (! $participant->est_le_payeur)
Soins autorisés : {!! $participant->autorisation_soins ? 'oui' : 'non' !!}

Représentant légal : {!! $payeur->nomComplet() !!}
@endif
Adresse : {!! $payeur->adresse() !!}
Mobile : {!! $payeur->mobile !!}
@if ($inscription->remarque)

Votre message au moniteur :
{!! $inscription->remarque !!}
@endif

@if (\App\Livewire\Site\DocumentConditions::existe())
Conditions générales (à conserver) :
{!! route('inscription.conditions') !!}

@endif
Les moniteurs du cours ont été informés. Ils vous contacteront pour confirmer l'inscription et le début des cours.

Une erreur dans ces informations, un changement d'adresse ? Corrigez-les vous-même avec votre adresse e-mail (un code vous sera envoyé) :
{!! route('inscription.famille') !!}
ou répondez simplement à ce message.

Sportivement,
FSG Echallens
