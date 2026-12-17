<?php

use App\Livewire\Admin\Inbox\Index as AdminInbox;
use App\Livewire\Admin\Properties\Editor as PropertyEditor;
use App\Http\Controllers\Admin\ClientsExportController;
use App\Http\Controllers\MessageAttachmentController;
use App\Http\Controllers\PushSubscriptionController;
use App\Livewire\Admin\Clients\Index as AdminClients;
use App\Livewire\Admin\Dashboard as AdminDashboard;
use App\Livewire\Admin\Properties\Index as PropertyIndex;
use App\Livewire\Conversations\Index as ConversationIndex;
use App\Livewire\Conversations\Show as ConversationShow;
use App\Livewire\Pages\Favorites;
use App\Livewire\Pages\Home;
use App\Livewire\Pages\Profile;
use App\Livewire\Pages\PropertyShow;
use App\Livewire\Pages\Search;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

/*
|--------------------------------------------------------------------------
| Pages publiques
|--------------------------------------------------------------------------
*/
Route::middleware('track')->group(function () {
    Route::get('/', Home::class)->name('home');
    Route::get('/annonces', Search::class)->name('properties.index');
    Route::get('/annonces/{property}', PropertyShow::class)->name('properties.show'); // {property} = slug
});

// Vidéos des annonces avec prise en charge de Range (hors production, voir MediaUrl::video)
Route::get('/videos/{media}', App\Http\Controllers\PropertyVideoController::class)
    ->whereNumber('media')->middleware('throttle:120,1')->name('properties.video');

// Page hors-ligne (précachée par le service worker)
Route::view('/offline', 'offline')->name('offline');

Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth'])->group(function () {
    Route::get('profil', Profile::class)->name('profile');
    Route::get('favoris', Favorites::class)->middleware('track')->name('favorites.index');

    // Notifications push (abonnement de l'appareil)
    Route::post('push/subscriptions', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::delete('push/subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');

    // Messagerie client
    Route::get('messages', ConversationIndex::class)->name('conversations.index');
    Route::get('messages/{conversation}', ConversationShow::class)->whereNumber('conversation')->name('conversations.show');
    Route::get('messages/pieces-jointes/{media}/{conversion?}', MessageAttachmentController::class)
        ->whereNumber('media')->whereIn('conversion', ['thumb'])->name('messages.attachment');

    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

/*
|--------------------------------------------------------------------------
| Back-office (admin uniquement)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', AdminDashboard::class)->name('dashboard');
        Route::redirect('statistiques', '/admin?periode=30j')->name('statistics');

        Route::get('clients', AdminClients::class)->name('clients.index');
        Route::get('clients/export', ClientsExportController::class)->name('clients.export');

        Route::get('annonces', PropertyIndex::class)->name('properties.index');
        Route::get('annonces/creer', PropertyEditor::class)->name('properties.create');
        Route::get('annonces/{property}/modifier', PropertyEditor::class)->name('properties.edit');

        Route::get('messages', AdminInbox::class)->name('conversations.index'); // ?c={id} = conversation ouverte
    });

require __DIR__.'/auth.php';
require __DIR__.'/legal.php';
