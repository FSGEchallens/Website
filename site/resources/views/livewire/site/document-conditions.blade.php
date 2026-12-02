{{-- Gestion du PDF des conditions générales (comité et administrateur), en haut de la page d'inscription. --}}
<div class="carte statuts-gestion conditions-gestion">
    <h2>Conditions générales (PDF)</h2>
    @if (session('conditions_remplacees'))
        <div class="alerte alerte--succes" role="status">Le PDF des conditions générales a été remplacé.</div>
    @endif
    <p class="discret">
        @if ($existe)
            Version actuelle : <a href="{{ route('inscription.conditions', ['v' => $version]) }}" target="_blank">ouvrir le PDF</a>
            (mis en ligne le {{ \Illuminate\Support\Carbon::createFromTimestamp($version)->timezone('Europe/Zurich')->format('d.m.Y') }}).
        @else
            Aucun PDF pour le moment : le formulaire renvoie vers la page des tarifs.
        @endif
        Visible par le comité uniquement.
    </p>
    <form wire:submit="enregistrer" novalidate x-data="controleFichiers(10, ['pdf'])" x-on:change.capture="verifier($event)">
        <label class="bouton bouton--secondaire bouton--petit">
            {{ $existe ? 'Choisir un nouveau PDF' : 'Choisir le PDF' }}
            <input type="file" wire:model="fichier" accept="application/pdf,.pdf" class="visuellement-cache">
        </label>

        @if ($fichier)
            <span class="discret">{{ $fichier->getClientOriginalName() }}</span>
            <button type="submit" class="bouton bouton--petit" wire:loading.attr="disabled">{{ $existe ? 'Remplacer' : 'Mettre en ligne' }}</button>
        @endif

        <span wire:loading wire:target="fichier" class="discret">Envoi en cours…</span>

        <div class="aide">PDF uniquement, 10 Mo au maximum. L’ancienne version reste restaurable depuis le journal.</div>
        <div class="erreur" x-show="erreurFichier" x-text="erreurFichier" x-cloak role="alert"></div>
        @error('fichier') <div class="erreur">{{ $message }}</div> @enderror
    </form>
</div>
