<div>
    @if ($moniteurId)
        <div class="fenetre" role="dialog" aria-modal="true" aria-labelledby="titre-contact-moniteur"
             x-data x-on:keydown.escape.window="$wire.fermer()">
            <div class="fenetre__boite fenetre__boite--large contact__formulaire">
                <h3 id="titre-contact-moniteur">Écrire à {{ $nomMoniteur }}</h3>
                <p class="discret">Votre message est transmis directement ; son adresse n’est pas affichée sur le site.</p>

                @include('livewire.site.partials.formulaire-contact-contenu')

                <div class="actions actions--fenetre">
                    <button type="button" class="bouton bouton--secondaire" wire:click="fermer">Fermer</button>
                </div>
            </div>
        </div>
    @endif
</div>
