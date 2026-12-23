<?php

namespace App\Services;

use App\Models\Property;
use App\Support\Offre;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Geometry\Factories\RectangleFactory;
use Intervention\Image\Laravel\Facades\Image;
use Intervention\Image\Typography\FontFactory;

/**
 * Image de partage 1080 × 1080 d'une annonce (WhatsApp, Facebook, image Open Graph) :
 * photo de couverture, dégradé bleu, loyer en grand, type et pièces, quartier, badge avantage EnPix,
 * logo et lien court. Générée à la demande et régénérée seulement si l'annonce a changé (empreinte).
 */
class ShareImageService
{
    public const SIZE = 1080;

    private const NAVY = '#0B1F44';

    /** Empreinte des éléments affichés : l'image est régénérée quand l'un d'eux change. */
    public function hash(Property $p): string
    {
        $cover = $p->getFirstMedia('cover') ?? $p->getFirstMedia('images');

        return sha1(json_encode([
            2, $p->title, $p->price, $p->nightly_price, $p->type?->value, $p->rooms, $p->commune, $p->quartier,
            $p->offre_frais_reduits, $p->offre_visite_reduite, $cover?->id, $cover?->updated_at?->timestamp,
            Offre::reduction(), Offre::visitePremiere(), $p->reference,
        ]));
    }

    /** Chemin du fichier (disque public), généré si besoin. */
    public function ensure(Property $p): string
    {
        $hash = $this->hash($p);
        $disk = Storage::disk('public');

        if ($p->share_image && $p->share_image_hash === $hash && $disk->exists($p->share_image)) {
            return $p->share_image;
        }

        $path = 'share/'.Str::lower($p->reference ?: 'p'.$p->id).'.jpg';
        $disk->put($path, $this->render($p));

        $p->forceFill(['share_image' => $path, 'share_image_hash' => $hash])->saveQuietly();

        return $path;
    }

    /** URL publique stable (route qui génère à la demande, mise en cache par le navigateur et les réseaux). */
    public static function url(Property $p): string
    {
        return route('properties.share-image', ['reference' => Str::lower((string) $p->reference)]).'?v='.substr((string) $p->share_image_hash ?: sha1((string) $p->updated_at), 0, 8);
    }

    public function render(Property $p): string
    {
        $s = self::SIZE;
        $font = fn (string $weight) => resource_path('fonts/PlusJakartaSans-'.$weight.'.ttf');

        // Fond : photo de couverture recadrée (sinon bleu nuit)
        $canvas = Image::createImage($s, $s)->fill(self::NAVY);
        $cover = $p->getFirstMedia('cover') ?? $p->getFirstMedia('images');
        if ($cover && is_file($cover->getPath())) {
            rescue(fn () => $canvas->insert(Image::decodePath($cover->getPath())->cover($s, $s)), report: false);
        }

        // Dégradé bleu nuit (bas) + voile en haut, ligne par ligne (aucune bande visible)
        $gd = $canvas->core()->native();
        if ($gd instanceof \GdImage) {
            imagealphablending($gd, true);
            $top = (int) ($s * 0.30);
            for ($y = $top; $y < $s; $y++) {
                $t = ($y - $top) / ($s - $top);
                $alpha = (int) round(127 * (1 - min(0.94, 0.94 * $t ** 1.25))); // 127 = transparent
                imageline($gd, 0, $y, $s - 1, $y, imagecolorallocatealpha($gd, 11, 31, 68, $alpha));
            }
            for ($y = 0; $y < 160; $y++) {
                $alpha = (int) round(127 * (0.55 + 0.45 * $y / 160));
                imageline($gd, 0, $y, $s - 1, $y, imagecolorallocatealpha($gd, 11, 31, 68, $alpha));
            }
        }

        // Logo + nom
        $logo = public_path('icons/icon-192.png');
        if (is_file($logo)) {
            $canvas->insert(Image::decodePath($logo)->resize(84, 84), 48, 33);
        }
        $canvas->text(config('app.name', 'EnPix'), 150, 75, fn (FontFactory $f) => $f->filename($font('ExtraBold'))->size(46)->color('#ffffff')->align('left', 'center'));

        // Badge avantage EnPix (en haut à droite)
        $badge = $p->offre_frais_reduits ? 'Frais d\'agence -'.Offre::reduction().' %' : ($p->offre_visite_reduite ? 'Visite '.number_format(Offre::visitePremiere(), 0, ',', ' ').' F' : null);
        if ($badge) {
            $box = imagettfbbox(30, 0, $font('Bold'), $badge);
            $w = abs($box[2] - $box[0]) + 56;
            $canvas->drawRectangle(fn (RectangleFactory $r) => $r->at($s - 48 - $w, 44)->size($w, 64)->background($p->offre_frais_reduits ? '#16A34A' : '#1E5EFF'));
            $canvas->text($badge, $s - 48 - (int) ($w / 2), 76, fn (FontFactory $f) => $f->filename($font('Bold'))->size(30)->color('#ffffff')->align('center', 'center'));
        }

        // Loyer en grand
        $price = $p->isShortStay() && $p->nightly_price
            ? number_format($p->nightly_price, 0, ',', ' ').' F / nuit'
            : number_format((int) $p->price, 0, ',', ' ').' F / mois';
        $canvas->text($price, 64, 742, fn (FontFactory $f) => $f->filename($font('ExtraBold'))->size(96)->color('#ffffff')->align('left', 'bottom'));

        // Type, pièces et quartier
        $kind = trim($p->type->label().' '.($p->roomsLabel() ?? '')).' à louer';
        $canvas->text($kind, 64, 812, fn (FontFactory $f) => $f->filename($font('Bold'))->size(48)->color('#ffffff')->align('left', 'bottom'));
        $place = Str::limit(collect([$p->quartier, $p->commune])->filter()->unique()->implode(', '), 38);
        $canvas->drawRectangle(fn (RectangleFactory $r) => $r->at(64, 846)->size(10, 30)->background('#1E5EFF'));
        $canvas->text($place, 90, 880, fn (FontFactory $f) => $f->filename($font('SemiBold'))->size(40)->color('#BFD3FF')->align('left', 'bottom'));

        // Lien court
        $canvas->drawRectangle(fn (RectangleFactory $r) => $r->at(64, 930)->size($s - 128, 2)->background('rgba(255, 255, 255, 0.25)'));
        $short = preg_replace('#^https?://(www\.)?#', '', url('/l/'.Str::lower((string) $p->reference)));
        $canvas->text($short, 64, 1010, fn (FontFactory $f) => $f->filename($font('SemiBold'))->size(34)->color('#ffffff')->align('left', 'bottom'));
        $canvas->text('Annonce vérifiée', $s - 64, 1010, fn (FontFactory $f) => $f->filename($font('Bold'))->size(30)->color('#86EFAC')->align('right', 'bottom'));

        return (string) $canvas->encode(new JpegEncoder(quality: 82, progressive: true));
    }
}
