@use('App\Enums\PropertyFeature')
@use('App\Enums\PropertyStatus')
@use('App\Services\PropertyModerationService')

@php
    $p = $property;
    $owner = $p->owner;
    $profile = $owner?->sellerProfile;
    $isChange = $this->isChangeReview();
    $media = $this->media;
    $pendingMedia = (array) data_get($p->pending_changes, 'added_media', []);
    $removedMedia = (array) data_get($p->pending_changes, 'removed_media', []);
    $canDecide = $p->status === PropertyStatus::EnAttente || $isChange;
    $titles = ['approve' => $isChange ? 'Publier les modifications' : 'Approuver l\'annonce', 'changes' => 'Demander des corrections', 'reject' => $isChange ? 'Refuser les modifications' : 'Refuser l\'annonce'];
@endphp

<div class="space-y-5">
    <x-slot:actions>
        <x-badge :variant="$p->status->badge()" dot>{{ $p->status->label() }}</x-badge>
        <x-button variant="ghost" size="sm" :href="route('admin.moderation.index')" icon="arrow-left">File de validation</x-button>
    </x-slot:actions>

    {{-- ======================= Décision ======================= --}}
    @if ($canDecide)
        <div class="sticky top-16 z-20 flex flex-wrap items-center gap-2 rounded-2xl bg-white/95 p-3 shadow-sm ring-1 ring-line backdrop-blur">
            <p class="mr-auto text-sm font-semibold text-navy">
                {{ $isChange ? 'Modifications proposées sur une annonce en ligne' : 'Nouvelle annonce à valider' }}
                <span class="font-normal text-muted">· soumise {{ ($p->submitted_at ?? $p->updated_at)->diffForHumans() }}</span>
            </p>
            <x-button variant="ghost" size="sm" icon="x-mark" class="text-danger" wire:click="open('reject')">Refuser</x-button>
            @unless ($isChange)
                <x-button variant="outline" size="sm" icon="pencil-square" wire:click="open('changes')">Demander des corrections</x-button>
            @endunless
            <x-button size="sm" icon="check" wire:click="open('approve')">{{ $isChange ? 'Publier les modifications' : 'Approuver' }}</x-button>
        </div>
    @endif

    {{-- ======================= Alertes ======================= --}}
    @if ($this->alerts)
        <div class="space-y-2">
            @foreach ($this->alerts as $alert)
                <div @class([
                    'flex items-start gap-3 rounded-2xl border px-4 py-3 text-sm',
                    'border-danger/20 bg-danger-light text-danger' => $alert['level'] === 'danger',
                    'border-warning/30 bg-warning-light text-amber-800' => $alert['level'] === 'warning',
                ]) role="alert">
                    @icon($alert['level'] === 'danger' ? 'shield-exclamation' : 'exclamation-triangle', 'outline', 'mt-px size-5 shrink-0')
                    <p><strong>{{ $alert['title'] }}</strong><br><span class="break-words">{{ $alert['detail'] }}</span></p>
                </div>
            @endforeach
        </div>
    @endif

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            {{-- ======================= Comparaison avant / après ======================= --}}
            @if ($isChange)
                <section class="overflow-hidden rounded-2xl bg-card shadow-sm ring-1 ring-line/60" aria-labelledby="diff-title">
                    <h2 id="diff-title" class="border-b border-line px-4 py-3 font-bold text-navy sm:px-5">Modifications proposées</h2>
                    @if ($this->diff)
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-page text-left text-xs text-muted uppercase">
                                    <tr><th class="px-4 py-2 font-semibold">Champ</th><th class="px-4 py-2 font-semibold">En ligne</th><th class="px-4 py-2 font-semibold">Proposé</th></tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    @foreach ($this->diff as $row)
                                        <tr class="align-top">
                                            <th scope="row" class="px-4 py-3 font-semibold text-navy">{{ $row['label'] }}</th>
                                            <td class="px-4 py-3 text-muted"><span class="rounded bg-danger-light/70 px-1 line-through decoration-danger/50">{{ \Illuminate\Support\Str::limit($row['before'], 400) }}</span></td>
                                            <td class="px-4 py-3 text-navy"><span class="rounded bg-success-light px-1">{{ \Illuminate\Support\Str::limit($row['after'], 400) }}</span></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="px-5 py-4 text-sm text-muted">Aucun champ modifié (photos ou vidéos uniquement).</p>
                    @endif

                    @if ($pendingMedia || $removedMedia)
                        <div class="grid gap-4 border-t border-line p-4 sm:grid-cols-2 sm:p-5">
                            <div>
                                <p class="mb-2 text-xs font-semibold text-success uppercase">Ajoutées ({{ count($pendingMedia) }})</p>
                                <div class="grid grid-cols-3 gap-2">
                                    @foreach ($media->whereIn('id', $pendingMedia) as $item)
                                        <a href="{{ $item['full'] }}" target="_blank" class="relative aspect-square overflow-hidden rounded-lg bg-navy ring-2 ring-success">
                                            @if ($item['url'])<img src="{{ $item['url'] }}" alt="" class="size-full object-cover">@endif
                                            @if ($item['video'])<span class="absolute inset-0 flex items-center justify-center text-white">@icon('play', 'solid', 'size-6')</span>@endif
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                            <div>
                                <p class="mb-2 text-xs font-semibold text-danger uppercase">Retirées ({{ count($removedMedia) }})</p>
                                <div class="grid grid-cols-3 gap-2">
                                    @foreach ($media->whereIn('id', $removedMedia) as $item)
                                        <span class="relative aspect-square overflow-hidden rounded-lg bg-navy opacity-60 ring-2 ring-danger">
                                            @if ($item['url'])<img src="{{ $item['url'] }}" alt="" class="size-full object-cover grayscale">@endif
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endif
                </section>
            @endif

            {{-- ======================= Aperçu de l'annonce ======================= --}}
            <section class="overflow-hidden rounded-2xl bg-card shadow-sm ring-1 ring-line/60" aria-labelledby="preview-title">
                <h2 id="preview-title" class="sr-only">Aperçu de l'annonce</h2>
                @php $gallery = $media->reject(fn ($m) => in_array($m['id'], $pendingMedia, true)); @endphp
                <div class="grid grid-cols-4 gap-1 bg-navy">
                    @forelse ($gallery->take(8) as $i => $item)
                        <a href="{{ $item['full'] }}" target="_blank" @class(['relative overflow-hidden bg-navy', 'col-span-4 aspect-[16/9]' => $loop->first, 'aspect-square' => ! $loop->first])>
                            @if ($item['url'])<img src="{{ $item['url'] }}" alt="Photo {{ $loop->iteration }}" class="size-full object-cover" loading="lazy">@endif
                            @if ($item['video'])<span class="absolute inset-0 flex items-center justify-center text-white">@icon('play', 'solid', 'size-8')</span>@endif
                        </a>
                    @empty
                        <p class="col-span-4 py-16 text-center text-sm text-white/60">Aucune photo</p>
                    @endforelse
                </div>
                <div class="space-y-4 p-4 sm:p-5">
                    <div>
                        <p class="font-mono text-xs text-muted">{{ $p->reference }} · {{ trim($p->type->label().' '.($p->roomsLabel() ?? '')) }}</p>
                        <h3 class="text-xl font-extrabold text-navy">{{ $p->title }}</h3>
                        <p class="text-lg font-bold text-primary">{{ $p->formatted_price }}</p>
                        <p class="text-sm text-muted">{{ $p->location }}{{ $p->address ? ' · '.$p->address : '' }}</p>
                    </div>
                    <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                        <div><dt class="text-muted">Chambres</dt><dd class="font-semibold text-navy">{{ $p->bedrooms }}</dd></div>
                        <div><dt class="text-muted">Salles de bain</dt><dd class="font-semibold text-navy">{{ $p->bathrooms }}</dd></div>
                        <div><dt class="text-muted">Surface</dt><dd class="font-semibold text-navy">{{ $p->surface_m2 ? $p->surface_m2.' m²' : '—' }}</dd></div>
                        <div><dt class="text-muted">Meublé</dt><dd class="font-semibold text-navy">{{ $p->furnished ? 'Oui' : 'Non' }}</dd></div>
                    </dl>
                    @if ($p->features)
                        <p class="flex flex-wrap gap-1.5">
                            @foreach ($p->features as $feature)
                                <x-badge variant="neutral" size="sm">{{ PropertyFeature::tryFrom($feature)?->label() ?? $feature }}</x-badge>
                            @endforeach
                        </p>
                    @endif
                    <div class="text-sm leading-relaxed whitespace-pre-line text-slate-700">{{ $p->description }}</div>
                </div>
            </section>
        </div>

        <aside class="space-y-5">
            {{-- ======================= Vendeur (privé) ======================= --}}
            <section class="rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-5" aria-labelledby="seller-title">
                <h2 id="seller-title" class="mb-3 flex items-center gap-2 font-bold text-navy">
                    Vendeur
                    @if ($profile?->is_verified)<x-badge variant="success" size="sm">@icon('check-badge', 'solid', 'size-3.5') Vérifié</x-badge>@else<x-badge variant="neutral" size="sm">Non vérifié</x-badge>@endif
                </h2>
                @if ($owner)
                    <dl class="space-y-2 text-sm">
                        <div><dt class="text-xs text-muted">Nom</dt><dd class="font-semibold text-navy">{{ $owner->name }}</dd></div>
                        @if ($profile)
                            <div><dt class="text-xs text-muted">Type</dt><dd class="text-navy">{{ $profile->type->label() }}{{ $profile->agency_name ? ' · '.$profile->agency_name : '' }}</dd></div>
                            <div><dt class="text-xs text-muted">Commune</dt><dd class="text-navy">{{ $profile->commune ?? '—' }}</dd></div>
                        @endif
                        <div><dt class="text-xs text-muted">Téléphone</dt><dd>@if ($owner->phone)<a href="tel:{{ \App\Support\PhoneNumber::e164($owner->phone) }}" class="font-semibold text-primary hover:underline">{{ \App\Support\PhoneNumber::format($owner->phone) }}</a>@else — @endif</dd></div>
                        @if ($profile?->whatsapp)
                            <div><dt class="text-xs text-muted">WhatsApp</dt><dd><a href="https://wa.me/{{ preg_replace('/\D/', '', $profile->whatsapp) }}" target="_blank" rel="noopener" class="font-semibold text-primary hover:underline">{{ \App\Support\PhoneNumber::format($profile->whatsapp) }}</a></dd></div>
                        @endif
                        <div><dt class="text-xs text-muted">E-mail</dt><dd class="break-all text-navy">{{ $owner->email }}</dd></div>
                        @if ($profile?->notes_admin)
                            <div class="rounded-xl bg-warning-light/60 p-3 text-xs text-amber-900"><dt class="font-semibold">Notes privées</dt><dd class="whitespace-pre-line">{{ $profile->notes_admin }}</dd></div>
                        @endif
                    </dl>
                    <div class="mt-4 flex flex-wrap gap-2">
                        @if ($owner->isSeller())
                            <form method="POST" action="{{ route('admin.conversations.contact-seller', $p) }}">
                                @csrf
                                <x-button type="submit" variant="outline" size="sm" icon="chat-bubble-left-right">Écrire au vendeur</x-button>
                            </form>
                        @endif
                        <x-button variant="ghost" size="sm" :href="route('admin.sellers.index', ['q' => $owner->email])" icon="user">Fiche vendeur</x-button>
                    </div>
                @else
                    <p class="text-sm text-muted">Annonce de l'agence.</p>
                @endif
            </section>

            {{-- ======================= Journal ======================= --}}
            <section class="rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-5" aria-labelledby="log-title">
                <h2 id="log-title" class="mb-3 font-bold text-navy">Journal</h2>
                <ol class="relative space-y-4 border-l-2 border-line pl-5">
                    @forelse ($this->timeline as $log)
                        <li class="relative">
                            <span class="absolute top-1 -left-[27px] size-3 rounded-full bg-primary ring-4 ring-white"></span>
                            <p class="text-sm font-semibold text-navy">
                                {{ $log->from_status && $log->from_status !== $log->to_status ? $log->from_status->label().' → ' : '' }}{{ $log->to_status->label() }}
                            </p>
                            @if ($log->comment)<p class="text-sm text-muted">{{ $log->comment }}</p>@endif
                            <p class="text-xs text-slate-400">{{ $log->user?->name ?? 'Système' }} · {{ $log->created_at->translatedFormat('j M Y, H:i') }}</p>
                        </li>
                    @empty
                        <li class="text-sm text-muted">Aucun événement.</li>
                    @endforelse
                </ol>
            </section>
        </aside>
    </div>

    {{-- ======================= Modal de décision ======================= --}}
    <x-modal name="moderation-decision" wire:model="modal" :title="$titles[$decision] ?? 'Décision'" max-width="lg">
        <div class="space-y-4">
            @if ($decision === 'approve')
                <label class="flex items-start gap-3 rounded-xl border border-line p-3 text-sm text-navy">
                    <input type="checkbox" wire:model="photosVerified" class="form-checkbox mt-0.5 size-5 rounded-md border-line text-primary">
                    <span><strong>Photos vérifiées</strong><br><span class="text-muted">Aucun numéro, e-mail ou logo d'agence n'apparaît sur les photos et vidéos.</span></span>
                </label>
                <x-textarea label="Commentaire interne (facultatif)" wire:model="comment" rows="2" />
            @else
                <fieldset>
                    <legend class="mb-2 text-sm font-medium text-navy">Motifs</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach (PropertyModerationService::REASONS as $reason)
                            <label class="cursor-pointer">
                                <input type="checkbox" wire:model.live="reasons" value="{{ $reason }}" class="peer sr-only">
                                <span class="inline-flex rounded-full border border-line px-3 py-1.5 text-sm text-navy transition peer-checked:border-primary peer-checked:bg-primary-light peer-checked:text-primary peer-focus-visible:ring-2 peer-focus-visible:ring-primary/30">{{ $reason }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <x-textarea :label="$decision === 'changes' ? 'Corrections attendues (envoyé au vendeur)' : 'Précisions (envoyé au vendeur)'" wire:model="comment" rows="4"
                    placeholder="Ex. Ajoutez des photos de la cuisine et précisez le montant de la caution." />
                <p class="text-xs text-muted">Un motif ou un texte est obligatoire. Le vendeur le reçoit par notification et par e-mail.</p>
            @endif

            @error('comment')<p class="text-sm font-medium text-danger">{{ $message }}</p>@enderror
        </div>

        <x-slot:footer>
            <x-button variant="ghost" x-on:click="$dispatch('close-modal', 'moderation-decision')">Annuler</x-button>
            <x-button wire:click="confirm" loading="confirm" :icon="$decision === 'approve' ? 'check' : 'paper-airplane'"
                :class="$decision === 'reject' ? 'bg-danger hover:bg-danger/90' : ''">
                Confirmer
            </x-button>
        </x-slot:footer>
    </x-modal>
</div>
