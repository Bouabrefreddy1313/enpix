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
use App\Http\Controllers\LegacyListingController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SitemapController;
use App\Http\Middleware\EnsureListingAvailable;
use App\Livewire\Guides\Index as GuideIndex;
use App\Livewire\Guides\Show as GuideShow;
use App\Livewire\Pages\AboutPage;
use App\Livewire\Pages\ContactPage;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\SellerContactController;
use App\Livewire\Admin\Moderation\Index as ModerationIndex;
use App\Livewire\Admin\Moderation\Review as ModerationReview;
use App\Livewire\Admin\Sellers\Index as AdminSellers;
use App\Livewire\Seller\BecomeSeller;
use App\Livewire\Seller\Dashboard as SellerDashboard;
use App\Livewire\Seller\Properties\Editor as SellerEditor;
use App\Livewire\Seller\Properties\Index as SellerProperties;
use App\Livewire\Seller\Properties\Show as SellerPropertyShow;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

/*
|--------------------------------------------------------------------------
| Pages publiques
|--------------------------------------------------------------------------
*/
Route::middleware('track')->group(function () {
    Route::get('/', Home::class)->name('home');

    // Location : /location, /location/cocody, /location/appartement, /location/cocody/appartement-3-pieces,
    // /location/cocody/riviera-palmeraie (voir App\Services\Seo\LandingPage)
    Route::get('/location', Search::class)->name('properties.index');
    Route::get('/location/{first}/{second?}', Search::class)
        ->where(['first' => '[a-z0-9-]+', 'second' => '[a-z0-9-]+'])
        ->name('location.landing');

    // Annonce : /annonce/appartement-3-pieces-cocody-angre-imm-0042 (louée, retirée : 301 / 410, jamais 404)
    Route::get('/annonce/{property}', PropertyShow::class)
        ->where('property', '[a-z0-9-]+')
        ->withTrashed()
        ->middleware(EnsureListingAvailable::class)
        ->missing(fn () => redirect()->to(url('/location'), 301)) // adresse inconnue : jamais de 404
        ->name('properties.show');

    // Guides (conseils, quartiers, démarches)
    Route::get('/guides', GuideIndex::class)->name('guides.index');
    Route::get('/guide/{guide:slug}', GuideShow::class)->name('guides.show');

    // Pages de confiance et de contact (SEO local)
    Route::get('/contact', ContactPage::class)->name('contact');
    Route::get('/a-propos', AboutPage::class)->name('about');
    Route::get('/decouvrir', \App\Livewire\Pages\Discover::class)->name('discover');
    Route::get('/nos-avantages', \App\Livewire\Pages\AdvantagesPage::class)->name('advantages');
});

// Partage : lien court (WhatsApp) et image 1080 × 1080
Route::get('/l/{reference}', [\App\Http\Controllers\ShareController::class, 'short'])->where('reference', '[A-Za-z0-9-]+')->name('short');
Route::get('/partage/{reference}.jpg', [\App\Http\Controllers\ShareController::class, 'image'])->where('reference', '[a-z0-9-]+')
    ->middleware('throttle:60,1')->name('properties.share-image');

// Anciennes adresses (301) : /annonces?type=…&commune=… et /annonces/{ancien-slug}
Route::get('/annonces', [LegacyListingController::class, 'index']);
Route::get('/annonces/{slug}', [LegacyListingController::class, 'show'])->where('slug', '[A-Za-z0-9-]+');

// Moteurs de recherche : sitemaps, robots.txt, clé IndexNow
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/sitemaps/{name}.xml', [SitemapController::class, 'show'])->whereIn('name', ['annonces', 'pages-location', 'guides', 'pages'])->name('sitemap.show');
Route::get('/robots.txt', RobotsController::class)->name('robots');
Route::get('/{key}.txt', [SitemapController::class, 'indexNowKey'])->where('key', '[a-zA-Z0-9-]{8,128}')->name('indexnow.key');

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
    Route::get('favoris', Favorites::class)->middleware(['track', 'account:client,vendeur'])->name('favorites.index');
    Route::get('favoris/comparer', \App\Livewire\Pages\Compare::class)->middleware('account:client,vendeur')->name('favorites.compare');

    // Client → vendeur : « Je veux publier un bien » (profil vendeur à compléter)
    Route::get('devenir-vendeur', BecomeSeller::class)->middleware('account:client')->name('seller.become');

    // Notifications (cloche) : ouvrir = marquer comme lue puis rediriger
    Route::get('notifications/{notification}', NotificationController::class)->name('notifications.open');

    // Notifications push (abonnement de l'appareil)
    Route::post('push/subscriptions', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::delete('push/subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');

    // Messagerie avec l'agence (client : à propos des biens ; vendeur : support et ses annonces)
    Route::middleware('account:client,vendeur')->group(function () {
        Route::get('messages', ConversationIndex::class)->name('conversations.index');
        Route::get('messages/{conversation}', ConversationShow::class)->whereNumber('conversation')->name('conversations.show');
    });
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
        // Conversation client → contacter le vendeur du bien (ouvre ou crée la conversation vendeur_admin)
        Route::post('messages/vendeur/{property}', [SellerContactController::class, 'admin'])->name('conversations.contact-seller');

        // Validation des annonces des vendeurs
        Route::get('validation', ModerationIndex::class)->name('moderation.index');
        Route::get('validation/{property}', ModerationReview::class)->name('moderation.show');

        Route::get('vendeurs', AdminSellers::class)->name('sellers.index');

        // Paramètres du site et outils SEO
        Route::get('parametres', \App\Livewire\Admin\Settings::class)->name('settings');
        Route::get('seo/pages', \App\Livewire\Admin\Seo\Pages::class)->name('seo.pages');
        Route::get('seo/pages/modifier', \App\Livewire\Admin\Seo\PageEditor::class)->name('seo.pages.edit'); // ?path=/location/…
        Route::get('seo/redirections', \App\Livewire\Admin\Seo\Redirects::class)->name('seo.redirects');
        Route::get('seo/quartiers', \App\Livewire\Admin\Seo\Neighborhoods::class)->name('seo.neighborhoods');

        // Guides (articles)
        Route::get('guides', \App\Livewire\Admin\Guides\Index::class)->name('guides.index');
        Route::get('guides/creer', \App\Livewire\Admin\Guides\Editor::class)->name('guides.create');
        Route::get('guides/{guide}/modifier', \App\Livewire\Admin\Guides\Editor::class)->whereNumber('guide')->name('guides.edit');
    });

/*
|--------------------------------------------------------------------------
| Espace vendeur
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'account:vendeur'])
    ->prefix('vendeur')
    ->name('seller.')
    ->group(function () {
        Route::get('/', SellerDashboard::class)->name('dashboard');
        Route::get('annonces', SellerProperties::class)->name('properties.index');
        Route::get('annonces/creer', SellerEditor::class)->name('properties.create');
        Route::get('annonces/{property}', SellerPropertyShow::class)->name('properties.show');
        Route::get('annonces/{property}/modifier', SellerEditor::class)->name('properties.edit');

        // Écrire à l'agence (support général ou à propos d'une annonce)
        Route::post('contact/{property?}', [SellerContactController::class, 'seller'])->name('contact');
    });

require __DIR__.'/auth.php';
require __DIR__.'/legal.php';
