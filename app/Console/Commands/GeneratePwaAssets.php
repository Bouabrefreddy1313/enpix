<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Génère les images de la PWA. Source : public/icons/logo.png (l'icône carrée à gauche du logo
 * est détectée et découpée automatiquement). Sans ce fichier, une icône par défaut est dessinée.
 * icônes du manifest (192, 512, maskable), apple-touch-icon, favicon, badge de notification
 * et écrans de démarrage iOS (apple-touch-startup-image).
 *
 *   php artisan pwa:assets
 */
class GeneratePwaAssets extends Command
{
    protected $signature = 'pwa:assets';

    protected $description = 'Génère les icônes et écrans de démarrage de la PWA (public/icons, public/splash)';

    private const BLUE = [30, 94, 255];

    private const NAVY = [11, 31, 68];

    /** Écrans de démarrage iOS (portrait) : [largeur px, hauteur px, largeur CSS, hauteur CSS, ratio]. */
    public const SPLASH_SCREENS = [
        [1290, 2796, 430, 932, 3], // iPhone 15/16 Pro Max, 14 Pro Max
        [1179, 2556, 393, 852, 3], // iPhone 15/16, 15 Pro, 14 Pro
        [1284, 2778, 428, 926, 3], // iPhone 14 Plus, 13/12 Pro Max
        [1170, 2532, 390, 844, 3], // iPhone 14, 13, 12
        [1125, 2436, 375, 812, 3], // iPhone X, XS, 11 Pro, 12/13 mini
        [1242, 2688, 414, 896, 3], // iPhone XS Max, 11 Pro Max
        [828, 1792, 414, 896, 2],  // iPhone XR, 11
        [1242, 2208, 414, 736, 3], // iPhone 8 Plus
        [750, 1334, 375, 667, 2],  // iPhone 8, SE 2/3
        [640, 1136, 320, 568, 2],  // iPhone SE (1re génération)
        [2048, 2732, 1024, 1366, 2], // iPad Pro 12,9"
        [1668, 2388, 834, 1194, 2],  // iPad Pro 11"
        [1640, 2360, 820, 1180, 2],  // iPad Air
        [1620, 2160, 810, 1080, 2],  // iPad 10,2"
        [1536, 2048, 768, 1024, 2],  // iPad mini / 9,7"
    ];

    public function handle(): int
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->error('L\'extension PHP GD est requise.');

            return self::FAILURE;
        }

        File::ensureDirectoryExists(public_path('icons'));
        File::ensureDirectoryExists(public_path('splash'));

        // Icônes "any" : carré arrondi bleu sur fond transparent
        $this->savePng($this->icon(192, rounded: true, logoRatio: 0.58), 'icons/icon-192.png');
        $this->savePng($this->icon(512, rounded: true, logoRatio: 0.58), 'icons/icon-512.png');

        // Maskable : fond plein (Android découpe librement), logo dans la zone sûre (cercle de 80 %)
        $this->savePng($this->icon(512, rounded: false, logoRatio: 0.46), 'icons/icon-maskable-512.png');
        $this->savePng($this->icon(192, rounded: false, logoRatio: 0.46), 'icons/icon-maskable-192.png');

        // iOS arrondit lui-même : fond plein, sans transparence
        $this->savePng($this->icon(180, rounded: false, logoRatio: 0.56), 'icons/apple-touch-icon.png');
        $this->savePng($this->icon(32, rounded: true, logoRatio: 0.66), 'icons/favicon-32.png');

        // Badge de notification Android : silhouette blanche sur transparent
        $this->savePng($this->badge(96), 'icons/badge-96.png');

        // Raccourcis du manifest (96 px)
        foreach (['search' => 'search', 'messages' => 'chat', 'favorites' => 'heart'] as $name => $glyph) {
            $this->savePng($this->shortcut(96, $glyph), "icons/shortcut-{$name}.png");
        }

        // Favicon : PNG 32/48 px + favicon.ico (navigateurs qui le demandent à la racine)
        $this->savePng($this->icon(48, rounded: true, logoRatio: 0.66), 'icons/favicon-48.png');
        File::put(public_path('favicon.ico'), $this->icoFromPng(public_path('icons/favicon-32.png')));
        $this->line('  • favicon.ico');
        File::delete(public_path('icons/favicon.svg'));

        foreach (self::SPLASH_SCREENS as [$w, $h]) {
            $this->savePng($this->splash($w, $h), "splash/apple-splash-{$w}-{$h}.png");
        }

        $this->info('Images PWA générées dans public/icons et public/splash.');

        return self::SUCCESS;
    }

    /* ============================== Dessin ============================== */

    /** Dessine en 4× puis réduit : bords lissés sans dépendance externe. */
    private function icon(int $size, bool $rounded, float $logoRatio): \GdImage
    {
        if ($source = $this->logoIcon()) {
            return $this->iconFromLogo($source, $size, $rounded, $logoRatio);
        }

        $scale = 4;
        $s = $size * $scale;
        $img = $this->canvas($s, $s, transparent: $rounded);

        $blue = imagecolorallocate($img, ...self::BLUE);
        $rounded
            ? $this->roundedRect($img, 0, 0, $s - 1, $s - 1, (int) ($s * 0.22), $blue)
            : imagefilledrectangle($img, 0, 0, $s, $s, $blue);

        $this->house($img, $s / 2, $s / 2, $s * $logoRatio, imagecolorallocate($img, 255, 255, 255));

        return $this->downscale($img, $size);
    }

    private function badge(int $size): \GdImage
    {
        $s = $size * 4;
        $img = $this->canvas($s, $s, transparent: true);
        $this->house($img, $s / 2, $s / 2, $s * 0.86, imagecolorallocate($img, 255, 255, 255));

        return $this->downscale($img, $size);
    }

    private function shortcut(int $size, string $glyph): \GdImage
    {
        $s = $size * 4;
        $img = $this->canvas($s, $s, transparent: true);
        $this->roundedRect($img, 0, 0, $s - 1, $s - 1, (int) ($s * 0.22), imagecolorallocate($img, 232, 239, 255));
        $blue = imagecolorallocate($img, ...self::BLUE);
        $c = $s / 2;

        match ($glyph) {
            'search' => (function () use ($img, $c, $s, $blue) {
                imagesetthickness($img, (int) ($s * 0.07));
                imageellipse($img, (int) ($c - $s * 0.06), (int) ($c - $s * 0.06), (int) ($s * 0.36), (int) ($s * 0.36), $blue);
                imagefilledellipse($img, (int) ($c - $s * 0.06), (int) ($c - $s * 0.06), (int) ($s * 0.42), (int) ($s * 0.42), $blue);
                imagefilledellipse($img, (int) ($c - $s * 0.06), (int) ($c - $s * 0.06), (int) ($s * 0.28), (int) ($s * 0.28), imagecolorallocate($img, 232, 239, 255));
                imageline($img, (int) ($c + $s * 0.08), (int) ($c + $s * 0.08), (int) ($c + $s * 0.22), (int) ($c + $s * 0.22), $blue);
            })(),
            'chat' => (function () use ($img, $c, $s, $blue) {
                $this->roundedRect($img, (int) ($c - $s * 0.26), (int) ($c - $s * 0.2), (int) ($c + $s * 0.26), (int) ($c + $s * 0.14), (int) ($s * 0.08), $blue);
                imagefilledpolygon($img, [(int) ($c - $s * 0.14), (int) ($c + $s * 0.12), (int) ($c - $s * 0.2), (int) ($c + $s * 0.26), (int) ($c - $s * 0.02), (int) ($c + $s * 0.12)], $blue);
            })(),
            default => (function () use ($img, $c, $s, $blue) {
                $r = $s * 0.13;
                imagefilledellipse($img, (int) ($c - $r * 0.95), (int) ($c - $s * 0.06), (int) ($r * 2.1), (int) ($r * 2.1), $blue);
                imagefilledellipse($img, (int) ($c + $r * 0.95), (int) ($c - $s * 0.06), (int) ($r * 2.1), (int) ($r * 2.1), $blue);
                imagefilledpolygon($img, [(int) ($c - $r * 2.02), (int) ($c - $s * 0.02), (int) ($c + $r * 2.02), (int) ($c - $s * 0.02), (int) $c, (int) ($c + $s * 0.26)], $blue);
            })(),
        };

        return $this->downscale($img, $size);
    }

    private function splash(int $w, int $h): \GdImage
    {
        $img = $this->canvas($w, $h, transparent: false);
        imagefilledrectangle($img, 0, 0, $w, $h, imagecolorallocate($img, 255, 255, 255));

        // Logo complet (icône + nom) centré, 64 % de la largeur
        if (is_file($path = public_path('icons/logo.png'))) {
            $logo = imagecreatefrompng($path);
            $lw = (int) ($w * 0.64);
            $lh = (int) round(imagesy($logo) * $lw / imagesx($logo));
            imagecopyresampled($img, $logo, (int) (($w - $lw) / 2), (int) ($h * 0.45 - $lh / 2), 0, 0, $lw, $lh, imagesx($logo), imagesy($logo));
            imagedestroy($logo);

            return $img;
        }

        // Logo centré (≈ 28 % de la largeur), légèrement au-dessus du centre
        $logoSize = (int) (min($w, $h) * 0.28);
        $logo = $this->icon($logoSize, rounded: true, logoRatio: 0.58);
        imagecopy($img, $logo, (int) (($w - $logoSize) / 2), (int) ($h * 0.42 - $logoSize / 2), 0, 0, $logoSize, $logoSize);

        // Petite barre de marque sous le logo
        $barW = (int) ($logoSize * 0.5);
        $barH = max(4, (int) ($logoSize * 0.04));
        $y = (int) ($h * 0.42 + $logoSize / 2 + $logoSize * 0.18);
        $this->roundedRect($img, (int) (($w - $barW) / 2), $y, (int) (($w + $barW) / 2), $y + $barH, (int) ($barH / 2), imagecolorallocate($img, ...self::NAVY));

        return $img;
    }

    /* ======================== Icône tirée de logo.png ======================== */

    private ?\GdImage $logoIcon = null;

    private bool $logoIconLoaded = false;

    /**
     * Découpe le carré bleu (icône) du logo et rend ses coins arrondis transparents.
     */
    private function logoIcon(): ?\GdImage
    {
        if ($this->logoIconLoaded) {
            return $this->logoIcon;
        }
        $this->logoIconLoaded = true;

        if (! is_file($path = public_path('icons/logo.png'))) {
            return null;
        }

        $logo = imagecreatefrompng($path);
        $w = imagesx($logo);
        $h = imagesy($logo);

        // Zone des pixels "bleus" dans la partie gauche du logo
        [$minX, $minY, $maxX, $maxY] = [$w, $h, 0, 0];
        for ($x = 0; $x < min($w, $h + 40); $x++) {
            for ($y = 0; $y < $h; $y++) {
                $p = imagecolorsforindex($logo, imagecolorat($logo, $x, $y));
                if ($p['alpha'] < 60 && $p['blue'] > 150 && $p['red'] < 120) {
                    [$minX, $minY, $maxX, $maxY] = [min($minX, $x), min($minY, $y), max($maxX, $x), max($maxY, $y)];
                }
            }
        }

        if ($maxX <= $minX) {
            return null; // pas d'icône détectée : icône par défaut
        }

        // L'icône est carrée : sa hauteur donne le côté (le texte à droite peut contenir du bleu)
        $side = $maxY - $minY + 1;
        $icon = $this->canvas($side, $side, transparent: true);
        imagealphablending($icon, false);
        imagecopy($icon, $logo, 0, 0, $minX, $minY, $side, $side);

        // Coins arrondis transparents (avec lissage d'un pixel)
        $r = $side * 0.22;
        for ($x = 0; $x < $side; $x++) {
            for ($y = 0; $y < $side; $y++) {
                $cx = $x < $r ? $r : ($x >= $side - $r ? $side - $r - 1 : null);
                $cy = $y < $r ? $r : ($y >= $side - $r ? $side - $r - 1 : null);
                if ($cx === null || $cy === null) {
                    continue;
                }
                $d = sqrt(($x - $cx) ** 2 + ($y - $cy) ** 2) - $r;
                if ($d > 0) {
                    $p = imagecolorsforindex($icon, imagecolorat($icon, $x, $y));
                    $alpha = $d >= 1 ? 127 : (int) (127 * $d);
                    imagesetpixel($icon, $x, $y, imagecolorallocatealpha($icon, $p['red'], $p['green'], $p['blue'], $alpha));
                }
            }
        }

        imagedestroy($logo);

        return $this->logoIcon = $icon;
    }

    private function iconFromLogo(\GdImage $source, int $size, bool $rounded, float $logoRatio): \GdImage
    {
        $side = imagesx($source);
        $img = $this->canvas($size, $size, transparent: $rounded);

        if ($rounded) {
            // Icône telle quelle (coins transparents)
            imagealphablending($img, false);
            imagecopyresampled($img, $source, 0, 0, 0, 0, $size, $size, $side, $side);
            imagesavealpha($img, true);

            return $img;
        }

        // Fond plein (maskable, Apple) : couleur du bord de l'icône, icône centrée
        $edge = imagecolorsforindex($source, imagecolorat($source, (int) ($side * 0.5), (int) ($side * 0.04)));
        imagefilledrectangle($img, 0, 0, $size, $size, imagecolorallocate($img, $edge['red'], $edge['green'], $edge['blue']));
        imagealphablending($img, true);

        // logoRatio < 0.5 → zone sûre "maskable" (80 %) ; sinon icône presque pleine page (iOS)
        $inner = (int) round($size * ($logoRatio < 0.5 ? 0.80 : 1.0));
        $offset = (int) (($size - $inner) / 2);
        imagecopyresampled($img, $source, $offset, $offset, 0, 0, $inner, $inner, $side, $side);

        return $img;
    }

    /** Fichier .ico contenant une image PNG (format accepté par tous les navigateurs récents). */
    private function icoFromPng(string $pngPath): string
    {
        $png = file_get_contents($pngPath);
        [$w, $h] = getimagesize($pngPath);

        return pack('vvv', 0, 1, 1)
            .pack('CCCCvvVV', $w >= 256 ? 0 : $w, $h >= 256 ? 0 : $h, 0, 0, 1, 32, strlen($png), 22)
            .$png;
    }

    /** Maison du logo (même tracé que le favicon SVG), centrée en (cx, cy), largeur $size. */
    private function house(\GdImage $img, float $cx, float $cy, float $size, int $color): void
    {
        // Tracé de référence dans une boîte 24×24 (x 3→21, y 3→21)
        $points = [[3, 10.5], [12, 3], [21, 10.5], [21, 21], [14.5, 21], [14.5, 15], [9.5, 15], [9.5, 21], [3, 21]];
        $k = $size / 18;
        $flat = [];
        foreach ($points as [$x, $y]) {
            $flat[] = (int) round($cx + ($x - 12) * $k);
            $flat[] = (int) round($cy + ($y - 12) * $k);
        }
        imagefilledpolygon($img, $flat, $color);
    }

    private function roundedRect(\GdImage $img, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
    {
        imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$x, $y]) {
            imagefilledellipse($img, $x, $y, $r * 2, $r * 2, $color);
        }
    }

    private function canvas(int $w, int $h, bool $transparent): \GdImage
    {
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, true);
        imagesavealpha($img, true);

        if ($transparent) {
            imagealphablending($img, false);
            imagefilledrectangle($img, 0, 0, $w, $h, imagecolorallocatealpha($img, 0, 0, 0, 127));
            imagealphablending($img, true);
        }

        return $img;
    }

    private function downscale(\GdImage $src, int $size): \GdImage
    {
        $dst = $this->canvas($size, $size, transparent: true);
        imagealphablending($dst, false);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $size, $size, imagesx($src), imagesy($src));
        imagesavealpha($dst, true);
        imagedestroy($src);

        return $dst;
    }

    private function savePng(\GdImage $img, string $relative): void
    {
        imagepng($img, public_path($relative), 9);
        imagedestroy($img);
        $this->line('  • '.$relative);
    }

    private function faviconSvg(): string
    {
        return <<<'SVG'
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" rx="7" fill="#1E5EFF"/><path transform="translate(4 4)" fill="#fff" d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5.5v-6h-5v6H4a1 1 0 0 1-1-1v-9.5Z"/></svg>
            SVG;
    }
}
