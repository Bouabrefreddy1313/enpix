{{--
    Bouton "Discuter" de la fiche annonce. Variables : $p, $isAdmin, $available, $block.
      - visiteur  → modal de connexion rapide (auth-modal), puis ouverture de la conversation
                    (sans JS : lien vers /login?action=chat&property={id})
      - client    → ouvre ou crée la conversation liée à ce bien
      - admin     → lien vers l'édition de l'annonce
--}}
@if ($isAdmin)
    <x-button :href="route('admin.properties.edit', $p)" icon="pencil-square" :block="$block">Modifier</x-button>
@elseif (! $available)
    <x-button disabled icon="no-symbol" :block="$block">Indisponible</x-button>
@else
    @guest
        <x-button :href="route('login', ['action' => 'chat', 'property' => $p->id])" :navigate="false"
            x-on:click.prevent="$dispatch('open-auth-modal', { action: 'chat', property_id: {{ $p->id }} })"
            icon="chat-bubble-left-right" :block="$block">Discuter</x-button>
    @else
        <x-button wire:click="startConversation" loading="startConversation" icon="chat-bubble-left-right" :block="$block">Discuter</x-button>
    @endguest
@endif
