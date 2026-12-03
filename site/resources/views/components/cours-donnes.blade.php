@props(['membre'])

{{-- Cours actifs donnés par un moniteur ou un aide-moniteur (fiche membre et « Mon profil »). --}}
@php
    $lignes = $membre->coursDonnes();
    $salles = \App\Models\Salle::with('batiment')->get();
@endphp

@if ($lignes->isNotEmpty() || $membre->roleReel() === \App\Enums\Role::AideMoniteur || $membre->roleReel()->auMoins(\App\Enums\Role::Moniteur))
    <section class="carte">
        <h2>Cours donnés</h2>
        @if ($lignes->isEmpty())
            <p class="discret">Aucun cours actif pour le moment.</p>
        @else
            <div class="tableau-conteneur">
                <table>
                    <thead><tr><th>Groupe – cours</th><th>Horaire</th><th>Lieu</th><th>Rôle</th></tr></thead>
                    <tbody>
                        @foreach ($lignes as $ligne)
                            @php
                                $cours = $ligne['cours'];
                                $horaires = $ligne['sessions']->isEmpty()
                                    ? [$cours->libelleHoraire()]
                                    : $ligne['sessions']->map(fn ($session) => $session->libelleHoraire())->all();
                                $lieux = $ligne['sessions']->isEmpty()
                                    ? [\App\Models\Salle::libellePour($cours->idsSalles(), $salles)]
                                    : $ligne['sessions']->map(fn ($session) => \App\Models\Salle::libellePour($session->idsSallesEffectives(), $salles))->unique()->all();
                            @endphp
                            <tr wire:key="cours-donne-{{ $cours->id }}">
                                <td data-label="Groupe – cours"><strong>{{ $cours->groupe?->nom }}</strong>@if ($cours->nom) – {{ $cours->nom }}@endif</td>
                                <td data-label="Horaire">{!! collect($horaires)->filter()->map(fn ($h) => e($h))->implode('<br>') ?: '<span class="discret">—</span>' !!}</td>
                                <td data-label="Lieu">{!! collect($lieux)->filter()->map(fn ($l) => e($l))->implode('<br>') ?: '<span class="discret">—</span>' !!}</td>
                                <td data-label="Rôle">{{ $ligne['aide'] ? 'Aide-moniteur·trice' : ($ligne['responsable'] ? 'Responsable' : 'Moniteur·trice') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endif
