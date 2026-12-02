{{-- Icône « PDF » qui ouvre un aperçu du document dans une fenêtre, avec « Télécharger » et « Ouvrir dans un onglet ».
     Le PDF n'est chargé qu'à l'ouverture. Ex. <x-apercu-pdf :url="route('defraiements.pdf', $decompte)" titre="Décompte n° 3" />. --}}
@props(['url', 'titre' => 'Aperçu du PDF'])

<span x-data="{ ouvert: false }" class="apercu-pdf" x-on:keydown.escape.window="ouvert = false">
    <x-bouton-icone icone="document" :titre="'Aperçu du PDF'" x-on:click="ouvert = true" />

    <template x-teleport="body">
        <div class="fenetre fenetre--pdf" role="dialog" aria-modal="true" aria-label="{{ $titre }}" x-show="ouvert" x-cloak x-on:click.self="ouvert = false">
            <div class="fenetre__boite fenetre__boite--pdf">
                <div class="fenetre--pdf__barre">
                    <h3>{{ $titre }}</h3>
                    <div class="actions">
                        <a class="bouton bouton--petit" href="{{ $url }}{{ str_contains($url, '?') ? '&' : '?' }}telecharger=1">Télécharger</a>
                        <a class="bouton bouton--secondaire bouton--petit" href="{{ $url }}" target="_blank">Ouvrir dans un onglet</a>
                        <x-bouton-icone icone="croix" titre="Fermer" x-on:click="ouvert = false" />
                    </div>
                </div>
                <template x-if="ouvert">
                    <iframe src="{{ $url }}" title="{{ $titre }}" class="fenetre--pdf__document"></iframe>
                </template>
            </div>
        </div>
    </template>
</span>
