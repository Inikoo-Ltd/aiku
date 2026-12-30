/*
 * Author: Yudhistira Arya Rajasa Wijaya
 * Created on: 2026-12-29
 * Github: https://github.com/YudhistiraA
 * Copyright: 2026
 */

import { computed, onBeforeUnmount, ref, type Ref } from "vue"
import { autoUpdate, computePosition, flip, hide as hideWhenDetached, offset, shift, size as fitHeight } from "@floating-ui/dom"
import { visibleFloatingLayers, zIndexAbove } from "@/Composables/overlayLayers"

interface FloatingListOptions {
    anchor: Ref<HTMLElement | null>
    overlay: Ref<HTMLElement | null>
    appendTo: () => string | HTMLElement | undefined
    onOutsidePress: () => void
}

export const useFloatingList = ({ anchor, overlay, appendTo, onOutsidePress }: FloatingListOptions) => {
    const zIndex = ref(0)
    const position = ref<{ left: string, top: string, minWidth: string, visibility?: "hidden" }>({ left: "0px", top: "0px", minWidth: "0px" })
    let stopFollowing: (() => void) | null = null

    const isInline = () => appendTo() === "self"

    const place = async () => {
        const anchorElement = anchor.value
        if (!anchorElement || !overlay.value) {
            return
        }
        const { x, y, middlewareData } = await computePosition(anchorElement, overlay.value, {
            placement: "bottom-start",
            strategy: isInline() ? "absolute" : "fixed",
            middleware: [
                offset(2),
                flip({ padding: 8 }),
                shift({ padding: 8 }),
                fitHeight({
                    padding: 8,
                    apply: ({ availableHeight }) => {
                        if (overlay.value) {
                            overlay.value.style.maxHeight = `${Math.max(availableHeight, 120)}px`
                        }
                    },
                }),
                hideWhenDetached(),
            ],
        })
        if (!anchorElement.isConnected) {
            return
        }
        position.value = {
            left: `${x}px`,
            top: `${y}px`,
            minWidth: `${anchorElement.offsetWidth}px`,
            visibility: middlewareData.hide?.referenceHidden ? "hidden" : undefined,
        }
    }

    const onPointerDown = (event: PointerEvent) => {
        const path = event.composedPath()
        if (!path.includes(anchor.value as EventTarget) && !path.includes(overlay.value as EventTarget)) {
            onOutsidePress()
        }
    }

    const raise = () => {
        zIndex.value = zIndexAbove(visibleFloatingLayers()) + 1
    }

    const follow = () => {
        if (!anchor.value || !overlay.value) {
            return
        }
        stopFollowing = autoUpdate(anchor.value, overlay.value, place)
        document.addEventListener("pointerdown", onPointerDown, true)
    }

    const release = () => {
        stopFollowing?.()
        stopFollowing = null
        document.removeEventListener("pointerdown", onPointerDown, true)
    }

    onBeforeUnmount(release)

    const overlayStyle = computed(() => ({
        zIndex: zIndex.value,
        left: position.value.left,
        top: position.value.top,
        minWidth: position.value.minWidth,
        visibility: position.value.visibility,
    }))

    const teleportTarget = computed(() => (isInline() ? "body" : appendTo() ?? "body"))

    const positionClass = computed(() => (isInline() ? "absolute" : "fixed"))

    return { zIndex, overlayStyle, teleportTarget, positionClass, isInline, raise, follow, release, place }
}
