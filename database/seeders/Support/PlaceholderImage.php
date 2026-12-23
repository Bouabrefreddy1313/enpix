<?php

namespace Database\Seeders\Support;

use App\Enums\PropertyType;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Génère des photos "placeholder" (illustration simple + légende) avec GD.
 * Aucun accès réseau ni police externe requis : le seed fonctionne hors ligne.
 */
class PlaceholderImage
{
    private const WIDTH = 1200;

    private const HEIGHT = 900;

    /** Palettes de ciel [haut, bas] — une par variante de photo. */
    private const SKIES = [
        [[30, 94, 255], [170, 200, 255]],   // bleu EnPix
        [[255, 140, 66], [255, 214, 165]],  // coucher de soleil
        [[14, 116, 144], [165, 230, 240]],  // lagune
        [[99, 102, 241], [221, 214, 254]],  // crépuscule
    ];

    /**
     * Crée un JPEG et renvoie son chemin.
     */
    public static function make(string $path, PropertyType $type, string $caption, int $variant = 0): string
    {
        $img = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        if ($img === false) {
            throw new RuntimeException('GD indisponible : impossible de créer une image.');
        }

        $horizon = (int) (self::HEIGHT * 0.72);
        [$top, $bottom] = self::SKIES[$variant % count(self::SKIES)];

        // Ciel en dégradé
        for ($y = 0; $y < $horizon; $y++) {
            $t = $y / $horizon;
            $color = imagecolorallocate(
                $img,
                (int) ($top[0] + ($bottom[0] - $top[0]) * $t),
                (int) ($top[1] + ($bottom[1] - $top[1]) * $t),
                (int) ($top[2] + ($bottom[2] - $top[2]) * $t),
            );
            imageline($img, 0, $y, self::WIDTH, $y, $color);
        }

        // Soleil
        imagefilledellipse($img, 980 - $variant * 120, 170, 130, 130, imagecolorallocatealpha($img, 255, 244, 200, 30));

        // Sol (pelouse + allée)
        imagefilledrectangle($img, 0, $horizon, self::WIDTH, self::HEIGHT, imagecolorallocate($img, 92, 160, 92));
        imagefilledpolygon($img, [560, $horizon, 640, $horizon, 760, self::HEIGHT, 440, self::HEIGHT], imagecolorallocate($img, 214, 196, 160));

        // Palmiers (décor ivoirien)
        self::palm($img, 140 + $variant * 20, $horizon);
        self::palm($img, 1080 - $variant * 25, $horizon);

        // Bâtiment selon le type
        match ($type) {
            PropertyType::Villa, PropertyType::MaisonBasse, PropertyType::Duplex => self::house($img, $horizon, $type !== PropertyType::MaisonBasse),
            PropertyType::Appartement, PropertyType::Studio, PropertyType::ChambreSalon, PropertyType::ResidenceMeublee => self::apartment($img, $horizon, in_array($type, [PropertyType::Studio, PropertyType::ChambreSalon], true) ? 4 : 6),
            PropertyType::Bureau => self::tower($img, $horizon),
            PropertyType::Magasin => self::shop($img, $horizon),
            PropertyType::Terrain => self::land($img, $horizon),
            default => self::apartment($img, $horizon, 6),
        };

        self::caption($img, $caption);

        imagejpeg($img, $path, 85);
        imagedestroy($img);

        return $path;
    }

    private static function palm(\GdImage $img, int $x, int $ground): void
    {
        $trunk = imagecolorallocate($img, 120, 85, 50);
        $leaf = imagecolorallocate($img, 34, 120, 60);

        imagesetthickness($img, 14);
        imageline($img, $x, $ground, $x + 15, $ground - 260, $trunk);
        imagesetthickness($img, 1);

        foreach ([[-120, 40], [120, 40], [-90, -30], [90, -30], [0, -80]] as [$dx, $dy]) {
            imagefilledellipse($img, $x + 15 + (int) ($dx / 2), $ground - 260 + (int) ($dy / 2), abs($dx) + 60, 40, $leaf);
        }
    }

    private static function house(\GdImage $img, int $ground, bool $villa): void
    {
        $wall = imagecolorallocate($img, 250, 250, 252);
        $roof = imagecolorallocate($img, 180, 70, 50);
        $window = imagecolorallocate($img, 120, 170, 230);
        $door = imagecolorallocate($img, 11, 31, 68);

        $left = $villa ? 330 : 400;
        $right = $villa ? 870 : 800;
        $top = $ground - ($villa ? 300 : 230);

        imagefilledrectangle($img, $left, $top, $right, $ground, $wall);
        imagefilledpolygon($img, [$left - 40, $top, intdiv($left + $right, 2), $top - 140, $right + 40, $top], $roof);

        if ($villa) {
            // Étage + piscine
            imagefilledrectangle($img, $left + 30, $top + 40, $left + 150, $top + 120, $window);
            imagefilledrectangle($img, $right - 150, $top + 40, $right - 30, $top + 120, $window);
            imagefilledrectangle($img, 880, $ground + 40, 1120, $ground + 120, imagecolorallocate($img, 64, 196, 235));
        }

        imagefilledrectangle($img, $left + 40, $ground - 130, $left + 160, $ground - 50, $window);
        imagefilledrectangle($img, $right - 160, $ground - 130, $right - 40, $ground - 50, $window);
        imagefilledrectangle($img, (int) (($left + $right) / 2) - 45, $ground - 150, (int) (($left + $right) / 2) + 45, $ground, $door);
    }

    private static function apartment(\GdImage $img, int $ground, int $floors): void
    {
        $wall = imagecolorallocate($img, 245, 248, 255);
        $edge = imagecolorallocate($img, 226, 232, 240);
        $window = imagecolorallocate($img, 120, 170, 230);
        $balcony = imagecolorallocate($img, 30, 94, 255);

        $height = $floors * 80;
        imagefilledrectangle($img, 400, $ground - $height, 800, $ground, $wall);
        imagerectangle($img, 400, $ground - $height, 800, $ground, $edge);

        for ($f = 0; $f < $floors; $f++) {
            $y = $ground - $height + 20 + $f * 80;
            for ($c = 0; $c < 4; $c++) {
                imagefilledrectangle($img, 430 + $c * 92, $y, 490 + $c * 92, $y + 45, $window);
            }
            imagefilledrectangle($img, 420, $y + 50, 780, $y + 56, $balcony);
        }
    }

    private static function tower(\GdImage $img, int $ground): void
    {
        $glass = imagecolorallocate($img, 60, 110, 190);
        $line = imagecolorallocate($img, 170, 200, 240);

        imagefilledrectangle($img, 460, $ground - 520, 740, $ground, $glass);
        for ($y = $ground - 500; $y < $ground; $y += 40) {
            imageline($img, 460, $y, 740, $y, $line);
        }
        for ($x = 500; $x < 740; $x += 50) {
            imageline($img, $x, $ground - 520, $x, $ground, $line);
        }
    }

    private static function shop(\GdImage $img, int $ground): void
    {
        $wall = imagecolorallocate($img, 250, 250, 252);
        $glass = imagecolorallocate($img, 150, 195, 240);

        imagefilledrectangle($img, 360, $ground - 260, 840, $ground, $wall);
        imagefilledrectangle($img, 400, $ground - 170, 800, $ground, $glass);

        // Store rayé
        for ($i = 0; $i < 8; $i++) {
            $color = $i % 2 ? imagecolorallocate($img, 255, 255, 255) : imagecolorallocate($img, 30, 94, 255);
            imagefilledpolygon($img, [340 + $i * 65, $ground - 260, 405 + $i * 65, $ground - 260, 405 + $i * 65, $ground - 200, 340 + $i * 65, $ground - 200], $color);
        }
    }

    private static function land(\GdImage $img, int $ground): void
    {
        $post = imagecolorallocate($img, 120, 85, 50);
        $wire = imagecolorallocate($img, 90, 70, 50);
        $sign = imagecolorallocate($img, 255, 255, 255);

        for ($x = 260; $x <= 940; $x += 85) {
            imagefilledrectangle($img, $x, $ground - 90, $x + 10, $ground + 10, $post);
        }
        imageline($img, 260, $ground - 70, 950, $ground - 70, $wire);
        imageline($img, 260, $ground - 30, 950, $ground - 30, $wire);

        imagefilledrectangle($img, 560, $ground - 220, 760, $ground - 120, $sign);
        imagefilledrectangle($img, 652, $ground - 120, 668, $ground, $post);
    }

    /** Légende en bas de l'image (police GD intégrée agrandie : texte ASCII uniquement). */
    private static function caption(\GdImage $img, string $caption): void
    {
        $text = Str::limit(Str::ascii($caption), 40, '...');
        $font = 5;
        $scale = 3;

        $small = imagecreatetruecolor(imagefontwidth($font) * strlen($text) + 4, imagefontheight($font) + 4);
        imagefill($small, 0, 0, imagecolorallocate($small, 11, 31, 68));
        imagestring($small, $font, 2, 2, $text, imagecolorallocate($small, 255, 255, 255));

        $w = imagesx($small) * $scale;
        $h = imagesy($small) * $scale;

        imagefilledrectangle($img, 0, self::HEIGHT - $h - 40, self::WIDTH, self::HEIGHT, imagecolorallocate($img, 11, 31, 68));
        imagecopyresized($img, $small, (int) ((self::WIDTH - $w) / 2), self::HEIGHT - $h - 20, 0, 0, $w, $h, imagesx($small), imagesy($small));

        imagedestroy($small);
    }
}
