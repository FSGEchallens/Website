<div>
    <p><a href="{{ route('inscriptions.gestion') }}">← Retour à la liste des inscriptions</a></p>

    <div class="barre">
        <h1>{{ $participant?->nomComplet() ?? 'Inscription' }}</h1>
        <div class="actions">
            <span class="badge badge--statut-{{ $inscription->statut }}">{{ $inscription->libelleStatut() }}</span>
            @can('supprimer-inscription')
                <button type="button" class="bouton bouton--danger bouton--petit" wire:click="supprimer"
                        wire:confirm="Supprimer définitivement cette inscription de {{ $participant?->nomComplet() }} ? (Le participant et son représentant légal sont aussi supprimés s’ils n’ont pas d’autre inscription.)">
                    Supprimer
                </button>
            @endcan
        </div>
    </div>

    <div class="grille fiche-inscription">
        <section class="carte">
            <h2>Inscription</h2>
            <dl class="details">
                <dt>Groupe</dt><dd>{{ $inscription->cours?->groupe?->nom ?? '—' }}</dd>
                <dt>Cours</dt>
                <dd>
                    @if ($inscription->cours)
                        {{ $inscription->cours->libelle() }}
                        @foreach ($inscription->cours->sessions as $session)
                            <br><span class="discret">Session {{ $loop->iteration }} : {{ $session->libelleHoraire() }}</span>
                        @endforeach
                    @else
                        <span class="discret">Pas encore relié à un cours</span>
                    @endif
                </dd>
                @if ($inscription->cours_origine)
                    <dt>Ancien site</dt><dd>{{ $inscription->cours_origine }}</dd>
                @endif
                <dt>Statut</dt><dd>{{ $inscription->libelleStatut() }}</dd>
                <dt>À facturer</dt><dd>{{ $inscription->a_facturer ? 'Oui' : 'Non' }}</dd>
                <dt>Inscrit le</dt><dd>{{ $inscription->date_inscription?->timezone('Europe/Zurich')->format('d.m.Y à H:i') ?? '—' }}</dd>
                <dt>Conditions générales</dt><dd>{{ $ouiNon($inscription->conditions_acceptees) }}</dd>
                <dt>Bénévolat</dt><dd>{{ $ouiNon($inscription->benevolat_accepte) }}</dd>
                @if ($inscription->remarque)
                    <dt>Remarque</dt><dd>{!! nl2br(e($inscription->remarque)) !!}</dd>
                @endif
            </dl>
        </section>

        <section class="carte">
            <h2>Participant·e</h2>
            @if ($participant)
                <dl class="details">
                    <dt>Nom</dt><dd>{{ $participant->nomComplet() }}</dd>
                    <dt>Naissance</dt>
                    <dd>
                        {{ $participant->date_naissance?->format('d.m.Y') ?? '—' }}
                        @if ($participant->age() !== null)
                            <span class="discret">({{ $participant->age() }} ans{{ $participant->estMineur() ? ', mineur·e' : '' }})</span>
                        @endif
                    </dd>
                    <dt>N° AVS</dt><dd>{{ $participant->avs ?? '—' }}</dd>
                    <dt>N° FSG</dt><dd>{{ $participant->no_fsg ?? '—' }}</dd>
                    @if ($participant->mobile)
                        <dt>Mobile</dt><dd><a href="tel:{{ str_replace(' ', '', $participant->mobile) }}">{{ $participant->mobile }}</a></dd>
                    @endif
                    @if ($participant->email)
                        <dt>E-mail</dt><dd><a href="mailto:{{ $participant->email }}">{{ $participant->email }}</a></dd>
                    @endif
                    <dt>Droit à l’image</dt><dd>{{ $ouiNon($participant->droit_image) }}</dd>
                    @if (! $participant->est_le_payeur)
                        <dt>Autorisation de soins</dt><dd>{{ $ouiNon($participant->autorisation_soins) }}</dd>
                    @else
                        <dt>Étudiant·e / apprenti·e</dt><dd>{{ $ouiNon($participant->etudiant) }}</dd>
                    @endif
                </dl>
            @endif
        </section>

        <section class="carte">
            <h2>{{ $participant?->est_le_payeur ? 'Adresse et coordonnées' : 'Représentant légal' }}</h2>
            @if ($payeur)
                <dl class="details">
                    <dt>Nom</dt><dd>{{ $payeur->nomComplet() }}</dd>
                    <dt>Adresse</dt><dd>{{ $payeur->rue }} {{ $payeur->numero }}<br>{{ $payeur->npa }} {{ $payeur->localite }}</dd>
                    @if ($payeur->mobile)
                        <dt>Mobile</dt><dd><a href="tel:{{ str_replace(' ', '', $payeur->mobile) }}">{{ $payeur->mobile }}</a></dd>
                    @endif
                    @if ($payeur->telephone)
                        <dt>Téléphone</dt><dd><a href="tel:{{ str_replace(' ', '', $payeur->telephone) }}">{{ $payeur->telephone }}</a></dd>
                    @endif
                    @if ($payeur->email)
                        <dt>E-mail</dt><dd><a href="mailto:{{ $payeur->email }}">{{ $payeur->email }}</a></dd>
                    @endif
                    @if ($participant?->est_le_payeur === false && $payeur->date_naissance)
                        <dt>Naissance</dt><dd>{{ $payeur->date_naissance->format('d.m.Y') }}</dd>
                    @endif
                </dl>
            @endif
        </section>
    </div>

    @if ($famille->isNotEmpty())
        <section class="carte">
            <h2>Autres inscriptions de la famille (même représentant légal)</h2>
            <div class="tableau-conteneur">
                <table>
                    <thead><tr><th>Participant·e</th><th>Groupe / cours</th><th>Statut</th><th>Inscrit le</th></tr></thead>
                    <tbody>
                        @foreach ($famille as $autre)
                            <tr wire:key="famille-{{ $autre->id }}">
                                <td data-label="Participant·e"><a href="{{ route('inscriptions.fiche', $autre->id) }}">{{ $autre->participant?->nomComplet() }}</a></td>
                                <td data-label="Groupe / cours">{{ $autre->cours ? $autre->cours->groupe?->nom.' – '.$autre->cours->libelle() : $autre->cours_origine }}</td>
                                <td data-label="Statut">{{ $autre->libelleStatut() }}</td>
                                <td data-label="Inscrit le">{{ $autre->date_inscription?->timezone('Europe/Zurich')->format('d.m.Y H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
