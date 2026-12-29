<!DOCTYPE html>
@php
    $appearance = auth('web')->check() && ! preg_match('#^(Web/Preview|Auth/|Chat/StaffMeeting|SupplyChain/Supplier(PortalLogin|Share)|SysAdmin/(Login|Requires2FA|ResetUserPassword))#', $page['component'] ?? '') ? auth('web')->user()->appearance() : null;
    $isRightToLeft = \App\Helpers\WebsiteLanguage::isRightToLeft();
    $usesTheBuild = ! Vite::useHotFile('grp.hot')->isRunningHot();
    $nightStylesheets = $usesTheBuild && ! $isRightToLeft && \App\Helpers\NightStylesheets::wanted($appearance, request()->header('cookie'));
@endphp
<html class="h-full text-[12px] lg:text-[16px]" lang="{{ str_replace('_', '-', app()->getLocale()) }}"{!! \App\Helpers\WebsiteLanguage::isRightToLeft() ? ' dir="rtl"' : '' !!}@if($appearance) data-appearance="{{ $appearance }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="theme-color" content="#f9fafb">
    @if($appearance)
        <script>(function(){var r=document.documentElement,a=r.dataset.appearance,m=window.matchMedia('(prefers-color-scheme: dark)').matches,c='{{ \App\Helpers\NightStylesheets::DEVICE_COOKIE }}='+(m?'dark':'light');if(document.cookie.indexOf(c)<0){document.cookie=c+';path=/;max-age=31536000;samesite=lax';}if(a==='dark'||(a==='system'&&m)){r.classList.add('dark');var t=document.querySelector('meta[name="theme-color"]');if(t){t.setAttribute('content','#202328');}}})();</script>
    @endif
    <title data-inertia>{{ $socialMeta['title'] ?? config('app.name', 'Aiku') }}</title>
    @isset($socialMeta)
        <meta name="description" content="{{ $socialMeta['description'] }}">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ $socialMeta['site_name'] }}">
        <meta property="og:title" content="{{ $socialMeta['title'] }}">
        <meta property="og:description" content="{{ $socialMeta['description'] }}">
        <meta property="og:url" content="{{ $socialMeta['url'] }}">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $socialMeta['title'] }}">
        <meta name="twitter:description" content="{{ $socialMeta['description'] }}">
        @if ($socialMeta['image'])
            <meta property="og:image" content="{{ $socialMeta['image'] }}">
            <meta property="og:image:width" content="1200">
            <meta property="og:image:height" content="630">
            <meta property="og:image:alt" content="{{ $socialMeta['image_alt'] ?? $socialMeta['site_name'] }}">
            <meta name="twitter:image" content="{{ $socialMeta['image'] }}">
        @endif
    @endisset

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="preconnect" href="https://app-rsrc.getbee.io">
    <link href="https://fonts.bunny.net/css?family=fira-sans:100,200,300,400,500,600,700,800,900|inter:100,200,300,400,500,600,700,800,900|lato:400,400i,700,700i,900&display=swap" rel="stylesheet" />
    <link rel="preload" as="style"
          href="https://fonts.googleapis.com/css2?family=Comfortaa&family=Laila&family=Lobster&family=Playfair+Display&family=Playfair&family=Port+Lligat+Slab&family=Quicksand&family=Yatra+One&family=Raleway:wght@200;400;500;700;900&display=swap"
          onload="this.onload=null;this.rel='stylesheet'">


    @if (!empty($socialMeta['icon']))
        <link rel="icon" type="image/png" href="{{ $socialMeta['icon'] }}">
        <link rel="apple-touch-icon" href="{{ $socialMeta['icon'] }}">
    @elseif (config('app.env') === 'local')
        <link rel="icon" href="{{ url('favicon_local.svg?v=3') }}" type="image/svg+xml">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ url('favicon_local-32.png?v=3') }}">
        <link rel="apple-touch-icon" sizes="180x180" href="{{ url('favicon_local-180.png?v=3') }}">
    @elseif (config('app.env') === 'staging')
        <link rel="icon" href="{{ url('favicon_staging.svg?v=3') }}" type="image/svg+xml">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ url('favicon_staging-32.png?v=3') }}">
        <link rel="apple-touch-icon" sizes="180x180" href="{{ url('favicon_staging-180.png?v=3') }}">
    @else
        <link rel="icon" href="{{ url('favicon.svg?v=3') }}" type="image/svg+xml">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ url('favicon-32.png?v=3') }}">
        <link rel="apple-touch-icon" sizes="180x180" href="{{ url('favicon-180.png?v=3') }}">
    @endif

    @empty($socialMeta)
        <link rel="manifest" href="{{ url('grp.webmanifest') }}">
    @endempty

    @if (config('app.env') === 'staging')
        <!-- == -->
        <meta name="robots" content="noindex">
    @endif

    @if (\App\Actions\UI\Grp\ShowGrpRoutesScript::isServed())
        <script src="{{ route('grp.routes_script', ['v' => \App\Actions\UI\Grp\ShowGrpRoutesScript::version()]) }}"></script>
    @else
        @routes('grp')
    @endif
@if($isRightToLeft && ($usesTheBuild || is_file(public_path('grp/manifest.json'))))
@include('partials.rtl-stylesheets', [
    'buildDirectory' => 'grp',
    'entryPoints' => ['resources/js/app-grp.js'],
])
@elseif($nightStylesheets)
    {{-- A copy of the Vite helper, as for right to left: the shared one would announce the light stylesheets in the Link header. --}}
    {!! \App\Helpers\NightStylesheets::tags((clone app(\Illuminate\Foundation\Vite::class))->useHotFile(public_path('grp/dark-pages-use-the-build'))->useBuildDirectory('grp')->withEntryPoints(['resources/js/app-grp.js'])->toHtml()) !!}
@else
    {{Vite::useHotFile('grp.hot')->useBuildDirectory('grp')->withEntryPoints(['resources/js/app-grp.js'])}}
    @if($appearance === 'system' && $usesTheBuild && ! $isRightToLeft)
        {{-- A dark device the server has not seen yet: its stylesheets are put in place before the first paint. --}}
        <script>(function(){if(!document.documentElement.classList.contains('dark')){return;}[].slice.call(document.querySelectorAll('link[rel="stylesheet"][href*="/grp/assets/"]')).forEach(function(l){document.write('<link rel="stylesheet" href="'+l.href.replace(/\.css$/,'.night.css')+'">');l.parentNode.removeChild(l);});})();</script>
    @endif
@endif
    @inertiaHead


</head>
<body class="font-sans antialiased h-full text-slate-700">
@inertia
<script>
    window.component = {
        php: @json(str_replace('\\', '/', Route::currentRouteAction())),
        vue: ''
    }
</script>
</body>
</html>
