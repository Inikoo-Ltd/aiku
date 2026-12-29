<script setup lang="ts" generic="Value extends NonNullable<unknown>">
import { computed, nextTick, ref, watch } from "vue"
import { useFloatingList } from "@/Composables/useFloatingList"
import {
    clampHsb,
    colorHandleOffset,
    fromHsb,
    hsbToHex,
    hueAt,
    hueHandleOffset,
    saturationBrightnessAt,
    toHsb,
    type ColorFormat,
    type Hsb,
} from "@/Composables/colorPickerValue"

const props = withDefaults(
    defineProps<{
        modelValue?: Value | null
        format?: ColorFormat
        inline?: boolean
        defaultColor?: string
        disabled?: boolean
        inputId?: string | null
        tabindex?: number
        ariaLabel?: string | null
        ariaLabelledby?: string | null
        appendTo?: string | HTMLElement
        panelClass?: unknown
        overlayClass?: unknown
    }>(),
    {
        modelValue: null,
        format: "hex",
        inline: false,
        disabled: false,
        defaultColor: "ff0000",
        tabindex: 0,
        appendTo: "body",
    },
)

const emit = defineEmits<{
    "update:modelValue": [value: Value]
    change: [event: { originalEvent: Event, value: Value }]
    show: []
    hide: []
}>()

const preview = ref<HTMLElement | null>(null)
const panel = ref<HTMLElement | null>(null)
const colorSelector = ref<HTMLElement | null>(null)
const hueBar = ref<HTMLElement | null>(null)

const overlayVisible = ref(false)
const hsb = ref<Hsb>({ h: 0, s: 100, b: 100 })
const dragging = ref<"color" | "hue" | null>(null)

let localHue = 0
let ownUpdate = false

const floating = useFloatingList({
    anchor: preview,
    overlay: panel,
    appendTo: () => props.appendTo,
    onOutsidePress: () => {
        hide()
    },
})

watch(
    () => props.modelValue,
    (value) => {
        if (ownUpdate) {
            ownUpdate = false

            return
        }
        const next = toHsb(value, props.format, props.defaultColor)
        if (next.s === 0 || next.b === 0) {
            next.h = localHue
        } else {
            localHue = next.h
        }
        hsb.value = next
    },
    { immediate: true },
)

const hex = computed(() => hsbToHex(hsb.value))

const hueHex = computed(() => hsbToHex(clampHsb({ h: hsb.value.h, s: 100, b: 100 })))

const colorHandle = computed(() => colorHandleOffset(hsb.value))

const hueHandle = computed(() => hueHandleOffset(hsb.value))

const updateModel = (event: Event) => {
    const value = fromHsb(hsb.value, props.format) as Value
    ownUpdate = true
    emit("update:modelValue", value)
    emit("change", { originalEvent: event, value })
}

const show = () => {
    if (overlayVisible.value || props.disabled || props.inline) {
        return
    }
    floating.raise()
    overlayVisible.value = true
    void nextTick(() => {
        floating.follow()
        emit("show")
    })
}

const hide = () => {
    if (!overlayVisible.value) {
        return
    }
    floating.release()
    overlayVisible.value = false
    emit("hide")
}

defineExpose({ show, hide })

const pickColor = (event: PointerEvent) => {
    const rect = colorSelector.value?.getBoundingClientRect()
    if (!rect) {
        return
    }
    const { s, b } = saturationBrightnessAt(event.clientX - rect.left, event.clientY - rect.top)
    hsb.value = clampHsb({ h: localHue, s, b })
    updateModel(event)
}

const pickHue = (event: PointerEvent) => {
    const rect = hueBar.value?.getBoundingClientRect()
    if (!rect) {
        return
    }
    localHue = hueAt(event.clientY - rect.top)
    hsb.value = clampHsb({ h: localHue, s: hsb.value.s, b: hsb.value.b })
    updateModel(event)
}

const startDrag = (event: PointerEvent, target: "color" | "hue") => {
    if (props.disabled || event.button !== 0) {
        return
    }
    event.preventDefault()
    dragging.value = target
    ;(event.currentTarget as Element).setPointerCapture(event.pointerId)
    if (target === "color") {
        pickColor(event)
    } else {
        pickHue(event)
    }
}

const onDrag = (event: PointerEvent) => {
    if (dragging.value === "color") {
        pickColor(event)
    } else if (dragging.value === "hue") {
        pickHue(event)
    }
}

const endDrag = () => {
    dragging.value = null
}

const onPreviewClick = () => {
    if (props.disabled) {
        return
    }
    if (overlayVisible.value) {
        hide()
    } else {
        show()
    }
}

const onPreviewKeydown = (event: KeyboardEvent) => {
    if (event.key === " " || event.key === "Enter") {
        event.preventDefault()
        onPreviewClick()
    } else if (event.key === "Escape" && overlayVisible.value) {
        event.preventDefault()
        event.stopPropagation()
        hide()
    } else if (event.key === "Tab") {
        hide()
    }
}

const onPanelKeydown = (event: KeyboardEvent) => {
    if (event.key === "Escape" && overlayVisible.value) {
        event.preventDefault()
        event.stopPropagation()
        hide()
        preview.value?.focus({ preventScroll: true })
    }
}
</script>

<template>
    <div :class="['app-colorpicker relative inline-block', { 'app-colorpicker-dragging cursor-pointer': dragging, 'app-colorpicker-disabled': disabled }]">
        <button
            v-if="!inline"
            ref="preview"
            :id="inputId ?? undefined"
            type="button"
            class="app-colorpicker-preview block size-6 cursor-pointer rounded-md border-0 p-0 outline-none transition-shadow duration-200 focus-visible:ring-2 focus-visible:ring-[var(--app-accent,var(--theme-color-0,#6b7280))] focus-visible:ring-offset-1 disabled:cursor-default disabled:opacity-60"
            :style="{ backgroundColor: `#${hex}` }"
            :tabindex="tabindex"
            :disabled="disabled"
            :aria-label="ariaLabel ?? undefined"
            :aria-labelledby="ariaLabelledby ?? undefined"
            aria-haspopup="dialog"
            :aria-expanded="overlayVisible"
            @click="onPreviewClick"
            @keydown="onPreviewKeydown"
        />
        <Teleport :to="floating.teleportTarget.value" :disabled="inline || floating.isInline()">
            <div
                v-if="inline || overlayVisible"
                ref="panel"
                :data-overlay="inline ? undefined : 'popover'"
                :class="[
                    'app-colorpicker-panel h-[166px] w-[193px] select-none rounded-md border border-slate-900 bg-slate-800',
                    inline ? 'app-colorpicker-panel-inline relative' : `${floating.positionClass.value} shadow-md`,
                    panelClass,
                    overlayClass,
                ]"
                :style="inline ? undefined : floating.overlayStyle.value"
                @click.stop
                @keydown="onPanelKeydown"
            >
                <div
                    ref="colorSelector"
                    class="app-colorpicker-color-selector absolute left-2 top-2 size-[150px] touch-none"
                    :style="{ backgroundColor: `#${hueHex}` }"
                    @pointerdown="startDrag($event, 'color')"
                    @pointermove="onDrag"
                    @pointerup="endDrag"
                    @pointercancel="endDrag"
                >
                    <div class="app-colorpicker-color-background size-full bg-[linear-gradient(to_top,#000_0%,rgba(0,0,0,0)_100%),linear-gradient(to_right,#fff_0%,rgba(255,255,255,0)_100%)]">
                        <div
                            class="app-colorpicker-color-handle absolute -ml-[5px] -mt-[5px] size-2.5 cursor-pointer rounded-full border border-white opacity-[0.85]"
                            :style="{ left: `${colorHandle.left}px`, top: `${colorHandle.top}px` }"
                        />
                    </div>
                </div>
                <div
                    ref="hueBar"
                    class="app-colorpicker-hue absolute left-[167px] top-2 h-[150px] w-[17px] touch-none bg-[linear-gradient(0deg,red_0,#ff0_17%,#0f0_33%,#0ff_50%,#00f_67%,#f0f_83%,red)] opacity-[0.85]"
                    @pointerdown="startDrag($event, 'hue')"
                    @pointermove="onDrag"
                    @pointerup="endDrag"
                    @pointercancel="endDrag"
                >
                    <div class="app-colorpicker-hue-handle absolute -ml-0.5 -mt-[5px] h-2.5 w-[21px] cursor-pointer border-2 border-white opacity-[0.85]" :style="{ top: `${hueHandle}px`, left: '0px' }" />
                </div>
            </div>
        </Teleport>
    </div>
</template>
