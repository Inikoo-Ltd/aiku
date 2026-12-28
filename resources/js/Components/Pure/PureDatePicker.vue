<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useAttrs, useSlots } from "vue"
import { VueDatePicker } from "@vuepic/vue-datepicker"
import "@vuepic/vue-datepicker/dist/main.css"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCalendarAlt, faClock, faTimes } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { localesCode } from "@/Composables/useFormatTime"
import {
	DEFAULT_DATE_FORMAT,
	MULTIPLE_SEPARATOR,
	RANGE_SEPARATOR,
	dateToIso,
	datePickerNames,
	formatPickerValue,
	fromInternalValue,
	isSameModelValue,
	isValidDate,
	latestPickedDate,
	parsePickerValue,
	parseTypedModel,
	readModelDates,
	startOfLocalDay,
	toInternalValue,
	type DatePickerMode,
	type DatePickerModel,
	type DateSelectionMode,
	type DateView,
	type HourFormat,
	type PickerStartTime,
} from "@/Composables/datePickerValue"

library.add(faCalendarAlt, faClock, faTimes)

defineOptions({ inheritAttrs: false })

const props = withDefaults(
	defineProps<{
		modelValue?: DatePickerModel
		selectionMode?: DateSelectionMode
		view?: DateView
		dateFormat?: string
		inline?: boolean
		showIcon?: boolean
		iconDisplay?: "button" | "input"
		showClear?: boolean
		showButtonBar?: boolean
		showTime?: boolean
		timeOnly?: boolean
		showSeconds?: boolean
		hourFormat?: HourFormat
		stepHour?: number
		stepMinute?: number
		stepSecond?: number
		startTime?: PickerStartTime
		minDate?: Date | null
		maxDate?: Date | null
		disabledDates?: Date[] | null
		disabledDays?: number[] | null
		manualInput?: boolean
		showOtherMonths?: boolean
		numberOfMonths?: number
		placeholder?: string
		disabled?: boolean
		readonly?: boolean
		invalid?: boolean
		inputId?: string
		inputClass?: unknown
		inputStyle?: unknown
		panelClass?: unknown
		size?: "small" | "large"
		fluid?: boolean
		appendTo?: "body" | "self" | string | HTMLElement
		locale?: string
		weekStart?: number
		name?: string
		required?: boolean
	}>(),
	{
		modelValue: null,
		selectionMode: "single",
		view: "date",
		iconDisplay: "button",
		hourFormat: "24",
		stepHour: 1,
		stepMinute: 1,
		stepSecond: 1,
		manualInput: true,
		showOtherMonths: true,
		numberOfMonths: 1,
		appendTo: "body",
		locale: "en-US",
		weekStart: 0,
	},
)

const emit = defineEmits<{
	(e: "update:modelValue", value: Date | (Date | null)[] | null): void
	(e: "date-select", value: Date): void
	(e: "show"): void
	(e: "hide"): void
	(e: "focus", event: Event): void
	(e: "blur", event: Event): void
	(e: "today-click", value: Date): void
	(e: "clear-click"): void
}>()

const attrs = useAttrs()
const slots = useSlots()
const picker = ref<InstanceType<typeof VueDatePicker> | null>(null)

const rootAttrs = computed(() => ({ class: attrs.class, style: attrs.style }))
const inputAttrs = computed(() => {
	const { class: _class, style: _style, ...rest } = attrs
	return rest
})

const mode = computed<DatePickerMode>(() => ({
	selectionMode: props.selectionMode,
	view: props.view,
	timeOnly: props.timeOnly,
	showTime: props.showTime,
	showSeconds: props.showSeconds,
	hourFormat: props.hourFormat,
}))
const dateFormat = computed(() => props.dateFormat || (props.view === "month" ? "mm/yy" : props.view === "year" ? "yy" : DEFAULT_DATE_FORMAT))
const names = computed(() => datePickerNames(props.locale))
const dateFnsLocale = computed(() => localesCode[props.locale] ?? localesCode[props.locale.replace("-", "")] ?? localesCode[props.locale.split("-")[0]] ?? localesCode.enUS)

const internalValue = computed(() => toInternalValue(props.modelValue, mode.value, dateFormat.value))

const formatOne = (date: Date) => formatPickerValue(date, mode.value, dateFormat.value, names.value)
const displayFormat = (value: Date | Date[]) => {
	if (!Array.isArray(value)) {
		return isValidDate(value) ? formatOne(value) : ""
	}
	const texts = value.filter(isValidDate).map(formatOne)
	if (props.selectionMode === "range") {
		return texts[0] === texts[1] ? texts[0] : texts.join(RANGE_SEPARATOR)
	}
	return texts.join(MULTIPLE_SEPARATOR)
}
const parseText = (text: string): Date | null => {
	const base = readModelDates(props.modelValue, mode.value, dateFormat.value)[0] ?? null
	return parsePickerValue(text, mode.value, dateFormat.value, base, names.value)
}

const onPickerUpdate = (internal: unknown) => {
	const next = fromInternalValue(internal, mode.value, props.modelValue, dateFormat.value)
	if (isSameModelValue(next, props.modelValue, mode.value, dateFormat.value)) {
		return
	}
	const picked = latestPickedDate(next, props.modelValue, mode.value, dateFormat.value)
	emit("update:modelValue", next)
	if (picked) {
		emit("date-select", picked)
		keepFocusOnPickedDay(picked)
	}
	if (props.selectionMode === "range" && !props.showTime && Array.isArray(next) && next.filter(isValidDate).length === 2) {
		picker.value?.closeMenu()
	}
}

const today = () => {
	const now = new Date()
	return props.showTime || props.timeOnly ? now : startOfLocalDay(now)
}
const selectToday = () => {
	const value = today()
	emit("update:modelValue", props.selectionMode === "single" ? value : props.selectionMode === "range" ? [value, null] : [value])
	emit("date-select", value)
	emit("today-click", value)
	picker.value?.closeMenu()
}
const clearValue = () => {
	emit("update:modelValue", null)
	emit("clear-click")
	picker.value?.closeMenu()
}

const menuClasses = computed(() => ["app-date-picker-menu", props.timeOnly ? "app-date-picker-menu-time" : "", ...[props.panelClass].flat().filter((item): item is string => typeof item === "string" && item !== "")].filter(Boolean))

const hasValue = computed(() => readModelDates(props.modelValue, mode.value, dateFormat.value).some(isValidDate))
const icon = computed(() => (props.timeOnly ? "fal fa-clock" : "fal fa-calendar-alt"))
const closeOnEscape = (event: KeyboardEvent) => {
	if (event.key !== "Escape" || props.inline) {
		return
	}
	event.stopPropagation()
	event.preventDefault()
	picker.value?.closeMenu()
}
const pressesInMenu = ref(false)
const notePointerTarget = (event: PointerEvent) => {
	pressesInMenu.value = !!menuElement.value?.contains(event.target as Node)
}
const onOpen = () => {
	window.addEventListener("keydown", closeOnEscape, true)
	window.addEventListener("pointerdown", notePointerTarget, true)
	emit("show")
}
const onClosed = () => {
	window.removeEventListener("keydown", closeOnEscape, true)
	window.removeEventListener("pointerdown", notePointerTarget, true)
	pressesInMenu.value = false
	emit("hide")
}
onBeforeUnmount(() => {
	window.removeEventListener("keydown", closeOnEscape, true)
	window.removeEventListener("pointerdown", notePointerTarget, true)
})

const keepFocusOnPickedDay = (picked: Date) => {
	const menu = menuElement.value
	if (!menu?.contains(document.activeElement) || props.view !== "date") {
		return
	}
	const cellId = `-${dateToIso(picked)}`
	nextTick(() =>
		requestAnimationFrame(() =>
			requestAnimationFrame(() =>
				requestAnimationFrame(() => {
					if (menu.isConnected) {
						menu.querySelector<HTMLElement>(`.dp--calendar-item[id$="${cellId}"]`)?.focus({ preventScroll: true })
					}
				}),
			),
		),
	)
}
const focusesMenuOnMount = ref(false)
const menuElement = ref<HTMLElement | null>(null)
const focusFirstChoice = (menu: HTMLElement) => {
	const choice =
		menu.querySelector<HTMLElement>("[data-dp-element-active]") ??
		menu.querySelector<HTMLElement>(".dp--calendar-item:has(.dp--active:not(.dp--cell-offset))") ??
		menu.querySelector<HTMLElement>(".dp--calendar-item:has(.dp--active)") ??
		menu.querySelector<HTMLElement>('[data-dp-focus-target="true"]') ??
		menu.querySelector<HTMLElement>(".dp--calendar-item:has(.dp--today)") ??
		menu.querySelector<HTMLElement>('[role="gridcell"][tabindex="0"]')
	;(choice ?? menu).focus({ preventScroll: true })
}
const focusMenu = (menu: HTMLElement) => {
	menuElement.value = menu
	if (props.inline) {
		return
	}
	if (focusesMenuOnMount.value) {
		focusesMenuOnMount.value = false
		requestAnimationFrame(() => requestAnimationFrame(() => focusFirstChoice(menu)))
		return
	}
	if (!(props.manualInput && !props.readonly)) {
		menu.focus({ preventScroll: true })
	}
}
const moveIntoMenu = (event: KeyboardEvent, isMenuOpen: boolean, openMenu: () => void) => {
	if (props.inline || props.disabled) {
		return
	}
	event.preventDefault()
	event.stopPropagation()
	if (isMenuOpen && menuElement.value?.isConnected) {
		focusFirstChoice(menuElement.value)
		return
	}
	focusesMenuOnMount.value = true
	openMenu()
}

const readsOwnText = computed(() => (props.selectionMode !== "single" || !!props.startTime) && props.manualInput && !props.readonly)
const typedText = ref<string | null>(null)
const commitTypedText = () => {
	if (typedText.value === null) {
		return
	}
	const text = typedText.value
	typedText.value = null
	const next = parseTypedModel(text, mode.value, dateFormat.value, { minDate: props.minDate, maxDate: props.maxDate, disabledDates: props.disabledDates, disabledDays: props.disabledDays }, names.value, readModelDates(props.modelValue, mode.value, dateFormat.value)[0] ?? null, props.startTime)
	if (next === undefined || isSameModelValue(next, props.modelValue, mode.value, dateFormat.value)) {
		return
	}
	const picked = latestPickedDate(next, props.modelValue, mode.value, dateFormat.value)
	emit("update:modelValue", next)
	if (picked) {
		emit("date-select", picked)
	}
}
const onFieldInput = (event: Event, libraryInput: (event: Event) => void, isMenuOpen: boolean, openMenu: () => void) => {
	if (!readsOwnText.value) {
		libraryInput(event)
		return
	}
	typedText.value = (event.target as HTMLInputElement).value
	pressesInMenu.value = false
	if (!isMenuOpen) {
		openMenu()
	}
}
const onFieldEnter = (event: KeyboardEvent, libraryEnter: (event: KeyboardEvent) => void, closeMenu: () => void) => {
	if (!readsOwnText.value) {
		libraryEnter(event)
		return
	}
	event.preventDefault()
	commitTypedText()
	closeMenu()
}
const onFieldTab = (event: KeyboardEvent, libraryTab: (event: KeyboardEvent) => void, closeMenu: () => void) => {
	if (!readsOwnText.value) {
		libraryTab(event)
		return
	}
	commitTypedText()
	closeMenu()
}
const onFieldFocus = (event: FocusEvent, libraryFocus: () => void) => {
	if (!readsOwnText.value) {
		libraryFocus()
	}
	emit("focus", event)
}
const onFieldBlur = (event: FocusEvent, libraryBlur: () => void) => {
	if (readsOwnText.value && pressesInMenu.value) {
		typedText.value = null
	} else if (readsOwnText.value) {
		commitTypedText()
	} else {
		libraryBlur()
	}
	emit("blur", event)
}

const keepsMenuOpen = computed(() => props.showTime || props.selectionMode !== "single")

const teleportTarget = computed(() => {
	if (props.inline || props.appendTo === "self") {
		return false
	}
	return props.appendTo === "body" ? "body" : props.appendTo
})

const textInput = computed(() =>
	props.manualInput && !props.readonly
		? { enterSubmit: true, tabSubmit: true, openMenu: "open", rangeSeparator: RANGE_SEPARATOR, format: parseText }
		: false,
)

const sizeClass = computed(() => {
	if (props.size === "small") return "px-2.5 py-1.5 text-sm"
	if (props.size === "large") return "px-3.5 py-2.5 text-lg"
	return "px-3 py-2 text-base"
})

const inputClasses = computed(() => [
	"block w-full min-w-0 rounded-md border bg-white text-gray-700 shadow-sm transition-colors duration-200 placeholder:text-gray-400",
	"focus:outline-none focus:border-[var(--app-accent,var(--theme-color-0,#6b7280))]",
	sizeClass.value,
	props.invalid ? "border-red-400" : "border-gray-300 hover:border-gray-400",
	props.disabled ? "cursor-not-allowed bg-gray-100 text-gray-500" : "",
	!props.manualInput && !props.disabled ? "cursor-pointer" : "",
	props.showIcon && props.iconDisplay === "input" ? "pr-9" : "",
	props.showIcon && props.iconDisplay === "button" ? "rounded-r-none" : "",
	props.showClear && hasValue.value ? (props.showIcon && props.iconDisplay === "input" ? "!pr-14" : "pr-8") : "",
	props.inputClass,
])

const dayMeta = (date: Date) => ({
	day: date.getDate(),
	month: date.getMonth(),
	year: date.getFullYear(),
	today: startOfLocalDay(date).getTime() === startOfLocalDay(new Date()).getTime(),
	selectable: true,
})

defineExpose({
	show: () => picker.value?.openMenu(),
	hide: () => picker.value?.closeMenu(),
})
</script>

<template>
	<div v-bind="rootAttrs" class="app-date-picker relative" :class="fluid ? 'block w-full' : 'inline-block'">
		<VueDatePicker
			ref="picker"
			:model-value="internalValue"
			:range="selectionMode === 'range'"
			:multi-dates="selectionMode === 'multiple'"
			:month-picker="view === 'month' && !timeOnly"
			:year-picker="view === 'year' && !timeOnly"
			:time-picker="timeOnly"
			:time-config="{
				enableTimePicker: showTime || timeOnly,
				enableSeconds: showSeconds,
				is24: hourFormat !== '12',
				hoursIncrement: stepHour,
				minutesIncrement: stepMinute,
				minutesGridIncrement: stepMinute,
				secondsIncrement: stepSecond,
				startTime,
			}"
			:min-date="minDate ?? undefined"
			:max-date="maxDate ?? undefined"
			:disabled-dates="disabledDates ?? undefined"
			:filters="disabledDays ? { weekDays: disabledDays } : undefined"
			:hide-offset-dates="!showOtherMonths"
			:multi-calendars="numberOfMonths > 1 ? numberOfMonths : undefined"
			:inline="inline ? { input: false } : false"
			:text-input="textInput"
			:arrow-navigation="true"
			:formats="{ input: displayFormat }"
			:placeholder="placeholder"
			:disabled="disabled"
			:readonly="readonly"
			:input-attrs="{ clearable: false, required: !!required, name, id: inputId }"
			:locale="dateFnsLocale"
			:week-start="weekStart"
			:teleport="teleportTarget"
			:auto-apply="true"
			:config="{ closeOnAutoApply: !keepsMenuOpen, keepActionRow: showButtonBar, modeHeight: timeOnly ? 150 : 255 }"
			:ui="{ menu: menuClasses }"
			:aria-labels="{ input: (inputAttrs['aria-label'] as string | undefined) }"
			@update:model-value="onPickerUpdate"
			@open="onOpen"
			@closed="onClosed"
			@menu-mounted="focusMenu">
			<template #dp-input="{ value, isMenuOpen, onInput, onEnter, onTab, onBlur, onFocus, onKeypress, onPaste, openMenu, closeMenu, toggleMenu, onClear }">
				<div class="relative flex w-full items-stretch">
					<input
						v-bind="inputAttrs"
						:id="inputId"
						type="text"
						data-test-id="dp-input"
						autocomplete="off"
						:value="typedText ?? value"
						:placeholder="placeholder"
						:disabled="disabled"
						:readonly="readonly || !manualInput"
						:required="required"
						:name="name"
						:aria-invalid="invalid || undefined"
						:class="inputClasses"
						:style="inputStyle as any"
						@input="(event) => onFieldInput(event, onInput, isMenuOpen, openMenu)"
						@keydown.enter="(event) => onFieldEnter(event, onEnter, closeMenu)"
						@keydown.tab="(event) => onFieldTab(event, onTab, closeMenu)"
						@keydown.down="(event) => moveIntoMenu(event, isMenuOpen, openMenu)"
						@keydown.space="!manualInput && ($event.preventDefault(), toggleMenu())"
						@keypress="(event) => !readsOwnText && onKeypress(event)"
						@paste="(event) => !readsOwnText && onPaste(event)"
						@focus="(event) => onFieldFocus(event, onFocus)"
						@blur="(event) => onFieldBlur(event, onBlur)" />
					<button
						v-if="showClear && hasValue && !disabled && !readonly"
						type="button"
						class="absolute top-1/2 flex h-6 w-6 -translate-y-1/2 items-center justify-center rounded text-gray-400 transition-colors duration-200 hover:text-gray-600"
						:class="showIcon && iconDisplay === 'input' ? 'right-8' : showIcon ? 'right-12' : 'right-2'"
						:aria-label="ctrans('Clear')"
						@click.stop="() => { typedText = null; onClear(); emit('clear-click') }">
						<FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
					</button>
					<span v-if="showIcon && iconDisplay === 'input'" class="absolute right-3 top-1/2 flex -translate-y-1/2 items-center text-gray-400">
						<slot name="inputicon" :clickCallback="toggleMenu">
							<FontAwesomeIcon :icon="icon" fixed-width aria-hidden="true" class="cursor-pointer" @click="!disabled && toggleMenu()" />
						</slot>
					</span>
					<button
						v-else-if="showIcon"
						type="button"
						class="flex w-10 shrink-0 items-center justify-center rounded-r-md border border-l-0 border-gray-300 bg-gray-100 text-gray-600 transition-colors duration-200 hover:bg-gray-200 disabled:cursor-not-allowed disabled:opacity-60"
						:disabled="disabled"
						:aria-label="ctrans('Choose date')"
						@click="toggleMenu()">
						<slot name="dropdownicon">
							<FontAwesomeIcon :icon="icon" fixed-width aria-hidden="true" />
						</slot>
					</button>
				</div>
			</template>

			<template v-if="slots.date" #day="{ date }">
				<slot name="date" :date="dayMeta(date)" />
			</template>

			<template v-if="showButtonBar && !timeOnly" #action-row>
				<div class="flex w-full items-center justify-between gap-2">
					<button type="button" class="rounded px-2 py-1 text-sm text-gray-700 transition-colors duration-200 hover:bg-gray-100" @click="selectToday">
						{{ ctrans("Today") }}
					</button>
					<button type="button" class="rounded px-2 py-1 text-sm text-gray-700 transition-colors duration-200 hover:bg-gray-100" @click="clearValue">
						{{ ctrans("Clear") }}
					</button>
				</div>
			</template>
		</VueDatePicker>
	</div>
</template>

<style>
.app-date-picker .dp--main,
.app-date-picker .dp--input-wrap {
	width: 100%;
}

.app-date-picker.block .dp--outer-menu-wrap {
	flex: 1 1 auto;
	min-width: 0;
}

.dp--menu.app-date-picker-menu {
	--dp-font-family: inherit;
	--dp-font-size: 0.875rem;
	--dp-border-radius: 0.375rem;
	--dp-cell-border-radius: 9999px;
	--dp-cell-size: 2rem;
	--dp-primary-color: var(--app-accent, var(--theme-color-0, #374151));
	--dp-primary-text-color: var(--app-accent-text, #fff);
	--dp-primary-disabled-color: var(--app-accent-muted, #d1d5db);
	--dp-highlight-color: var(--app-accent-soft, #f3f4f6);
	--dp-hover-color: var(--tone-fill, #f3f4f6);
	--dp-hover-text-color: var(--tone-ink, #111827);
	--dp-text-color: var(--tone-ink-body, #374151);
	--dp-border-color: var(--tone-line, #e5e7eb);
	--dp-menu-border-color: var(--tone-line, #e5e7eb);
	--dp-range-between-dates-background-color: var(--app-accent-soft, #f3f4f6);
	--dp-range-between-dates-text-color: var(--tone-ink, #111827);
	--dp-range-between-border-color: var(--app-accent-soft, #f3f4f6);
	box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
}

.dp--menu.app-date-picker-menu-time {
	--dp-menu-min-width: 12.5rem;
	--dp-time-font-size: 1.5rem;
}

.dp--menu.app-date-picker-menu .dp--today {
	border-color: var(--app-accent, var(--theme-color-0, #374151));
}
</style>
