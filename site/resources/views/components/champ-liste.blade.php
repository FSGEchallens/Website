{{-- Liste déroulante avec libellé, aide et message d'erreur (même présentation que x-champ).
     « options » : valeur => libellé ; « vide » : texte d'une première option vide (facultatif). --}}
@props(['nom', 'libelle', 'options' => [], 'vide' => null, 'aide' => null, 'requis' => false])

<div @class(['champ', 'champ--erreur' => $errors->has($nom)])>
    <label for="champ-{{ $nom }}">{{ $libelle }}@if ($requis) <span aria-hidden="true">*</span>@endif</label>
    <select id="champ-{{ $nom }}" wire:model="{{ $nom }}"
            @if ($errors->has($nom)) aria-invalid="true" aria-describedby="erreur-{{ $nom }}" @endif
            {{ $attributes }}>
        @if ($vide !== null)
            <option value="">{{ $vide }}</option>
        @endif
        @foreach ($options as $valeur => $texte)
            <option value="{{ $valeur }}">{{ $texte }}</option>
        @endforeach
    </select>
    @if ($aide)
        <div class="aide">{{ $aide }}</div>
    @endif
    @error($nom)
        <div class="erreur" id="erreur-{{ $nom }}">{{ $message }}</div>
    @enderror
</div>
