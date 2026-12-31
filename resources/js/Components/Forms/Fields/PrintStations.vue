<!--
  -  Author Louis Perez
  -  Created on 31-12-2026-13h-40m
  -  GitHub: https://github.com/louis-perez
  -  Copyright 2026
  -->

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from "vue"
import axios from "axios"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faClock, faDesktop, faPlus } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Select from "@/Components/Pure/Select.vue"
import PrintStationCodeDialog from "@/Components/PrintStations/PrintStationCodeDialog.vue"
import PrintStationState from "@/Components/PrintStations/PrintStationState.vue"
import TintaDownloads from "@/Components/PrintStations/TintaDownloads.vue"
import { ctrans } from "@/Composables/useTrans"
import { firstErrorOf } from "@/Composables/usePrinterOptions"
import type { PrintStationComputer, TintaDownload } from "@/types/PrintStation"

defineOptions({ inheritAttrs: false })

defineProps<{ fieldData?: { downloads?: TintaDownload[] } }>()

const REFRESH_EVERY_MS = 20000

const stations = ref<PrintStationComputer[] | null>(null)
const loadError = ref<string | null>(null)
const savingKey = ref<string | null>(null)
const failure = ref<{ stationId: number; message: string } | null>(null)
const attempts = ref(0)
const isCodeOpen = ref(false)
const stationForCode = ref<{ id: number; name: string; computer_name: string; isPaired: boolean } | null>(null)

const routes = [
	{ label: ctrans("Print station"), value: "station" },
	{ label: ctrans("PrintNode"), value: "printnode" },
]
const audiences = [
	{ label: ctrans("Only me"), value: "me" },
	{ label: ctrans("Everyone in my organisation"), value: "organisation" },
]

const load = async () => {
	try {
		stations.value = (await axios.get(route("grp.json.print_stations.mine"))).data.stations
		loadError.value = null
	} catch {
		if (!stations.value) {
			loadError.value = ctrans("Your computers could not be loaded, open this page again to try once more")
		}
	}
}

const save = async (station: PrintStationComputer, key: string, url: string, changes: Record<string, unknown>) => {
	savingKey.value = key
	failure.value = null
	try {
		await axios.patch(url, changes)
		await load()
	} catch (error) {
		failure.value = { stationId: station.id, message: firstErrorOf(error, ctrans("Could not save it, please try again")) }
		attempts.value++
	} finally {
		savingKey.value = null
	}
}

const openCode = (station: PrintStationComputer | null) => {
	stationForCode.value = station ? { id: station.id, name: station.name, computer_name: station.computer_name, isPaired: station.state !== "waiting" } : null
	isCodeOpen.value = true
}

let refreshing: ReturnType<typeof setInterval> | undefined

onMounted(() => {
	load()
	refreshing = setInterval(() => {
		if (!document.hidden && savingKey.value === null && stations.value?.length) {
			load()
		}
	}, REFRESH_EVERY_MS)
})
onBeforeUnmount(() => clearInterval(refreshing))
</script>

<template>
	<section :aria-label="ctrans('My computers')" class="flex w-full flex-col gap-3 border-t border-gray-200 pt-6">
		<div class="flex flex-wrap items-center justify-between gap-2.5">
			<h2 class="text-base font-semibold text-gray-800">{{ ctrans("My computers") }}</h2>
			<Button type="tertiary" size="s" :label="ctrans('Add a computer')" data-track="button:profile.print-station.add" @click="openCode(null)">
				<template #icon><FontAwesomeIcon :icon="faPlus" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
			</Button>
		</div>

		<TintaDownloads :downloads="fieldData?.downloads ?? []" />

		<p v-if="loadError" class="text-xs text-red-600">{{ loadError }}</p>
		<div v-else-if="!stations" class="h-24 skeleton rounded-lg" />
		<p v-else-if="!stations.length" class="text-sm text-gray-600">{{ ctrans("Add your own computer to print on its printers from aiku.") }}</p>

		<template v-for="station in stations ?? []" :key="station.id">
			<div v-if="station.state === 'waiting'" class="flex flex-wrap items-center gap-x-2.5 gap-y-1.5 rounded-lg border border-dashed border-gray-400 p-3.5 text-sm">
				<FontAwesomeIcon :icon="faClock" class="text-gray-500" fixed-width aria-hidden="true" />
				<b class="font-semibold text-gray-800">{{ station.name }}</b>
				<span class="flex-1 text-gray-600">{{ station.state_text }}</span>
				<button type="button" class="font-medium text-[var(--app-accent)] hover:underline" @click="openCode(station)">{{ ctrans("New code") }}</button>
			</div>

			<div v-else class="flex flex-col gap-3 rounded-lg border border-gray-200 p-3.5 text-sm">
				<div class="flex flex-wrap items-center gap-2.5">
					<FontAwesomeIcon :icon="faDesktop" class="text-gray-500" fixed-width aria-hidden="true" />
					<b class="font-semibold text-gray-800">{{ station.name }}</b>
					<span class="flex-1 text-gray-600">{{ station.computer }}</span>
					<PrintStationState :tone="station.state === 'online' ? 'ok' : 'off'" :text="station.state_text" />
				</div>

				<p v-if="!station.printers.length" class="text-gray-600">{{ ctrans("No printers found on this computer") }}</p>
				<div v-for="printer in station.printers" :key="printer.id" class="flex flex-col gap-1">
					<label class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-gray-600">
						<span class="min-w-40 flex-1">{{ ctrans(":printer prints through", { printer: printer.name }) }}</span>
						<Select
							:key="attempts"
							class="min-w-48 flex-1"
						size="small"
							:modelValue="printer.through"
							:options="routes"
							optionLabel="label"
							optionValue="value"
							:loading="savingKey === `printer-${printer.id}`"
							:disabled="!printer.is_set_up || savingKey !== null"
							@update:modelValue="(through) => save(station, `printer-${printer.id}`, route('grp.models.print_station.printer.update', { printStationPrinter: printer.id }), { is_enabled: through === 'station' })" />
					</label>
					<span v-if="!printer.is_set_up" class="text-xs text-gray-500">{{ printer.advice }}</span>
				</div>

				<label v-if="station.can_be_shared" class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-gray-600">
					<span class="min-w-40 flex-1">{{ ctrans("Who can print here") }}</span>
					<Select
						:key="attempts"
						class="min-w-48 flex-1"
						size="small"
						:modelValue="station.is_shared ? 'organisation' : 'me'"
						:options="audiences"
						optionLabel="label"
						optionValue="value"
						:loading="savingKey === `station-${station.id}`"
						:disabled="savingKey !== null"
						@update:modelValue="(audience) => save(station, `station-${station.id}`, route('grp.models.print_station.update', { printStation: station.id }), { is_shared: audience === 'organisation' })" />
				</label>
				<p v-if="failure?.stationId === station.id" class="text-xs text-red-600">{{ failure.message }}</p>
			</div>
		</template>

		<PrintStationCodeDialog
			v-model:visible="isCodeOpen"
			:storeRoute="{ name: 'grp.models.print_station.store' }"
			:station="stationForCode"
			isOwnComputer
			:downloads="fieldData?.downloads"
			@changed="load" />
	</section>
</template>
