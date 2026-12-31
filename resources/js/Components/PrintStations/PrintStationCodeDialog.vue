<!--
  -  Author Louis Perez
  -  Created on 31-12-2026-13h-40m
  -  GitHub: https://github.com/louis-perez
  -  Copyright 2026
  -->

<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue"
import axios from "axios"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faClock, faCopy, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import InputText from "@/Components/Pure/InputText.vue"
import Select from "@/Components/Pure/Select.vue"
import PrintStationState from "@/Components/PrintStations/PrintStationState.vue"
import { ctrans } from "@/Composables/useTrans"
import { firstErrorOf, usePrinterOptions } from "@/Composables/usePrinterOptions"
import type { TintaDownload } from "@/types/PrintStation"
import type { routeType } from "@/types/route"

type Step = "name" | "replace" | "code" | "connected"
type FoundPrinter = { id: number; name: string; is_enabled: boolean; printnode_printer_id: number | null }

const props = defineProps<{
	storeRoute: routeType
	station: { id: number; name: string; computer_name: string; isPaired: boolean } | null
	isOwnComputer?: boolean
	downloads?: TintaDownload[]
}>()

const emit = defineEmits<{ changed: [] }>()
const visible = defineModel<boolean>("visible", { required: true })

const ASK_EVERY_MS = 3000
const LOOK_FOR_PRINTERS_TIMES = 5

const step = ref<Step>("name")
const name = ref("")
const stationId = ref<number | null>(null)
const stationName = ref("")
const code = ref("")
const secondsLeft = ref(0)
const isBusy = ref(false)
const errorMessage = ref<string | null>(null)
const isCopied = ref(false)
const computer = ref("")
const printers = ref<FoundPrinter[]>([])
const printerErrors = ref<Record<number, string>>({})
const timesWithoutPrinters = ref(0)
const hasChanged = ref(false)

const { load: loadPrinters, replaceableOptions, isLoading: isLoadingPrinters, loadError } = usePrinterOptions(() => (props.isOwnComputer ? null : route("grp.profile.printers")))

let asking: ReturnType<typeof setTimeout> | undefined
let ticking: ReturnType<typeof setInterval> | undefined

const stopWaiting = () => {
	clearTimeout(asking)
	clearInterval(ticking)
}

const header = computed(() => {
	if (step.value === "name") {
		return ctrans("Add computer")
	}
	return step.value === "replace" ? ctrans("Replace the computer of :name?", { name: stationName.value }) : stationName.value
})
const readableCode = computed(() => `${code.value.slice(0, 4)}-${code.value.slice(4)}`)
const timeLeft = computed(() => `${Math.floor(secondsLeft.value / 60)}:${String(secondsLeft.value % 60).padStart(2, "0")}`)
const isLookingForPrinters = computed(() => !printers.value.length && timesWithoutPrinters.value < LOOK_FOR_PRINTERS_TIMES)

const foundText = computed(() => {
	if (isLookingForPrinters.value) {
		return ctrans("Looking for its printers")
	}
	if (!printers.value.length) {
		return ctrans("No printers found on it yet. They appear here once they are added to that computer.")
	}
	if (printers.value.length === 1) {
		return ctrans("1 printer found. It keeps printing through PrintNode until you switch it.")
	}
	return printers.value.length === 2
		? ctrans("2 printers found. Both keep printing through PrintNode until you switch them.")
		: ctrans(":count printers found. They all keep printing through PrintNode until you switch them.", { count: printers.value.length })
})

const ask = async () => {
	const asked = stationId.value
	try {
		const { data } = await axios.get(route("grp.json.print_stations.connection", { printStation: asked }))
		if (!visible.value || asked !== stationId.value) {
			return
		}
		if (data.is_connected) {
			clearInterval(ticking)
			step.value = "connected"
			computer.value = data.computer
			printers.value = data.printers
			loadPrinters()
			if (data.printers.length || ++timesWithoutPrinters.value >= LOOK_FOR_PRINTERS_TIMES) {
				return
			}
		} else {
			secondsLeft.value = data.seconds_left
			if (secondsLeft.value <= 0) {
				return
			}
		}
	} catch (error) {
		console.error(error)
	}
	if (visible.value && asked === stationId.value) {
		asking = setTimeout(ask, ASK_EVERY_MS)
	}
}

const showCode = (issued: { id: number; name: string; code: string }) => {
	stopWaiting()
	hasChanged.value = true
	stationId.value = issued.id
	stationName.value = issued.name
	code.value = issued.code
	secondsLeft.value = 15 * 60
	timesWithoutPrinters.value = 0
	isCopied.value = false
	step.value = "code"
	ticking = setInterval(() => (secondsLeft.value = Math.max(0, secondsLeft.value - 1)), 1000)
	asking = setTimeout(ask, ASK_EVERY_MS)
}

const request = async (url: string, body: Record<string, unknown> = {}) => {
	isBusy.value = true
	errorMessage.value = null
	try {
		showCode((await axios.post(url, body)).data)
	} catch (error) {
		errorMessage.value = firstErrorOf(error, ctrans("Could not make a code, please try again"))
	} finally {
		isBusy.value = false
	}
}

const add = () => request(route(props.storeRoute.name, props.storeRoute.parameters), { name: name.value })
const renew = () => request(route("grp.models.print_station.code", { printStation: stationId.value }))

const copyCode = async () => {
	await navigator.clipboard.writeText(readableCode.value)
	isCopied.value = true
}

const finish = async () => {
	isBusy.value = true
	printerErrors.value = {}
	for (const printer of props.isOwnComputer ? [] : printers.value) {
		if (printer.printnode_printer_id === null) {
			continue
		}
		try {
			await axios.patch(route("grp.models.print_station.printer.update", { printStationPrinter: printer.id }), { printnode_printer_id: printer.printnode_printer_id })
		} catch (error) {
			printerErrors.value[printer.id] = firstErrorOf(error, ctrans("Could not save it, please try again"))
		}
	}
	isBusy.value = false
	if (!Object.keys(printerErrors.value).length) {
		visible.value = false
	}
}

watch(visible, (isVisible) => {
	stopWaiting()
	if (!isVisible) {
		if (hasChanged.value) {
			emit("changed")
		}
		return
	}
	hasChanged.value = false
	errorMessage.value = null
	printerErrors.value = {}
	printers.value = []
	name.value = ""
	code.value = ""
	stationId.value = props.station?.id ?? null
	stationName.value = props.station?.name ?? ""
	step.value = props.station ? (props.station.isPaired ? "replace" : "code") : "name"
	if (step.value === "code") {
		renew()
	}
})

onBeforeUnmount(stopWaiting)
</script>

<template>
	<Dialog v-model:visible="visible" modal :header="header" :draggable="false" :style="{ width: '27rem', maxWidth: 'calc(100vw - 2rem)' }">
		<div class="flex flex-col gap-4 text-sm text-gray-700">
			<form v-if="step === 'name'" id="print-station-name" class="flex flex-col gap-4" @submit.prevent="add">
				<label class="flex flex-col gap-1.5">
					<span>{{ ctrans("Name of the bench or desk") }} <span class="text-red-600">*</span></span>
					<InputText v-model="name" autofocus maxlength="64" fluid :invalid="!!errorMessage" />
					<span v-if="errorMessage" class="text-xs text-red-600">{{ errorMessage }}</span>
				</label>
				<p>{{ ctrans("Next you get a code to type into Tinta on that computer. Nothing changes for anyone's printing yet.") }}</p>
			</form>

			<template v-else-if="step === 'replace'">
				<p>{{ ctrans(":computer stops printing for aiku as soon as you make a new code. PrintNode prints its labels until the new computer is connected.", { computer: station?.computer_name ?? "" }) }}</p>
				<p>{{ ctrans("The name stays. Afterwards, check which PrintNode printer each new printer replaces.") }}</p>
				<p v-if="errorMessage" class="text-xs text-red-600">{{ errorMessage }}</p>
			</template>

			<template v-else-if="step === 'code'">
				<p v-if="errorMessage" class="text-xs text-red-600">{{ errorMessage }}</p>
				<div v-else-if="!code" class="h-20 skeleton rounded-lg" />
				<template v-else>
					<div class="flex items-center justify-between gap-3 rounded-lg bg-[var(--app-accent-soft)] px-4 py-4" :class="{ 'opacity-50': secondsLeft === 0 }">
						<span class="whitespace-nowrap font-mono text-3xl font-bold tracking-wide text-gray-900">{{ readableCode }}</span>
						<button type="button" class="flex items-center gap-1.5 rounded p-2 text-[var(--app-accent)] hover:bg-white/60" :aria-label="ctrans('Copy the code')" data-track="action:print-station.code.copy" @click="copyCode">
							<FontAwesomeIcon :icon="faCopy" class="text-lg" fixed-width aria-hidden="true" />
							<span v-if="isCopied" class="text-xs">{{ ctrans("Copied") }}</span>
						</button>
					</div>
					<p v-if="secondsLeft > 0" class="text-gray-800">{{ ctrans("Works once, for another") }} <b class="font-semibold tabular-nums">{{ timeLeft }}</b></p>
					<p v-else class="text-gray-800">{{ ctrans("This code has run out. Make a new one.") }}</p>
					<ol class="list-decimal space-y-1 pl-5">
						<li>
							{{ ctrans("Install Tinta on that computer.") }}
							<span v-if="downloads?.length" class="flex flex-wrap gap-x-3">
								<a v-for="download in downloads" :key="download.platform" :href="download.url" class="font-medium text-[var(--app-accent)] hover:underline" data-track="link:print-station.tinta.download">{{ ctrans("Download for :system", { system: download.label }) }}</a>
							</span>
						</li>
						<li>{{ ctrans("Open it and type this code") }}</li>
						<li>{{ ctrans("Leave this open to see it connect") }}</li>
					</ol>
					<div v-if="secondsLeft > 0" class="flex items-center gap-2 text-gray-600">
						<FontAwesomeIcon :icon="faClock" fixed-width aria-hidden="true" />
						{{ ctrans("Waiting for the computer") }}
					</div>
				</template>
			</template>

			<template v-else>
				<PrintStationState tone="ok" :text="ctrans('Connected to :computer', { computer })" class="text-base font-medium" />
				<p class="flex items-center gap-2"><LoadingIcon v-if="isLookingForPrinters" />{{ foundText }}</p>
				<div v-for="printer in printers" :key="printer.id" class="flex flex-col gap-1.5 rounded-lg border border-gray-200 p-3">
					<b class="font-semibold text-gray-800">{{ printer.name }}</b>
					<label v-if="!isOwnComputer" class="flex flex-col gap-1 text-gray-600">
						{{ ctrans("Replaces in PrintNode") }}
						<Select
							v-model="printer.printnode_printer_id"
							:options="replaceableOptions(printer.printnode_printer_id)"
							optionLabel="label"
							optionValue="value"
							filter
							size="small"
							fluid
							:loading="isLoadingPrinters"
							:placeholder="ctrans('Choose a printer')"
							@before-show="loadPrinters" />
					</label>
					<span v-if="printerErrors[printer.id]" class="text-xs text-red-600">{{ printerErrors[printer.id] }}</span>
				</div>
				<p v-if="loadError && !isOwnComputer" class="text-xs text-red-600">{{ loadError }}</p>
			</template>
		</div>

		<template #footer>
			<div class="flex w-full gap-2">
				<template v-if="step === 'name' || step === 'replace'">
					<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
						<template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
					</Button>
					<Button v-if="step === 'name'" type="primary" nativeType="submit" form="print-station-name" full :loading="isBusy" :label="ctrans('Show the code')" data-track="action:print-station.add" />
					<Button v-else type="primary" full :loading="isBusy" :label="ctrans('Make a new code')" data-track="action:print-station.replace" @click="renew" />
				</template>
				<template v-else-if="step === 'code'">
					<Button type="tertiary" full :label="ctrans('Close')" @click="visible = false" />
					<Button v-if="errorMessage || (code && secondsLeft === 0)" type="primary" full :loading="isBusy" :label="ctrans('New code')" @click="renew" />
				</template>
				<Button v-else type="primary" full :loading="isBusy" :label="ctrans('Done')" @click="finish" />
			</div>
		</template>
	</Dialog>
</template>
