<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>{{ $title ?? 'LaraPaper' }}</title>

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
<link
    rel="stylesheet"
    href="{{ asset('css/highlight/github-light.css') }}"
    data-highlight-theme
    data-light-href="{{ asset('css/highlight/github-light.css') }}"
    data-dark-href="{{ asset('css/highlight/github-dark.css') }}"
/>
