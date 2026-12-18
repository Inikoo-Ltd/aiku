import { onUnmounted, watch, type Ref } from "vue"

export function useStickToBottom(container: Ref<HTMLElement | null>, { threshold = 80, startPinned = true } = {}) {
    let pinned = startPinned
    let resizes: ResizeObserver | null = null
    let changes: MutationObserver | null = null

    const isNearBottom = () => {
        const element = container.value
        return !element || element.scrollHeight - element.scrollTop - element.clientHeight < threshold
    }

    const scrollToBottom = () => {
        const element = container.value
        if (element) element.scrollTo({ top: element.scrollHeight, behavior: "instant" })
    }

    const follow = () => {
        if (pinned) scrollToBottom()
    }

    let lastScrollTop = 0

    const onScroll = () => {
        const element = container.value
        if (!element) return
        const movedUp = element.scrollTop < lastScrollTop
        const distanceFromBottom = element.scrollHeight - element.scrollTop - element.clientHeight
        lastScrollTop = element.scrollTop
        pinned = movedUp && distanceFromBottom > 2 ? false : isNearBottom()
    }

    let attached: HTMLElement | null = null

    const detach = () => {
        const element = attached
        attached = null
        resizes?.disconnect()
        changes?.disconnect()
        element?.removeEventListener("scroll", onScroll)
        element?.removeEventListener("load", follow, true)
    }

    watch(container, (element) => {
        detach()
        if (!element) return
        attached = element
        lastScrollTop = element.scrollTop
        resizes ??= new ResizeObserver(follow)
        changes ??= new MutationObserver(follow)
        resizes.observe(element)
        changes.observe(element, { childList: true, subtree: true, characterData: true })
        element.addEventListener("scroll", onScroll, { passive: true })
        element.addEventListener("load", follow, true)
        follow()
    }, { immediate: true, flush: "post" })

    onUnmounted(detach)

    return {
        isPinned: () => pinned,
        isNearBottom,
        scrollToBottom,
        pin: () => {
            pinned = true
            scrollToBottom()
        },
        unpin: () => (pinned = false),
    }
}
