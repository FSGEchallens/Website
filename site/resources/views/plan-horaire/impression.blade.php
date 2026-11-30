<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>FSG Echallens – Plan horaire</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <style>
        /* Une seule page A4 paysage : 297 × 210 mm, marges 8 mm => zone utile 281 × 194 mm. */
        @page { size: A4 landscape; margin: 8mm; }
        html, body { background: #fff; margin: 0; }
        body { font-family: "Open Sans", Arial, sans-serif; padding: 1rem; }
        .feuille { width: 281mm; margin: 0 auto; transform-origin: top left; }
        .feuille h1 { font-size: 13pt; color: #5d9733; margin: 0 0 3mm; }
        .feuille .plan-horaire { font-size: 8.5pt; }
        .feuille .plan-horaire th { padding: 2mm 1mm; font-size: 10pt; }
        .feuille .plan-horaire td { padding: 1.2mm 1mm; line-height: 1.25; }
        .imprimer { display: block; margin: 0 auto 1rem; padding: .5rem 1rem; font: inherit; background: #5d9733; color: #fff; border: 0; border-radius: 4px; cursor: pointer; }
        @media print {
            body { padding: 0; }
            .imprimer { display: none; }
            .feuille { margin: 0; }
        }
    </style>
</head>
<body>
    <button type="button" class="imprimer" onclick="window.print()">Imprimer / enregistrer en PDF (A4 paysage)</button>
    <div class="feuille" id="feuille">
        <h1>FSG Echallens – Plan horaire <small>({{ now()->timezone('Europe/Zurich')->format('d.m.Y') }})</small></h1>
        @include('plan-horaire._tableau')
    </div>
    <script>
        // Si le plan dépasse la page (trop de créneaux), il est réduit juste assez pour tenir sur une page A4 paysage.
        (() => {
            const feuille = document.getElementById('feuille');
            const mm = 96 / 25.4;
            const ajuster = () => {
                feuille.style.zoom = '';
                const echelle = Math.min(1, (194 * mm - 2) / feuille.scrollHeight, (281 * mm) / feuille.scrollWidth);
                feuille.style.zoom = String(echelle);
            };
            ajuster();
            window.addEventListener('beforeprint', ajuster);
        })();
    </script>
</body>
</html>
