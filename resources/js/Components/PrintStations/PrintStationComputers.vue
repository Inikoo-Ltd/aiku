<!--
  -  Author Louis Perez
  -  Created on 31-12-2026-13h-40m
  -  GitHub: https://github.com/louis-perez
  -  Copyright 2026
  -->

<script setup lang="ts">
import { computed, nextTick, ref } from "vue"
import { router, usePoll } from "@inertiajs/vue3"
import axios from "axios"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faClock, faDesktop, faSearch } from "@fal"
import Select from "@/Components/Pure/Select.vue"
import PrintStationState from "@/Components/PrintStations/PrintStationState.vue"
import PrintStationPrinterPanel from "@/Components/PrintStations/PrintStationPrinterPanel.vue"
import { ctrans } from "@/Composables/useTrans"
import { firstErrorOf } from "@/Composables/usePrinterOptions"
import type { PrintStationComputer, PrintStationPrinter, PrintStationsOverview } from "@/types/PrintStation"

const props = defineProps<{
	data: PrintStationsOverview
	canEdit: boolean
}>()

const emit = defineEmits<{ renew: [station: PrintStationComputer] }>()

const REFRESH_EVERY_MS = 20000

usePoll(REFRESH_EVERY_MS, { only: ["computers"] })

const routes = [
	{ label: ctrans("Print station"), value: "station" },
	{ label: ctrans("PrintNode"), value: "printnode" },
]

const search = ref("")
const pickedId = ref<number | null>(null)
const savingId = ref<number | null>(null)
const failure = ref<{ id: number; message: string } | null>(null)
const attempts = ref(0)
const panel = ref<HTMLElement | null>(null)

const connected = computed(() => props.data.stations.filter((station) => station.state !== "waiting"))
const waiting = computed(() => props.data.stations.filter((station) => station.state === "waiting"))
const printers = computed(() => connected.value.flatMap((station) => station.printers))
const picked = computed(() => printers.value.find((printer) => printer.id === (pickedId.value ?? props.data.attention[0]?.printer_id)) ?? printers.value[0] ?? null)

const matches = (text: string) => text.toLowerCase().includes(search.value.trim().toLowerCase())
const shown = computed(() => connected.value
	.map((station) => ({ ...station, printers: matches(`${station.name} ${station.computer}`) ? station.printers : station.printers.filter((printer) => matches(printer.name)) }))
	.filter((station) => station.printers.length || matches(`${station.name} ${station.computer}`)))

const pick = async (printerId: number) => {
	pickedId.value = printerId
	await nextTick()
	panel.value?.scrollIntoView({ block: "nearest", behavior: "smooth" })
}

const save = async (printer: PrintStationPrinter, changes: Record<string, unknown>) => {
	pickedId.value = printer.id
	savingId.value = printer.id
	failure.value = null
	try {
		await axios.patch(route("grp.models.print_station.printer.update", { printStationPrinter: printer.id }), changes)
		router.reload({ only: ["computers"], onFinish: () => (savingId.value = null) })
	} catch (error) {
		failure.value = { id: printer.id, message: firstErrorOf(error, ctrans("Could not save it, please try again")) }
		attempts.value++
		savingId.value = null
	}
}
</script>

<template>
	<p v-if="!data.stations.length" class="p-4 text-sm text-gray-600">
		{{ ctrans("No computers yet. Add the computer of a packing bench to print its labels without PrintNode.") }}
	</p>

	<div v-else class="flex flex-col items-stretch gap-5 p-4 lg:flex-row lg:items-start">
		<div class="flex min-w-0 flex-1 flex-col gap-4">
			<section v-if="data.attention.length" :aria-label="ctrans('Needs attention')" class="flex flex-col gap-1.5 rounded-lg border border-amber-300 bg-amber-50 px-3.5 py-3 text-sm text-gray-800">
				<b class="font-semibold">{{ data.attention.length === 1 ? ctrans("1 needs attention") : ctrans(":count need attention", { count: data.attention.length }) }}</b>
				<div v-for="item in data.attention" :key="item.printer_id" class="flex flex-wrap items-center gap-x-3 gap-y-1">
					<span class="min-w-64 flex-1">{{ item.text }}</span>
					<button type="button" class="font-medium text-[var(--app-accent)] hover:underline" @click="pick(item.printer_id)">{{ ctrans("See printer") }}</button>
				</div>
			</section>

			<div v-if="connected.length" class="flex flex-wrap items-center gap-3">
				<label class="flex h-9 w-full max-w-72 items-center gap-2 rounded-md border border-gray-300 bg-white px-2.5 text-gray-500 focus-within:border-[var(--app-accent)]">
					<FontAwesomeIcon :icon="faSearch" fixed-width aria-hidden="true" />
					<input v-model="search" type="search" :placeholder="ctrans('Printer or computer')" :aria-label="ctrans('Printer or computer')" class="w-full border-0 bg-transparent p-0 text-sm text-gray-800 focus:ring-0" />
				</label>
				<span class="flex-1 text-right text-sm text-gray-700">
					<b class="font-semibold text-gray-800">{{ ctrans(":switched of :total", { switched: data.switched, total: data.total }) }}</b>
					{{ ctrans("printers on print stations") }}
				</span>
			</div>

			<p v-if="connected.length && !shown.length" class="text-sm text-gray-600">{{ ctrans("Nothing found") }}</p>

			<section v-for="station in shown" :key="station.id" :aria-label="station.name" class="overflow-hidden rounded-lg border border-gray-200">
				<div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 px-3.5 py-2.5 text-sm">
					<FontAwesomeIcon :icon="faDesktop" class="text-gray-500" fixed-width aria-hidden="true" />
					<h2 class="text-base font-semibold text-gray-800">{{ station.name }}</h2>
					<span class="text-gray-600">{{ station.computer }}</span>
					<PrintStationState :tone="station.state === 'online' ? 'ok' : 'off'" :text="station.state_text" class="flex-1 font-medium" />
					<button v-if="canEdit" type="button" class="font-medium text-[var(--app-accent)] hover:underline" @click="emit('renew', station)">{{ ctrans("Replace computer") }}</button>
				</div>
				<div class="overflow-x-auto">
					<table class="w-full min-w-[40rem] text-left text-sm text-gray-600">
						<thead class="border-y border-gray-200 bg-gray-50">
							<tr>
								<th scope="col" class="w-[27%] whitespace-nowrap px-3.5 py-2 font-normal">{{ ctrans("Printer") }}</th>
								<th scope="col" class="w-[35%] whitespace-nowrap px-3.5 py-2 font-normal">{{ ctrans("State") }}</th>
								<th scope="col" class="w-[21%] whitespace-nowrap px-3.5 py-2 font-normal">{{ ctrans("Prints through") }}</th>
								<th scope="col" class="w-[17%] whitespace-nowrap px-3.5 py-2 font-normal">{{ ctrans("Last print") }}</th>
							</tr>
						</thead>
						<tbody class="divide-y divide-gray-100">
							<tr v-if="!station.printers.length">
								<td colspan="4" class="px-3.5 py-3">{{ ctrans("No printers found on this computer") }}</td>
							</tr>
							<tr v-for="printer in station.printers" :key="printer.id" class="hover:bg-gray-50">
								<th scope="row" class="px-3.5 py-2">
									<button
										type="button"
										class="-mx-1.5 rounded px-1.5 py-1 text-left font-semibold text-[var(--app-accent)] hover:underline"
										:class="{ 'bg-[var(--app-accent-soft)]': picked?.id === printer.id }"
										:aria-pressed="picked?.id === printer.id"
										@click="pick(printer.id)">
										{{ printer.name }}
									</button>
								</th>
								<td class="px-3.5 py-2"><PrintStationState :tone="printer.tone" :text="printer.state_text" /></td>
								<td class="px-3.5 py-2">
									<Select
										:key="`${printer.id}-${attempts}`"
										:modelValue="printer.through"
										:options="routes"
										optionLabel="label"
										optionValue="value"
										size="small"
										fluid
										:ariaLabel="ctrans(':printer prints through', { printer: printer.name })"
										:loading="savingId === printer.id"
										:disabled="!canEdit || !printer.is_set_up || savingId === printer.id"
										@update:modelValue="(through) => save(printer, { is_enabled: through === 'station' })" />
								</td>
								<td class="whitespace-nowrap px-3.5 py-2">{{ printer.last_print }}</td>
							</tr>
						</tbody>
					</table>
				</div>
			</section>

			<section v-for="station in waiting" :key="station.id" :aria-label="station.name" class="flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded-lg border border-dashed border-gray-400 px-3.5 py-2.5 text-sm">
				<FontAwesomeIcon :icon="faClock" class="text-gray-500" fixed-width aria-hidden="true" />
				<h2 class="text-base font-semibold text-gray-800">{{ station.name }}</h2>
				<span class="flex-1 text-gray-600">{{ station.state_text }}</span>
				<button v-if="canEdit" type="button" class="font-medium text-[var(--app-accent)] hover:underline" @click="emit('renew', station)">{{ ctrans("New code") }}</button>
			</section>
		</div>

		<div v-if="picked" ref="panel" class="w-full lg:w-80 lg:shrink-0">
			<PrintStationPrinterPanel
				:key="`${picked.id}-${attempts}`"
				:printer="picked"
				:routes="routes"
				:canEdit="canEdit"
				:isSaving="savingId === picked.id"
				:errorMessage="failure?.id === picked.id ? failure.message : null"
				@save="(changes) => save(picked!, changes)" />
		</div>
	</div>
</template>
