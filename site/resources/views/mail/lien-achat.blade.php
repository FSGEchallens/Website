{{-- E-mail en TEXTE BRUT (aucun HTML) : affichage sans échappement, pour garder les apostrophes et accents lisibles. --}}
Bonjour {!! $commande->prenom !!},

@if ($commande->vente->message_lien)
{!! $commande->vente->message_lien !!}

@else
Voici le lien de « {!! $commande->vente->titre !!} » que vous avez commandé :

@endif
{!! $commande->vente->lien_produit !!}

Ce lien vous est personnellement destiné : merci de ne pas le diffuser.

Commande : {!! $commande->reference !!}

Sportivement,
FSG Echallens