import { computed, onMounted, onUnmounted, ref, watch, type Ref } from "vue"
import { router } from "@inertiajs/vue3"
import { useMediaQuery } from "@vueuse/core"

const PHONE_CLASS = "verba-phone"
const KEYBOARD_CLASS = "verba-keyboard"
const KEYBOARD_MIN_PX = 120
const COVER = ", viewport-fit=cover"

export const isVerbaPhoneSearchOpen = ref(false)

const isVerbaOpen = ref(false)

export const useIsVerbaPhone = () => {
    const isPhone = useMediaQuery("(max-width: 767px)")

    return computed(() => isPhone.value && isVerbaOpen.value)
}

const applyPhoneMode = (isVerba: boolean) => {
    document.documentElement.classList.toggle(PHONE_CLASS, isVerba)
    const viewport = document.querySelector<HTMLMetaElement>('meta[name="viewport"]')
    if (viewport) {
        const plain = viewport.content.replace(COVER, "")
        viewport.content = isVerba ? plain + COVER : plain
    }
}

const isTextField = (element: Element | null) => element instanceof HTMLElement && (element.isContentEditable || element.matches("input, textarea"))

const isPageLocked = () => !!document.querySelector("html.verba-phone .desk-palette") && window.matchMedia("(max-width: 767px)").matches

const fitToScreen = () => {
    const viewport = window.visualViewport
    const root = document.documentElement
    const isLocked = isPageLocked()
    const isZoomed = !!viewport && viewport.scale > 1.01
    const isKeyboardOpen = !!viewport && isLocked && !isZoomed && isTextField(document.activeElement) && root.clientHeight - viewport.height > KEYBOARD_MIN_PX

    root.classList.toggle(KEYBOARD_CLASS, isKeyboardOpen)
    if (viewport && isKeyboardOpen) root.style.setProperty("--verba-height", `${Math.round(viewport.height)}px`)
    else root.style.removeProperty("--verba-height")
    if (isLocked && !isZoomed && (window.scrollY || viewport?.offsetTop)) window.scrollTo(0, 0)
}

let fitTimer: ReturnType<typeof setTimeout> | null = null
const fitAfterFocus = () => {
    if (fitTimer) clearTimeout(fitTimer)
    fitTimer = setTimeout(fitToScreen, 100)
}

const openFromNotification = (event: MessageEvent) => {
    if (event.data?.type !== "aiku-open-notification" || typeof event.data.url !== "string") return
    const url = new URL(event.data.url, window.location.origin)
    if (url.origin !== window.location.origin) return
    event.ports[0]?.postMessage("opened")
    router.visit(url.pathname + url.search + url.hash)
}

export function useVerbaPhone(isVerba: Ref<boolean>) {
    const serviceWorker = "serviceWorker" in navigator ? navigator.serviceWorker : null

    watch(isVerba, (isOn) => {
        isVerbaOpen.value = isOn
        applyPhoneMode(isOn)
        fitAfterFocus()
        if (!isOn) isVerbaPhoneSearchOpen.value = false
    }, { immediate: true })
    onMounted(() => {
        window.visualViewport?.addEventListener("resize", fitToScreen)
        window.visualViewport?.addEventListener("scroll", fitToScreen)
        document.addEventListener("focusout", fitAfterFocus)
        serviceWorker?.addEventListener("message", openFromNotification)
        serviceWorker?.startMessages()
    })
    onUnmounted(() => {
        window.visualViewport?.removeEventListener("resize", fitToScreen)
        window.visualViewport?.removeEventListener("scroll", fitToScreen)
        document.removeEventListener("focusout", fitAfterFocus)
        if (fitTimer) clearTimeout(fitTimer)
        document.documentElement.classList.remove(KEYBOARD_CLASS)
        document.documentElement.style.removeProperty("--verba-height")
        serviceWorker?.removeEventListener("message", openFromNotification)
        isVerbaOpen.value = false
        applyPhoneMode(false)
    })
}
