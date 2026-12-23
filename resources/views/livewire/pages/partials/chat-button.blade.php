{{--
    Bouton "Discuter" de la fiche annonce. Variables : $p, $isAdmin, $available, $block.
      - visiteur  → modal de connexion rapide (auth-modal), puis ouverture de la conversation
                    (sans JS : lien vers /login?action=chat&property={id})
      - client    → ouvre ou crée la conversation liée à ce bien
      - admin     → lien vers l'édition de l'annonce
--}}
@if ($isOwner ?? false)
    {{-- Vendeur sur SA propre annonce : pas de contact, accès à la gestion --}}
    <div @class(['flex gap-2', 'w-full flex-col' => $block])>
        <p @class(['rounded-xl bg-primary-light px-3 py-2 text-sm font-semibold text-primary', 'hidden sm:block' => ! $block])>C'est votre annonce</p>
        <div class="flex gap-2">
            @can('update', $p)
                <x-button size="sm" :href="route('seller.properties.edit', $p)" icon="pencil-square" :block="$block">Modifier</x-button>
            @endcan
            <x-button variant="outline" size="sm" :href="route('seller.properties.show', $p)" icon="chart-bar" :block="$block">Statistiques</x-button>
        </div>
    </div>
@elseif ($isAdmin)
    <x-button :href="route('admin.properties.edit', $p)" icon="pencil-square" :block="$block">Modifier</x-button>
@elseif (! $available)
    <x-button disabled icon="no-symbol" :block="$block">Indisponible</x-button>
@else
    @if (auth()->check() && ! auth()->user()->isClient())
        {{-- Vendeur sur l'annonce d'un autre : pas de messagerie client --}}
        <x-button variant="outline" :href="'tel:'.\App\Support\PhoneNumber::e164(config('immo.phone'))" :navigate="false" icon="phone" :block="$block">Contacter l'agence</x-button>
    @else
    @guest
        <x-button :href="route('login', ['action' => 'chat', 'property' => $p->id])" :navigate="false"
            x-on:click.prevent="$dispatch('open-auth-modal', { action: 'chat', property_id: {{ $p->id }} })"
            icon="chat-bubble-left-right" :block="$block">Discuter</x-button>
    @else
        <x-button wire:click="startConversation" loading="startConversation" icon="chat-bubble-left-right" :block="$block">Discuter</x-button>
    @endguest
    @if ($block && ($responseTime = \App\Support\ResponseTime::label()))
        <p class="flex items-center justify-center gap-1 text-xs font-medium text-muted">@icon('bolt', 'micro', 'size-3.5 text-amber-500') {{ $responseTime }}</p>
    @endif
    @endif
@endif
