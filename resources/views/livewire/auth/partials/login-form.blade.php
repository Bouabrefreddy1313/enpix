{{--
    Formulaire de connexion (page /login et modal de connexion rapide).
    Variables : $model (nom du Form Object : "form" ou "login"), $submit (méthode), $ids (préfixe des id),
                $autofocus (bool, facultatif).
--}}
@php
    $autofocus ??= false;
@endphp

<form wire:submit="{{ $submit }}" class="auth-stagger space-y-4" novalidate>
    <x-auth.alert :message="$errors->first($model.'.general')" />
    <x-auth.alert :message="session('status')" type="success" />

    <x-auth.field
        :name="$model.'.identifier'"
        :id="$ids.'-identifier'"
        label="E-mail ou numéro de téléphone"
        icon="envelope"
        type="text"
        wire:model="{{ $model }}.identifier"
        autocomplete="username"
        autocapitalize="none"
        spellcheck="false"
        placeholder="vous@exemple.com ou 07 00 00 00 00"
        required
        :autofocus="$autofocus"
    />

    <x-auth.field
        :name="$model.'.password'"
        :id="$ids.'-password'"
        label="Mot de passe"
        icon="lock-closed"
        type="password"
        wire:model="{{ $model }}.password"
        autocomplete="current-password"
        placeholder="Votre mot de passe"
        required
    />

    <div class="flex items-center justify-between gap-3">
        <label for="{{ $ids }}-remember" class="flex min-h-11 cursor-pointer items-center gap-2.5 text-sm text-navy select-none">
            <input id="{{ $ids }}-remember" type="checkbox" wire:model="{{ $model }}.remember"
                class="form-checkbox size-5 rounded-md border-line bg-page text-primary transition focus:ring-4 focus:ring-primary/15 focus:ring-offset-0">
            Se souvenir de moi
        </label>

        <a href="{{ route('password.request') }}" wire:navigate class="rounded-md text-sm font-semibold text-primary hover:text-primary-hover hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
            Mot de passe oublié ?
        </a>
    </div>

    <x-auth.submit :target="$submit" loading="Connexion…">Se connecter</x-auth.submit>
</form>
