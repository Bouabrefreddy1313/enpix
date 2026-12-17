<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Property;
use App\Services\ConversationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Ouverture d'une conversation vendeur ↔ admin (jamais client ↔ vendeur).
 */
class SellerContactController extends Controller
{
    /** Admin : « Contacter le vendeur à propos de ce bien » depuis une conversation client. */
    public function admin(Request $request, Property $property, ConversationService $conversations): RedirectResponse
    {
        Gate::authorize('viewAny', Conversation::class);

        $seller = $property->owner;
        abort_unless($seller && $seller->isSeller(), 404, 'Cette annonce n\'a pas de vendeur à contacter.');

        $conversation = $conversations->openWithSeller($seller, $property);

        return redirect()->route('admin.conversations.index', ['c' => $conversation->id, 'type' => $conversation->type->value]);
    }

    /** Vendeur : « Écrire à EnPix » (support) ou à propos d'une de ses annonces. */
    public function seller(Request $request, ConversationService $conversations, ?Property $property = null): RedirectResponse
    {
        Gate::authorize('startSellerThread', [Conversation::class, $property]);

        $conversation = $conversations->openWithSeller($request->user(), $property);

        return redirect()->route('conversations.show', $conversation);
    }
}
