{{-- Tableau du plan horaire : une colonne par jour, les créneaux les uns sous les autres dans l'ordre des heures. --}}
<table class="plan-horaire">
    <thead>
        <tr>
            @foreach ($plan['jours'] as $nomJour)
                <th scope="col">{{ $nomJour }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @for ($ligne = 0; $ligne < $plan['lignes']; $ligne++)
            <tr>
                @foreach (array_keys($plan['jours']) as $jour)
                    @php
                        $creneau = $plan['colonnes'][$jour][$ligne] ?? null;
                    @endphp
                    <td>
                        @if ($creneau)
                            <div class="plan-horaire__heure">{{ $creneau['horaire'] }} @if ($creneau['salles']) <strong>{{ $creneau['salles'] }}</strong> @endif</div>
                            <div class="plan-horaire__titre">{{ $creneau['titre'] }}</div>
                            @foreach ($creneau['moniteurs'] as $moniteur)
                                <div class="plan-horaire__moniteur">{{ $moniteur }}</div>
                            @endforeach
                            @foreach ($creneau['aides'] as $aide)
                                <div class="plan-horaire__aide">{{ $aide }} (aide)</div>
                            @endforeach
                            @if ($creneau['remarque'])
                                <div class="plan-horaire__remarque">{{ $creneau['remarque'] }}</div>
                            @endif
                        @endif
                    </td>
                @endforeach
            </tr>
        @endfor
    </tbody>
</table>
