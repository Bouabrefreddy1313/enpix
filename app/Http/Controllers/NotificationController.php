<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Clic sur une notification de la cloche : la marque comme lue et ouvre le lien associé (même site uniquement).
 */
class NotificationController extends Controller
{
    public function __invoke(Request $request, string $notification): RedirectResponse
    {
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $item->markAsRead();

        $url = (string) ($item->data['url'] ?? '');

        return redirect()->to(str_starts_with($url, url('/')) ? $url : route('home'));
    }
}
