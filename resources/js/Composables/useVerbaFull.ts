import { onUnmounted, watchEffect, type Ref } from "vue"
import { useLocalStorage } from "@vueuse/core"

const FULL_CLASS = "verba-full"

export const isVerbaFull = useLocalStorage("verba-full", false)

export function useVerbaFull(isVerba: Ref<boolean>) {
    watchEffect(() => document.documentElement.classList.toggle(FULL_CLASS, isVerba.value && isVerbaFull.value))
    onUnmounted(() => document.documentElement.classList.remove(FULL_CLASS))
}
