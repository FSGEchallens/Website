<div>
    <div class="barre">
        <h1>Contrôle des défraiements</h1>
        @can('gerer-defraiements')
            <div class="actions"><a class="bouton bouton--secondaire" href="{{ route('defraiements.parametres') }}">Tarifs</a></div>
        @endcan
    </div>
    @if (session('confirmation') || $confirmation)
        <div class="alerte alerte--succes" role="status">{{ $confirmation ?? session('confirmation') }}</div>
    @endif
    <p class="discret">
        Chaque décompte envoyé est validé par un membre du comité (jamais par son auteur),
        puis il est payé par la fonction Caissier-ère du comité. Les décomptes payés sont gardés {{ \App\Models\Decompte::ANNEES_ARCHIVE }} ans.
    </p>

    <div class="champ filtre-statut-decompte">
        <label for="champ-filtre">Afficher</label>
        <select id="champ-filtre" wire:model.live="filtre">
            <option value="a_traiter">À traiter (à contrôler et à payer)</option>
            <option value="envoye">En contrôle</option>
            <option value="valide">Validés – à payer</option>
            <option value="paye">Payés</option>
            <option value="tous">Tous</option>
        </select>
    </div>

    @if ($decomptes->isEmpty())
        <p class="discret">Aucun décompte.</p>
    @else
        <div class="tableau-conteneur">
            <table>
                <thead><tr><th>Personne</th><th>Décompte</th><th>Statut</th><th>Validé par</th><th class="nombre">Total</th><th>Envoyé le</th><th><span class="visuellement-cache">PDF</span></th></tr></thead>
                <tbody>
                    @foreach ($decomptes as $decompte)
                        <tr wire:key="controle-{{ $decompte->id }}">
                            <td data-label="Personne">{{ $decompte->user?->nomComplet() }}</td>
                            <td data-label="Décompte"><a href="{{ route('defraiements.fiche', $decompte) }}">{{ $decompte->titre }}</a></td>
                            <td data-label="Statut"><span class="badge badge--decompte-{{ $decompte->statut }}">{{ $decompte->libelleStatut() }}</span></td>
                            <td data-label="Validé par">{{ $decompte->validateurs->map->nomComplet()->implode(', ') ?: '—' }}</td>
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
</div>
