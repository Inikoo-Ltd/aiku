<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-28 16:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { onBeforeUnmount, ref, useId, watch } from "vue"
import { arrow, autoUpdate, computePosition, flip, offset, shift } from "@floating-ui/dom"
import { FocusTrap } from "@headlessui/vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faExclamationTriangle } from "@fal"
import ConfirmationButtons from "@/Components/Utils/ConfirmationButtons.vue"
import { useConfirmationHost } from "@/Composables/useConfirm"
import { anchorOf, type Anchor } from "../../Composables/floatingAnchor"
import { popupZIndexAbove } from "@/Composables/overlayLayers"

library.add(faExclamationTriangle)

defineOptions({ inheritAttrs: false })

const props = defineProps<{
    group?: string
}>()

const messageId = useId()
const host = useConfirmationHost("popup", () => props.group)
const { options, isVisible } = host

const panel = ref<HTMLElement | null>(null)
const arrowElement = ref<HTMLElement | null>(null)
const zIndex = ref(0)
const hasOpened = ref(false)

let anchor: Anchor | null = null
let stopFollowing: (() => void) | null = null

const focusTrapFeatures = FocusTrap.features.InitialFocus | FocusTrap.features.TabLock

const initialFocus = {
    get $el() {
        return panel.value?.querySelector<HTMLElement>("[autofocus]") ?? null
    },
}

const focusableArea = () => [document.body]

const place = async () => {
    const panelBox = panel.value
    const arrowBox = arrowElement.value
    if (!panelBox || !arrowBox || !anchor) {
        return
    }
    const { x, y, placement, middlewareData } = await computePosition(anchor, panelBox, {
        strategy: "fixed",
        placement: "bottom-start",
        middleware: [offset(10), flip({ padding: 8, crossAxis: false }), shift({ padding: 8 }), arrow({ element: arrowBox, padding: 12 })],
    })
    if (panel.value !== panelBox) {
        return
    }
    Object.assign(panelBox.style, { left: `${x}px`, top: `${y}px`, right: "auto" })
    arrowBox.style.left = `${middlewareData.arrow?.x ?? 20}px`
    panelBox.dataset.side = placement.startsWith("top") ? "top" : "bottom"
}

const returnFocus = () => {
    if (panel.value?.contains(document.activeElement)) {
        anchor?.element?.focus({ preventScroll: true })
    }
}

const accept = () => {
    returnFocus()
    host.accept()
}

const reject = () => {
    returnFocus()
    host.reject()
}

const keepClickInside = (event: MouseEvent) => {
    event.stopPropagation()
}

const onPress = (event: PointerEvent) => {
    const pressed = event.target as Node
    if (!panel.value?.contains(pressed) && !anchor?.element?.contains(pressed)) {
        host.dismiss()
    }
}

const onKeydown = (event: KeyboardEvent) => {
    if (event.key !== "Escape" || event.isComposing) {
        return
    }
    event.preventDefault()
    event.stopPropagation()
    returnFocus()
    host.dismiss()
}

const stopListening = () => {
    stopFollowing?.()
    stopFollowing = null
    document.removeEventListener("pointerdown", onPress, true)
    document.removeEventListener("keydown", onKeydown, true)
}

const startListening = () => {
    stopListening()
    if (!panel.value || !anchor) {
        return
    }
    panel.value.addEventListener("click", keepClickInside)
    zIndex.value = popupZIndexAbove(anchor.element, panel.value)
    stopFollowing = autoUpdate(anchor, panel.value, place)
    document.addEventListener("pointerdown", onPress, true)
    document.addEventListener("keydown", onKeydown, true)
}

watch(options, ({ target }) => {
    hasOpened.value = true
    anchor = anchorOf(target ?? document.activeElement)
    if (isVisible.value) {
        startListening()
    }
}, { flush: "sync" })

onBeforeUnmount(stopListening)
</script>

<template>
    <Teleport v-if="hasOpened" to="body">
        <Transition name="aiku-confirm-popup" appear @enter="startListening" @leave="stopListening">
            <div v-if="isVisible" ref="panel" role="alertdialog" data-overlay="popover" class="aiku-confirm-popup" v-bind="$attrs" :style="{ zIndex }"
                :aria-describedby="$slots.container ? undefined : messageId">
                <div ref="arrowElement" class="aiku-confirm-popup-arrow" />
                <FocusTrap as="div" class="relative" :features="focusTrapFeatures" :initial-focus="(initialFocus as any)"
                    :containers="focusableArea">
                    <slot v-if="$slots.container" name="container" :message="options" :acceptCallback="accept" :rejectCallback="reject" />
                    <div v-else class="aiku-confirm-popup-question">
                        <div :id="messageId" class="flex items-center gap-4">
                            <slot name="message" :message="options">
                                <slot name="icon">
                                    <FontAwesomeIcon v-if="options.icon" :icon="options.icon" class="text-xl text-amber-500" fixed-width aria-hidden="true" />
                                </slot>
                                <span class="min-w-0 break-words">{{ options.message }}</span>
                            </slot>
                        </div>
                        <ConfirmationButtons class="mt-3" size="xs" :options="options" @accept="accept" @reject="reject" />
                    </div>
                </FocusTrap>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.aiku-confirm-popup {
    position: fixed;
    top: 0;
    left: 0;
    max-width: calc(100vw - 1rem);
    border: 1px solid var(--tone-line, #e2e8f0);
    border-radius: 0.375rem;
    background: var(--tone-canvas, #ffffff);
    color: var(--tone-ink-body, #334155);
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1);
}

.aiku-confirm-popup-question {
    max-width: 24rem;
    padding: 0.75rem;
}

.aiku-confirm-popup-arrow {
    position: absolute;
    top: -6px;
    width: 10px;
    height: 10px;
    border: 1px solid var(--tone-line, #e2e8f0);
    border-right: 0;
    border-bottom: 0;
    background: inherit;
    transform: rotate(45deg);
}

.aiku-confirm-popup[data-side="top"] .aiku-confirm-popup-arrow {
    top: auto;
    bottom: -6px;
    transform: rotate(225deg);
}

.aiku-confirm-popup-enter-active,
.aiku-confirm-popup-leave-active {
    transition: opacity 120ms ease;
}

.aiku-confirm-popup-enter-from,
.aiku-confirm-popup-leave-to {
    opacity: 0;
}
</style>
