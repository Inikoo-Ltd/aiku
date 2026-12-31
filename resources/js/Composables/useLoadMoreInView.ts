import { onBeforeUnmount, watch } from "vue"
import type { Ref } from "vue"
import type { AnyFn } from "@vueuse/core"

type PageLinks = { next?: string | null } | null | undefined

export const useLoadMoreInView = (
    marker: Ref<HTMLElement | null>,
    links: Ref<PageLinks>,
    loadNext: AnyFn
) => {
    let observer: IntersectionObserver | null = null

    const stop = () => {
        observer?.disconnect()
        observer = null
    }

    watch([marker, links], ([element, currentLinks]) => {
        stop()

        const nextUrl = currentLinks?.next
        if (!element || !nextUrl) {
            return
        }

        observer = new IntersectionObserver((entries) => {
            if (entries.at(-1)?.isIntersecting) {
                loadNext(nextUrl)
            }
        })
        observer.observe(element)
    }, { flush: "post", immediate: true })

    onBeforeUnmount(stop)
}
