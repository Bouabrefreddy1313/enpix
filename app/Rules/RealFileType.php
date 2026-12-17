<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Vérifie le type RÉEL d'un fichier envoyé, à partir de son contenu (finfo) — jamais de son extension
 * ni du type annoncé par le navigateur — et la cohérence avec l'extension du nom de fichier.
 * Pour les images, le fichier doit en plus être lisible comme une image (getimagesize).
 *
 * Exemple : un "photo.jpg" contenant du PHP est refusé.
 *
 *   new RealFileType(['jpg' => ['image/jpeg'], 'png' => ['image/png']], image: true)
 */
class RealFileType implements ValidationRule
{
    /** Types usuels (extension => types MIME réels acceptés). */
    public const IMAGES = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
    ];

    public const VIDEOS = [
        'mp4' => ['video/mp4'],
        'mov' => ['video/quicktime'],
    ];

    public const DOCUMENTS = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/CDFV2', 'application/x-ole-storage'],
        // Un .docx est une archive ZIP : selon la version de libmagic, finfo renvoie l'un ou l'autre
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    ];

    /** @param  array<string, list<string>>  $allowed  extension => types MIME réels */
    public function __construct(private array $allowed, private bool $image = false) {}

    public static function images(): self
    {
        return new self(self::IMAGES, image: true);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! is_readable((string) $value->getRealPath())) {
            $fail('Le fichier envoyé est illisible.');

            return;
        }

        $extension = strtolower($value->getClientOriginalExtension());
        $realMime = (new \finfo(FILEINFO_MIME_TYPE))->file($value->getRealPath()) ?: '';

        if (! array_key_exists($extension, $this->allowed) || ! in_array($realMime, $this->allowed[$extension], true)) {
            $fail('Type de fichier non autorisé ou ne correspondant pas à son extension.');

            return;
        }

        if ($this->image && @getimagesize($value->getRealPath()) === false) {
            $fail('Ce fichier n\'est pas une image valide.');
        }
    }
}
