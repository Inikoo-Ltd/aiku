/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 20 Mar 2023 08:26:41 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

import { router, usePage } from "@inertiajs/vue3"
import { ref, watch } from "vue"
import type { Ref } from "vue"

/**
 * A tab change is a partial visit, and Laravel leaves deferredProps out of a partial response, so
 * Inertia never goes and gets them: a prop the tab needs but does not own, such as the real user speed
 * report of the webpage performance tab, has to be asked for once the tab itself has arrived.
 * A tab whose own prop is deferred, such as a slow Sales analysis, opens at once with only the
 * tabs and shows its placeholder while the prop is fetched.
 */
export const useTabChange = (tabSlug: string, currentTab: Ref<string>, deferredProps: string[] = [], alsoReload: string[] = []) => {
    if (tabSlug === currentTab.value) {
        return
    }

    const currentUrl = new URL(window.location.href)
    const isTabChanged = currentUrl.searchParams.get('tab') !== tabSlug

    // Section: remove other parameter if ?tab= has changed
    let targetUrl: string
    if (isTabChanged) {
        // The list a page was opened from (an artefact's previous / next) and the organisation picked on an agent's page stay with it across tabs
        const kept = new URLSearchParams({ tab: tabSlug })
        for (const key of ['list', 'list_query', 'organisation']) {
            const value = currentUrl.searchParams.get(key)
            if (value !== null) {
                kept.set(key, value)
            }
        }
        targetUrl = `${currentUrl.pathname}?${kept.toString()}`
    } else {
        currentUrl.searchParams.set('tab', tabSlug)
        targetUrl = `${currentUrl.pathname}?${currentUrl.searchParams.toString()}`
    }

    router.get(
        targetUrl,
        {},
        {
            only: deferredProps.includes(tabSlug) ? ['tabs'] : [tabSlug, ...alsoReload],  // Only reload the props with dynamic name tabSlug (i.e props.showcase, props.menu)
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => {
                currentTab.value = tabSlug;

                if (deferredProps.length) {
                    router.reload({ only: deferredProps })
                }
            },
            onError: (e) => {
                // console.log('eeerr', e)
            }
        }
    )

    // Advantage: reload 1 props (faster, example load: 826 B)
    // router.reload(
    //     {
    //         data: { tab: tabSlug },  // Sent to url parameter (?tab=showcase, ?tab=menu)
    //         only: [tabSlug],  // Only reload the props with dynamic name tabSlug (i.e props.showcase, props.menu)
    //         onSuccess: () => {
    //             currentTab.value = tabSlug;
    //         },
    //         onError: (e) => {
    //             // console.log('eeerr', e)
    //         }
    //     }
    // )

    // Advantage: clear query on change tab, backward-forward browser will open correct tab
    // Disadvantage: reload 2 props (a little bit slower, example load: 993 B)
    // router.visit(route(route().v().name, {...route().routeParams, tab: tabSlug}),
    //     {
    //         only: [tabSlug, 'tabs'],  // Only reload the props with dynamic name tabSlug (i.e props.showcase, props.menu)
    //         onError: (e) => {
    //             // console.log('eeerr', e)
    //         }
    //     }
    // )
}

/**
 * useTabChange does a partial visit, so props.tabs.current keeps the value of the
 * first load: the tab has to be read from the page url or going back in the browser
 * restores the stale one.
 */
export const useCurrentTab = (fallback: string): Ref<string> => {
    const tabOf = (url: string) => new URLSearchParams(url.split('?')[1] ?? '').get('tab')

    const page = usePage()
    const currentTab = ref(tabOf(page.url) ?? fallback)

    watch(() => usePage().url, (url) => {
        currentTab.value = tabOf(url) ?? fallback
    })

    return currentTab
}
