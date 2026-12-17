<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>{{ $title ?? config('app.name') }}</title>

@include('partials.fonts')

@vite(['resources/css/flux.css', 'resources/js/app.js'])
@fluxAppearance
