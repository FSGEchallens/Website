{{-- Menu de gauche de l'espace membre : uniquement les fonctions autorisées pour le niveau de la personne. --}}
@php
    $utilisateur = auth()->user();
    $sections = collect(config('navigation.espace_membre'))
        ->map(fn (array $section) => [
            ...$section,
            'liens' => array_values(array_filter(
                $section['liens'],
                fn (array $lien) => $utilisateur->aAuMoins(\App\Enums\Role::from($lien['role'])),
            )),
        ])
        ->filter(fn (array $section) => $section['liens'] !== []);
    $role = $utilisateur->roleEffectif();
@endphp

<div class="voile" data-bascule-menu-lateral aria-hidden="true"></div>

<aside class="menu-lateral" id="menu-lateral" aria-label="Mon espace">
    <button type="button" class="menu-lateral__bascule" data-bascule-menu-lateral aria-controls="menu-lateral"
            aria-expanded="true" title="Masquer / afficher le menu">
        <span class="si-ouvert" aria-hidden="true">«</span>
        <span class="si-replie" aria-hidden="true">»</span>
        <span class="visuellement-cache">Masquer ou afficher le menu</span>
    </button>

    <div class="menu-lateral__contenu">
        <div class="menu-lateral__utilisateur">
            <img src="{{ $utilisateur->urlPhoto() }}" alt="" class="vignette" width="40" height="40">
            <div>
                <strong>{{ $utilisateur->nomComplet() }}</strong><br>
                @if ($utilisateur->peutChangerDeNiveau())
                    {{-- Compte webmaster : un clic sur le badge permet de voir le site comme un autre niveau. --}}
                    <details class="choix-niveau">
                        <summary title="Voir le site comme un autre niveau">
                            <span class="badge badge--{{ $role->value }}">{{ $role->libelle() }}</span> ▾
                        </summary>
                        <form method="POST" action="{{ route('apercu-niveau') }}" class="choix-niveau__liste">
                            @csrf
                            <p class="discret">Voir le site comme :</p>
                            @foreach (array_reverse(\App\Enums\Role::cases()) as $niveau)
                                <button type="submit" name="niveau" value="{{ $niveau->value }}" @class(['actif' => $niveau === $role]) @if ($niveau === $role) aria-current="true" @endif>
                                    <span class="choix-niveau__coche" aria-hidden="true">{{ $niveau === $role ? '✓' : '' }}</span>
                                    <span class="badge badge--{{ $niveau->value }}">{{ $niveau->libelle() }}</span>
                                    @if ($niveau === $utilisateur->roleReel()) <span class="discret">(mon niveau)</span> @endif
                                </button>
                            @endforeach
                        </form>
                    </details>
                @else
                    <span class="badge badge--{{ $role->value }}">{{ $role->libelle() }}</span>
                @endif
            </div>
        </div>

        <nav aria-label="Fonctions de l'espace membre">
            @foreach ($sections as $section)
                <h2 class="menu-lateral__titre">{{ $section['titre'] }}</h2>
                <ul>
                    @foreach ($section['liens'] as $lien)
                        <li>
                            <a href="{{ route($lien['route']) }}" @class(['actif' => request()->routeIs($lien['actif'])])
                               @if (request()->routeIs($lien['actif'])) aria-current="page" @endif>{{ $lien['libelle'] }}</a>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </nav>

        <form method="POST" action="{{ route('logout') }}" class="menu-lateral__deconnexion">
            @csrf
            <button type="submit" class="lien">Déconnexion</button>
        </form>
    </div>
</aside>
