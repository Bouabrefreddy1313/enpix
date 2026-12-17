@php $thumb = $property->coverUrl('thumb'); @endphp

<div class="{{ $size }} overflow-hidden rounded-xl bg-primary-light">
    @if ($thumb)
        <img width="400" height="300" src="{{ $thumb }}" alt="" loading="lazy" decoding="async" class="size-full object-cover">
    @else
        <div class="flex size-full items-center justify-center text-primary/50">
            @icon('photo', 'outline', 'size-6')
        </div>
    @endif
</div>
