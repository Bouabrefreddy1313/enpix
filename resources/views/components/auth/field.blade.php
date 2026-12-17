{{--
    Champ des formulaires d'authentification (52 px, fond #F5F8FF, icône à gauche qui passe en bleu au focus).

    <x-auth.field name="form.email" label="E-mail" type="email" icon="envelope" wire:model.blur="form.email" autocomplete="email" />

    Props :
      name      clé de l'erreur de validation (ex. "form.email") — sert aussi à construire l'id
      icon      icône Heroicons (outline) à gauche          prefix   texte fixe à gauche (ex. "🇨🇮 +225")
      valid     bordure verte + coche (champ vérifié et sans erreur)
      phone     masque automatique "07 00 00 00 00"
      strength  jauge de force + liste de critères (mot de passe)
      confirms  id du champ mot de passe à comparer (coche verte quand les deux correspondent)
      hint      aide sous le champ
--}}
@props([
    'label',
    'name',
    'id' => null,
    'type' => 'text',
    'icon' => null,
    'prefix' => null,
    'valid' => false,
    'phone' => false,
    'strength' => false,
    'confirms' => null,
    'hint' => null,
])

@php
    $id ??= 'auth-'.\Illuminate\Support\Str::slug(str_replace('.', '-', $name));
    $error = $errors->first($name);
    $isPassword = $type === 'password';
    $showValid = $valid && ! $error;

    $describedBy = collect([
        $error ? $id.'-error' : null,
        $hint && ! $error ? $id.'-hint' : null,
        $strength ? $id.'-strength' : null,
    ])->filter()->implode(' ');

    $inputClasses = implode(' ', array_filter([
        'peer block h-[52px] w-full rounded-xl border bg-page text-[15px] text-navy placeholder:text-slate-400',
        'transition-[border-color,box-shadow,background-color] duration-200 outline-none',
        'focus:bg-white focus:ring-4',
        match (true) {
            (bool) $error => 'border-danger focus:border-danger focus:ring-danger/10',
            $showValid => 'border-success focus:border-success focus:ring-success/10',
            default => 'border-line focus:border-primary focus:ring-primary/10',
        },
        $prefix ? 'pl-[6.75rem]' : ($icon ? 'pl-12' : 'pl-4'),
        $isPassword ? 'pr-12' : ($showValid || $confirms ? 'pr-11' : 'pr-4'),
    ]));

    $iconColor = $error ? 'text-danger' : 'text-slate-400 group-focus-within/field:text-primary';
@endphp

<div
    x-data="{
        reveal: false,
        value: '',
        other: '',
        mask(event) {
            let digits = event.target.value.replace(/\D/g, '');
            if (digits.startsWith('225') && digits.length > 10) digits = digits.slice(3);
            event.target.value = digits.slice(0, 10).replace(/(\d{2})(?=\d)/g, '$1 ');
        },
        get checks() {
            return { length: this.value.length >= 8, upper: /\p{Lu}/u.test(this.value), digit: /\d/.test(this.value) };
        },
        get score() {
            if (! this.value) return 0;
            const c = this.checks;
            const base = [c.length, c.upper, c.digit].filter(Boolean).length;
            const bonus = base === 3 && (this.value.length >= 12 || /[^\p{L}\d\s]/u.test(this.value)) ? 1 : 0;
            return Math.max(1, base + bonus);
        },
        get matches() {
            return this.value !== '' && this.value === this.other;
        },
    }"
    @if ($confirms) x-on:input.window="other = document.getElementById(@js($confirms))?.value ?? ''" @endif
    x-init="value = $refs.input.value"
    {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }}
>
    <label for="{{ $id }}" class="block text-sm font-medium text-navy">{{ $label }}</label>

    <div class="group/field relative">
        @if ($prefix)
            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center gap-2 border-r border-line pr-3 pl-4 text-[15px] font-semibold whitespace-nowrap text-navy" aria-hidden="true">
                {{ $prefix }}
            </span>
        @elseif ($icon)
            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4 transition-colors {{ $iconColor }}" aria-hidden="true">
                @icon($icon, 'outline', 'size-5')
            </span>
        @endif

        <input
            x-ref="input"
            id="{{ $id }}"
            @if ($isPassword) type="password" :type="reveal ? 'text' : 'password'" @else type="{{ $type }}" @endif
            x-on:input="{{ $phone ? 'mask($event); ' : '' }}value = $event.target.value"
            @if ($error) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->except('class')->merge(['class' => $inputClasses]) }}
        >

        @if ($isPassword)
            <button type="button" x-on:click="reveal = ! reveal; $nextTick(() => $refs.input.focus())"
                class="absolute inset-y-0 right-0 flex w-12 items-center justify-center rounded-r-xl text-slate-400 transition-colors hover:text-primary focus-visible:text-primary focus-visible:outline-none"
                :aria-label="reveal ? 'Masquer le mot de passe' : 'Afficher le mot de passe'" :aria-pressed="reveal.toString()" aria-controls="{{ $id }}">
                <span x-show="! reveal">@icon('eye', 'outline', 'size-5')</span>
                <span x-show="reveal" x-cloak>@icon('eye-slash', 'outline', 'size-5')</span>
            </button>
        @elseif ($confirms)
            <span x-show="matches" x-cloak x-transition.scale.origin.center class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3.5 text-success" aria-hidden="true">
                @icon('check-circle', 'solid', 'size-5')
            </span>
        @elseif ($showValid)
            <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3.5 text-success" aria-hidden="true">
                @icon('check-circle', 'solid', 'size-5')
            </span>
        @endif
    </div>

    @if ($confirms)
        <p x-show="matches" x-cloak class="text-xs font-medium text-success" aria-live="polite">Les mots de passe correspondent.</p>
    @endif

    @if ($strength)
        {{-- Jauge de force (4 segments) + critères cochés en direct --}}
        <div id="{{ $id }}-strength" class="space-y-2 pt-1" aria-live="polite">
            <div class="grid grid-cols-4 gap-1.5" aria-hidden="true">
                @foreach ([1, 2, 3, 4] as $level)
                    <span class="h-1.5 overflow-hidden rounded-full bg-slate-200">
                        <span class="block h-full origin-left rounded-full transition-transform duration-300 ease-out"
                            :class="[score >= {{ $level }} ? 'scale-x-100' : 'scale-x-0', ['bg-slate-200', 'bg-danger', 'bg-orange-500', 'bg-warning', 'bg-success'][score]]"></span>
                    </span>
                @endforeach
            </div>
            <p class="sr-only" x-text="value ? 'Force du mot de passe : ' + ['', 'faible', 'moyenne', 'bonne', 'excellente'][score] : ''"></p>
            <ul class="flex flex-wrap gap-x-4 gap-y-1 text-xs">
                @foreach (['length' => '8 caractères min.', 'upper' => 'Une majuscule', 'digit' => 'Un chiffre'] as $check => $text)
                    <li class="flex items-center gap-1.5 transition-colors" :class="checks.{{ $check }} ? 'text-success font-semibold' : 'text-muted'">
                        <span class="flex size-4 items-center justify-center rounded-full border transition-colors"
                            :class="checks.{{ $check }} ? 'border-success bg-success text-white' : 'border-slate-300'" aria-hidden="true">
                            <svg x-show="checks.{{ $check }}" x-cloak viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" class="size-2.5"><path d="m3.5 8.5 3 3 6-7" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        </span>
                        {{ $text }}
                        <span class="sr-only" x-text="checks.{{ $check }} ? '(validé)' : '(manquant)'"></span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($error)
        <p id="{{ $id }}-error" class="flex items-start gap-1.5 text-sm text-danger">
            @icon('exclamation-circle', 'mini', 'mt-0.5 size-4 shrink-0')
            <span>{{ $error }}</span>
        </p>
    @elseif ($hint)
        <p id="{{ $id }}-hint" class="text-xs text-muted">{{ $hint }}</p>
    @endif
</div>
