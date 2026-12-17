<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use Spatie\Permission\Middleware\RoleMiddleware;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Schema::defaultStringLength(191);

        // @icon('nom', 'variante', 'classes', 'attributs') — icônes mises en cache (voir App\Support\Icon)
        Blade::directive('icon', fn (string $expression) => "<?php echo \\App\\Support\\Icon::svg({$expression}); ?>");

        // URL des fichiers publics (photos d'annonces, avatars) construite sur l'adresse réellement
        // utilisée (ex. http://127.0.0.1:8000 avec "php artisan serve") et non sur APP_URL :
        // sinon les images pointent vers http://localhost/storage/... et apparaissent cassées.
        // En ligne de commande (queue, seed), APP_URL reste utilisé.
        if (! $this->app->runningInConsole() && $this->app->bound('request')) {
            config(['filesystems.disks.public.url' => rtrim(request()->getSchemeAndHttpHost(), '/').'/storage']);
        }

        // Cache de l'accueil : vidé aussi quand une photo d'annonce est ajoutée ou qu'une miniature est prête
        \Illuminate\Support\Facades\Event::listen([
            \Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent::class,
            \Spatie\MediaLibrary\Conversions\Events\ConversionHasBeenCompletedEvent::class,
        ], function ($event) {
            if ($event->media->model_type === (new \App\Models\Property)->getMorphClass()) {
                \App\Support\HomeCache::flush();
            }
        });

        // Mot de passe : 8 caractères minimum, au moins une majuscule et un chiffre
        // (mêmes critères que la jauge de force affichée à l'inscription)
        Password::defaults(fn () => Password::min(8)->numbers()->rules(['regex:/\p{Lu}/u']));

        // E-mails d'authentification en français, aux couleurs d'EnPix (thème : resources/views/vendor/mail)
        ResetPassword::toMailUsing(function (object $notifiable, string $token) {
            $url = route('password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()]);
            $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

            return (new MailMessage)
                ->subject('Réinitialisation de votre mot de passe')
                ->greeting('Bonjour '.Str::before((string) $notifiable->name, ' ').',')
                ->line('Vous avez demandé à réinitialiser le mot de passe de votre compte '.config('app.name').'.')
                ->action('Choisir un nouveau mot de passe', $url)
                ->line("Ce lien est valable {$minutes} minutes.")
                ->line('Si vous n\'êtes pas à l\'origine de cette demande, ignorez simplement cet e-mail : votre mot de passe reste inchangé.')
                ->salutation('À très vite sur '.config('app.name').' !');
        });

        VerifyEmail::toMailUsing(fn (object $notifiable, string $url) => (new MailMessage)
            ->subject('Confirmez votre adresse e-mail')
            ->greeting('Bienvenue '.Str::before((string) $notifiable->name, ' ').' !')
            ->line('Merci de vous être inscrit sur '.config('app.name').'. Confirmez votre adresse e-mail pour sécuriser votre compte.')
            ->action('Confirmer mon adresse e-mail', $url)
            ->line('Si vous n\'avez pas créé de compte, aucune action n\'est requise.')
            ->salutation('L\'équipe '.config('app.name')));

        // Hors production : toute requête N+1 (relation chargée paresseusement) lève une exception
        Model::preventLazyLoading(! $this->app->isProduction());

        // Les requêtes Livewire (/livewire/update) réappliquent aussi le contrôle de rôle des routes
        // d'origine : une action d'un composant de /admin reste réservée aux admins.
        Livewire::addPersistentMiddleware([RoleMiddleware::class]);
    }
}