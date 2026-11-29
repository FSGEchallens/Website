{{-- Barre du haut + en-tête avec le menu du site (navigation publique). --}}
<div class="barre-haut">
    <div class="conteneur barre-haut__contenu">
        @auth
            <span>Bonjour {{ auth()->user()->prenom }}</span>
            <form method="POST" action="{{ route('logout') }}" class="en-ligne">
                @csrf
                <button type="submit" class="lien-blanc">Déconnexion</button>
            </form>
        @else
            <a href="{{ route('login') }}">Connectez-vous ici</a>
        @endauth
    </div>
</div>

<header class="entete">
    <div class="conteneur entete__contenu">
        <a href="{{ route('accueil') }}" class="logo">
            <img src="{{ asset('images/FSG-Echallens_logo.png') }}" alt="FSG Echallens – accueil" width="150" height="70">
        </a>

        <button type="button" class="menu-site__bascule" data-bascule-menu-site aria-controls="menu-site" aria-expanded="false" aria-label="Ouvrir le menu">☰</button>

        <nav class="menu-site" id="menu-site" aria-label="Menu du site">
            <ul>
                @foreach (config('navigation.site') as $element)
                    @if ($element['groupes'] ?? false)
                        {{-- Les groupes : une colonne par catégorie (en gras), les groupes en dessous. --}}
                        <li class="menu-site__parent">
                            <a href="{{ route('groupes.index') }}" data-sous-menu aria-haspopup="true" @class(['actif' => request()->routeIs('groupes.*')])>{{ $element['libelle'] }}</a>
                            <div class="menu-site__sous menu-site__sous--groupes">
                                @foreach (\App\Support\MenuGroupes::categories() as $categorie)
                                    <div class="menu-groupes__colonne">
                                        <a class="menu-groupes__categorie" href="{{ route('groupes.index') }}#{{ $categorie['categorie'] }}">{{ $categorie['libelle'] }}</a>
                                        <ul>
                                            @foreach ($categorie['groupes'] as $lien)
                                                <li><a href="{{ route('groupes.show', $lien['slug']) }}" @class(['actif' => request()->is('groupes/'.$lien['slug'])])>{{ $lien['nom'] }}</a></li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endforeach
                                <div class="menu-groupes__pied">
                                    <a href="{{ route('groupes.index') }}">Tous les groupes</a>
                                    <a href="{{ route('groupes.index') }}#tarifs">Tarifs et conditions</a>
                                </div>
                            </div>
                        </li>
                    @elseif (isset($element['sous_menu']))
                        <li class="menu-site__parent">
                            <a href="#" data-sous-menu aria-haspopup="true">{{ $element['libelle'] }}</a>
                            <ul @class(['menu-site__sous', 'menu-site__sous--large' => $element['large'] ?? false])>
                                @foreach ($element['sous_menu'] as $lien)
                                    @php($urlLien = isset($lien['route']) ? route($lien['route']) : $lien['url'])
                                    <li @class(['menu-site__titre' => $lien['titre'] ?? false])>
                                        <a href="{{ $urlLien }}" @class(['actif' => isset($lien['route']) && request()->routeIs($lien['route'])])>{{ $lien['libelle'] }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    @else
                        @php($url = isset($element['route']) ? route($element['route']) : $element['url'])
                        <li><a href="{{ $url }}" @class(['actif' => isset($element['route']) && request()->routeIs($element['route'])])>{{ $element['libelle'] }}</a></li>
                    @endif
                @endforeach
            </ul>
        </nav>
    </div>
</header>
