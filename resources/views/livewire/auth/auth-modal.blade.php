{{--
    Modal de connexion rapide : bottom sheet sur mobile, fenêtre centrée sur desktop (voir <x-modal>).
    Ouverture : $dispatch('open-auth-modal', { action: 'chat', property_id: 12 })
--}}
@php
    $subtitle = match ($action) {
        'chat' => 'Connectez-vous pour discuter de ce bien avec nous.',
        'favorite' => 'Connectez-vous pour enregistrer ce bien dans vos favoris.',
        'messages' => 'Connectez-vous pour retrouver vos conversations.',
        default => 'Connectez-vous pour discuter avec nous sur vos logements favoris.',
    };
@endphp

<div
    x-on:open-auth-modal.window="$dispatch('open-modal', 'auth'); $wire.open($event.detail ?? {})"
    x-on:auth-success.window="window.EnPixAuth = true"
>
    <x-modal name="auth" max-width="md">
        @if (! $ready)
            {{-- Chargement des formulaires (premier affichage seulement) --}}
            <div class="space-y-4 pb-4" aria-busy="true" aria-label="Chargement">
                <div class="skeleton mx-auto h-11 w-full rounded-xl"></div>
                <div class="skeleton h-5 w-2/3"></div>
                <div class="skeleton h-[52px] w-full rounded-xl"></div>
                <div class="skeleton h-[52px] w-full rounded-xl"></div>
                <div class="skeleton h-[52px] w-full rounded-xl"></div>
            </div>
        @else
            <div
                x-data="{ tab: $wire.entangle('tab'), method: @js(config('otp.enabled') ? 'otp' : 'password') }"
                x-on:auth-failed.window="$el.classList.remove('animate-shake'); void $el.offsetWidth; $el.classList.add('animate-shake')"
                class="space-y-5 pb-4"
            >
                <div class="space-y-1 text-center">
                    <h2 class="text-xl font-extrabold text-navy" x-text="tab === 'login' ? 'Bon retour 👋' : 'Créer un compte'">Bon retour 👋</h2>
                    <p class="text-sm text-muted" x-text="tab === 'login' ? @js($subtitle) : 'Gratuit, en moins d\'une minute.'">{{ $subtitle }}</p>
                </div>

                @if (config('otp.enabled'))
                    <x-auth.method-tabs />

                    {{-- Code par SMS / WhatsApp : connexion ET création de compte au même endroit --}}
                    <div x-show="method === 'otp'">
                        <livewire:auth.otp-login mode="modal" :action="$action" :property-id="$propertyId" :key="'otp-'.$action.'-'.$propertyId" />
                    </div>
                @endif

                <div x-show="method === 'password'" x-cloak class="space-y-5">
                {{-- Onglets avec indicateur bleu qui glisse --}}
                <div class="relative grid grid-cols-2 rounded-xl bg-page p-1" role="tablist" aria-label="Connexion ou inscription"
                    x-on:keydown.right.prevent="tab = 'register'; $nextTick(() => $refs.registerTab.focus())"
                    x-on:keydown.left.prevent="tab = 'login'; $nextTick(() => $refs.loginTab.focus())">
                    <span class="absolute inset-y-1 left-1 w-[calc(50%-0.25rem)] rounded-lg bg-white shadow-sm ring-1 ring-line/70 transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]"
                        :class="tab === 'register' ? 'translate-x-full' : 'translate-x-0'" aria-hidden="true">
                        <span class="absolute inset-x-6 -bottom-1 h-0.5 rounded-full bg-primary"></span>
                    </span>

                    <button type="button" role="tab" id="auth-tab-login" aria-controls="auth-panel-login" x-ref="loginTab"
                        x-on:click="tab = 'login'" :aria-selected="(tab === 'login').toString()" :tabindex="tab === 'login' ? 0 : -1"
                        class="relative z-10 h-10 rounded-lg text-sm font-bold transition-colors focus-visible:ring-2 focus-visible:ring-primary/40 focus-visible:outline-none"
                        :class="tab === 'login' ? 'text-primary' : 'text-muted hover:text-navy'">
                        Connexion
                    </button>
                    <button type="button" role="tab" id="auth-tab-register" aria-controls="auth-panel-register" x-ref="registerTab"
                        x-on:click="tab = 'register'" :aria-selected="(tab === 'register').toString()" :tabindex="tab === 'register' ? 0 : -1"
                        class="relative z-10 h-10 rounded-lg text-sm font-bold transition-colors focus-visible:ring-2 focus-visible:ring-primary/40 focus-visible:outline-none"
                        :class="tab === 'register' ? 'text-primary' : 'text-muted hover:text-navy'">
                        Inscription
                    </button>
                </div>

                <div id="auth-panel-login" role="tabpanel" aria-labelledby="auth-tab-login" x-show="tab === 'login'"
                    x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('livewire.auth.partials.login-form', ['model' => 'login', 'submit' => 'signIn', 'ids' => 'modal-login'])
                </div>

                <div id="auth-panel-register" role="tabpanel" aria-labelledby="auth-tab-register" x-show="tab === 'register'" x-cloak
                    x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('livewire.auth.partials.register-form', [
                        'form' => $register,
                        'model' => 'register',
                        'submit' => 'signUp',
                        'ids' => 'modal-register',
                        'cta' => $action === 'chat' ? 'Créer mon compte et discuter' : 'Créer mon compte',
                    ])
                </div>
                </div>
            </div>
        @endif
    </x-modal>
</div>
