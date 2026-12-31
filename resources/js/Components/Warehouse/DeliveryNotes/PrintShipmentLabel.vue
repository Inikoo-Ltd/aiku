<!--
  -  Author Louis Perez
  -  Created on 31-12-2026-13h-40m
  -  GitHub: https://github.com/louis-perez
  -  Copyright 2026
  -->

<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from "vue"
import axios from "axios"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBan, faCheckCircle, faPrint, faRedo, faTimes, faUser } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import { ctrans } from "@/Composables/useTrans"
import { twBreakPoint } from "@/Composables/useWindowSize"
import { firstErrorOf } from "@/Composables/usePrinterOptions"

const props = defineProps<{
	shipment: { id: number; label_url?: string | null; combined_label_url?: string | null }
	benches?: { current: number | null; options: { id: number; code: string; printer: string }[] } | null
}>()

const OWN_PRINTER = 0
const ASK_EVERY_MS = 2000
const ASK_TIMES = 12

const chosenId = ref<number | null>(null)
const isChoosing = ref(false)
const isPrinting = ref(false)
const sentTo = ref<string | null>(null)
const failure = ref<string | null>(null)

let asking: ReturnType<typeof setTimeout> | undefined
let printNumber = 0

const benchId = computed(() => chosenId.value ?? props.benches?.current ?? OWN_PRINTER)
const bench = computed(() => props.benches?.options.find((option) => option.id === benchId.value) ?? null)
const pdfUrl = computed(() => props.shipment.combined_label_url || props.shipment.label_url || null)
const size = computed(() => (twBreakPoint().includes("lg") ? "xs" : undefined))

const followUp = (jobId: number, asked: number, timesLeft: number) => {
	asking = setTimeout(async () => {
		try {
			const { data } = await axios.get(route("grp.json.print_station_jobs.outcome", { printStationJob: jobId }))
			if (asked !== printNumber) {
				return
			}
			if (data.message) {
				sentTo.value = null
				failure.value = data.message
			}
			if (data.is_final) {
				return
			}
		} catch (error) {
			console.error(error)
		}
		if (timesLeft > 1 && asked === printNumber) {
			followUp(jobId, asked, timesLeft - 1)
		}
	}, ASK_EVERY_MS)
}

const print = async () => {
	clearTimeout(asking)
	const asked = ++printNumber
	isPrinting.value = true
	sentTo.value = null
	failure.value = null
	try {
		const { data } = await axios.post(route("grp.models.printing.shipment.label", { shipment: props.shipment.id }), chosenId.value === null ? {} : { packing_bench: chosenId.value })
		if (data.state === "error") {
			failure.value = ctrans("Check the printer and print it again.")
			return
		}
		sentTo.value = bench.value ? ctrans("Label sent to the printer at :bench", { bench: bench.value.code }) : ctrans("Label sent to the printer")
		if (data.source === "print-station") {
			followUp(data.id, asked, ASK_TIMES)
		}
	} catch (error) {
		failure.value = firstErrorOf(error, ctrans("Check the printer and print it again."))
	} finally {
		isPrinting.value = false
	}
}

const choose = (id: number) => {
	chosenId.value = id
	sentTo.value = null
	failure.value = null
	isChoosing.value = false
}

onBeforeUnmount(() => {
	printNumber++
	clearTimeout(asking)
})
</script>

<template>
	<div class="mt-1.5 flex flex-col gap-2 text-sm text-gray-700">
		<div v-if="benches" class="flex items-center justify-between gap-3">
			<div>
				<b class="font-semibold text-gray-800">{{ bench ? ctrans("Prints at :bench", { bench: bench.code }) : ctrans("Prints at your own printer") }}</b>
				<div v-if="bench" class="text-gray-600">{{ bench.printer }}</div>
			</div>
			<button type="button" class="font-medium text-[var(--app-accent)] hover:underline" @click="isChoosing = true">{{ ctrans("Change") }}</button>
		</div>

		<div v-if="sentTo" role="status" class="flex gap-2 rounded-lg border border-green-300 bg-green-50 px-3 py-2 text-gray-800">
			<FontAwesomeIcon :icon="faCheckCircle" class="mt-0.5 text-green-700" fixed-width aria-hidden="true" />
			{{ sentTo }}
		</div>

		<div v-if="failure" role="alert" class="flex gap-2 rounded-lg border border-red-300 bg-red-50 px-3 py-2 text-gray-800">
			<FontAwesomeIcon :icon="faBan" class="mt-0.5 text-red-700" fixed-width aria-hidden="true" />
			<div class="flex flex-1 flex-col gap-2">
				<div><b class="font-semibold">{{ ctrans("The label did not print.") }}</b> {{ failure }}</div>
				<div class="flex flex-wrap gap-2">
					<Button type="tertiary" size="xs" :label="ctrans('Print again')" :loading="isPrinting" @click="print">
						<template #icon><FontAwesomeIcon :icon="faRedo" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
					</Button>
					<a v-if="pdfUrl" :href="pdfUrl" target="_blank" rel="noopener"><Button type="tertiary" size="xs" :label="ctrans('Open the PDF')" /></a>
				</div>
			</div>
		</div>

		<Button v-else type="tertiary" full :size="size" :label="ctrans('Print label')" :loading="isPrinting" data-track="action:shipment.label.print" @click="print">
			<template #icon><FontAwesomeIcon :icon="faPrint" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
		</Button>

		<Dialog v-if="benches" v-model:visible="isChoosing" modal :header="ctrans('Where should the label come out?')" :draggable="false" :style="{ width: '30rem', maxWidth: 'calc(100vw - 2rem)' }">
			<div class="grid grid-cols-3 gap-3 sm:grid-cols-4">
				<button
					v-for="option in benches.options"
					:key="option.id"
					type="button"
					class="flex h-20 items-center justify-center whitespace-nowrap rounded-lg border text-2xl font-bold text-gray-800 hover:border-[var(--app-accent)] hover:bg-[var(--app-accent-soft)]"
					:class="option.id === benchId ? 'border-[var(--app-accent)] bg-[var(--app-accent-soft)]' : 'border-gray-300 bg-gray-50'"
					:aria-pressed="option.id === benchId"
					@click="choose(option.id)">
					{{ option.code }}
				</button>
				<button
					type="button"
					class="flex h-20 flex-col items-center justify-center gap-1 rounded-lg border px-1 text-xs font-medium text-gray-700 hover:border-[var(--app-accent)] hover:bg-[var(--app-accent-soft)]"
					:class="benchId === OWN_PRINTER ? 'border-[var(--app-accent)] bg-[var(--app-accent-soft)]' : 'border-gray-300 bg-gray-50'"
					:aria-pressed="benchId === OWN_PRINTER"
					@click="choose(OWN_PRINTER)">
					<FontAwesomeIcon :icon="faUser" class="text-lg text-gray-500" fixed-width aria-hidden="true" />
					{{ ctrans("My own printer") }}
				</button>
			</div>
			<template #footer>
				<div class="flex w-full gap-2">
					<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isChoosing = false">
						<template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
					</Button>
				</div>
			</template>
		</Dialog>
	</div>
</template>
