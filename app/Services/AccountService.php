<?php

namespace App\Services;

use App\Models\Message;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Laravel\Facades\Image;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Espace client : avatar et suppression de compte.
 */
class AccountService
{
    public const AVATAR_SIZE = 256;

    /**
     * Ré-encode l'avatar en WebP carré 256 px (métadonnées EXIF supprimées), nom aléatoire,
     * puis supprime l'ancien fichier.
     */
    public function updateAvatar(User $user, UploadedFile $file): string
    {
        $path = 'avatars/'.Str::random(40).'.webp';

        $encoded = Image::decodePath($file->getRealPath())
            ->cover(self::AVATAR_SIZE, self::AVATAR_SIZE)
            ->encode(new WebpEncoder(quality: 82, strip: true));

        Storage::disk('public')->put($path, (string) $encoded);

        $this->deleteAvatarFile($user);
        $user->forceFill(['avatar' => $path])->save();

        return $path;
    }

    public function removeAvatar(User $user): void
    {
        $this->deleteAvatarFile($user);
        $user->forceFill(['avatar' => null])->save();
    }

    /**
     * Supprime définitivement le compte et ses données : conversations, messages, pièces jointes
     * (fichiers compris), favoris, abonnements push, note interne. Les statistiques de visite
     * sont conservées de façon anonyme (user_id → null).
     */
    public function delete(User $user): void
    {
        $conversationIds = $user->conversations()->pluck('id');
        $messageIds = Message::query()->whereIn('conversation_id', $conversationIds)->pluck('id');

        // Les fichiers des pièces jointes (disque privé) ne sont pas supprimés par les clés étrangères
        Media::query()
            ->where('model_type', (new Message)->getMorphClass())
            ->whereIn('model_id', $messageIds)
            ->each(fn (Media $media) => $media->delete());

        $this->deleteAvatarFile($user);

        DB::transaction(function () use ($user) {
            $user->pushSubscriptions()->delete();
            $user->delete(); // cascade : conversations → messages, favoris, note interne
        });
    }

    private function deleteAvatarFile(User $user): void
    {
        if ($user->avatar && ! Str::startsWith($user->avatar, ['http://', 'https://'])) {
            Storage::disk('public')->delete($user->avatar);
        }
    }
}
