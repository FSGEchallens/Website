{{-- Numéro de mobile avec liste des pays (drapeau + indicatif) : Suisse en premier et présélectionnée,
     puis les autres pays par ordre alphabétique. Propriétés Livewire : « champPays » (par défaut « mobile_pays »)
     et « champ » (par défaut « mobile ») ; plusieurs mobiles possibles sur une page (ex. « r_mobile » / « r_mobile_pays »).
     Liste fermée : seul l'indicatif est affiché (ex. « +41 ») ; liste ouverte : drapeaux et noms complets. --}}
@props(['requis' => false, 'pays' => 'CH', 'champ' => 'mobile', 'champPays' => 'mobile_pays', 'libelle' => 'Mobile', 'aide' => null])

@php
    $listePays = \App\Support\Indicatifs::liste();
    $choisi = $listePays[$pays] ?? $listePays['CH'];
    $id = 'champ-'.str_replace(['.', '_'], '-', $champ);
@endphp

<div @class(['champ', 'champ--erreur' => $errors->has($champ) || $errors->has($champPays)])
     x-data="{
        affichage: @js('+'.$choisi['indicatif']),
        actualiser() {
            const option = $refs.paysMobile.selectedOptions[0];
            if (option) { this.affichage = '+' + option.dataset.indicatif; }
        },
     }"
     x-init="$nextTick(() => actualiser())">
    <label for="{{ $id }}">{{ $libelle }} @if ($requis)<span aria-hidden="true">*</span>@endif</label>
    <div class="groupe-mobile">
        <div class="indicatif">
            <span class="indicatif__affichage" x-text="affichage" aria-hidden="true">+{{ $choisi['indicatif'] }}</span>
            <select x-ref="paysMobile" wire:model="{{ $champPays }}" x-on:change="actualiser()" class="select-drapeaux"
                    aria-label="Pays (indicatif téléphonique)">
                @foreach ($listePays as $iso => $infos)
                    <option value="{{ $iso }}" data-drapeau="{{ $infos['drapeau'] }}" data-indicatif="{{ $infos['indicatif'] }}" @selected($iso === $pays)>
                        {{ $infos['drapeau'] }} {{ $infos['nom'] }} (+{{ $infos['indicatif'] }})
                    </option>
                @endforeach
            </select>
        </div>
        <input id="{{ $id }}" type="tel" wire:model="{{ $champ }}" autocomplete="tel-national" inputmode="tel"
               placeholder="79 123 45 67" @if ($requis) required @endif
               x-on:blur="formaterChampMobile($el, $refs.paysMobile.value)">
    </div>
    @if ($aide)
        <div class="aide">{{ $aide }}</div>
    @endif
    @error($champPays) <div class="erreur">{{ $message }}</div> @enderror
    @error($champ) <div class="erreur">{{ $message }}</div> @enderror
</div>
