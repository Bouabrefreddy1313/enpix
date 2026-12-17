{{-- Squelette générique (#[Lazy]) : bloc gris animé de la hauteur indiquée --}}
<div class="{{ $class ?? '' }}" aria-busy="true" aria-label="Chargement…">
    <div class="skeleton {{ $height ?? 'h-64' }} w-full rounded-2xl"></div>
</div>
