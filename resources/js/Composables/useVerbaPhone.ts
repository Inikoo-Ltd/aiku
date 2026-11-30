import { computed, onMounted, onUnmounted, ref, watch, type Ref } from "vue"
import { router } from "@inertiajs/vue3"
import { useMediaQuery } from "@vueuse/core"

const PHONE_CLASS = "verba-phone"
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
        if (!isOn) isVerbaPhoneSearchOpen.value = false
    }, { immediate: true })
    onMounted(() => {
        serviceWorker?.addEventListener("message", openFromNotification)
        serviceWorker?.startMessages()
    })
    onUnmounted(() => {
        serviceWorker?.removeEventListener("message", openFromNotification)
        isVerbaOpen.value = false
        applyPhoneMode(false)
    })
}
