<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useAttrs, useSlots, watch, type StyleValue } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faAngleDown, faAngleUp } from "@far"
import {
	clampNumber,
	committedNumber,
	emptyAs,
	editableNumber,
	formatNumber,
	normaliseTypedNumber,
	parsePastedNumber,
	parseTypedNumber,
	roundNumber,
	steppedNumber,
	toNumberOrNull,
	typeableFractionDigits,
	typedNumberWhileEditing,
	type InputNumberBlurEvent,
	type InputNumberInputEvent,
	type NumberInputOptions,
	type NumberInputRoundingMode,
} from "@/Composables/numberInputValue"

defineOptions({ inheritAttrs: false })

const props = withDefaults(
	defineProps<{
		modelValue?: number | string | null
		format?: boolean
		showButtons?: boolean
		buttonLayout?: "stacked" | "horizontal" | "vertical"
		incrementButtonClass?: string | null
		decrementButtonClass?: string | null
		incrementButtonIcon?: string
		incrementIcon?: string
		decrementButtonIcon?: string
		decrementIcon?: string
		incrementButtonProps?: Record<string, unknown>
		decrementButtonProps?: Record<string, unknown>
		locale?: string
		localeMatcher?: "lookup" | "best fit"
		mode?: "decimal" | "currency"
		prefix?: string | null
		suffix?: string | null
		currency?: string
		currencyDisplay?: "symbol" | "narrowSymbol" | "code" | "name"
		useGrouping?: boolean
		minFractionDigits?: number
		maxFractionDigits?: number
		roundingMode?: NumberInputRoundingMode
		min?: number | null
		max?: number | null
		step?: number
		allowEmpty?: boolean
		highlightOnFocus?: boolean
		readonly?: boolean
		disabled?: boolean
		invalid?: boolean
		required?: boolean
		autofocus?: boolean
		placeholder?: string | null
		inputId?: string | null
		name?: string
		inputClass?: unknown
		inputStyle?: StyleValue
		ariaLabelledby?: string | null
		ariaLabel?: string | null
		size?: "small" | "large"
		fluid?: boolean
		variant?: "filled" | "outlined"
	}>(),
	{
		modelValue: null,
		format: true,
		buttonLayout: "stacked",
		mode: "decimal",
		useGrouping: true,
		roundingMode: "halfExpand",
		min: null,
		max: null,
		step: 1,
		allowEmpty: true,
	},
)

const emit = defineEmits<{
	(e: "update:modelValue", value: number | null): void
	(e: "value-change", value: number | null): void
	(e: "input", event: InputNumberInputEvent): void
	(e: "focus", event: FocusEvent): void
	(e: "blur", event: InputNumberBlurEvent): void
	(e: "change", value: number | null): void
}>()

const attrs = useAttrs()
const slots = useSlots()
const input = ref<HTMLInputElement | null>(null)
const focused = ref(false)
const editedSinceFocus = ref(false)
const text = ref("")
let valueAtFocus: number | null = null
let repeatTimer: ReturnType<typeof setTimeout> | null = null

const options = computed<NumberInputOptions>(() => ({
	locale: props.locale,
	localeMatcher: props.localeMatcher,
	mode: props.mode,
	currency: props.currency,
	currencyDisplay: props.currencyDisplay,
	useGrouping: props.useGrouping,
	minFractionDigits: props.minFractionDigits,
	maxFractionDigits: props.maxFractionDigits,
	roundingMode: props.roundingMode,
	prefix: props.prefix,
	suffix: props.suffix,
	format: props.format,
}))

const bounds = computed(() => ({ min: toNumberOrNull(props.min), max: toNumberOrNull(props.max), allowEmpty: props.allowEmpty }))
const allowMinus = computed(() => bounds.value.min === null || bounds.value.min < 0)
const isEditable = computed(() => !props.disabled && !props.readonly)
const current = ref<number | null>(toNumberOrNull(props.modelValue))
const shownNumber = computed(() => (current.value === null && !props.allowEmpty ? 0 : current.value))

const showText = () => {
	text.value = focused.value ? editableNumber(shownNumber.value, options.value) : formatNumber(shownNumber.value, options.value)
}

watch(() => toNumberOrNull(props.modelValue), (value) => {
	current.value = value
})

watch([current, options], () => {
	if (focused.value && editedSinceFocus.value && parseTypedNumber(text.value, options.value) === current.value) {
		return
	}
	showText()
}, { immediate: true, deep: true })

const writeText = (value: string, caret?: number) => {
	text.value = value
	if (input.value) {
		input.value.value = value
		if (caret !== undefined && document.activeElement === input.value) {
			input.value.setSelectionRange(caret, caret)
		}
	}
}

const emitValue = (value: number | null, event: Event, formattedValue: string) => {
	const changed = value !== current.value
	current.value = value
	emit("update:modelValue", value)
	emit("value-change", value)
	if (changed) {
		emit("input", { originalEvent: event, value, formattedValue })
	}
}

const emitChange = (value: number | null) => {
	if (value !== valueAtFocus) {
		valueAtFocus = value
		emit("change", value)
	}
}

const onInput = (event: Event) => {
	if (!input.value) {
		return
	}
	const previousText = text.value
	const { text: cleaned, caret } = normaliseTypedNumber(input.value.value, input.value.selectionStart ?? input.value.value.length, options.value, allowMinus.value)
	editedSinceFocus.value = true
	writeText(cleaned, caret)

	const value = typedNumberWhileEditing(cleaned, options.value, bounds.value)
	if (value !== current.value) {
		emitValue(value, event, previousText)
	}
}

const onPaste = (event: ClipboardEvent) => {
	if (!isEditable.value || !input.value) {
		return
	}
	event.preventDefault()
	const pasted = parsePastedNumber(event.clipboardData?.getData("text") ?? "", props.locale)
	if (pasted === null) {
		return
	}
	const insert = editableNumber(roundNumber(pasted, typeableFractionDigits(options.value), props.roundingMode), options.value)
	const start = input.value.selectionStart ?? text.value.length
	const end = input.value.selectionEnd ?? text.value.length
	input.value.value = text.value.slice(0, start) + insert + text.value.slice(end)
	input.value.setSelectionRange(start + insert.length, start + insert.length)
	onInput(event)
}

const commit = (event: Event) => {
	const value = editedSinceFocus.value ? committedNumber(text.value, options.value, bounds.value) : emptyAs(clampNumber(current.value, bounds.value), bounds.value)
	emitValue(value, event, text.value)
	emitChange(value)
	editedSinceFocus.value = false

	return value
}

const onFocus = (event: FocusEvent) => {
	focused.value = true
	editedSinceFocus.value = false
	valueAtFocus = current.value
	showText()
	if (input.value) {
		input.value.value = text.value
	}
	if (props.highlightOnFocus && isEditable.value) {
		nextTick(() => input.value?.select())
	}
	emit("focus", event)
}

const onBlur = (event: FocusEvent) => {
	stopRepeat()
	emit("blur", { originalEvent: event, value: input.value?.value ?? text.value })
	if (isEditable.value) {
		commit(event)
	}
	focused.value = false
	showText()
}

const spin = (event: Event, direction: 1 | -1) => {
	if (!isEditable.value) {
		return
	}
	const typed = focused.value && editedSinceFocus.value ? parseTypedNumber(text.value, options.value) : current.value
	const value = steppedNumber(typed, Number(props.step) || 1, direction, bounds.value)
	editedSinceFocus.value = false
	emitValue(value, event, text.value)
	showText()
	if (focused.value) {
		writeText(text.value, text.value.length)
	}
	emitChange(value)
}

const onKeydown = (event: KeyboardEvent) => {
	if (!isEditable.value || event.isComposing) {
		return
	}
	if (event.key === "ArrowUp" || event.key === "ArrowDown") {
		event.preventDefault()
		spin(event, event.key === "ArrowUp" ? 1 : -1)
	} else if (event.key === "Enter" && editedSinceFocus.value) {
		commit(event)
		writeText(editableNumber(current.value, options.value))
	}
}

const stopRepeat = () => {
	if (repeatTimer) {
		clearTimeout(repeatTimer)
		repeatTimer = null
	}
}

const repeat = (event: Event, direction: 1 | -1, delay: number) => {
	stopRepeat()
	repeatTimer = setTimeout(() => repeat(event, direction, 40), delay)
	spin(event, direction)
}

const onButtonDown = (event: MouseEvent | TouchEvent, direction: 1 | -1) => {
	if (!isEditable.value) {
		return
	}
	event.preventDefault()
	input.value?.focus()
	repeat(event, direction, 500)
}

const onButtonKeydown = (event: KeyboardEvent, direction: 1 | -1) => {
	if (event.key === " " || event.key === "Enter") {
		event.preventDefault()
		repeat(event, direction, 500)
	}
}

onMounted(() => {
	if (props.autofocus) {
		input.value?.focus()
	}
})

onBeforeUnmount(stopRepeat)

const inputMode = computed(() => (typeableFractionDigits(options.value) > 0 ? "decimal" : "numeric"))

const stacked = computed(() => props.showButtons && props.buttonLayout === "stacked")
const horizontal = computed(() => props.showButtons && props.buttonLayout === "horizontal")
const vertical = computed(() => props.showButtons && props.buttonLayout === "vertical")

const sizeClass = computed(() => {
	if (props.size === "small") {
		return "px-2.5 py-1.5 text-sm leading-6"
	}
	if (props.size === "large") {
		return "px-3.5 py-2.5 text-lg leading-6"
	}

	return "px-3 py-2 text-base leading-6"
})

const rootClass = computed(() => [
	"app-input-number relative",
	props.fluid ? "flex w-full" : "inline-flex",
	vertical.value ? "flex-col" : "",
])

const inputClasses = computed(() => [
	"app-input-number-input flex-auto border shadow-sm transition-colors duration-200 appearance-none",
	"focus:outline-none focus:ring-0 focus:border-[var(--app-accent,var(--theme-color-0,#6b7280))]",
	sizeClass.value,
	props.fluid && !vertical.value ? "w-[1%]" : "",
	props.invalid ? "border-red-400 placeholder:text-red-600" : "border-slate-300 placeholder:text-slate-500 enabled:hover:border-slate-400",
	props.disabled ? "cursor-not-allowed bg-slate-200 text-slate-500" : props.variant === "filled" ? "bg-slate-50 text-slate-700" : "bg-white text-slate-700",
	horizontal.value ? "order-2 rounded-none" : vertical.value ? "order-2 rounded-none text-center" : "rounded-md",
	stacked.value ? (props.size === "small" ? "pr-[50px]" : "pr-[52px]") : "",
	props.inputClass,
])

const atMax = computed(() => bounds.value.max !== null && current.value !== null && current.value >= bounds.value.max)
const atMin = computed(() => bounds.value.min !== null && current.value !== null && current.value <= bounds.value.min)

const buttonBase = "app-input-number-button flex flex-none items-center justify-center text-slate-400 transition-colors duration-200 enabled:hover:bg-slate-100 enabled:hover:text-slate-500 enabled:active:bg-slate-200 enabled:active:text-slate-600 disabled:cursor-default"

const incrementButtonClasses = computed(() => [
	buttonBase,
	stacked.value ? "relative flex-1 w-[var(--app-input-number-button-width,2.5rem)] rounded-tr-[5px]" : "",
	horizontal.value ? "order-3 w-[var(--app-input-number-button-width,2.5rem)] rounded-r-md border border-l-0 border-slate-300" : "",
	vertical.value ? "order-1 w-full rounded-t-md border border-b-0 border-slate-300 py-2" : "",
	atMax.value ? "opacity-50" : "",
	props.incrementButtonClass,
])

const decrementButtonClasses = computed(() => [
	buttonBase,
	stacked.value ? "relative flex-1 w-[var(--app-input-number-button-width,2.5rem)] rounded-br-[5px]" : "",
	horizontal.value ? "order-1 w-[var(--app-input-number-button-width,2.5rem)] rounded-l-md border border-r-0 border-slate-300" : "",
	vertical.value ? "order-3 w-full rounded-b-md border border-t-0 border-slate-300 py-2" : "",
	atMin.value ? "opacity-50" : "",
	props.decrementButtonClass,
])

const iconSize = computed(() => (props.size === "small" ? "text-sm" : props.size === "large" ? "text-lg" : "text-base"))

const buttons = computed(() => [
	{
		direction: 1 as const,
		classes: incrementButtonClasses.value,
		attributes: props.incrementButtonProps,
		slot: slots.incrementicon ? "incrementicon" : "incrementbuttonicon",
		icon: [props.incrementIcon, props.incrementButtonIcon].filter(Boolean).join(" "),
	},
	{
		direction: -1 as const,
		classes: decrementButtonClasses.value,
		attributes: props.decrementButtonProps,
		slot: slots.decrementicon ? "decrementicon" : "decrementbuttonicon",
		icon: [props.decrementIcon, props.decrementButtonIcon].filter(Boolean).join(" "),
	},
])

defineExpose({
	focus: () => input.value?.focus(),
	blur: () => input.value?.blur(),
	input,
})
</script>

<template>
	<span v-bind="attrs" :class="rootClass">
		<input
			ref="input"
			:id="inputId ?? undefined"
			:name="name"
			type="text"
			role="spinbutton"
			autocomplete="off"
			:class="inputClasses"
			:style="inputStyle"
			:value="text"
			:aria-valuemin="bounds.min ?? undefined"
			:aria-valuemax="bounds.max ?? undefined"
			:aria-valuenow="current ?? undefined"
			:aria-invalid="invalid || undefined"
			:aria-label="ariaLabel ?? undefined"
			:aria-labelledby="ariaLabelledby ?? undefined"
			:inputmode="inputMode"
			:disabled="disabled"
			:readonly="readonly"
			:required="required"
			:placeholder="placeholder ?? undefined"
			@input="onInput"
			@paste="onPaste"
			@keydown="onKeydown"
			@focus="onFocus"
			@blur="onBlur"
		/>
		<span v-if="showButtons" :class="stacked ? 'absolute right-px top-px z-[1] flex h-[calc(100%-2px)] flex-col' : 'contents'">
			<button
				v-for="button in buttons"
				:key="button.direction"
				type="button"
				tabindex="-1"
				aria-hidden="true"
				:class="button.classes"
				:disabled="disabled"
				v-bind="button.attributes"
				@mousedown="onButtonDown($event, button.direction)"
				@touchstart="onButtonDown($event, button.direction)"
				@mouseup="stopRepeat"
				@mouseleave="stopRepeat"
				@touchend="stopRepeat"
				@touchcancel="stopRepeat"
				@keydown="onButtonKeydown($event, button.direction)"
				@keyup="stopRepeat"
			>
				<slot :name="button.slot">
					<span v-if="button.icon" :class="button.icon" />
					<FontAwesomeIcon v-else :icon="button.direction === 1 ? faAngleUp : faAngleDown" :class="iconSize" fixed-width aria-hidden="true" />
				</slot>
			</button>
		</span>
	</span>
</template>
