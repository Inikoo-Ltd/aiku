<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-28 13:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { computed, inject, onBeforeUnmount, onMounted, ref, useId, useSlots, watch } from "vue"
import { FocusTrap } from "@headlessui/vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCompress, faExpand, faTimes } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { lockPageScroll, unlockPageScroll } from "@/Composables/pageScrollLock"
import { offsetInsideViewport, sectionAttributes, widthAtViewport, type DialogPassThrough, type DialogPosition } from "@/Composables/dialogLayout"
import {
    DIALOG_BASE_Z_INDEX,
    isInsideHeadlessModal,
    isLayerOpenAbove,
    isTopDialog,
    pushDialog,
    removeDialog,
    useIsTopModalDialog,
    visibleFloatingLayers,
    zIndexAbove,
} from "@/Composables/overlayLayers"

defineOptions({ inheritAttrs: false })

const props = withDefaults(defineProps<{
    visible?: boolean
    header?: string | null
    modal?: boolean
    closable?: boolean
    closeOnEscape?: boolean
    dismissableMask?: boolean
    showHeader?: boolean
    draggable?: boolean
    maximizable?: boolean
    position?: DialogPosition
    breakpoints?: Record<string, string>
    contentClass?: unknown
    contentStyle?: unknown
    pt?: DialogPassThrough
}>(), {
    visible: false,
    modal: true,
    closable: true,
    closeOnEscape: true,
    dismissableMask: false,
    showHeader: true,
    draggable: true,
    maximizable: false,
    position: "center",
})

const emit = defineEmits<{
    "update:visible": [visible: boolean]
    show: []
    hide: []
}>()

const slots = useSlots()
const hasLargeHeader = inject("largeDialogHeader", false)
const dialogId = useId()
const titleId = `${dialogId}-title`

const mask = ref<HTMLElement | null>(null)
const panel = ref<HTMLElement | null>(null)
const headerElement = ref<HTMLElement | null>(null)
const contentElement = ref<HTMLElement | null>(null)
const footerElement = ref<HTMLElement | null>(null)
const closeButton = ref<HTMLElement | null>(null)

const isRendered = ref(false)
const isMaximized = ref(false)
const hasTakenFocus = ref(false)
const zIndex = ref(DIALOG_BASE_Z_INDEX)
const viewportWidth = ref(0)
const offset = ref({ x: 0, y: 0 })

let openedFrom: HTMLElement | null = null
let layersBelow: Element[] = []
let isScrollLocked = false
let isPressStartedOnMask = false
let wasLayerAboveAtKeydown = false

const isTopModal = useIsTopModalDialog(dialogId)

const { InitialFocus, TabLock, None } = FocusTrap.features
const focusTrapFeatures = computed(() => {
    if (!props.modal) {
        return hasTakenFocus.value ? None : InitialFocus
    }
    if (!isTopModal.value) {
        return None
    }
    return TabLock | (hasTakenFocus.value ? None : InitialFocus)
})

const initialFocus = {
    get $el() {
        const alreadyFocused = document.activeElement
        if (alreadyFocused && alreadyFocused !== panel.value && panel.value?.contains(alreadyFocused)) {
            return alreadyFocused
        }
        return [footerElement, headerElement, contentElement]
            .map((section) => section.value?.querySelector<HTMLElement>("[autofocus]"))
            .find(Boolean) ?? closeButton.value ?? panel.value
    },
}

const focusMayGoAnywhereByClick = () => [document.body]

const panelStyle = computed(() => {
    const width = isMaximized.value ? null : widthAtViewport(props.breakpoints, viewportWidth.value)

    return [
        width ? { width: `${width} !important` } : {},
        offset.value.x || offset.value.y ? { left: `${offset.value.x}px`, top: `${offset.value.y}px` } : {},
    ]
})

const labelAttributes = computed(() => {
    if (!props.header) {
        return {}
    }
    return props.showHeader && !slots.header && !slots.container ? { "aria-labelledby": titleId } : { "aria-label": props.header }
})

const close = () => {
    emit("update:visible", false)
}

const onKeydownCapture = (event: KeyboardEvent) => {
    wasLayerAboveAtKeydown = event.key === "Escape" && mask.value !== null && isLayerOpenAbove(mask.value, event.target)
}

const mayCloseOnEscape = (event: KeyboardEvent) => props.closeOnEscape && !wasLayerAboveAtKeydown && !event.defaultPrevented && !event.isComposing

const onKeydown = (event: KeyboardEvent) => {
    if (event.key !== "Escape" || !isTopDialog(dialogId) || isInsideHeadlessModal(event.target)) {
        return
    }
    if (props.modal) {
        event.stopPropagation()
    }
    if (mayCloseOnEscape(event)) {
        event.preventDefault()
        close()
    }
}

const updateViewportWidth = () => {
    viewportWidth.value = window.innerWidth
}

const listenToPage = () => {
    document.addEventListener("keydown", onKeydownCapture, true)
    document.addEventListener("keydown", onKeydown)
    window.addEventListener("resize", updateViewportWidth)
}

const stopListeningToPage = () => {
    document.removeEventListener("keydown", onKeydownCapture, true)
    document.removeEventListener("keydown", onKeydown)
    window.removeEventListener("resize", updateViewportWidth)
}

const releaseScroll = () => {
    if (isScrollLocked) {
        isScrollLocked = false
        unlockPageScroll()
    }
}

const returnFocus = () => {
    const focused = document.activeElement
    const isFocusOurs = !focused || focused === document.body || mask.value?.contains(focused) === true
    if (isFocusOurs && openedFrom?.isConnected) {
        openedFrom.focus({ preventScroll: true })
    }
    openedFrom = null
}

const onEnter = () => {
    if (!mask.value) {
        return
    }
    layersBelow = visibleFloatingLayers().filter((layer) => !mask.value?.contains(layer))
    zIndex.value = zIndexAbove(layersBelow)
    pushDialog({ id: dialogId, isModal: props.modal, mask: mask.value })
    listenToPage()
    if (props.modal && !isScrollLocked) {
        isScrollLocked = true
        lockPageScroll()
    }
    emit("show")
}

const onAfterEnter = () => {
    hasTakenFocus.value = true
    layersBelow = layersBelow.filter((layer) => layer.isConnected && layer.getClientRects().length > 0)
    if (isTopDialog(dialogId)) {
        removeDialog(dialogId)
        zIndex.value = zIndexAbove(layersBelow)
        if (mask.value && props.visible) {
            pushDialog({ id: dialogId, isModal: props.modal, mask: mask.value })
        }
    }
}

const onLeave = () => {
    removeDialog(dialogId)
    stopListeningToPage()
    returnFocus()
    emit("hide")
}

const onAfterLeave = () => {
    if (props.visible) {
        return
    }
    releaseScroll()
    isRendered.value = false
    isMaximized.value = false
    offset.value = { x: 0, y: 0 }
}

const onMaskPress = (event: MouseEvent) => {
    isPressStartedOnMask = event.target === mask.value
}

const onMaskRelease = (event: MouseEvent) => {
    if (props.dismissableMask && props.modal && isPressStartedOnMask && event.target === mask.value) {
        close()
    }
    isPressStartedOnMask = false
}

const startDrag = (event: PointerEvent) => {
    if (!props.draggable || isMaximized.value || !panel.value || (event.target as Element).closest("button, a, input, select, textarea")) {
        return
    }
    event.preventDefault()
    const box = panel.value.getBoundingClientRect()
    const start = { ...offset.value }
    const viewport = { width: window.innerWidth, height: window.innerHeight }
    const drag = (move: PointerEvent) => {
        const moved = offsetInsideViewport({ x: move.clientX - event.clientX, y: move.clientY - event.clientY }, box, viewport)
        offset.value = { x: start.x + moved.x, y: start.y + moved.y }
    }
    const stop = () => {
        window.removeEventListener("pointermove", drag)
        window.removeEventListener("pointerup", stop)
        window.removeEventListener("pointercancel", stop)
    }
    window.addEventListener("pointermove", drag)
    window.addEventListener("pointerup", stop)
    window.addEventListener("pointercancel", stop)
}

const open = () => {
    openedFrom = document.activeElement instanceof HTMLElement ? document.activeElement : null
    hasTakenFocus.value = false
    updateViewportWidth()
    isRendered.value = true
}

onMounted(() => {
    if (props.visible) {
        open()
    }
    watch(() => props.visible, (isVisible) => {
        if (isVisible) {
            open()
        }
    })
})

onBeforeUnmount(() => {
    if (!isRendered.value) {
        return
    }
    removeDialog(dialogId)
    stopListeningToPage()
    releaseScroll()
    returnFocus()
})
</script>

<template>
    <Teleport v-if="isRendered" to="body">
        <div ref="mask" v-bind="sectionAttributes(pt?.mask)"
            :class="['aiku-dialog-mask', `aiku-dialog-mask-${position}`, { 'aiku-dialog-mask-modal': modal, 'aiku-dialog-mask-leaving': !visible }]"
            :style="{ zIndex }" data-overlay-mask @mousedown="onMaskPress" @mouseup="onMaskRelease">
            <Transition name="aiku-dialog" appear @enter="onEnter" @after-enter="onAfterEnter" @leave="onLeave" @after-leave="onAfterLeave">
                <div v-if="visible" ref="panel" role="dialog" data-overlay="dialog" tabindex="-1" :aria-modal="modal"
                    v-bind="{ ...labelAttributes, ...$attrs }"
                    :class="['aiku-dialog', sectionAttributes(pt?.root).class, { 'aiku-dialog-maximized': isMaximized, 'aiku-dialog-large': hasLargeHeader }]"
                    :style="[sectionAttributes(pt?.root).style as any, panelStyle]">
                    <FocusTrap as="div" style="display: contents" :features="focusTrapFeatures" :initial-focus="(initialFocus as any)" :containers="focusMayGoAnywhereByClick">
                        <slot v-if="$slots.container" name="container" :closeCallback="close" />
                        <template v-else>
                            <div v-if="showHeader" ref="headerElement" :class="['aiku-dialog-header', { 'aiku-dialog-header-draggable': draggable }, sectionAttributes(pt?.header).class]"
                                :style="sectionAttributes(pt?.header).style as any" @pointerdown="startDrag">
                                <slot name="header">
                                    <span v-if="header" :id="titleId" :class="['aiku-dialog-title', sectionAttributes(pt?.title).class]"
                                        :style="sectionAttributes(pt?.title).style as any">{{ header }}</span>
                                </slot>
                                <div v-if="maximizable || closable" class="aiku-dialog-actions">
                                    <button v-if="maximizable" type="button" class="aiku-dialog-action" :aria-label="isMaximized ? ctrans('Minimize') : ctrans('Maximize')"
                                        @click="isMaximized = !isMaximized">
                                        <FontAwesomeIcon :icon="isMaximized ? faCompress : faExpand" fixed-width aria-hidden="true" />
                                    </button>
                                    <button v-if="closable" ref="closeButton" type="button" class="aiku-dialog-action" :aria-label="ctrans('Close')" @click="close">
                                        <FontAwesomeIcon :icon="faTimes" fixed-width aria-hidden="true" />
                                    </button>
                                </div>
                            </div>
                            <div ref="contentElement" :class="['aiku-dialog-content', contentClass, sectionAttributes(pt?.content).class]"
                                :style="[contentStyle as any, sectionAttributes(pt?.content).style as any]">
                                <slot />
                            </div>
                            <div v-if="$slots.footer" ref="footerElement" :class="['aiku-dialog-footer', sectionAttributes(pt?.footer).class]"
                                :style="sectionAttributes(pt?.footer).style as any">
                                <slot name="footer" />
                            </div>
                        </template>
                    </FocusTrap>
                </div>
            </Transition>
        </div>
    </Teleport>
</template>

<style scoped>
.aiku-dialog-mask {
    position: fixed;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    pointer-events: none;
}

.aiku-dialog-mask-modal {
    pointer-events: auto;
    background: rgba(0, 0, 0, 0.4);
    animation: aiku-dialog-mask-enter 300ms;
}

.aiku-dialog-mask-leaving {
    background: transparent;
    transition: background 300ms;
}

.aiku-dialog-mask-top {
    align-items: flex-start;
}

.aiku-dialog-mask-bottom {
    align-items: flex-end;
}

.aiku-dialog-mask-left {
    justify-content: flex-start;
}

.aiku-dialog-mask-right {
    justify-content: flex-end;
}

.aiku-dialog {
    position: relative;
    display: flex;
    flex-direction: column;
    max-height: 90%;
    pointer-events: auto;
    outline: none;
    border: 1px solid var(--tone-line, #e2e8f0);
    border-radius: 0.75rem;
    background: var(--tone-canvas, #ffffff);
    color: var(--tone-ink-body, #334155);
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
    will-change: transform;
}

.aiku-dialog-mask:not(.aiku-dialog-mask-center) .aiku-dialog {
    margin: 1rem;
}

.aiku-dialog-maximized {
    width: 100vw !important;
    max-width: none !important;
    height: 100% !important;
    max-height: 100% !important;
    margin: 0 !important;
    border-radius: 0;
}

.aiku-dialog-header {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: space-between;
    padding: 1rem 1.25rem 0.5rem;
}

.aiku-dialog-header-draggable {
    cursor: move;
    touch-action: none;
    user-select: none;
}

.aiku-dialog-title {
    font-size: 0.875rem;
    font-weight: 600;
    color: var(--tone-ink-body, #374151);
}

.aiku-dialog-actions {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-inline-start: auto;
}

.aiku-dialog-action {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    width: 1.75rem;
    height: 1.75rem;
    border-radius: 9999px;
    font-size: 1.125rem;
    color: var(--tone-ink-faint, #9ca3af);
    outline: none;
    transition: background 200ms, color 200ms;
}

.aiku-dialog-action:hover,
.aiku-dialog-action:focus-visible {
    background: var(--tone-fill, #f3f4f6);
    color: var(--tone-ink-body, #374151);
}

.aiku-dialog-large .aiku-dialog-header {
    padding: 1.25rem;
}

.aiku-dialog-large .aiku-dialog-title {
    font-size: 1.25rem;
}

.aiku-dialog-large .aiku-dialog-action {
    width: 2.5rem;
    height: 2.5rem;
}

.aiku-dialog-content {
    flex-grow: 1;
    overflow-y: auto;
    padding: 0 1.25rem 1.25rem;
}

.aiku-dialog-footer {
    display: flex;
    flex-shrink: 0;
    justify-content: flex-end;
    gap: 0.5rem;
    padding: 0 1.25rem 1.25rem;
}

.aiku-dialog-enter-active {
    animation: aiku-dialog-enter 300ms cubic-bezier(0.19, 1, 0.22, 1);
}

.aiku-dialog-leave-active {
    animation: aiku-dialog-leave 300ms cubic-bezier(0.19, 1, 0.22, 1);
}

@keyframes aiku-dialog-enter {
    from {
        opacity: 0;
        transform: scale(0.93);
    }
}

@keyframes aiku-dialog-leave {
    to {
        opacity: 0;
        transform: scale(0.93);
    }
}

@keyframes aiku-dialog-mask-enter {
    from {
        background: transparent;
    }
}

@media (prefers-reduced-motion: reduce) {
    .aiku-dialog-mask-modal,
    .aiku-dialog-enter-active,
    .aiku-dialog-leave-active {
        animation-duration: 1ms;
    }
}
</style>
