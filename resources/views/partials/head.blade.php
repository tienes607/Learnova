<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta name="csrf-token" content="{{ csrf_token() }}" />

@if ($learnova ?? false)
    <title>{{ filled($title ?? null) ? $title.' — Learnova' : 'Learnova' }}</title>

    @include('partials.learnova-fonts')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
@else
    <title>{{ $title ?? 'Laravel' }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fluxAppearance
@endif
