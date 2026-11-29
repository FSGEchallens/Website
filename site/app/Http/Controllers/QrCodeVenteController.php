<?php

namespace App\Http\Controllers;

use App\Models\Vente;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * QR code qui renvoie à la page de commande d'une vente (affiches, flyers, programme du spectacle…).
 * SVG (net à toutes les tailles, pour l'impression) ou PNG 1000 px ; ?telecharger=1 pour l'enregistrer.
 * Réservé au comité et à l'administrateur (route protégée).
 */
class QrCodeVenteController extends Controller
{
    public function __invoke(Request $request, Vente $vente, string $format): Response
    {
        $url = route('boutique.vente', $vente->slug);

        if ($format === 'png') {
            $contenu = (new Writer(new GDLibRenderer(1000, 4)))->writeString($url);
            $type = 'image/png';
        } else {
            $contenu = (new Writer(new ImageRenderer(new RendererStyle(400, 4), new SvgImageBackEnd)))->writeString($url);
            $type = 'image/svg+xml';
        }

        $entetes = ['Content-Type' => $type, 'Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff'];

        if ($request->boolean('telecharger')) {
            $entetes['Content-Disposition'] = 'attachment; filename="qr-code-'.$vente->slug.'.'.$format.'"';
        }

        return response($contenu, 200, $entetes);
    }
}
