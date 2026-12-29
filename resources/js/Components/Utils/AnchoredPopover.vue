<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-28 20:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { onBeforeUnmount, ref } from "vue"
import { arrow, autoUpdate, computePosition, flip, hide as hideWithTarget, offset, shift, type ComputePositionReturn, type Placement } from "@floating-ui/dom"
import { anchorOf, type Anchor } from "../../Composables/floatingAnchor"
import { focusEdge } from "@/Composables/focusEdge"
import { isLayerOpenedFrom, isPressOutside, openLayers, popoverZIndex, triggerOf, POPOVER_BASE_Z_INDEX } from "@/Composables/popoverLayers"

interface SectionPassThrough { class?: unknown, style?: unknown, [listener: string]: unknown }
type VirtualTarget = Pick<Anchor, "getBoundingClientRect" | "contextElement">
interface OpeningEvent { currentTarget?: EventTarget | null, target?: EventTarget | null }

defineOptions({ inheritAttrs: false })

const props = withDefaults(defineProps<{
    dismissable?: boolean
    closeOnEscape?: boolean
    placement?: Placement
    boundary?: string
    pt?: { root?: SectionPassThrough, content?: SectionPassThrough }
}>(), {
    dismissable: true,
    closeOnEscape: true,
    placement: "bottom-start",
})

const emit = defineEmits<{
    show: []
    hide: []
}>()

const VIEWPORT_GUTTER = 8
const ARROW_GAP = 10

const visible = ref(false)
const isRendered = ref(false)
const container = ref<HTMLElement | null>(null)
const content = ref<HTMLElement | null>(null)
const arrowElement = ref<HTMLElement | null>(null)
const zIndex = ref(POPOVER_BASE_Z_INDEX)

let anchor: Anchor | null = null
let trigger: Element | null = null
let layersBelow: Element[] = []
let wasTargetInView = false
let stopFollowing: (() => void) | null = null

const isShown = (element?: Element): boolean => (element?.getClientRects().length ?? 0) > 0

const anchorOfVirtual = ({ contextElement, getBoundingClientRect }: VirtualTarget): Anchor => {
    let lastBox = getBoundingClientRect()

    return {
        element: null,
        contextElement,
        getBoundingClientRect: () => {
            if (isShown(contextElement)) {
                lastBox = getBoundingClientRect()
            }
            return lastBox
        },
    }
}

const isVirtualTarget = (target: EventTarget | VirtualTarget | null | undefined): target is VirtualTarget =>
    !!target && "getBoundingClientRect" in target && !(target instanceof Element)

const toElement = (target: unknown): HTMLElement | null => target instanceof HTMLElement ? target : null

const fitHeight = (panel: HTMLElement) => {
    if (!content.value) {
        return
    }
    const naturalHeight = "tall" in panel.dataset ? content.value.scrollHeight : content.value.offsetHeight
    panel.toggleAttribute("data-tall", naturalHeight > window.innerHeight - 2 * VIEWPORT_GUTTER)
}

const computeBeside = (target: Anchor, panel: HTMLElement, arrowBox: HTMLElement) => {
    const boundary = props.boundary ? target.contextElement?.closest(props.boundary) : null
    const room = boundary?.clientWidth ?? document.documentElement.clientWidth
    fitHeight(panel)
    panel.style.setProperty("--popover-room", `${room - 2 * VIEWPORT_GUTTER}px`)

    return computePosition(target, panel, {
        strategy: "fixed",
        placement: props.placement,
        middleware: [
            offset(ARROW_GAP),
            flip({ padding: VIEWPORT_GUTTER, crossAxis: false }),
            shift({ padding: VIEWPORT_GUTTER, ...(boundary ? { boundary } : {}) }),
            arrow({ element: arrowBox, padding: 12 }),
            hideWithTarget(),
        ],
    })
}

const hasScrolledAway = (isTargetInView: boolean): boolean => {
    const hasLeft = wasTargetInView && !isTargetInView && isShown(anchor?.contextElement)
    wasTargetInView ||= isTargetInView

    return hasLeft
}

const applyPosition = (panel: HTMLElement, arrowBox: HTMLElement, { x, y, placement, middlewareData }: ComputePositionReturn) => {
    const lowestTop = window.innerHeight - VIEWPORT_GUTTER - panel.offsetHeight
    const top = Math.max(VIEWPORT_GUTTER, Math.min(y, lowestTop))
    Object.assign(panel.style, { left: `${x}px`, top: `${top}px`, right: "auto" })
    panel.dataset.side = placement.startsWith("top") ? "top" : "bottom"
    arrowBox.style.left = `${middlewareData.arrow?.x ?? 0}px`
    arrowBox.hidden = Math.abs(top - y) > 1
}

const place = async () => {
    const panel = container.value
    const arrowBox = arrowElement.value
    if (!panel || !arrowBox || !anchor) {
        return
    }
    const position = await computeBeside(anchor, panel, arrowBox)
    if (!visible.value || container.value !== panel) {
        return
    }
    if (hasScrolledAway(!position.middlewareData.hide?.referenceHidden)) {
        hide()
        return
    }
    applyPosition(panel, arrowBox, position)
}

const onPress = (event: PointerEvent) => {
    const pressed = event.target
    if (!props.dismissable || !container.value || !(pressed instanceof Element) || trigger?.contains(pressed)) {
        return
    }
    if (isPressOutside(container.value, pressed, layersBelow)) {
        hide()
    }
}

const onKeydown = (event: KeyboardEvent) => {
    if (event.key !== "Escape" || event.isComposing || !props.closeOnEscape || !visible.value || !container.value || isLayerOpenedFrom(container.value, layersBelow)) {
        return
    }
    event.preventDefault()
    event.stopPropagation()
    if (container.value.contains(document.activeElement)) {
        anchor?.element?.focus({ preventScroll: true })
    }
    hide()
}

const onGuardFocus = (event: FocusEvent, edgeFromOutside: "first" | "last") => {
    const panel = container.value
    if (!panel) {
        return
    }
    const isLeaving = event.relatedTarget instanceof Element && panel.contains(event.relatedTarget)
    const oppositeEdge = edgeFromOutside === "first" ? "last" : "first"
    focusEdge(panel, isLeaving ? oppositeEdge : edgeFromOutside)
}

const stopListening = () => {
    stopFollowing?.()
    stopFollowing = null
    document.removeEventListener("pointerdown", onPress, true)
    document.removeEventListener("keydown", onKeydown, true)
}

const startListening = () => {
    stopListening()
    if (!container.value || !anchor) {
        return
    }
    wasTargetInView = false
    zIndex.value = popoverZIndex(anchor.contextElement)
    stopFollowing = autoUpdate(anchor, container.value, place)
    document.addEventListener("pointerdown", onPress, true)
    document.addEventListener("keydown", onKeydown, true)
}

const onEnter = () => {
    layersBelow = openLayers().filter((layer) => layer !== container.value)
    startListening()
    container.value?.querySelector<HTMLElement>("[autofocus]")?.focus({ preventScroll: true })
    emit("show")
}

const onLeave = () => {
    stopListening()
    emit("hide")
}

const onAfterLeave = () => {
    if (!visible.value) {
        isRendered.value = false
    }
}

const show = (event?: OpeningEvent | null, target?: EventTarget | VirtualTarget | null) => {
    trigger = toElement(triggerOf(event, target))
    const requested = target ?? event?.currentTarget ?? event?.target
    anchor = isVirtualTarget(requested) ? anchorOfVirtual(requested) : anchorOf(requested)

    if (visible.value) {
        startListening()
        return
    }
    isRendered.value = true
    visible.value = true
}

const hide = () => {
    visible.value = false
}

const toggle = (event?: OpeningEvent | null, target?: EventTarget | VirtualTarget | null) => {
    if (visible.value) {
        hide()
        return
    }
    show(event, target)
}

onBeforeUnmount(stopListening)

defineExpose({ show, hide, toggle, visible, container })
</script>

<template>
    <Teleport v-if="isRendered" to="body">
        <Transition name="aiku-popover" appear @enter="onEnter" @leave="onLeave" @after-leave="onAfterLeave">
            <div v-if="visible" ref="container" role="dialog" data-overlay="popover" class="aiku-popover" v-bind="{ ...pt?.root, ...$attrs }"
                :class="pt?.root?.class" :style="[pt?.root?.style as any, { zIndex }]">
                <div ref="arrowElement" class="aiku-popover-arrow" />
                <span data-focus-guard tabindex="0" aria-hidden="true" class="aiku-popover-focus-guard" @focus="onGuardFocus($event, 'first')" />
                <div style="display: contents">
                    <slot v-if="$slots.container" name="container" :closeCallback="hide" />
                    <div v-else ref="content" class="aiku-popover-content" v-bind="pt?.content">
                        <slot />
                    </div>
                </div>
                <span data-focus-guard tabindex="0" aria-hidden="true" class="aiku-popover-focus-guard" @focus="onGuardFocus($event, 'last')" />
            </div>
        </Transition>
    </Teleport>
</template>

<style>
:where(.aiku-popover) {
    width: max-content;
    max-width: var(--popover-room, calc(100vw - 1rem));
}

.aiku-popover {
    position: fixed;
    top: 0;
    left: 0;
    border: 1px solid var(--tone-line, #e2e8f0);
    border-radius: 0.375rem;
    background: var(--tone-canvas, #ffffff);
    color: var(--tone-ink-body, #334155);
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1);
}

.aiku-popover-content {
    position: relative;
    padding: 0.75rem;
    border-radius: inherit;
}

.aiku-popover[data-tall] > div > .aiku-popover-content {
    max-height: calc(100vh - 1rem);
    overflow-y: auto;
}

.aiku-popover-arrow {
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

.aiku-popover[data-side="top"] > .aiku-popover-arrow {
    top: auto;
    bottom: -6px;
    transform: rotate(225deg);
}

.aiku-popover-focus-guard {
    position: fixed;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
    outline: none;
}

.aiku-popover-enter-active,
.aiku-popover-leave-active {
    transition: opacity 120ms ease;
}

.aiku-popover-enter-from,
.aiku-popover-leave-to {
    opacity: 0;
}
</style>
