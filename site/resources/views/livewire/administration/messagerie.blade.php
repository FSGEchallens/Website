<div class="page-messagerie">
    <h1>E-mails</h1>
    <p class="discret">
        Les boîtes e-mail et les listes de distribution {{ '@'.$domaine }} se gèrent à la main dans l’espace client VTX.
        Le site prépare la liste de ce qu’il faut y faire : une fois fait chez VTX, cliquez sur « ✔ Fait ».
    </p>

    @if ($confirmation)
        <div class="alerte alerte--succes" role="status">{{ $confirmation }}</div>
    @endif

    {{-- 1. Tâches à faire dans VTX --}}
    <section class="carte">
        <h2>À faire dans VTX
            @if ($enAttente->isNotEmpty()) <span class="badge badge--attente">{{ $enAttente->count() }}</span> @endif
        </h2>
        @if ($enAttente->isEmpty())
            <p class="discret">Rien à faire pour le moment.</p>
        @else
            <ul class="taches-vtx">
                @foreach ($enAttente as $tache)
                    <li wire:key="tache-{{ $tache->id }}" @class(['taches-vtx__tache', 'taches-vtx__tache--plus-tard' => ! $tache->estPrete()])>
                        <div>
                            <strong>{{ \App\Models\TacheMessagerie::TYPES[$tache->type] ?? $tache->type }}</strong>
                            <div>{{ $tache->description() }}</div>
                            <div class="taches-vtx__etat">
                                En attente de validation du Webmaster
                                · demandé le {{ $tache->created_at->timezone('Europe/Zurich')->format('d.m.Y H:i') }}
                                @unless ($tache->estPrete())
                                    · <strong>à faire à partir du {{ $tache->a_faire_des->format('d.m.Y') }}</strong>
                                @endunless
                            </div>
                        </div>
                        <button type="button" class="bouton bouton--petit" wire:click="valider({{ $tache->id }})"
                                wire:confirm="C’est fait dans VTX : {{ $tache->description() }} ?">✔ Fait</button>
                    </li>
                @endforeach
            </ul>
        @endif
        <label class="case-simple"><input type="checkbox" wire:model.live="afficherFaites"> Afficher les tâches déjà faites (100 dernières)</label>
        @if ($afficherFaites)
            <ul class="taches-vtx taches-vtx--faites">
                @forelse ($faites as $tache)
                    <li wire:key="faite-{{ $tache->id }}">
                        {{ $tache->description() }}
                        <span class="discret">
                            · {{ $tache->statut === 'annulee' ? 'annulée (retour du membre)' : 'faite le '.$tache->fait_le?->timezone('Europe/Zurich')->format('d.m.Y H:i').($tache->auteurValidation ? ' par '.$tache->auteurValidation->nomComplet() : '') }}
                        </span>
                    </li>
                @empty
                    <li class="discret">Aucune.</li>
                @endforelse
            </ul>
        @endif
    </section>

    {{-- 2. Comité et commissions : listes de distribution --}}
    @foreach (['Comité' => $comite, 'Commissions' => $commissions] as $titre => $fonctions)
        <section class="carte">
            <h2>{{ $titre }}</h2>
            @if ($titre === 'Comité')
                <p class="discret">Les 5 fonctions officielles du comité (statuts).</p>
            @endif
            <div class="tableau-conteneur">
                <table>
                    <thead><tr><th>Fonction</th><th>Liste de distribution</th><th>Personnes (e-mail utilisé dans la liste)</th></tr></thead>
                    <tbody>
                        @forelse ($fonctions as $fonction)
                            @php
                                $attente = $listesEnAttente[mb_strtolower((string) $fonction->email)] ?? null;
                            @endphp
                            <tr wire:key="fonction-{{ $fonction->id }}">
                                <td data-label="Fonction"><strong>{{ $fonction->nom }}</strong></td>
                                <td data-label="Liste" @class(['en-attente-vtx' => $attente && $attente['liste']])>
                                    {{ $fonction->email ?? '— (pas d’e-mail de fonction)' }}
                                    @if ($attente && $attente['liste']) <div class="taches-vtx__etat">À créer · En attente de validation du Webmaster</div> @endif
                                </td>
                                <td data-label="Personnes">
                                    @forelse ($fonction->membres as $membre)
                                        <div @class(['en-attente-vtx' => $attente && in_array($membre->id, $attente['ajouts'], true)])>
                                            {{ $membre->nomComplet() }} <span class="discret">{{ $membre->email ?: $membre->email_prive }}</span>
                                            @if ($attente && in_array($membre->id, $attente['ajouts'], true)) <span class="taches-vtx__etat">· à ajouter · En attente de validation du Webmaster</span> @endif
                                        </div>
                                    @empty
                                        <span class="discret">Personne</span>
                                    @endforelse
                                    @foreach ($attente['retraits'] ?? [] as $retrait)
                                        <div class="en-attente-vtx">
                                            <s>{{ $retrait->membre?->nomComplet() }} <span class="discret">{{ $retrait->cible }}</span></s>
                                            <span class="taches-vtx__etat">· à retirer · En attente de validation du Webmaster</span>
                                        </div>
                                    @endforeach
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="discret">Aucune.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach

    {{-- Listes de distribution par rôle (comite@, moniteurs@, aide@) --}}
    <section class="carte">
        <h2>Listes par rôle</h2>
        <p class="discret">Remplies d’après le rôle des membres actuels.</p>
        <div class="tableau-conteneur">
            <table>
                <thead><tr><th>Rôle</th><th>Liste de distribution</th><th>Personnes (e-mail utilisé dans la liste)</th></tr></thead>
                <tbody>
                    @foreach ($listesRoles as $liste)
                        @php
                            $attente = $listesEnAttente[mb_strtolower($liste['adresse'])] ?? null;
                        @endphp
                        <tr wire:key="liste-role-{{ $liste['role']->value }}">
                            <td data-label="Rôle"><strong>{{ $liste['role']->libelle() }}</strong></td>
                            <td data-label="Liste">{{ $liste['adresse'] }}</td>
                            <td data-label="Personnes">
                                @forelse ($liste['membres'] as $membre)
                                    <div @class(['en-attente-vtx' => $attente && in_array($membre->id, $attente['ajouts'], true)])>
                                        {{ $membre->nomComplet() }} <span class="discret">{{ $membre->email ?: $membre->email_prive }}</span>
                                        @if ($attente && in_array($membre->id, $attente['ajouts'], true)) <span class="taches-vtx__etat">· à ajouter · En attente de validation du Webmaster</span> @endif
                                    </div>
                                @empty
                                    <span class="discret">Personne</span>
                                @endforelse
                                @foreach ($attente['retraits'] ?? [] as $retrait)
                                    <div class="en-attente-vtx">
                                        <s>{{ $retrait->membre?->nomComplet() }} <span class="discret">{{ $retrait->cible }}</span></s>
                                        <span class="taches-vtx__etat">· à retirer · En attente de validation du Webmaster</span>
                                    </div>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- 3. Membres : boîtes e-mail société et déviation vers l'e-mail privé --}}
    <section class="carte">
        <h2>Membres</h2>
        <div class="tableau-conteneur">
            <table>
                <thead><tr><th>Nom</th><th>E-mail société (boîte)</th><th>E-mail privé (déviation)</th><th>État</th></tr></thead>
                <tbody>
                    @foreach ($membres as $membre)
                        <tr wire:key="membre-{{ $membre->id }}" @class(['en-attente-vtx' => in_array($membre->id, $membresEnAttente, true)])>
                            <td data-label="Nom">{{ $membre->nom }} {{ $membre->prenom }}</td>
                            <td data-label="E-mail société">{{ $estSociete($membre->email) ? $membre->email : '—' }}</td>
                            <td data-label="E-mail privé">{{ $membre->email_prive ?: '—' }}</td>
                            <td data-label="État">
                                {{ $membre->date_sortie ? 'Ancien membre (sorti le '.$membre->date_sortie->format('d.m.Y').')' : 'Membre' }}
                                @if (in_array($membre->id, $membresEnAttente, true))
                                    <div class="taches-vtx__etat">En attente de validation du Webmaster</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
