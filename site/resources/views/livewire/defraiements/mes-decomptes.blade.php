<div>
    <h1>Mes défraiements</h1>
    <p>
        Notez au fur et à mesure vos cours donnés, forfaits, déplacements et frais dans un décompte. Il reste ouvert
        pendant plusieurs mois ; à la fin de la période, envoyez-le au comité. Il est ensuite contrôlé par un membre
        du comité, puis payé.
    </p>
    @if (session('confirmation') || $confirmation)
        <div class="alerte alerte--succes" role="status">{{ $confirmation ?? session('confirmation') }}</div>
    @endif
    <div class="alerte alerte--info">Conservez tous les justificatifs originaux jusqu’au paiement.</div>

    <section class="carte">
        <h2>Nouveau décompte</h2>
        @if ($ouvert)
            <p class="discret">Vous avez déjà un décompte ouvert : ajoutez-y vos lignes. Vous pouvez quand même en créer un autre.</p>
        @endif
        {{-- Un décompte est déjà ouvert : on demande confirmation avant d'en créer un autre. --}}
        <form wire:submit="creer" class="formulaire-en-ligne" novalidate
              @if ($ouvert) wire:confirm="Vous avez déjà un décompte ouvert, pas encore envoyé. Voulez-vous vraiment en créer un autre ?" @endif>
            <x-champ nom="titre" libelle="Titre" requis maxlength="150" aide="Ex. « Défraiements septembre à décembre 2026 »." />
            <div class="actions"><button type="submit" class="bouton">+ Créer le décompte</button></div>
        </form>
    </section>

    <section class="carte">
        <h2>Mes décomptes</h2>
        @if ($decomptes->isEmpty())
            <p class="discret">Aucun décompte pour le moment.</p>
        @else
            <div class="tableau-conteneur">
                <table>
                    <thead><tr><th>Décompte</th><th>Statut</th><th>Lignes</th><th class="nombre">Total</th><th>Envoyé le</th><th><span class="visuellement-cache">PDF</span></th></tr></thead>
                    <tbody>
                        @foreach ($decomptes as $decompte)
                            <tr wire:key="decompte-{{ $decompte->id }}">
                                <td data-label="Décompte"><a href="{{ route('defraiements.fiche', $decompte) }}">{{ $decompte->titre }}</a></td>
                                <td data-label="Statut"><span class="badge badge--decompte-{{ $decompte->statut }}">{{ $decompte->libelleStatut() }}</span></td>
                                <td data-label="Lignes">{{ $decompte->lignes->count() }}</td>
                                <td data-label="Total" class="nombre">{{ \App\Livewire\Defraiements\FicheDecompte::chf($decompte->total()) }}</td>
                                <td data-label="Envoyé le">{{ $decompte->envoye_le?->timezone('Europe/Zurich')->format('d.m.Y H:i') ?? '—' }}</td>
                                <td>
                                    <span class="actions-ligne">
                                    <x-apercu-pdf :url="route('defraiements.pdf', $decompte)" :titre="'Décompte n° '.$decompte->id.' – '.$decompte->titre" />
                                    @if ($decompte->peutEtreSupprimePar(auth()->user()))
                                        <x-bouton-icone icone="croix" titre="Supprimer" danger wire:click="supprimer({{ $decompte->id }})"
                                                        wire:confirm="Supprimer définitivement le décompte « {{ $decompte->titre }} » ({{ $decompte->libelleStatut() }}) et toutes ses lignes ?" />
                                    @endif
                                </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
