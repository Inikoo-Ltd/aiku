<!--
  -  Author Louis Perez
  -  Created on 31-12-2026-13h-40m
  -  GitHub: https://github.com/louis-perez
  -  Copyright 2026
  -->

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue"
import axios from "axios"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faPrint, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import Select from "@/Components/Pure/Select.vue"
import PrintStationState from "@/Components/PrintStations/PrintStationState.vue"
import { ctrans } from "@/Composables/useTrans"
import { firstErrorOf, usePrinterOptions } from "@/Composables/usePrinterOptions"
import type { PrintStationPrinter } from "@/types/PrintStation"

const props = defineProps<{
	printer: PrintStationPrinter
	routes: { label: string; value: string }[]
	canEdit: boolean
	isSaving: boolean
	errorMessage: string | null
}>()

const emit = defineEmits<{ save: [changes: Record<string, unknown>] }>()

const ITS_OWN_PAPER = ""

const { load, replaceableOptions, isLoading, loadError } = usePrinterOptions(() => route("grp.profile.printers"))

const testStep = ref<"idle" | "sending" | "asking">("idle")
const testError = ref<string | null>(null)

const papers = computed(() => [
	{ label: ctrans("The printer's own setting"), value: ITS_OWN_PAPER },
	...props.printer.papers.map((paper) => ({ label: paper, value: paper })),
])
const counts = computed(() => [
	{ number: props.printer.counts.sent, label: ctrans("sent to the printer") },
	{ number: props.printer.counts.printnode, label: ctrans("through PrintNode") },
	{ number: props.printer.counts.no_answer, label: ctrans("no answer") },
])

const printTestLabel = async () => {
	testStep.value = "sending"
	testError.value = null
	try {
		await axios.post(route("grp.models.print_station.printer.test", { printStationPrinter: props.printer.id }))
		testStep.value = "asking"
	} catch (error) {
		testStep.value = "idle"
		testError.value = firstErrorOf(error, ctrans("The test label was not sent, please try again"))
	}
}

const answerTest = (hasWorked: boolean) => {
	testStep.value = "idle"
	emit("save", { test_worked: hasWorked })
}

watch(() => props.printer.id, () => {
	testStep.value = "idle"
	testError.value = null
})

onMounted(() => {
	if (props.canEdit) {
		load()
	}
})
</script>

<template>
	<aside :aria-label="ctrans('Printer')" class="flex flex-col gap-4 rounded-lg border border-gray-200 bg-white p-4 text-sm text-gray-700 shadow-md">
		<div>
			<h2 class="text-base font-semibold text-gray-800">{{ printer.name }}</h2>
			<div class="text-gray-600">{{ printer.station_name }}</div>
		</div>

		<div class="flex flex-col gap-1.5">
			<PrintStationState :tone="printer.tone" :text="printer.state_text" class="font-medium" />
			<p v-if="printer.advice">{{ printer.advice }}</p>
			<p v-if="errorMessage" class="text-xs text-red-600">{{ errorMessage }}</p>
		</div>

		<label class="flex flex-col gap-1.5 text-gray-600">
			{{ ctrans("Prints through") }}
			<Select
				:modelValue="printer.through"
				:options="routes"
				optionLabel="label"
				optionValue="value"
				size="small"
				fluid
				:disabled="!canEdit || !printer.is_set_up || isSaving"
				@update:modelValue="(through) => emit('save', { is_enabled: through === 'station' })" />
		</label>

		<label class="flex flex-col gap-1.5 text-gray-600">
			{{ ctrans("Replaces in PrintNode") }}
			<Select
				:modelValue="printer.printnode_printer_id"
				:options="replaceableOptions(printer.printnode_printer_id)"
				optionLabel="label"
				optionValue="value"
				filter
				size="small"
				fluid
				:loading="isLoading"
				:disabled="!canEdit || isSaving"
				:placeholder="ctrans('Choose a printer')"
				@before-show="load"
				@update:modelValue="(printNodePrinterId) => emit('save', { printnode_printer_id: printNodePrinterId })" />
			<span v-if="loadError" class="text-xs text-red-600">{{ loadError }}</span>
		</label>

		<div class="flex flex-col gap-1">
			<span class="text-gray-600">{{ ctrans("Used by") }}</span>
			<span class="text-gray-800">{{ printer.used_by }}</span>
		</div>

		<div class="flex flex-col gap-1.5">
			<label class="flex flex-col gap-1.5 text-gray-600">
				{{ ctrans("Paper when a label names none") }}
				<Select
					:modelValue="printer.paper ?? ITS_OWN_PAPER"
					:options="papers"
					optionLabel="label"
					optionValue="value"
					size="small"
					fluid
					:disabled="!canEdit || isSaving"
					@update:modelValue="(paper) => emit('save', { paper: paper || null })" />
			</label>
			<label class="flex min-h-7 items-center gap-2" :class="canEdit ? 'cursor-pointer' : 'opacity-60'">
				<Checkbox :modelValue="printer.shrink_to_fit" binary :readonly="!canEdit || isSaving" @update:modelValue="(isShrunk) => emit('save', { shrink_to_fit: isShrunk })" />
				{{ ctrans("Shrink larger labels to fit") }}
			</label>
		</div>

		<div class="flex flex-col gap-2 border-t border-gray-200 pt-3">
			<span class="text-gray-600">{{ ctrans("Last 24 hours") }}</span>
			<div class="flex gap-3">
				<div v-for="count in counts" :key="count.label" class="flex flex-1 flex-col">
					<b class="text-xl font-semibold tabular-nums text-gray-800">{{ count.number }}</b>
					<span class="text-xs text-gray-600">{{ count.label }}</span>
				</div>
			</div>
		</div>

		<template v-if="canEdit">
			<div v-if="testStep === 'asking'" class="flex flex-col gap-2.5">
				<div>{{ ctrans("Test label sent.") }} <b class="font-semibold">{{ ctrans("Did it come out?") }}</b></div>
				<div class="flex gap-2.5">
					<Button type="tertiary" full :label="ctrans('Yes')" @click="answerTest(true)">
						<template #icon><FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" /></template>
					</Button>
					<Button type="tertiary" full :label="ctrans('No')" @click="answerTest(false)">
						<template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
					</Button>
				</div>
			</div>
			<div v-else class="flex flex-col gap-1.5">
				<Button type="tertiary" full :label="ctrans('Print test label')" :loading="testStep === 'sending'" data-track="action:print-station.test-label" @click="printTestLabel">
					<template #icon><FontAwesomeIcon :icon="faPrint" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
				</Button>
				<p v-if="testError" class="text-xs text-red-600">{{ testError }}</p>
			</div>
		</template>
	</aside>
</template>
