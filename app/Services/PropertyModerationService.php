<?php

namespace App\Services;

use App\Enums\PropertyStatus;
use App\Models\Property;
use App\Models\PropertyStatusLog;
use App\Models\User;
use App\Notifications\PropertyApproved;
use App\Notifications\PropertyChangesRequested;
use App\Notifications\PropertyChangesSubmitted;
use App\Notifications\PropertyRejected;
use App\Notifications\PropertySubmitted;
use App\Support\HomeCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Cycle de validation des annonces des vendeurs. Chaque transition est journalisée
 * (property_status_logs) et notifiée (cloche + e-mail).
 *
 *   brouillon ──submit──► en_attente ──approve──► publie
 *                              │──requestChanges──► a_corriger ──submit──► en_attente
 *                              └──reject──► refuse ──submit──► en_attente
 *   publie + pending_changes ──approveChanges / rejectChanges──► publie
 */
class PropertyModerationService
{
    /** Soumissions autorisées par vendeur et par jour. */
    public const MAX_SUBMISSIONS_PER_DAY = 10;

    /** Motifs prédéfinis (refus / corrections). */
    public const REASONS = [
        'Photos de mauvaise qualité',
        'Prix incohérent',
        'Informations manquantes',
        'Coordonnées dans l\'annonce',
        'Bien déjà publié',
    ];

    /* ======================== Vendeur ======================== */

    /**
     * Soumet l'annonce à la validation (brouillon, à corriger ou refusée → en attente).
     *
     * @throws ValidationException
     */
    public function submit(Property $property, User $seller): void
    {
        $key = 'property-submit:'.$seller->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_SUBMISSIONS_PER_DAY)) {
            throw ValidationException::withMessages([
                'submit' => 'Vous avez atteint la limite de '.self::MAX_SUBMISSIONS_PER_DAY.' soumissions par jour. Réessayez demain.',
            ]);
        }

        if ($property->getMedia('cover')->isEmpty() && $property->getMedia('images')->isEmpty()) {
            throw ValidationException::withMessages(['submit' => 'Ajoutez au moins une photo avant de soumettre votre annonce.']);
        }

        $resubmitted = in_array($property->status, [PropertyStatus::ACorriger, PropertyStatus::Refuse], true);

        DB::transaction(function () use ($property, $seller) {
            $this->transition($property, PropertyStatus::EnAttente, $seller, null, [
                'submitted_at' => now(),
            ]);
        });

        RateLimiter::hit($key, 86400);

        $this->notifyAdmins(new PropertySubmitted($property->loadMissing('owner.sellerProfile'), $resubmitted));
    }

    /** Le vendeur indique que son logement est loué (sans validation). */
    public function close(Property $property, User $user, PropertyStatus $status): void
    {
        abort_unless(in_array($status, PropertyStatus::sellerClosable(), true), 422);

        $this->transition($property, $status, $user, 'Marqué « '.mb_strtolower($status->label()).' » par le vendeur.');
        HomeCache::flush();
    }

    /** Modifications d'une annonce publiée : enregistrées dans pending_changes, la version en ligne reste affichée. */
    public function changesSubmitted(Property $property, User $seller): void
    {
        $this->log($property, $property->status, $property->status, $seller, 'Modifications soumises pour validation.');
        $this->notifyAdmins(new PropertyChangesSubmitted($property));
    }

    /* ======================== Admin ======================== */

    /** Approuve : l'annonce est publiée immédiatement. */
    public function approve(Property $property, User $admin, bool $photosVerified = false, ?string $comment = null): void
    {
        DB::transaction(function () use ($property, $admin, $photosVerified, $comment) {
            $note = trim(collect([$photosVerified ? 'Photos vérifiées.' : null, $comment])->filter()->join(' '));

            $this->transition($property, PropertyStatus::Publie, $admin, $note ?: null, [
                'published_at' => $property->published_at ?? now(),
                'validated_at' => now(),
                'validated_by' => $admin->id,
                'rejection_reason' => null,
                'admin_comment' => null,
            ]);
        });

        HomeCache::flush();
        $this->notifyOwner($property, new PropertyApproved($property));
    }

    /** Refuse : motif obligatoire, visible par le vendeur. */
    public function reject(Property $property, User $admin, string $reason): void
    {
        $reason = $this->requireText($reason, 'reason', 'Indiquez le motif du refus.');

        $this->transition($property, PropertyStatus::Refuse, $admin, $reason, [
            'rejection_reason' => $reason,
            'validated_at' => now(),
            'validated_by' => $admin->id,
        ]);

        HomeCache::flush();
        $this->notifyOwner($property, new PropertyRejected($property, $reason));
    }

    /** Demande des corrections : commentaire obligatoire, le vendeur corrige puis resoumet. */
    public function requestChanges(Property $property, User $admin, string $comment): void
    {
        $comment = $this->requireText($comment, 'comment', 'Précisez les corrections attendues.');

        $this->transition($property, PropertyStatus::ACorriger, $admin, $comment, [
            'admin_comment' => $comment,
        ]);

        HomeCache::flush();
        $this->notifyOwner($property, new PropertyChangesRequested($property, $comment));
    }

    /** Applique les modifications proposées sur une annonce publiée (champs + photos). */
    public function approveChanges(Property $property, User $admin, bool $photosVerified = false): void
    {
        $changes = $property->pending_changes ?? [];

        DB::transaction(function () use ($property, $admin, $changes, $photosVerified) {
            $property->fill($changes['fields'] ?? []);
            $property->pending_changes = null;
            $property->validated_at = now();
            $property->validated_by = $admin->id;
            $property->save();

            app(PropertyMediaService::class)->applyPending($property, $changes);

            $this->log($property, $property->status, $property->status, $admin,
                trim('Modifications approuvées.'.($photosVerified ? ' Photos vérifiées.' : '')));
        });

        HomeCache::flush();
        $this->notifyOwner($property, new PropertyApproved($property, changesOnly: true));
    }

    /** Rejette les modifications proposées : la version en ligne reste inchangée. */
    public function rejectChanges(Property $property, User $admin, string $reason): void
    {
        $reason = $this->requireText($reason, 'reason', 'Indiquez le motif du rejet.');
        $changes = $property->pending_changes ?? [];

        DB::transaction(function () use ($property, $admin, $changes, $reason) {
            app(PropertyMediaService::class)->discardPending($property, $changes);

            $property->forceFill(['pending_changes' => null, 'admin_comment' => $reason])->save();
            $this->log($property, $property->status, $property->status, $admin, 'Modifications refusées : '.$reason);
        });

        $this->notifyOwner($property, new PropertyRejected($property, $reason, changesOnly: true));
    }

    /* ======================== Journal ======================== */

    /**
     * Change le statut et journalise.
     *
     * @param  array<string, mixed>  $attributes  colonnes supplémentaires (hors fillable : forceFill)
     */
    public function transition(Property $property, PropertyStatus $to, ?User $by, ?string $comment = null, array $attributes = []): void
    {
        $from = $property->status;

        $property->forceFill(['status' => $to] + $attributes)->save();

        $this->log($property, $from, $to, $by, $comment);
    }

    public function log(Property $property, ?PropertyStatus $from, PropertyStatus $to, ?User $by, ?string $comment = null): PropertyStatusLog
    {
        return PropertyStatusLog::query()->create([
            'property_id' => $property->id,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'user_id' => $by?->id,
            'comment' => $comment,
        ]);
    }

    /* ======================== Outils ======================== */

    private function requireText(string $text, string $key, string $message): string
    {
        $text = trim($text);

        if (mb_strlen($text) < 3) {
            throw ValidationException::withMessages([$key => $message]);
        }

        return mb_substr($text, 0, 2000);
    }

    private function notifyAdmins(object $notification): void
    {
        $admins = User::role(User::ROLE_ADMIN)->get();

        if ($admins->isNotEmpty()) {
            rescue(fn () => Notification::send($admins, $notification), report: true);
        }
    }

    private function notifyOwner(Property $property, object $notification): void
    {
        $owner = $property->loadMissing('owner')->owner;

        if ($owner && $owner->isSeller()) {
            rescue(fn () => $owner->notify($notification), report: true);
        }
    }

    /**
     * Alertes affichées à l'admin pendant la validation.
     *
     * @return list<array{level: string, title: string, detail: string}>
     */
    public function alerts(Property $property): array
    {
        $alerts = [];

        foreach ((array) data_get($property->flags, 'contacts', []) as $found) {
            $alerts[] = ['level' => 'danger', 'title' => 'Coordonnées détectées et masquées', 'detail' => (string) $found];
        }

        foreach ($property->conditionWarnings() as $warning) {
            $alerts[] = ['level' => 'warning', 'title' => 'Conditions d\'entrée élevées', 'detail' => $warning];
        }

        // Loyer anormal : comparaison avec la moyenne des annonces en ligne de la commune (même type, même nombre de pièces)
        $average = Property::query()->published()
            ->whereKeyNot($property->id)
            ->where('commune', $property->commune)
            ->where('type', $property->type)
            ->when($property->rooms, fn ($q) => $q->where('rooms', $property->rooms))
            ->avg('price');

        if ($average && $property->price > 0) {
            $ratio = $property->price / $average;

            if ($ratio < 0.4 || $ratio > 2.5) {
                $alerts[] = [
                    'level' => 'warning',
                    'title' => 'Loyer inhabituel pour '.$property->commune,
                    'detail' => 'Loyer moyen des '.mb_strtolower($property->type->plural()).' en ligne : '
                        .number_format((int) $average, 0, ',', ' ').' FCFA ('.($ratio < 1 ? '−' : '+').abs((int) round(($ratio - 1) * 100)).' %).',
                ];
            }
        }

        // Doublon possible : même titre…
        $sameTitle = Property::query()->whereKeyNot($property->id)
            ->whereRaw('lower(title) = ?', [mb_strtolower(trim($property->title))])
            ->pluck('reference');

        if ($sameTitle->isNotEmpty()) {
            $alerts[] = ['level' => 'warning', 'title' => 'Doublon possible (même titre)', 'detail' => $sameTitle->join(', ')];
        }

        // … ou mêmes photos (empreinte du fichier enregistrée à l'envoi)
        $hashes = $property->media()->whereNotNull('custom_properties->sha1')->pluck('custom_properties')
            ->map(fn ($props) => $props['sha1'] ?? null)->filter()->values();

        if ($hashes->isNotEmpty()) {
            $duplicates = Media::query()
                ->where('model_type', $property->getMorphClass())
                ->where('model_id', '!=', $property->id)
                ->whereIn('custom_properties->sha1', $hashes->all())
                ->pluck('model_id')->unique();

            if ($duplicates->isNotEmpty()) {
                $alerts[] = [
                    'level' => 'warning',
                    'title' => 'Doublon possible (photos identiques)',
                    'detail' => Property::withTrashed()->whereIn('id', $duplicates)->pluck('reference')->join(', '),
                ];
            }
        }

        return $alerts;
    }
}
