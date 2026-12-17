{{--
    Formulaire d'inscription (page /register et modal de connexion rapide).
    Variables : $form (App\Livewire\Forms\RegisterForm), $model (nom du Form Object : "form" ou "register"),
                $submit (méthode), $ids (préfixe des id), $cta (texte du bouton, facultatif).
    Validation en direct à la sortie de chaque champ (wire:model.blur → RegisterForm::validateField).
--}}
@php
    $cta ??= 'Créer mon compte';
    $valid = fn (string $field) => ($form->checked[$field] ?? false) && filled($form->{$field});
@endphp

<form wire:submit="{{ $submit }}" class="auth-stagger space-y-4" novalidate>
    <x-auth.alert :message="$errors->first($model.'.general')" />

    {{-- Honeypot : invisible pour les humains, rempli par les robots --}}
    <div class="absolute -left-[9999px] h-px w-px overflow-hidden" aria-hidden="true">
        <label for="{{ $ids }}-website">Site web</label>
        <input type="text" id="{{ $ids }}-website" wire:model="{{ $model }}.website" tabindex="-1" autocomplete="off">
    </div>

    <x-auth.field
        :name="$model.'.name'"
        :id="$ids.'-name'"
        label="Nom complet"
        icon="user"
        wire:model.blur="{{ $model }}.name"
        :valid="$valid('name')"
        autocomplete="name"
        autocapitalize="words"
        placeholder="Ex. Aya Kouamé"
        required
    />

    <x-auth.field
        :name="$model.'.phone'"
        :id="$ids.'-phone'"
        label="Téléphone"
        prefix="🇨🇮 +225"
        type="tel"
        phone
        wire:model.blur="{{ $model }}.phone"
        :valid="$valid('phone')"
        inputmode="tel"
        autocomplete="tel-national"
        maxlength="14"
        placeholder="07 00 00 00 00"
        hint="Mobile à 10 chiffres (01, 05 ou 07) : pour organiser vos visites."
        required
    />

    <x-auth.field
        :name="$model.'.email'"
        :id="$ids.'-email'"
        label="E-mail"
        icon="envelope"
        type="email"
        wire:model.blur="{{ $model }}.email"
        :valid="$valid('email')"
        inputmode="email"
        autocomplete="email"
        autocapitalize="none"
        spellcheck="false"
        placeholder="vous@exemple.com"
        required
    />

    <x-auth.field
        :name="$model.'.password'"
        :id="$ids.'-password'"
        label="Mot de passe"
        icon="lock-closed"
        type="password"
        strength
        wire:model.blur="{{ $model }}.password"
        autocomplete="new-password"
        placeholder="8 caractères minimum"
        required
    />

    <x-auth.field
        :name="$model.'.password_confirmation'"
        :id="$ids.'-password-confirmation'"
        label="Confirmer le mot de passe"
        icon="lock-closed"
        type="password"
        :confirms="$ids.'-password'"
        wire:model.blur="{{ $model }}.password_confirmation"
        autocomplete="new-password"
        placeholder="Retapez le mot de passe"
        required
    />

    <div class="space-y-1.5">
        <label for="{{ $ids }}-terms" class="flex cursor-pointer items-start gap-3 text-sm leading-relaxed text-navy">
            <input id="{{ $ids }}-terms" type="checkbox" wire:model.live="{{ $model }}.terms" required
                @if ($errors->has($model.'.terms')) aria-invalid="true" aria-describedby="{{ $ids }}-terms-error" @endif
                @class([
                    'form-checkbox mt-0.5 size-5 shrink-0 rounded-md bg-page text-primary transition focus:ring-4 focus:ring-primary/15 focus:ring-offset-0',
                    'border-danger' => $errors->has($model.'.terms'),
                    'border-line' => ! $errors->has($model.'.terms'),
                ])>
            <span>
                J'accepte les <a href="{{ route('legal.terms') }}" target="_blank" class="font-semibold text-primary underline-offset-2 hover:underline">conditions d'utilisation</a>
                et la <a href="{{ route('legal.privacy') }}" target="_blank" class="font-semibold text-primary underline-offset-2 hover:underline">politique de confidentialité</a>.
            </span>
        </label>
        @error($model.'.terms')
            <p id="{{ $ids }}-terms-error" class="pl-8 text-sm text-danger">{{ $message }}</p>
        @enderror
    </div>

    <x-auth.submit :target="$submit" loading="Création du compte…">{{ $cta }}</x-auth.submit>
</form>
