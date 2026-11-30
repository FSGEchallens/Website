<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Inscriptions – {{ now()->timezone('Europe/Zurich')->format('d.m.Y') }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { font-family: "Open Sans", Arial, sans-serif; font-size: 9pt; color: #222; margin: 1rem; }
        h1 { font-size: 14pt; color: #5d9733; margin: 0 0 .3rem; }
        p { margin: 0 0 .8rem; color: #666; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 3px 5px; border-bottom: 1px solid #ddd; vertical-align: top; }
        th { background: #eef5e8; }
        tr { break-inside: avoid; }
        thead { display: table-header-group; }
        .imprimer { margin-bottom: 1rem; padding: .5rem 1rem; font: inherit; font-size: 11pt; background: #5d9733; color: #fff; border: 0; border-radius: 4px; cursor: pointer; }
        @media print { .imprimer { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <button type="button" class="imprimer" onclick="window.print()">Imprimer / enregistrer en PDF</button>
    <h1>FSG Echallens – Inscriptions</h1>
    <p>{{ count($tableau) }} inscription{{ count($tableau) > 1 ? 's' : '' }} · état au {{ now()->timezone('Europe/Zurich')->format('d.m.Y à H:i') }}</p>
    <table>
        <thead>
            <tr>
                @foreach ($entetes as $entete)
                    <th>{{ $entete }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($tableau as $ligne)
                <tr>
                    @foreach ($ligne as $valeur)
                        <td>{{ $valeur }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
