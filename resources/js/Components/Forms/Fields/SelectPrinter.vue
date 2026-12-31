<script setup lang="ts">
import { computed, onMounted, ref } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBan, faCheckCircle, faDesktop } from "@fal"
import { faChevronDown } from "@fas"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import { ctrans } from "@/Composables/useTrans"
import { usePrinterOptions } from "@/Composables/usePrinterOptions"
import type { PrinterOption } from "@/types/PrintStation"

const props = defineProps<{
	form: any
	fieldName: string
	fieldData: {
		placeholder?: string
		emptyLabel?: string
		valueLabel?: string | null
		note?: string
		fetchRoute: { name: string; parameters?: Record<string, unknown> }
	}
}>()

const { options, isLoading, loadError, load } = usePrinterOptions(() => route(props.fieldData.fetchRoute.name, props.fieldData.fetchRoute.parameters ?? {}))

const isOpen = ref(false)
const search = ref("")
const areHiddenShown = ref(false)
const valueAtStart = props.form[props.fieldName]

const value = computed<number | null>(() => (props.form[props.fieldName] ? Number(props.form[props.fieldName]) : null))
const chosen = computed(() => options.value.find((option) => option.value === value.value))
const label = computed(() => {
	if (value.value === null) {
		return props.fieldData.emptyLabel ?? props.fieldData.placeholder ?? ctrans("Select a printer")
	}
	if (chosen.value) {
		return chosen.value.label
	}
	return props.form[props.fieldName] === valueAtStart && props.fieldData.valueLabel ? props.fieldData.valueLabel : ctrans("Printer :number", { number: value.value })
})

const isHidden = (option: PrinterOption) => option.is_virtual && option.value !== value.value
const hiddenNames = computed(() => [...new Set(options.value.filter(isHidden).map((option) => option.name))])
const hiddenText = computed(() => {
	const names = hiddenNames.value
	const list = names.length > 1 ? ctrans(":names and :last", { names: names.slice(0, -1).join(", "), last: names[names.length - 1] }) : names[0]
	return ctrans(":count hidden: :names", { count: options.value.filter(isHidden).length, names: list })
})

const groups = computed(() => {
	const wanted = search.value.trim().toLowerCase()
	const found = new Map<string, PrinterOption[]>()
	for (const option of options.value) {
		if ((isHidden(option) && !areHiddenShown.value) || !`${option.label} ${option.group} ${option.value}`.toLowerCase().includes(wanted)) {
			continue
		}
		found.set(option.group, [...(found.get(option.group) ?? []), option])
	}
	return [...found]
})

const open = () => {
	isOpen.value = true
	search.value = ""
	areHiddenShown.value = false
	load()
}

const choose = (printerId: number | null) => {
	props.form[props.fieldName] = printerId
	isOpen.value = false
}

onMounted(load)
</script>

<template>
	<div>
		<button
			type="button"
			class="flex w-full items-center justify-between gap-2.5 rounded-lg border p-4 text-left transition hover:shadow-md"
			:class="form.errors[fieldName] ? 'border-red-500' : 'border-gray-300'"
			aria-haspopup="dialog"
			@click="open">
			<span :class="value === null && !fieldData.emptyLabel ? 'text-gray-500' : 'text-gray-800'">{{ label }}</span>
			<FontAwesomeIcon :icon="faChevronDown" class="text-gray-500" fixed-width aria-hidden="true" />
		</button>
		<p v-if="fieldData.note" class="mt-1.5 text-sm text-gray-600">{{ fieldData.note }}</p>
		<p v-if="form.errors[fieldName]" class="mt-2 text-sm text-red-600">{{ form.errors[fieldName] }}</p>
		<p v-else-if="loadError" class="mt-2 text-xs text-red-600">{{ loadError }}</p>

		<Dialog v-model:visible="isOpen" modal :header="ctrans('Select printer')" :style="{ width: '35rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
			<div class="flex flex-col gap-3.5 text-sm text-gray-700">
				<InputText v-model="search" :placeholder="ctrans('Search...')" :ariaLabel="ctrans('Search printers')" fluid />

				<div class="flex max-h-[26rem] flex-col gap-3.5 overflow-y-auto">
					<button
						v-if="fieldData.emptyLabel && !search.trim()"
						type="button"
						class="rounded-md border px-3 py-2.5 text-left font-semibold text-gray-800"
						:class="value === null ? 'border-[var(--app-accent)] bg-[var(--app-accent-soft)]' : 'border-gray-300 hover:bg-gray-50'"
						:aria-pressed="value === null"
						@click="choose(null)">
						{{ fieldData.emptyLabel }}
					</button>

					<div v-if="isLoading && !options.length" class="h-24 shrink-0 skeleton rounded-lg" />
					<p v-else-if="loadError" class="text-xs text-red-600">{{ loadError }}</p>
					<p v-else-if="!groups.length" class="py-4 text-center text-gray-600">{{ ctrans("No printers found") }}</p>

					<section v-for="[group, printers] in groups" :key="group" :aria-label="group" class="flex flex-col gap-2">
						<h3 class="flex items-center gap-2 font-semibold text-gray-700">
							<FontAwesomeIcon :icon="faDesktop" class="text-gray-500" fixed-width aria-hidden="true" />
							{{ group || ctrans("Other printers") }}
						</h3>
						<button
							v-for="printer in printers"
							:key="printer.value"
							type="button"
							class="flex w-full items-center gap-3 rounded-md border px-3 py-2.5 text-left"
							:class="value === printer.value ? 'border-[var(--app-accent)] bg-[var(--app-accent-soft)]' : 'border-gray-300 hover:bg-gray-50'"
							:aria-pressed="value === printer.value"
							@click="choose(printer.value)">
							<span class="flex min-w-0 flex-1 flex-col">
								<b class="font-semibold text-gray-800">{{ printer.name }}</b>
								<span class="text-xs text-gray-600">{{ printer.value }}</span>
							</span>
							<span
								class="shrink-0 whitespace-nowrap rounded border px-2 py-0.5 text-xs font-medium"
								:class="printer.through === 'station' ? 'border-[var(--app-accent-muted)] bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)]' : 'border-gray-300 bg-gray-100 text-gray-600'">
								{{ printer.through === "station" ? ctrans("Print station") : ctrans("PrintNode") }}
							</span>
							<span class="flex w-20 shrink-0 items-center gap-1.5" :class="printer.is_online ? 'text-green-700' : 'text-red-700'">
								<FontAwesomeIcon :icon="printer.is_online ? faCheckCircle : faBan" fixed-width aria-hidden="true" />
								{{ printer.is_online ? ctrans("Online") : ctrans("Offline") }}
							</span>
						</button>
					</section>
				</div>

				<div v-if="hiddenNames.length && !areHiddenShown" class="flex flex-wrap items-center justify-between gap-2.5 text-gray-600">
					<span>{{ hiddenText }}</span>
					<button type="button" class="font-medium text-[var(--app-accent)] hover:underline" @click="areHiddenShown = true">{{ ctrans("Show") }}</button>
				</div>
			</div>

			<template #footer>
				<Button type="tertiary" :label="ctrans('Close')" @click="isOpen = false" />
			</template>
		</Dialog>
	</div>
</template>
