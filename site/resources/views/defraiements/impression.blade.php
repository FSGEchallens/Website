<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Décompte {{ $decompte->id }} – {{ $decompte->user?->nomComplet() }}</title>
    <style>
        @page { size: A4; margin: 12mm; }
        body { font-family: "Open Sans", Arial, sans-serif; font-size: 10pt; color: #222; margin: 1rem; }
        h1 { font-size: 15pt; color: #5d9733; margin: 0 0 .2rem; }
        h2 { font-size: 12pt; color: #5d9733; margin: 1.2rem 0 .4rem; }
        .entete { display: flex; justify-content: space-between; gap: 1rem; margin-bottom: .8rem; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 3px 5px; border-bottom: 1px solid #ddd; vertical-align: top; }
        th { background: #eef5e8; }
        .nombre { text-align: right; white-space: nowrap; }
        .section th { background: #f6f6f6; font-weight: 600; }
        .sous-total td { font-style: italic; }
        .total td { font-weight: 700; font-size: 11pt; border-top: 2px solid #5d9733; }
        .justificatif { break-before: page; }
        .justificatif img { max-width: 100%; max-height: 240mm; display: block; margin-top: .5rem; }
        .justificatif object { width: 100%; height: 240mm; border: 1px solid #ccc; }
        .imprimer { margin-bottom: 1rem; padding: .5rem 1rem; font: inherit; background: #5d9733; color: #fff; border: 0; border-radius: 4px; cursor: pointer; }
        .note { color: #555; font-size: 9pt; }
        @media print { .imprimer, .ecran { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    @php
        $chf = fn (float $montant) => \App\Livewire\Defraiements\FicheDecompte::chf($montant);
        $quantite = fn ($ligne) => $ligne->type === 'cours' ? rtrim(rtrim(number_format((float) $ligne->quantite, 2, '.', ''), '0'), '.').' h'
            : ($ligne->type === 'km' ? rtrim(rtrim(number_format((float) $ligne->quantite, 2, '.', ''), '0'), '.').' km' : '1');
        $justificatifs = $decompte->lignes->whereNotNull('justificatif')->values();
    @endphp

    <button type="button" class="imprimer" onclick="window.print()">Imprimer / enregistrer en PDF</button>
    <p class="note ecran">Les justificatifs en image sont intégrés à la suite. Les justificatifs en PDF sont affichés ci-dessous à l’écran ;
        selon le navigateur, ils ne s’impriment pas : joignez-les séparément (liens).</p>

    <div class="entete">
        <div>
            <h1>FSG Echallens – Décompte de défraiement n° {{ $decompte->id }}</h1>
            <div>{{ $decompte->titre }}</div>
        </div>
        <div class="nombre">
            Statut : {{ $decompte->libelleStatut() }}<br>
            Imprimé le {{ now()->timezone('Europe/Zurich')->format('d.m.Y') }}
        </div>
    </div>

    <table>
        <tr><th>Personne</th><td>{{ $decompte->user?->nomComplet() }}</td><th>Envoyé le</th><td>{{ $decompte->envoye_le?->timezone('Europe/Zurich')->format('d.m.Y') ?? '—' }}</td></tr>
        <tr><th>Compte (IBAN)</th><td>{{ \App\Rules\Iban::formater($decompte->iban) ?? '—' }}</td><th>Titulaire</th><td>{{ $decompte->titulaire_compte ?? '—' }}</td></tr>
        <tr><th>Validé par</th><td>{{ $decompte->validateurs->map(fn ($v) => $v->nomComplet().' ('.$v->pivot->created_at?->timezone('Europe/Zurich')->format('d.m.Y').')')->implode(', ') ?: '—' }}</td>
            <th>Payé le</th><td>{{ $decompte->paye_le?->timezone('Europe/Zurich')->format('d.m.Y') ?? '—' }}@if ($decompte->payeur) ({{ $decompte->payeur->nomComplet() }})@endif</td></tr>
    </table>

    <h2>Détail</h2>
    <table>
        <thead><tr><th>Date</th><th>Type</th><th>Description</th><th class="nombre">Quantité</th><th class="nombre">Taux</th><th class="nombre">Montant</th></tr></thead>
        @foreach (\App\Models\LigneDecompte::SECTIONS as $titreSection => $types)
            @php
                $lignesSection = $decompte->lignes->whereIn('type', $types);
            @endphp
            @if ($lignesSection->isNotEmpty())
                <tbody>
                    <tr class="section"><th colspan="6">{{ $titreSection }}</th></tr>
                    @foreach ($lignesSection as $ligne)
                        <tr>
                            <td>{{ $ligne->date->format('d.m.Y') }}</td>
                            <td>{{ $ligne->libelleType() }}</td>
                            <td>{{ $ligne->description }}@if ($ligne->justificatif) <br><small>Justificatif n° {{ $justificatifs->search(fn ($j) => $j->id === $ligne->id) + 1 }}</small>@endif</td>
                            <td class="nombre">{{ $quantite($ligne) }}</td>
                            <td class="nombre">{{ $chf((float) $ligne->taux) }}</td>
                            <td class="nombre">{{ $chf((float) $ligne->montant) }}</td>
                        </tr>
                    @endforeach
                    <tr class="sous-total"><td colspan="5">Sous-total {{ mb_strtolower($titreSection) }}</td><td class="nombre">{{ $chf((float) $lignesSection->sum('montant')) }}</td></tr>
                </tbody>
            @endif
        @endforeach
        <tfoot><tr class="total"><td colspan="5">Total à verser</td><td class="nombre">{{ $chf($decompte->total()) }}</td></tr></tfoot>
    </table>

    @if ($decompte->envoye_le)
        <p class="note">Certifié exact par {{ $decompte->user?->nomComplet() }} lors de l’envoi, le {{ $decompte->envoye_le->timezone('Europe/Zurich')->format('d.m.Y à H:i') }}.</p>
    @endif

    @foreach ($justificatifs as $ligne)
        <section class="justificatif">
            <h2>Justificatif n° {{ $loop->iteration }} – {{ $ligne->date->format('d.m.Y') }} – {{ $ligne->description }} – {{ $chf((float) $ligne->montant) }}</h2>
            @if ($ligne->estImage())
                <img src="{{ route('defraiements.justificatif', $ligne) }}" alt="Justificatif n° {{ $loop->iteration }}">
            @else
                <p><a href="{{ route('defraiements.justificatif', $ligne) }}" target="_blank">{{ $ligne->justificatif_nom ?: 'Justificatif PDF' }}</a></p>
                <object class="ecran" data="{{ route('defraiements.justificatif', $ligne) }}" type="application/pdf"></object>
            @endif
        </section>
    @endforeach
</body>
</html>
