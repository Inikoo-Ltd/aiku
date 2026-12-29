{{--
    Right-to-left languages (INI-790). The build writes a mirrored twin beside every stylesheet (x.css -> x.rtl.css,
    rtlStylesheetTwins in vite.app-plugins.mjs). Only a right-to-left page loads the twins: its own links are rewritten
    here, and the script does the same for the stylesheets the app adds later, when it loads a page's code.
    Hot reload has no twins, so with a dev server running a right-to-left page still comes from the last build.
--}}
<script>
    (function () {
        var href = Object.getOwnPropertyDescriptor(HTMLLinkElement.prototype, 'href');
        var builtStylesheet = /\/{{ $buildDirectory }}\/assets\/[^?#]+\.css$/;
        Object.defineProperty(HTMLLinkElement.prototype, 'href', {
            configurable: true,
            enumerable: true,
            get: href.get,
            set: function (url) {
                url = String(url);
                href.set.call(this, builtStylesheet.test(url) && !/\.rtl\.css$/.test(url) ? url.replace(/\.css$/, '.rtl.css') : url);
            }
        });
    })();
</script>
<style>
    /* Icons that point along the line point the other way. Tailwind turns and moves on the icon are kept; an icon FontAwesome itself turns or flips is left alone. */
    svg:is([data-icon="chevron-left"], [data-icon="chevron-right"], [data-icon="chevrons-left"], [data-icon="chevrons-right"], [data-icon="chevron-double-left"], [data-icon="chevron-double-right"], [data-icon="angle-left"], [data-icon="angle-right"], [data-icon="angles-left"], [data-icon="angles-right"], [data-icon="angle-double-left"], [data-icon="angle-double-right"], [data-icon="arrow-left"], [data-icon="arrow-right"], [data-icon="arrow-alt-left"], [data-icon="arrow-alt-right"], [data-icon="long-arrow-left"], [data-icon="long-arrow-right"], [data-icon="long-arrow-alt-left"], [data-icon="long-arrow-alt-right"], [data-icon="caret-left"], [data-icon="caret-right"], [data-icon="arrow-circle-left"], [data-icon="arrow-circle-right"], [data-icon="circle-arrow-left"], [data-icon="circle-arrow-right"], [data-icon="chevron-circle-left"], [data-icon="chevron-circle-right"], [data-icon="circle-chevron-left"], [data-icon="circle-chevron-right"], [data-icon="arrow-square-left"], [data-icon="arrow-square-right"], [data-icon="square-arrow-left"], [data-icon="square-arrow-right"], [data-icon="chevron-square-left"], [data-icon="chevron-square-right"], [data-icon="square-chevron-left"], [data-icon="square-chevron-right"], [data-icon="caret-square-left"], [data-icon="caret-square-right"], [data-icon="square-caret-left"], [data-icon="square-caret-right"], [data-icon="hand-point-left"], [data-icon="hand-point-right"], [data-icon="arrow-from-left"], [data-icon="arrow-from-right"], [data-icon="arrow-to-left"], [data-icon="arrow-to-right"], [data-icon="arrow-left-long"], [data-icon="arrow-right-long"], [data-icon="left-long"], [data-icon="right-long"], [data-icon="arrow-right-from-bracket"], [data-icon="arrow-right-to-bracket"], [data-icon="arrow-left-from-bracket"], [data-icon="arrow-left-to-bracket"], [data-icon="right-from-bracket"], [data-icon="right-to-bracket"], [data-icon="sign-in"], [data-icon="sign-out"], [data-icon="sign-in-alt"], [data-icon="sign-out-alt"], [data-icon="reply"], [data-icon="share"]):not([class*="fa-rotate"], [class*="fa-flip"], .fa-spin, .fa-pulse) {
        transform: translate(var(--tw-translate-x, 0), var(--tw-translate-y, 0)) rotate(var(--tw-rotate, 0)) skew(var(--tw-skew-x, 0)) skewY(var(--tw-skew-y, 0)) scaleX(calc(-1 * var(--tw-scale-x, 1))) scaleY(var(--tw-scale-y, 1));
    }
</style>
@php
    /*
     * A copy of the Vite helper: the shared one would also announce the left-to-right stylesheets in the Link header
     * (AddLinkHeadersForPreloadedAssets), and the browser would download files this page never uses.
     */
    $rtlVite = (clone app(\Illuminate\Foundation\Vite::class))->useHotFile(public_path($buildDirectory.'/right-to-left-pages-use-the-build'))->useBuildDirectory($buildDirectory);
    $rtlTags = collect($stylesheets ?? [])
        ->map(fn (string $stylesheet) => '<link rel="stylesheet" href="'.e($rtlVite->asset($stylesheet)).'">')
        ->implode('').$rtlVite->withEntryPoints($entryPoints)->toHtml();
@endphp
{!! preg_replace('/(?<!\.rtl)\.css"/', '.rtl.css"', $rtlTags) !!}
