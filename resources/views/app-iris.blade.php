<!DOCTYPE html>
<html class="h-full" lang="{{ str_replace('_', '-', app()->getLocale()) }}"{!! \App\Helpers\WebsiteLanguage::isRightToLeft() ? ' dir="rtl"' : '' !!}>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script>
        try {
            const hasLoginCookie = document.cookie.split(';').some(c => c.trim().split('=')[0] === 'iris_vua')
            if (hasLoginCookie || JSON.parse(localStorage.getItem('iris') || '{}').is_logged_in) {
                document.documentElement.classList.add('iris-logged-in')
            }
            if (hasLoginCookie && window.innerWidth >= 1280 && localStorage.getItem('rightbasket') === 'true') {
                const lastVisit = JSON.parse(localStorage.getItem('iris') || '{}')
                const basketCount = lastVisit.is_logged_in ? lastVisit.iris_variables?.cart_count : lastVisit.last_cart_count
                if (!(typeof basketCount === 'number' && basketCount <= 0)) {
                    document.documentElement.classList.add('iris-side-reserved')
                }
            }
        } catch (e) {}
    </script>
    <meta name="app-release" content="{{ config('sentry.release') }}">
    @unless(str_contains(app(\Inertia\Ssr\SsrState::class)->setPage($page)->dispatch()?->head ?? '', '<title'))
    <title data-inertia>{{ $browserTitle ?? config('app.name') }}</title>
    @endunless


    <link rel="preconnect" href="https://fonts.googleapis.com" crossorigin>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://media.aiku.io">
@php
    $irisPublishedLayout = request()->input('website')?->published_layout ?? [];
    $irisSiteFontCss = Arr::get($irisPublishedLayout, 'theme.container.properties.text.fontFamily');
    preg_match("/'([^']+)'/", (string) $irisSiteFontCss, $irisFontMatch);
    $irisSiteFont = $irisFontMatch[1] ?? null;

    /*
     * Website furniture (topbar, announcements, header, menu) can set per-block fonts in
     * inline styles independent of the theme font (awgifts.pl: theme unset, announcement
     * uses Raleway); those render above the fold on every page so they are critical too.
     */
    preg_match_all(
        "/(?:font-family:|fontFamily[\"']?\s*[:=])\s*\\\\?[\"']*\\\\?[\"']?([A-Za-z][A-Za-z ]+)/",
        json_encode($irisPublishedLayout),
        $irisFurnitureFontMatches
    );
    $irisFurnitureFonts = array_unique(array_map('trim', $irisFurnitureFontMatches[1] ?? []));
    $irisFontPreloads = [
        'Inter'     => [
            'https://fonts.gstatic.com/s/inter/v20/UcCO3FwrK3iLTeHuS_nVMrMxCp50SjIw2boKoduKmMEVuLyfAZ9hiJ-Ck-8.woff2',
            'https://fonts.gstatic.com/s/inter/v20/UcCO3FwrK3iLTeHuS_nVMrMxCp50SjIw2boKoduKmMEVuLyfAZFhiJ-Ck-_seA.woff2',
        ],
        'Raleway'   => [
            'https://fonts.gstatic.com/s/raleway/v37/1Ptug8zYS_SKggPNyC0IT4ttDfA.woff2',
            'https://fonts.gstatic.com/s/raleway/v37/1Ptug8zYS_SKggPNyCMIT4ttDfCmxA.woff2',
        ],
        'Quicksand' => [
            'https://fonts.gstatic.com/s/quicksand/v37/6xK-dSZaM9iE8KbpRA_LJ3z8mH9BOJvgkP8o58a-wjw3UD0.woff2',
            'https://fonts.gstatic.com/s/quicksand/v37/6xK-dSZaM9iE8KbpRA_LJ3z8mH9BOJvgkP8o58i-wjw3UD2uFw.woff2',
        ],
    ];
    $irisCriticalFamilies = collect(['Inter', $irisSiteFont])->merge($irisFurnitureFonts)->filter()->unique();
    $irisPreloadFontUrls = $irisCriticalFamilies->flatMap(fn ($f) => $irisFontPreloads[$f] ?? [])->unique()->all();

    /*
     * Only Inter + the website's own font may block rendering; the other editor-pickable
     * families (decorative, used by some CMS text blocks) load after first paint so they
     * never sit on the LCP critical request chain.
     */
    $irisCss2Specs = [
        'Comfortaa'        => 'Comfortaa',
        'Inter'            => 'Inter',
        'Laila'            => 'Laila',
        'Lobster'          => 'Lobster',
        'Playfair'         => 'Playfair',
        'Playfair Display' => 'Playfair+Display',
        'Port Lligat Slab' => 'Port+Lligat+Slab',
        'Quicksand'        => 'Quicksand',
        'Yatra One'        => 'Yatra+One',
        'Raleway'          => 'Raleway:wght@200;400;500;700;900',
    ];
    $irisCriticalFontSpecs = $irisCriticalFamilies->map(fn ($f) => $irisCss2Specs[$f] ?? null)->filter()->unique()->values();
    $irisDeferredFontSpecs = collect($irisCss2Specs)->values()->unique()->diff($irisCriticalFontSpecs)->values();
    $irisCss2Url = fn ($specs) => 'https://fonts.googleapis.com/css2?family='.$specs->implode('&family=').'&display=swap';
@endphp
    @foreach($irisPreloadFontUrls as $irisFontUrl)
        <link rel="preload" as="font" type="font/woff2" href="{{ $irisFontUrl }}" crossorigin>
    @endforeach
    <link rel="stylesheet" href="{{ $irisCss2Url($irisCriticalFontSpecs) }}">
    <link rel="stylesheet" href="{{ $irisCss2Url($irisDeferredFontSpecs) }}" media="print" onload="this.media='all'">
    <noscript>
        <link rel="stylesheet" href="{{ $irisCss2Url($irisDeferredFontSpecs) }}">
    </noscript>


    @if(request()->input('favicons'))
        <link rel="icon" type="image/png" sizes="16x16" href="{{ request()->input('favicons')['16']}}">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ request()->input('favicons')['32'] }}">
        <link rel="icon" type="image/png" sizes="48x48" href="{{ request()->input('favicons')['48'] }}">
        <link rel="apple-touch-icon" sizes="180x180" href="{{ request()->input('favicons')['180'] }}">
    @endif


    @if (config('app.env', 'production') === 'staging')
        <meta name="robots" content="noindex">
    @endif

    <!-- Scripts -->
    <!-- SSR: add Tailwind -->
@if(\App\Helpers\WebsiteLanguage::isRightToLeft() && (!Vite::useHotFile('iris.hot')->isRunningHot() || is_file(public_path('iris/manifest.json'))))
@include('partials.rtl-stylesheets', [
    'buildDirectory' => 'iris',
    'stylesheets' => ['resources/css/app.css'],
    'entryPoints' => ['resources/js/app-iris.js'],
])
@else
    <link rel="stylesheet"
          href="{{ Vite::useHotFile('iris.hot')->useBuildDirectory('iris')->asset('resources/css/app.css') }}">

    {{ Vite::useHotFile('iris.hot')->useBuildDirectory('iris')->withEntryPoints(['resources/js/app-iris.js']) }}
@endif
@php
    /*
     * The app blocks its mount on the active locale chunk so nothing is ever painted in the
     * untranslated source language; preloading it here keeps that chunk off the critical
     * request chain instead of waiting for the entry bundle to request it.
     */
    $irisManifestPath = public_path('iris/manifest.json');
    $irisLangChunk = is_file($irisManifestPath)
        ? Cache::remember(
            'iris:lang-chunk:'.app()->getLocale().':'.filemtime($irisManifestPath),
            now()->addDay(),
            function () use ($irisManifestPath) {
                $manifest = json_decode(file_get_contents($irisManifestPath), true) ?? [];
                $locale = app()->getLocale();

                return $manifest['lang/'.$locale.'.json']['file']
                    ?? $manifest['lang/'.str_replace('_', '-', $locale).'.json']['file']
                    ?? '';
            }
        )
        : '';
@endphp
    @if($irisLangChunk)
        <link rel="modulepreload" as="script" href="{{ asset('iris/'.$irisLangChunk) }}">
    @endif
    @inertiaHead

    @include('partials.consent-mode-defaults')

    <!-- Third parties (GTM) deferred to first interaction or shortly after load -->
    <script>
        (function () {
            window.gtmDataLayer = window.gtmDataLayer || [];
            window.gtag = function () { window.gtmDataLayer.push(arguments); };
            var fired = false;
            var events = ["pointerup", "keyup", "scroll"];
            var gtmId = '{{ Arr::get(request()->input("website")?->settings, "google_tag_id", "") }}';
            var gatewayLoadedGtm = gtmId !== "" && (window.google_tags_first_party || []).indexOf(gtmId) > -1;
            if (gatewayLoadedGtm) {
                window.dataLayer = window.gtmDataLayer = window.dataLayer || [];
            }
            var startTags = function () {
                @if(request()->input('website') && Arr::get(request()->input('website')->settings, 'google_tag_id', ''))
                (function (w, d, s, l, i) {
                    w[l] = w[l] || [];
                    w[l].push({ "gtm.start": new Date().getTime(), event: "gtm.js" });
                    if (gatewayLoadedGtm) return;
                    var j = d.createElement(s), dl = l != "dataLayer" ? "&l=" + l : "";
                    j.async = true;
                    j.src = "{{ Arr::get(request()->input('website')->settings, 'google_tag_gateway_path') ?: 'https://www.googletagmanager.com' }}/gtm.js?id=" + i + dl;
                    d.head.appendChild(j);
                })(window, document, "script", "gtmDataLayer", '{{ Arr::get(request()->input("website")->settings, "google_tag_id", "") }}');
                @endif
            };
            var loadThirdParties = function (interaction) {
                if (fired) return;
                fired = true;
                events.forEach(function (e) { window.removeEventListener(e, loadThirdParties, { passive: true }); });

                if (interaction) {
                    requestAnimationFrame(function () { setTimeout(startTags, 0); });
                } else {
                    startTags();
                }
            };

            events.forEach(function (e) { window.addEventListener(e, loadThirdParties, { once: true, passive: true }); });
            if (document.readyState === "complete") {
                setTimeout(loadThirdParties, 3500);
            } else {
                window.addEventListener("load", function () { setTimeout(loadThirdParties, 3500); }, { once: true });
            }
        })();
    </script>

    <style>
        html.iris-side-reserved body {
            padding-inline-end: min(92vw, 400px);
        }

        #jsd-widget {
            min-width: 370px !important;
            max-width: 370px !important;
            margin-bottom: 44px !important;
            margin-right: 22px !important;
        }
    </style>
</head>
<body class="font-sans antialiased h-full">

@if(request()->input('website') && Arr::get(request()->input('website')->settings, 'google_tag_id', ''))
    <!-- Google Tag Manager (noscript) -->
    <noscript>
        <iframe
            src="https://www.googletagmanager.com/ns.html?id={{ Arr::get(request()->input('website')->settings, 'google_tag_id', '') }}"
            height="0" width="0" style="display:none;visibility:hidden" title="google_tag"></iframe>
    </noscript>
    <!-- End Google Tag Manager (noscript) -->
@endif


@inertia
</body>

@php
    $lbIrisConfig = [
        'chatEnabled' => (bool) Arr::get(request()->input('website')?->settings ?? [], 'enable_chat', false),
    ];
@endphp
<script>
    window.lbIrisConfig = {{ \Illuminate\Support\Js::from($lbIrisConfig) }};
</script>

</html>