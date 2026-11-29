{{-- E-mail en TEXTE BRUT (aucun HTML) : affichage sans échappement, pour garder les apostrophes et accents lisibles. --}}
Bonjour {!! $commande->prenom !!},

Merci pour votre commande ! Votre paiement a bien été reçu.

Commande : {!! $commande->reference !!}
Article : {!! $commande->vente->titre !!}
Quantité : {!! $commande->quantite !!}
Montant payé : {!! \App\Models\Vente::formaterMontant((float) $commande->montant) !!}
Payé le : {!! $commande->payee_le?->timezone('Europe/Zurich')->format('d.m.Y à H:i') !!}

Vous recevrez le lien par e-mail dès qu'il sera disponible.

Cet e-mail fait office de quittance. Pour toute question, répondez simplement à ce message ou écrivez-nous depuis la page Contact du site {!! config('site.adresse_publique') !!}.

Sportivement,
FSG Echallens