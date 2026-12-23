<script setup lang="ts">
import { computed } from "vue"
import PureDatePicker from "@/Components/Pure/PureDatePicker.vue"
import { ctrans } from "@/Composables/useTrans"
import { dateToIso, isoToDate } from "@/Composables/datePickerValue"

const props = withDefaults(
	defineProps<{
		from: string | null | undefined
		to: string | null | undefined
		dateFormat?: string
		inputClass?: unknown
		fromLabel?: string
		toLabel?: string
		minDate?: Date | null
		maxDate?: Date | null
		disabled?: boolean
	}>(),
	{ dateFormat: "d M yy" },
)

const emit = defineEmits<{
	(e: "update:from", value: string): void
	(e: "update:to", value: string): void
	(e: "change", value: { from: string | null; to: string | null }): void
}>()

const fromDate = computed(() => isoToDate(props.from))
const toDate = computed(() => isoToDate(props.to))

const setDate = (key: "from" | "to", value: unknown) => {
	const iso = dateToIso(value as Date | null)
	if (!iso) {
		return
	}
	if (key === "from") {
		emit("update:from", iso)
		emit("change", { from: iso, to: props.to ?? null })
	} else {
		emit("update:to", iso)
		emit("change", { from: props.from ?? null, to: iso })
	}
}
</script>

<template>
	<div class="flex items-center gap-1.5">
		<PureDatePicker
			:modelValue="fromDate"
			:minDate="minDate ?? undefined"
			:maxDate="toDate ?? maxDate ?? undefined"
			:dateFormat="dateFormat"
			:manualInput="false"
			:disabled="disabled"
			showIcon
			iconDisplay="input"
			:inputClass="inputClass"
			:aria-label="fromLabel ?? ctrans('From')"
			@update:modelValue="setDate('from', $event)" />
		<span class="text-gray-400">–</span>
		<PureDatePicker
			:modelValue="toDate"
			:minDate="fromDate ?? minDate ?? undefined"
			:maxDate="maxDate ?? undefined"
			:dateFormat="dateFormat"
			:manualInput="false"
			:disabled="disabled"
			showIcon
			iconDisplay="input"
			:inputClass="inputClass"
			:aria-label="toLabel ?? ctrans('To')"
			@update:modelValue="setDate('to', $event)" />
	</div>
</template>
