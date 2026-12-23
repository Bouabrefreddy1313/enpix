{{--
    Choix de la méthode de connexion : « Avec mon numéro » (code SMS / WhatsApp) ou « Avec mot de passe ».
    À placer dans un parent x-data="{ method: 'otp' }".
      <x-auth.method-tabs second="Avec mot de passe" />
--}}
@props(['second' => 'Avec mot de passe'])

<div class="relative grid grid-cols-2 rounded-xl bg-page p-1" role="tablist" aria-label="Méthode de connexion">
    <span class="absolute inset-y-1 left-1 w-[calc(50%-0.25rem)] rounded-lg bg-white shadow-sm ring-1 ring-line/70 transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]"
        :class="method === 'password' ? 'translate-x-full' : 'translate-x-0'" aria-hidden="true"></span>
    <button type="button" role="tab" x-on:click="method = 'otp'" :aria-selected="(method === 'otp').toString()"
        class="relative z-10 flex h-10 items-center justify-center gap-1.5 rounded-lg text-sm font-bold transition-colors focus-visible:ring-2 focus-visible:ring-primary/40 focus-visible:outline-none"
        :class="method === 'otp' ? 'text-primary' : 'text-muted hover:text-navy'">
        @icon('device-phone-mobile', 'mini', 'size-4') Avec mon numéro
    </button>
    <button type="button" role="tab" x-on:click="method = 'password'" :aria-selected="(method === 'password').toString()"
        class="relative z-10 flex h-10 items-center justify-center gap-1.5 rounded-lg text-sm font-bold transition-colors focus-visible:ring-2 focus-visible:ring-primary/40 focus-visible:outline-none"
        :class="method === 'password' ? 'text-primary' : 'text-muted hover:text-navy'">
        @icon('key', 'mini', 'size-4') {{ $second }}
    </button>
</div>
