<?php

namespace App\Http\Controllers;

use App\Models\Message;
use Illuminate\Support\Facades\Gate;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Pièces jointes des conversations : stockées sur un disque PRIVÉ et servies
 * uniquement aux participants de la conversation (policy ConversationPolicy@view).
 */
class MessageAttachmentController
{
    public function __invoke(Media $media, ?string $conversion = null): BinaryFileResponse
    {
        abort_unless($media->model_type === (new Message)->getMorphClass() && $media->collection_name === 'attachments', 404);

        $message = Message::query()->with('conversation')->findOrFail($media->model_id);
        Gate::authorize('view', $message->conversation);

        $useConversion = $conversion !== null && $media->hasGeneratedConversion($conversion);
        $path = $useConversion ? $media->getPath($conversion) : $media->getPath();

        abort_unless(is_file($path), 404);

        $inline = $useConversion || str_starts_with($media->mime_type, 'image/') || $media->mime_type === 'application/pdf';

        $response = response()->file($path, [
            'Content-Type' => $useConversion ? (mime_content_type($path) ?: 'image/webp') : $media->mime_type,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->setContentDisposition($inline ? 'inline' : 'attachment', $media->file_name);

        return $response;
    }
}
