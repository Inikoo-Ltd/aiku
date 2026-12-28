<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-28 21:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useId } from "vue"
import { autoUpdate, computePosition, flip, hide as hideWithTarget, offset, shift } from "@floating-ui/dom"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { anchorOf, type Anchor } from "@/Composables/floatingAnchor"
import { openLayers, isPressOutside, popoverZIndex, POPOVER_BASE_Z_INDEX } from "@/Composables/popoverLayers"
import { isUsable, menuRows, rowStartingWith, stepRow, type MenuItem, type MenuRow } from "@/Composables/menuRows"

type OpeningEvent = Partial<Pick<MouseEvent, "currentTarget" | "target" | "clientX" | "clientY" | "preventDefault" | "stopPropagation">>

defineOptions({ inheritAttrs: false })

const props = defineProps<{
    model: MenuItem[]
    atPointer?: boolean
    submenus?: boolean
}>()

const VIEWPORT_GUTTER = 8
const TARGET_GAP = 2

const id = useId()
const visible = ref(false)
const isRendered = ref(false)
const container = ref<HTMLElement | null>(null)
const zIndex = ref(POPOVER_BASE_Z_INDEX)
const activeRow = ref(-1)
const activeSubmenuRow = ref(-1)
const openedRow = ref(-1)

const rows = computed(() => menuRows(props.model, props.submenus))
const submenuRows = computed(() => menuRows(rows.value[openedRow.value]?.item.items ?? []))
const panels = computed(() => [rows.value, ...(submenuRows.value.length ? [submenuRows.value] : [])])
const isInSubmenu = computed(() => activeSubmenuRow.value >= 0)

let anchor: Anchor | null = null
let trigger: HTMLElement | null = null
let focusedBefore: HTMLElement | null = null
let layersBelow: Element[] = []
let wasTargetInView = false
let stopFollowing: (() => void) | null = null

const rowId = (level: number, index: number) => `${id}-${level}-${index}`
const panelOf = (level: number) => container.value?.querySelector<HTMLElement>(`[data-level="${level}"]`) ?? null
const activeOf = (level: number) => level === 0 ? activeRow.value : activeSubmenuRow.value
const activeDescendant = computed(() => {
    if (isInSubmenu.value) {
        return rowId(1, activeSubmenuRow.value)
    }
    return activeRow.value >= 0 ? rowId(0, activeRow.value) : undefined
})

const toElement = (target: unknown): HTMLElement | null => target instanceof HTMLElement ? target : null

const anchorAtPointer = ({ clientX = 0, clientY = 0, target }: OpeningEvent): Anchor => ({
    element: null,
    contextElement: target instanceof Element ? target : undefined,
    getBoundingClientRect: () => new DOMRect(clientX, clientY, 0, 0),
})

const placeSubmenu = async () => {
    const panel = panelOf(1)
    const parent = document.getElementById(rowId(0, openedRow.value))
    if (!panel || !parent) {
        return
    }
    const { x, y } = await computePosition(parent, panel, {
        strategy: "fixed",
        placement: "right-start",
        middleware: [
            offset({ mainAxis: 4, crossAxis: -5 }),
            flip({ padding: VIEWPORT_GUTTER, crossAxis: false, fallbackPlacements: ["left-start", "bottom-start", "top-start"] }),
            shift({ padding: VIEWPORT_GUTTER }),
        ],
    })
    Object.assign(panel.style, { left: `${x}px`, top: `${y}px` })
}

const place = async () => {
    const panel = panelOf(0)
    if (!panel || !anchor) {
        return
    }
    panel.style.minWidth = `max(12.5rem, ${Math.min(anchor.getBoundingClientRect().width, window.innerWidth - 2 * VIEWPORT_GUTTER)}px)`

    const { x, y, middlewareData } = await computePosition(anchor, panel, {
        strategy: "fixed",
        placement: "bottom-start",
        middleware: [
            offset(props.atPointer ? 0 : TARGET_GAP),
            flip({ padding: VIEWPORT_GUTTER, crossAxis: false }),
            shift({ padding: VIEWPORT_GUTTER, crossAxis: true }),
            hideWithTarget(),
        ],
    })
    if (!visible.value || panelOf(0) !== panel) {
        return
    }

    const isTargetInView = !middlewareData.hide?.referenceHidden
    if (!props.atPointer && wasTargetInView && !isTargetInView && (anchor.contextElement?.getClientRects().length ?? 0) > 0) {
        hide()
        return
    }
    wasTargetInView ||= isTargetInView
    Object.assign(panel.style, { left: `${x}px`, top: `${y}px` })
    await placeSubmenu()
}

const giveFocusBack = () => {
    if (!container.value?.contains(document.activeElement)) {
        return
    }
    anchor?.element?.focus({ preventScroll: true })
    if (container.value.contains(document.activeElement)) {
        focusedBefore?.focus({ preventScroll: true })
    }
}

const openSubmenu = async (index: number, withKeyboard = false) => {
    openedRow.value = index
    activeSubmenuRow.value = withKeyboard ? stepRow(submenuRows.value, -1, 1) : -1
    await nextTick()
    await placeSubmenu()
}

const closeSubmenu = () => {
    openedRow.value = -1
    activeSubmenuRow.value = -1
}

const activate = (level: number, index: number) => {
    if (level === 0) {
        activeRow.value = index
        activeSubmenuRow.value = -1
    } else {
        activeSubmenuRow.value = index
    }
    nextTick(() => document.getElementById(rowId(level, index))?.scrollIntoView({ block: "nearest" }))
}

const choose = (level: number, index: number, originalEvent: Event, withKeyboard = false) => {
    const row = panels.value[level]?.[index]
    if (!visible.value || !isUsable(row)) {
        return
    }
    if (row.hasSubmenu) {
        activeRow.value = index
        openSubmenu(index, withKeyboard)
        return
    }
    giveFocusBack()
    hide()
    row.item.command?.({ originalEvent, item: row.item })
}

const onHover = (level: number, index: number, row: MenuRow) => {
    if (!isUsable(row) || activeOf(level) === index) {
        return
    }
    if (level === 1) {
        activeSubmenuRow.value = index
        return
    }
    activeRow.value = index
    activeSubmenuRow.value = -1
    if (openedRow.value === index) {
        return
    }
    if (row.hasSubmenu) {
        openSubmenu(index)
    } else {
        closeSubmenu()
    }
}

const onPress = (event: PointerEvent) => {
    const pressed = event.target
    if (!container.value || !(pressed instanceof Element) || trigger?.contains(pressed)) {
        return
    }
    if (isPressOutside(container.value, pressed, layersBelow)) {
        hide()
    }
}

const onKeydown = (event: KeyboardEvent) => {
    if (!visible.value || event.isComposing || event.ctrlKey || event.metaKey || event.altKey) {
        return
    }
    if (event.key === "Tab") {
        giveFocusBack()
        hide()
        return
    }

    const level = isInSubmenu.value ? 1 : 0
    const current = activeOf(level)
    const levelRows = panels.value[level]
    const moves: Record<string, () => void> = {
        ArrowDown: () => activate(level, stepRow(levelRows, current, 1)),
        ArrowUp: () => activate(level, stepRow(levelRows, current, -1)),
        Home: () => activate(level, stepRow(levelRows, -1, 1)),
        End: () => activate(level, stepRow(levelRows, -1, -1)),
        Enter: () => choose(level, current, event, true),
        " ": () => choose(level, current, event, true),
        ArrowRight: () => level === 0 && levelRows[current]?.hasSubmenu && choose(0, current, event, true),
        ArrowLeft: () => level === 1 && closeSubmenu(),
        Escape: () => {
            giveFocusBack()
            hide()
        },
    }
    const move = moves[event.key] ?? (event.key.length === 1
        ? () => {
            const found = rowStartingWith(levelRows, current, event.key)
            if (found >= 0) {
                activate(level, found)
            }
        }
        : null)
    if (move) {
        event.preventDefault()
        event.stopPropagation()
        move()
    }
}

const stopListening = () => {
    stopFollowing?.()
    stopFollowing = null
    document.removeEventListener("pointerdown", onPress, true)
    document.removeEventListener("keydown", onKeydown, true)
}

const startListening = () => {
    stopListening()
    const panel = panelOf(0)
    if (!panel || !anchor) {
        return
    }
    wasTargetInView = false
    zIndex.value = popoverZIndex(anchor.contextElement)
    stopFollowing = autoUpdate(anchor, panel, place)
    document.addEventListener("pointerdown", onPress, true)
    document.addEventListener("keydown", onKeydown, true)
}

const onEnter = () => {
    layersBelow = openLayers().filter((layer) => layer !== container.value)
    focusedBefore = toElement(document.activeElement)
    startListening()
    panelOf(0)?.focus({ preventScroll: true })
}

const onAfterLeave = () => {
    if (!visible.value) {
        isRendered.value = false
    }
}

const show = (event: OpeningEvent, target?: EventTarget | null) => {
    if (props.atPointer) {
        event.preventDefault?.()
        event.stopPropagation?.()
    }
    trigger = props.atPointer ? null : toElement(target ?? event.currentTarget)
    anchor = props.atPointer ? anchorAtPointer(event) : anchorOf(target ?? event.currentTarget ?? event.target)
    activeRow.value = -1
    closeSubmenu()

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

const toggle = (event: OpeningEvent, target?: EventTarget | null) => visible.value ? hide() : show(event, target)

onBeforeUnmount(stopListening)

defineExpose({ show, hide, toggle, visible })
</script>

<template>
    <Teleport v-if="isRendered" to="body">
        <Transition name="aiku-menu" appear @enter="onEnter" @leave="stopListening" @after-leave="onAfterLeave">
            <div v-if="visible" ref="container" data-overlay="menu" class="aiku-menu" v-bind="$attrs" :style="{ zIndex }" @contextmenu.prevent>
                <ul v-for="(panelRows, level) in panels" :key="level" role="menu" :data-level="level" class="aiku-menu-panel" tabindex="-1"
                    :aria-activedescendant="level === 0 ? activeDescendant : undefined" :aria-labelledby="level === 1 ? rowId(0, openedRow) : undefined">
                    <template v-for="(row, index) in panelRows" :key="index">
                        <li v-if="row.kind === 'separator'" role="separator" class="aiku-menu-separator" />
                        <li v-else-if="row.kind === 'heading'" role="presentation" class="aiku-menu-heading">{{ row.item.label }}</li>
                        <li v-else :id="rowId(level, index)" role="menuitem" class="aiku-menu-item"
                            :data-active="activeOf(level) === index || (level === 0 && openedRow === index) || undefined"
                            :aria-disabled="row.item.disabled || undefined" :aria-haspopup="row.hasSubmenu ? 'menu' : undefined"
                            :aria-expanded="row.hasSubmenu ? openedRow === index : undefined"
                            @mousemove="onHover(level, index, row)" @click="choose(level, index, $event)">
                            <slot name="item" :item="row.item" :props="{ action: { class: 'aiku-menu-action' } }" :hasSubmenu="row.hasSubmenu">
                                <span class="aiku-menu-action">
                                    <FontAwesomeIcon v-if="row.item.icon" :icon="row.item.icon" class="text-gray-500" fixed-width aria-hidden="true" />
                                    <span>{{ row.item.label }}</span>
                                </span>
                            </slot>
                        </li>
                    </template>
                </ul>
            </div>
        </Transition>
    </Teleport>
</template>

<style>
.aiku-menu {
    position: fixed;
    top: 0;
    left: 0;
}

.aiku-menu-panel {
    position: fixed;
    top: 0;
    left: -9999px;
    display: flex;
    flex-direction: column;
    gap: 2px;
    width: max-content;
    min-width: 12.5rem;
    max-width: calc(100vw - 1rem);
    max-height: calc(100vh - 1rem);
    margin: 0;
    padding: 0.25rem;
    overflow-y: auto;
    list-style: none;
    outline: 0;
    border: 1px solid var(--tone-line, #e2e8f0);
    border-radius: 0.375rem;
    background: var(--tone-canvas, #ffffff);
    color: var(--tone-ink-body, #334155);
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1);
}

.aiku-menu-item,
.aiku-menu-heading,
.aiku-menu-separator {
    flex-shrink: 0;
}

.aiku-menu-item {
    border-radius: 0.25rem;
    cursor: pointer;
    user-select: none;
}

.aiku-menu-item[data-active] {
    background: var(--tone-fill, #f1f5f9);
    color: var(--tone-ink, #1e293b);
}

.aiku-menu-item[aria-disabled] {
    opacity: 0.6;
    cursor: default;
}

:where(.aiku-menu-action) {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.5rem 0.75rem;
}

.aiku-menu-heading {
    max-width: 20rem;
    padding: 0.5rem 0.75rem;
    font-weight: 600;
    color: var(--tone-ink-soft, #64748b);
}

.aiku-menu-separator {
    border-top: 1px solid var(--tone-line, #e2e8f0);
}

.aiku-menu-enter-active,
.aiku-menu-leave-active {
    transition: opacity 120ms ease;
}

.aiku-menu-enter-from,
.aiku-menu-leave-to {
    opacity: 0;
}
</style>
