{{--
    Connexion par code (OTP) : numéro → code à 6 chiffres → (nouveau compte) prénom et nom.
    6 cases : auto-focus, collage du code entier, autocomplete="one-time-code" (saisie automatique Android / iOS).
--}}
@php
    $uid = 'otp-'.$this->getId();
    $channels = $this->channels();
@endphp

<div class="space-y-5" x-data x-on:otp-failed.window="$el.classList.remove('animate-shake'); void $el.offsetWidth; $el.classList.add('animate-shake')">

    {{-- ======================= 1. Numéro ======================= --}}
    @if ($step === 'phone')
        <form wire:submit="sendCode" class="space-y-4" wire:key="otp-phone">
            {{-- Champ piège : invisible pour un humain --}}
            <div class="absolute -left-[9999px] h-px w-px overflow-hidden" aria-hidden="true">
                <label for="{{ $uid }}-website">Site web</label>
                <input id="{{ $uid }}-website" type="text" wire:model="website" tabindex="-1" autocomplete="off">
            </div>

            <x-auth.field
                name="phone"
                :id="$uid.'-phone'"
                label="Mon numéro de téléphone"
                prefix="🇨🇮 +225"
                type="tel"
                phone
                wire:model="phone"
                inputmode="tel"
                autocomplete="tel-national"
                maxlength="14"
                placeholder="07 00 00 00 00"
                hint="Nous vous envoyons un code à 6 chiffres. Pas de mot de passe à retenir."
                required
            />

            @if (count($channels) > 1)
                <fieldset>
                    <legend class="mb-2 text-sm font-medium text-navy">Recevoir le code</legend>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach (['sms' => ['Par SMS', 'chat-bubble-bottom-center-text'], 'whatsapp' => ['Par WhatsApp', 'chat-bubble-oval-left']] as $value => [$label, $icon])
                            @if (in_array($value, $channels, true))
                                <label class="cursor-pointer">
                                    <input type="radio" wire:model="channel" value="{{ $value }}" class="peer sr-only">
                                    <span class="press flex h-12 items-center justify-center gap-2 rounded-xl border-2 border-line bg-white text-sm font-semibold text-muted transition-colors peer-checked:border-primary peer-checked:bg-primary-light peer-checked:text-primary peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20">
                                        @icon($icon, 'outline', 'size-5') {{ $label }}
                                    </span>
                                </label>
                            @endif
                        @endforeach
                    </div>
                </fieldset>
            @endif

            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-navy">
                <input type="checkbox" wire:model="remember" class="form-checkbox size-5 rounded border-line text-primary focus:ring-primary/30">
                Rester connecté
            </label>

            <x-auth.submit target="sendCode" loading="Envoi du code…">Recevoir mon code @icon('arrow-right', 'mini', 'size-5')</x-auth.submit>
        </form>

    {{-- ======================= 2. Code ======================= --}}
    @elseif ($step === 'code')
        <form wire:submit="verify" class="space-y-4" wire:key="otp-code"
            x-data="{
                digits: ['', '', '', '', '', ''],
                left: {{ $resendIn }},
                timer: null,
                init() {
                    this.tick();
                    this.$nextTick(() => this.$refs.box0?.focus());
                    this.$watch('digits', () => {
                        const code = this.digits.join('');
                        $wire.set('code', code, false);
                        if (code.length === 6) this.$nextTick(() => $wire.verify());
                    });
                },
                tick() {
                    clearInterval(this.timer);
                    this.timer = setInterval(() => { if (this.left > 0) this.left--; else clearInterval(this.timer) }, 1000);
                },
                input(i, event) {
                    const value = event.target.value.replace(/\D/g, '');
                    // Saisie automatique (one-time-code) ou collage : plusieurs chiffres d'un coup
                    if (value.length > 1) return this.fill(value);
                    this.digits[i] = value;
                    if (value && i < 5) this.$refs['box' + (i + 1)].focus();
                },
                back(i, event) {
                    if (! this.digits[i] && i > 0) { event.preventDefault(); this.digits[i - 1] = ''; this.$refs['box' + (i - 1)].focus(); }
                },
                fill(text) {
                    const d = String(text).replace(/\D/g, '').slice(0, 6).split('');
                    this.digits = [0, 1, 2, 3, 4, 5].map(k => d[k] ?? '');
                    this.$refs['box' + Math.min(d.length, 5)]?.focus();
                },
                reset() { this.digits = ['', '', '', '', '', '']; this.$nextTick(() => this.$refs.box0?.focus()) },
            }"
            x-on:otp-failed.window="reset()"
            x-on:otp-sent.window="left = {{ (int) config('otp.resend_seconds') }}; tick(); reset()">

            <div class="text-center">
                <p class="text-sm text-muted">Code envoyé {{ $channel === 'whatsapp' ? 'sur WhatsApp' : 'par SMS' }} au</p>
                <p class="mt-0.5 text-base font-bold text-navy">{{ $display }}</p>
                <button type="button" wire:click="changePhone" class="mt-1 text-sm font-semibold text-primary hover:underline">Modifier le numéro</button>
            </div>

            <fieldset>
                <legend class="sr-only">Code à 6 chiffres</legend>
                <div class="flex justify-center gap-2" x-on:paste.prevent="fill(($event.clipboardData || window.clipboardData).getData('text'))">
                    @foreach (range(0, 5) as $i)
                        <input x-ref="box{{ $i }}" type="text" inputmode="numeric" pattern="[0-9]*"
                            @if ($i === 0) autocomplete="one-time-code" maxlength="6" @else autocomplete="off" maxlength="1" @endif
                            :value="digits[{{ $i }}]"
                            x-on:input="input({{ $i }}, $event)"
                            x-on:keydown.backspace="back({{ $i }}, $event)"
                            x-on:focus="$event.target.select()"
                            aria-label="Chiffre {{ $i + 1 }} sur 6"
                            @class([
                                'size-12 rounded-xl border-2 bg-page text-center text-xl font-bold text-navy tabular-nums transition outline-none focus:bg-white focus:ring-4 sm:size-14',
                                'border-danger focus:border-danger focus:ring-danger/10' => $errors->has('code'),
                                'border-line focus:border-primary focus:ring-primary/10' => ! $errors->has('code'),
                            ])>
                    @endforeach
                </div>
                @error('code') <p class="mt-2 text-center text-sm font-medium text-danger" role="alert">{{ $message }}</p> @enderror
            </fieldset>

            <x-auth.submit target="verify" loading="Vérification…">Valider le code</x-auth.submit>

            <div class="space-y-2 text-center text-sm">
                <p x-show="left > 0" class="text-muted" aria-live="polite">Renvoyer le code dans <span class="font-semibold text-navy tabular-nums" x-text="left + ' s'"></span></p>
                <div x-show="left === 0" x-cloak class="flex flex-wrap justify-center gap-x-4 gap-y-2">
                    <button type="button" wire:click="resend('sms')" class="font-semibold text-primary hover:underline">Renvoyer par SMS</button>
                    @if (in_array('whatsapp', $channels, true))
                        <button type="button" wire:click="resend('whatsapp')" class="font-semibold text-[#128C7E] hover:underline">Recevoir par WhatsApp</button>
                    @endif
                </div>
                @error('phone') <p class="text-sm font-medium text-danger" role="alert">{{ $message }}</p> @enderror
            </div>
        </form>

    {{-- ======================= 3. Nouveau compte ======================= --}}
    @else
        <form wire:submit="createAccount" class="space-y-4" wire:key="otp-name">
            <div class="text-center">
                <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-success-light text-success">@icon('check', 'mini', 'size-6')</span>
                <p class="mt-2 text-lg font-bold text-navy">Numéro vérifié !</p>
                <p class="text-sm text-muted">Dernière étape : comment vous appelez-vous ?</p>
            </div>

            <x-auth.field name="name" :id="$uid.'-name'" label="Prénom et nom" icon="user" wire:model="name" autocomplete="name" placeholder="Ex. Aya Kouamé" maxlength="120" required autofocus />
            <x-auth.field name="email" :id="$uid.'-email'" label="E-mail (facultatif)" type="email" icon="envelope" wire:model="email" autocomplete="email" placeholder="vous@exemple.com" hint="Pour recevoir les alertes par e-mail. Vous pourrez l'ajouter plus tard." />

            <x-auth.submit target="createAccount" loading="Création du compte…">{{ $action === 'chat' ? 'Créer mon compte et discuter' : 'Créer mon compte' }}</x-auth.submit>

            <p class="text-center text-xs text-muted">
                En continuant, vous acceptez les <a href="{{ url('/conditions') }}" target="_blank" class="font-semibold text-primary hover:underline">conditions d'utilisation</a>
                et la <a href="{{ url('/confidentialite') }}" target="_blank" class="font-semibold text-primary hover:underline">politique de confidentialité</a>.
            </p>
        </form>
    @endif
</div>
