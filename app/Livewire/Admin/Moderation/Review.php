<?php

namespace App\Livewire\Admin\Moderation;

use App\Enums\PropertyStatus;
use App\Models\Property;
use App\Services\PropertyModerationService;
use App\Support\MediaUrl;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * /admin/validation/{slug} — examen d'une annonce de vendeur :
 * aperçu complet, infos vendeur (privées), alertes automatiques, comparaison avant / après
 * pour les modifications d'une annonce en ligne, journal, et décision (approuver / corrections / refuser).
 */
#[Layout('layouts::admin')]
class Review extends Component
{
    public Property $property;

    /** Modal de décision ouvert : approve | changes | reject | null */
    public ?string $decision = null;

    /** Modal de décision affiché (synchronisé avec <x-modal wire:model>). */
    public bool $modal = false;

    public bool $photosVerified = false;

    /** @var list<string> motifs prédéfinis cochés */
    public array $reasons = [];

    public string $comment = '';

    public function mount(Property $property): void
    {
        $this->authorize('approve', $property);
        $this->property = $property->load(['owner.sellerProfile']);
    }

    /* ======================== Données ======================== */

    #[Computed]
    public function alerts(): array
    {
        return app(PropertyModerationService::class)->alerts($this->property);
    }

    /** Médias de l'annonce, y compris ceux proposés (pending_*). */
    #[Computed]
    public function media(): Collection
    {
        return Media::query()
            ->where('model_type', $this->property->getMorphClass())
            ->where('model_id', $this->property->id)
            ->whereIn('collection_name', ['cover', 'images', 'videos', 'pending_images', 'pending_videos'])
            ->orderByRaw("case collection_name when 'cover' then 0 when 'images' then 1 when 'pending_images' then 2 else 3 end")
            ->orderBy('order_column')
            ->get()
            ->map(fn (Media $m) => [
                'id' => $m->id,
                'video' => str_contains($m->collection_name, 'videos'),
                'url' => str_contains($m->collection_name, 'videos')
                    ? ($m->hasGeneratedConversion('poster') ? MediaUrl::conversion($m, 'poster') : null)
                    : MediaUrl::available($m, ['card']),
                'full' => str_contains($m->collection_name, 'videos') ? MediaUrl::video($m) : MediaUrl::available($m, ['large']),
                'collection' => $m->collection_name,
            ]);
    }

    /**
     * Comparaison avant / après des champs modifiés (annonce en ligne).
     *
     * @return list<array{field: string, label: string, before: string, after: string}>
     */
    #[Computed]
    public function diff(): array
    {
        $fields = (array) data_get($this->property->pending_changes, 'fields', []);
        $labels = (new \App\Livewire\Forms\PropertyForm($this, 'form'))->attributeNames();
        $rows = [];

        foreach ($fields as $field => $after) {
            $before = $this->property->getAttributeValue($field);

            $rows[] = [
                'field' => $field,
                'label' => ucfirst($labels['form.'.$field] ?? $field),
                'before' => $this->display($field, $before),
                'after' => $this->display($field, $after),
            ];
        }

        return $rows;
    }

    #[Computed]
    public function timeline(): Collection
    {
        return $this->property->statusLogs()->with('user:id,name')->get();
    }

    private function display(string $field, mixed $value): string
    {
        $value = $value instanceof \BackedEnum ? $value->value : $value;

        return match (true) {
            $value === null || $value === '' || $value === [] => '—',
            is_bool($value) => $value ? 'Oui' : 'Non',
            $field === 'price' => number_format((int) $value, 0, ',', ' ').' FCFA',
            $field === 'features' => collect((array) $value)->map(fn ($f) => \App\Enums\PropertyFeature::tryFrom($f)?->label() ?? $f)->join(', '),
            $field === 'type' => \App\Enums\PropertyType::tryFrom((string) $value)?->label() ?? (string) $value,
            in_array($field, ['nightly_price', 'agency_fee'], true) => number_format((int) $value, 0, ',', ' ').' FCFA',
            $field === 'security' => collect((array) $value)->map(fn ($f) => \App\Enums\SecurityFeature::tryFrom($f)?->label() ?? $f)->join(', '),
            $field === 'kitchen' => \App\Enums\Kitchen::tryFrom((string) $value)?->label() ?? (string) $value,
            $field === 'electricity_meter' => \App\Enums\ElectricityMeter::tryFrom((string) $value)?->label() ?? (string) $value,
            $field === 'water_meter' => \App\Enums\WaterMeter::tryFrom((string) $value)?->label() ?? (string) $value,
            default => (string) $value,
        };
    }

    /* ======================== Décisions ======================== */

    public function open(string $decision): void
    {
        abort_unless(in_array($decision, ['approve', 'changes', 'reject'], true), 422);

        $this->resetErrorBag();
        $this->reset('reasons', 'comment');
        $this->decision = $decision;
        $this->modal = true;
    }

    public function confirm(PropertyModerationService $moderation): void
    {
        $this->authorize('approve', $this->property);
        $this->resetErrorBag();

        $admin = auth()->user();
        $isChange = $this->isChangeReview();
        $text = trim(collect($this->reasons)->filter(fn ($r) => in_array($r, PropertyModerationService::REASONS, true))
            ->push(trim($this->comment))->filter()->join('. '));

        try {
            match ($this->decision) {
                'approve' => $this->approve($moderation, $isChange),
                'changes' => $moderation->requestChanges($this->property, $admin, $text),
                'reject' => $isChange
                    ? $moderation->rejectChanges($this->property, $admin, $text)
                    : $moderation->reject($this->property, $admin, $text),
                default => abort(422),
            };
        } catch (ValidationException $e) {
            $this->addError('comment', collect($e->errors())->flatten()->first());

            return;
        }

        $messages = [
            'approve' => $isChange ? 'Modifications publiées.' : 'Annonce approuvée et publiée.',
            'changes' => 'Corrections demandées au vendeur.',
            'reject' => $isChange ? 'Modifications refusées : la version en ligne est conservée.' : 'Annonce refusée.',
        ];

        session()->flash('toast', ['message' => $messages[$this->decision], 'type' => 'success']);
        $this->redirectRoute('admin.moderation.index', navigate: true);
    }

    private function approve(PropertyModerationService $moderation, bool $isChange): void
    {
        if (! $this->photosVerified) {
            throw ValidationException::withMessages(['comment' => 'Cochez « Photos vérifiées » : aucune coordonnée ne doit apparaître sur les photos.']);
        }

        $isChange
            ? $moderation->approveChanges($this->property, auth()->user(), photosVerified: true)
            : $moderation->approve($this->property, auth()->user(), photosVerified: true, comment: trim($this->comment) ?: null);
    }

    /** Examen de modifications d'une annonce déjà en ligne (et non d'une nouvelle soumission). */
    public function isChangeReview(): bool
    {
        return $this->property->hasPendingChanges() && $this->property->status !== PropertyStatus::EnAttente;
    }

    public function render()
    {
        return view('livewire.admin.moderation.review')
            ->title('Validation · '.$this->property->reference);
    }
}
