<div>
    <h1>Mes groupes</h1>
    <p class="discret">Les groupes où vous donnez un cours. Vous pouvez modifier leur page : sous-titre, présentation, prérequis, concours et photos.</p>

    @forelse ($groupes as $groupe)
        <article class="carte mes-groupes__ligne" wire:key="mon-groupe-{{ $groupe->id }}">
            <div>
                <h2>{{ $groupe->nom }}</h2>
                <p class="discret">
                    {{ $groupe->cours->map(fn ($c) => \App\Http\Controllers\GroupeController::resumeHoraire($c))->filter()->implode(' · ') ?: 'Horaire à compléter' }}
                </p>
            </div>
            <div class="actions">
                <a class="bouton" href="{{ route('groupes.edition', $groupe) }}">✎ Modifier la page</a>
                <a class="bouton bouton--secondaire" href="{{ route('groupes.show', $groupe->slug) }}">Voir la page</a>
            </div>
        </article>
    @empty
        <p class="discret">Vous n’êtes moniteur d’aucun groupe pour le moment. Le comité vous ajoute aux cours dans la gestion des groupes.</p>
    @endforelse
</div>
