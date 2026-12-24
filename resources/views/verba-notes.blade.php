<!DOCTYPE html>
<html class="h-full" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex">
    <title>{{ __('My notes') }}</title>
    <link rel="icon" href="{{ config('app.env') === 'local' ? '/favicon_local.svg?v=3' : (config('app.env') === 'staging' ? '/favicon_staging.svg?v=3' : '/favicon.svg?v=3') }}" type="image/svg+xml">
    {{ Vite::useHotFile('grp.hot')->useBuildDirectory('grp')->withEntryPoints(['resources/js/VerbaNotes/app-notes.ts']) }}
</head>
<body class="h-full font-sans antialiased">
    <div id="notes" class="h-full"></div>
    <script type="application/json" id="notes-data">@json($data)</script>
</body>
</html>
