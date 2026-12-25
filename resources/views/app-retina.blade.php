<!DOCTYPE html>
<html class="h-full"  lang="{{ str_replace('_', '-', app()->getLocale()) }}"{!! \App\Helpers\WebsiteLanguage::isRightToLeft() ? ' dir="rtl"' : '' !!}>
    <head>


        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title data-inertia></title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=fira-sans:100,200,300,400,500,600,700,800,900|inter:100,200,300,400,500,600,700,800,900|raleway:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Favicon -->
        @if(request()->input('website'))
        @cache('iris-favicon-'.request()->input('website')->id, 3600)
            <link rel="icon" type="image/png" sizes="16x16" href="{{ request()->input('website')->faviconSources(16, 16)['original'] ?? url('favicons/iris-favicon-16x16.png') }}">
            <link rel="icon" type="image/png" sizes="32x32" href="{{ request()->input('website')->faviconSources(32, 32)['original'] ?? url('favicons/iris-favicon-32x32.png') }}">
            <link rel="icon" type="image/png" sizes="48x48" href="{{ request()->input('website')->faviconSources(48, 48)['original'] ?? url('favicons/iris-favicon-48x48.png') }}">
            <link rel="apple-touch-icon" sizes="180x180" href="{{ request()->input('website')->faviconSources(180, 180)['original'] ?? url('favicons/iris-favicon-180x180.png') }}">
        @endcache
        @endif

        @if (config('app.env', 'production') === 'staging')
        <!-- == -->
        <meta name="robots" content="noindex">
        @endif

        <!-- Scripts -->
        @routes('retina')
@if(\App\Helpers\WebsiteLanguage::isRightToLeft() && (!Vite::useHotFile('retina.hot')->isRunningHot() || is_file(public_path('retina/manifest.json'))))
@include('partials.rtl-stylesheets', [
    'buildDirectory' => 'retina',
    'entryPoints' => ['resources/js/app-retina.js'],
])
@else
        {{Vite::useHotFile('retina.hot')->useBuildDirectory('retina')->withEntryPoints(['resources/js/app-retina.js'])}}
@endif
        @inertiaHead

        @include('partials.consent-mode-defaults')

        @if(request()->input('website') && Arr::get(request()->input('website')->settings, 'google_tag_id', ''))
            <!-- Google Tag Manager -->
            <script>
                (function (w, d, s, l, i) {
                    var gatewayLoadedGtm = (w.google_tags_first_party || []).indexOf(i) > -1;
                    if (gatewayLoadedGtm) {
                        w.dataLayer = w[l] = w.dataLayer || [];
                    }
                    w[l] = w[l] || [];
                    w[l].push({ "gtm.start": new Date().getTime(), event: "gtm.js" });
                    if (gatewayLoadedGtm) return;
                    var f = d.getElementsByTagName(s)[0],
                        j = d.createElement(s), dl = l != "dataLayer" ? "&l=" + l : "";
                    j.async = true;
                    j.src = "{{ Arr::get(request()->input('website')->settings, 'google_tag_gateway_path') ?: 'https://www.googletagmanager.com' }}/gtm.js?id=" + i + dl;
                    f.parentNode.insertBefore(j, f);
                })(window, document, "script", "gtmDataLayer", '{{ Arr::get(request()->input("website")->settings, "google_tag_id", "") }}');
            </script>
            <!-- End Google Tag Manager -->
        @endif


        <!-- Jira -->
        @if(request()->input('website') && Arr::get(request()->input('website')->settings, 'jira_help_desk_widget', ''))
            <script data-jsd-embedded data-key="{{Arr::get(request()->input('website')->settings, 'jira_help_desk_widget', '')}}" data-base-url="https://jsd-widget.atlassian.com" src="https://jsd-widget.atlassian.com/assets/embed.js"></script>
            <style>
                #jsd-widget {
                    min-width: 370px !important;
                    max-width: 370px !important;
                    margin-bottom: 44px !important;
                    margin-right: 22px !important;
                }
            </style>
        @endif
        
    </head>
    <body class="font-sans antialiased h-full text-slate-700">
        @if(request()->input('website') && Arr::get(request()->input('website')->settings, 'google_tag_id', ''))
            <!-- Google Tag Manager (noscript) -->
            <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ Arr::get(request()->input('website')->settings, 'google_tag_id', '') }}"
            height="0" width="0" style="display:none;visibility:hidden" title="google_tag"></iframe></noscript>
            <!-- End Google Tag Manager (noscript) -->
        @endif
        
        @inertia

        <script>
            window.component = {
                php: @json(str_replace('\\', '/', Route::currentRouteAction())),
                vue: ''
            }
        </script>
    </body>
</html>
