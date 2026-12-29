<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useAttrs, useSlots, watch, type StyleValue } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faAngleDown, faAngleUp } from "@far"
import {
	clampNumber,
	committedNumber,
	editInsideAffixes,
	emptyAs,
	editableNumber,
	formatNumber,
	normaliseTypedNumber,
	numberAffixes,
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
		anyDecimalSign?: boolean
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
	"update:modelValue": [value: number | null]
	"value-change": [value: number | null]
	input: [event: InputNumberInputEvent]
	focus: [event: FocusEvent]
	blur: [event: InputNumberBlurEvent]
	change: [value: number | null]
}>()

const attrs = useAttrs()
const slots = useSlots()
const input = ref<HTMLInputElement | null>(null)
const focused = ref(false)
const editedSinceFocus = ref(false)
const text = ref("")
let valueAtFocus: number | null = null
let repeatTimer: ReturnType<typeof setTimeout> | null = null
let typedText = ""
let parentReplacedEmpty = false
let shownAffixes = { prefix: "", suffix: "" }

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
	anyDecimalSign: props.anyDecimalSign,
}))

const bounds = computed(() => ({ min: toNumberOrNull(props.min), max: toNumberOrNull(props.max), allowEmpty: props.allowEmpty }))
const allowMinus = computed(() => bounds.value.min === null || bounds.value.min < 0)
const isEditable = computed(() => !props.disabled && !props.readonly)
const current = ref<number | null>(toNumberOrNull(props.modelValue))
const shownNumber = computed(() => (current.value === null && !props.allowEmpty ? 0 : current.value))

const affixes = computed(() => numberAffixes(options.value))

const withAffixes = (number: string) => {
	typedText = number
	shownAffixes = affixes.value

	return number === "" ? "" : shownAffixes.prefix + number + shownAffixes.suffix
}

const showText = () => {
	text.value = focused.value ? withAffixes(editableNumber(shownNumber.value, options.value)) : formatNumber(shownNumber.value, options.value)
}

watch(() => toNumberOrNull(props.modelValue), (value) => {
	parentReplacedEmpty = current.value === null && value !== null
	current.value = value
})

const isStillWhatWasTyped = () => {
	const typed = parseTypedNumber(typedText, options.value)

	return typed === current.value || (typed === null && !current.value)
}

const caretInNumber = () => {
	const caret = (input.value?.selectionStart ?? text.value.length) - shownAffixes.prefix.length

	return Math.min(Math.max(caret, 0), typedText.length)
}

watch([current, options], () => {
	if (focused.value && editedSinceFocus.value && isStillWhatWasTyped()) {
		if (affixes.value.prefix !== shownAffixes.prefix || affixes.value.suffix !== shownAffixes.suffix) {
			writeNumber(typedText, caretInNumber())
		}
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

const writeNumber = (number: string, caret: number) => {
	const value = withAffixes(number)

	writeText(value, number === "" ? 0 : shownAffixes.prefix.length + caret)
}

const emitValue = (value: number | null, event: Event, formattedValue: string) => {
	const changed = value !== current.value
	if (value !== null) {
		parentReplacedEmpty = false
	}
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

const applyTyped = (number: string, numberCaret: number, event: Event) => {
	const previousText = text.value
	const { text: cleaned, caret } = normaliseTypedNumber(number, numberCaret, options.value, allowMinus.value)
	editedSinceFocus.value = true
	writeNumber(cleaned, caret)

	const value = typedNumberWhileEditing(cleaned, options.value, bounds.value)
	if (value !== current.value) {
		emitValue(value, event, previousText)
	}
}

const onInput = (event: Event) => {
	if (!input.value) {
		return
	}
	const raw = input.value.value
	const edit = editInsideAffixes(text.value, raw, input.value.selectionStart ?? raw.length, shownAffixes)
	applyTyped(edit.text, edit.caret, event)
}

const selectionInNumber = () => {
	const number = text.value === "" ? "" : typedText
	const inNumber = (position: number | null | undefined) => Math.min(Math.max((position ?? text.value.length) - shownAffixes.prefix.length, 0), number.length)

	return { number, start: inNumber(input.value?.selectionStart), end: inNumber(input.value?.selectionEnd) }
}

const onBeforeInput = (event: InputEvent) => {
	if (!event.data || !event.cancelable) {
		return
	}
	const { number, start, end } = selectionInNumber()
	const kept = (typed: string) => normaliseTypedNumber(typed, typed.length, options.value, allowMinus.value).text
	const head = number.slice(0, start)
	const tail = number.slice(end)
	if (kept(head + event.data + tail) === kept(head + tail)) {
		event.preventDefault()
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
	const { number, start, end } = selectionInNumber()
	applyTyped(number.slice(0, start) + insert + number.slice(end), start + insert.length, event)
}

const settleParentValueWhenEmptied = (event: Event) => {
	const parentValue = toNumberOrNull(props.modelValue)
	if (current.value !== null || parentValue === null || !parentReplacedEmpty) {
		return
	}
	parentReplacedEmpty = false
	const allowedValue = clampNumber(parentValue, bounds.value)
	if (allowedValue !== parentValue) {
		emitValue(allowedValue, event, text.value)
		emitChange(allowedValue)
		showText()
		return
	}
	if (parentValue === 0) {
		current.value = 0
		if (focused.value) {
			void nextTick(() => {
				input.value?.select()
			})
		}
	}
}

const commit = (event: Event) => {
	const value = editedSinceFocus.value ? committedNumber(typedText, options.value, bounds.value) : emptyAs(clampNumber(current.value, bounds.value), bounds.value)
	emitValue(value, event, text.value)
	emitChange(value)
	editedSinceFocus.value = false
	if (value === null) {
		void nextTick(() => {
			settleParentValueWhenEmptied(event)
		})
	}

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
		void nextTick(() => {
			input.value?.select()
		})
	}
	emit("focus", event)
}

const onBlur = (event: FocusEvent) => {
	stopRepeat()
	const shownOnBlur = input.value?.value ?? text.value
	if (isEditable.value) {
		commit(event)
	}
	focused.value = false
	showText()
	emit("blur", { originalEvent: event, value: shownOnBlur })
}

const spin = (event: Event, direction: 1 | -1) => {
	if (!isEditable.value) {
		return
	}
	const typed = focused.value && editedSinceFocus.value ? parseTypedNumber(typedText, options.value) : current.value
	const value = steppedNumber(typed, Number(props.step) || 1, direction, bounds.value)
	editedSinceFocus.value = false
	emitValue(value, event, text.value)
	showText()
	if (focused.value) {
		writeNumber(typedText, typedText.length)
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
		const number = editableNumber(current.value, options.value)
		writeNumber(number, number.length)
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
	repeatTimer = setTimeout(() => {
		repeat(event, direction, 40)
	}, delay)
	spin(event, direction)
}

const onButtonDown = (event: MouseEvent, direction: 1 | -1) => {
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

const inputStateClass = computed(() => {
	if (props.disabled) {
		return "cursor-not-allowed bg-slate-200 text-slate-500"
	}

	return props.variant === "filled" ? "bg-slate-50 text-slate-700" : "bg-white text-slate-700"
})

const inputShapeClass = computed(() => {
	if (horizontal.value) {
		return "order-2 rounded-none"
	}

	return vertical.value ? "order-2 rounded-none text-center" : "rounded-md"
})

const stackedButtonsSpaceClass = computed(() => {
	if (!stacked.value) {
		return ""
	}

	return props.size === "small" ? "pr-[50px]" : "pr-[52px]"
})

const inputClasses = computed(() => [
	"app-input-number-input flex-auto border shadow-sm transition-colors duration-200 appearance-none",
	"focus:outline-none focus:ring-0 focus:border-[var(--app-accent,var(--theme-color-0,#6b7280))]",
	sizeClass.value,
	props.fluid && !vertical.value ? "w-[1%]" : "",
	props.invalid ? "border-red-400 placeholder:text-red-600" : "border-slate-300 placeholder:text-slate-500 enabled:hover:border-slate-400",
	inputStateClass.value,
	inputShapeClass.value,
	stackedButtonsSpaceClass.value,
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
			@beforeinput="onBeforeInput"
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
				@mouseup="stopRepeat"
				@mouseleave="stopRepeat"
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
