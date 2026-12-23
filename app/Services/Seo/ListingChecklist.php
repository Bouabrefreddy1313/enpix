<?php

namespace App\Services\Seo;

/**
 * Check-list SEO d'une annonce (affichée à l'admin ET au vendeur dans le formulaire) :
 * titre ≥ 30 caractères, description ≥ 300 mots, ≥ 6 photos, quartier, légendes des photos,
 * loyer et coût d'entrée renseignés. Score = part des points respectés (0-100).
 */
final class ListingChecklist
{
    public const MIN_TITLE = 30;

    public const MIN_WORDS = 300;

    public const MIN_PHOTOS = 6;

    /**
     * @param  array{title: ?string, description: ?string, quartier: ?string, photos: int, captioned: int, rent: bool, entry: bool}  $data
     * @return array{score: int, items: list<array{ok: bool, label: string, hint: string}>}
     */
    public static function evaluate(array $data): array
    {
        $titleLength = mb_strlen(trim((string) $data['title']));
        $words = str_word_count(\Illuminate\Support\Str::ascii(strip_tags((string) $data['description'])));

        $items = [
            ['ok' => $titleLength >= self::MIN_TITLE, 'label' => 'Titre détaillé ('.$titleLength.' / '.self::MIN_TITLE.' caractères min.)', 'hint' => 'Type, pièces, quartier et un point fort : « Appartement 3 pièces lumineux à Angré 8e tranche ».'],
            ['ok' => $words >= self::MIN_WORDS, 'label' => 'Description complète ('.$words.' / '.self::MIN_WORDS.' mots)', 'hint' => 'Pièces, état, environnement, transports, commerces, conditions d\'entrée.'],
            ['ok' => $data['photos'] >= self::MIN_PHOTOS, 'label' => 'Au moins '.self::MIN_PHOTOS.' photos ('.$data['photos'].')', 'hint' => 'Façade, salon, chambres, cuisine, douche, cour.'],
            ['ok' => filled($data['quartier']), 'label' => 'Quartier renseigné', 'hint' => 'Le quartier apparaît dans l\'adresse de l\'annonce et dans Google.'],
            ['ok' => $data['photos'] > 0 && $data['captioned'] >= $data['photos'], 'label' => 'Toutes les photos légendées ('.$data['captioned'].' / '.$data['photos'].')', 'hint' => 'Choisissez une légende par photo (salon, chambre, cuisine…).'],
            ['ok' => $data['rent'] && $data['entry'], 'label' => 'Loyer et coût d\'entrée indiqués', 'hint' => 'Caution, avance et frais d\'agence permettent d\'afficher « Pour entrer : X FCFA ».'],
        ];

        $score = (int) round(collect($items)->where('ok', true)->count() / count($items) * 100);

        return ['score' => $score, 'items' => $items];
    }
}
