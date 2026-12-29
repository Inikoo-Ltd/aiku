<!--
    * Author: Vika Aqordi
    * Created on: 2026-10-29 09:44
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { computed, inject, ref, watch } from "vue"
import axios from "axios"
import { useLocalStorage } from "@vueuse/core"
import Dialog from "@/Components/Utils/Dialog.vue"
import Select from "@/Components/Pure/Select.vue"
import InputNumber from "primevue/inputnumber"
import Checkbox from "primevue/checkbox"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPrint, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"

library.add(faPrint, faTimes)

type Level = "unit" | "sko" | "carton"

interface LabelsPlan {
	organisations: { id: number; code: string; name: string; products: number }[]
	organisation_id: number | null
	products: { id: number; code: string; name: string | null; org_stock_id: number | null; sko: string | null; skipped: Record<Level, string | null> }[]
	unit_content: { key: string; label: string; default: boolean }[]
	sizes: Record<Level, { key: string; label: string }[]>
	default_size: string
	max_copies: number
	max_labels: number
}

const props = withDefaults(defineProps<{
	selectedIds: number[]
	planRoute: routeType
	pdfRoute: routeType
	idsParameter?: string
}>(), {
	idsParameter: "supplier_products",
})

const visible = defineModel<boolean>("visible", { default: false })

const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)]"
const fullWidthPt = { pcInputText: { root: { class: "!w-full" } } }

const layout: any = inject("layout", {})
const lastUsed = useLocalStorage<{
	level: Level
	organisationId: number | null
	sizes: Partial<Record<Level, string>>
	unitContent: Record<string, boolean>
}>(
	`supplier-product-labels:${layout?.user?.id ?? "anonymous"}`,
	{ level: "unit", organisationId: null, sizes: {}, unitContent: {} },
	{ mergeDefaults: true },
)

const plan = ref<LabelsPlan | null>(null)
const isLoading = ref(false)
const errorMessage = ref<string | null>(null)
const level = computed({
	get: () => lastUsed.value.level,
	set: (chosen: Level) => { lastUsed.value.level = chosen },
})
const organisationId = ref<number | null>(null)
const sizes = computed(() => lastUsed.value.sizes)
const copies = ref(1)
const unitContent = computed(() => lastUsed.value.unitContent)
const checkboxAccentClass = "[&.p-checkbox-checked_.p-checkbox-box]:!border-[var(--app-accent)] [&.p-checkbox-checked_.p-checkbox-box]:!bg-[var(--app-accent)] [&.p-checkbox-checked_.p-checkbox-icon]:!text-[var(--app-accent-text)]"

const fetchPlan = async (organisation: number | null = null) => {
	isLoading.value = true
	errorMessage.value = null
	try {
		const { data } = await axios.get<LabelsPlan>(route(props.planRoute.name, {
			...props.planRoute.parameters,
			[props.idsParameter]: props.selectedIds.join(","),
			for_organisation: organisation ?? undefined,
		}))
		plan.value = data
		organisationId.value = data.organisation_id
		data.unit_content.forEach((option) => {
			unitContent.value[option.key] ??= option.default
		})
	} catch (error: any) {
		errorMessage.value = error?.response?.data?.message || ctrans("The labels could not be prepared, try again")
	} finally {
		isLoading.value = false
	}
}

watch(visible, (isVisible) => {
	if (isVisible) {
		fetchPlan(lastUsed.value.organisationId)
	}
})

const onChangeOrganisation = (organisation: number) => {
	lastUsed.value.organisationId = organisation
	fetchPlan(organisation)
}

const levelOptions = computed(() => ([
	{ label: ctrans("Unit"), value: "unit" as Level, count: countPrintable("unit") },
	{ label: ctrans("SKO"), value: "sko" as Level, count: countPrintable("sko") },
	{ label: ctrans("Carton"), value: "carton" as Level, count: countPrintable("carton") },
]))

function countPrintable(forLevel: Level): number | undefined {
	return plan.value ? plan.value.products.filter((product) => !product.skipped[forLevel]).length : undefined
}

const sizeOptions = computed(() => plan.value?.sizes[level.value] ?? [])

const selectedSize = computed({
	get: () => {
		const keys = sizeOptions.value.map((size) => size.key)
		const chosen = sizes.value[level.value]
		if (chosen && keys.includes(chosen)) {
			return chosen
		}
		return keys.includes(plan.value?.default_size ?? "") ? plan.value?.default_size : keys[0]
	},
	set: (size) => {
		sizes.value[level.value] = size
	},
})

const printableProducts = computed(() => plan.value?.products.filter((product) => !product.skipped[level.value]) ?? [])
const skippedProducts = computed(() => plan.value?.products.filter((product) => product.skipped[level.value]) ?? [])
const totalLabels = computed(() => printableProducts.value.length * (copies.value || 1))
const isOverLimit = computed(() => Boolean(plan.value && totalLabels.value > plan.value.max_labels))

const printLabels = () => {
	window.open(route(props.pdfRoute.name, {
		...props.pdfRoute.parameters,
		[props.idsParameter]: props.selectedIds.join(","),
		level: level.value,
		for_organisation: organisationId.value ?? undefined,
		size: selectedSize.value,
		copies: copies.value || 1,
		...(level.value === "unit"
			? Object.fromEntries((plan.value?.unit_content ?? []).map((option) => [option.key, unitContent.value[option.key] ? 1 : 0]))
			: {}),
	}), "_blank")
}
</script>

<template>
	<Dialog v-model:visible="visible" modal :header="ctrans('Print barcode labels')" class="w-full max-w-2xl">
		<div v-if="isLoading && !plan" class="flex items-center gap-2 py-6 text-sm text-gray-500">
			<LoadingIcon />
			{{ ctrans("Preparing labels…") }}
		</div>

		<div v-else-if="plan" class="space-y-4 text-sm" :class="{ 'opacity-60 pointer-events-none': isLoading }">
			<div>
				<div class="mb-1 text-xs font-semibold text-gray-600">{{ ctrans("Level") }}</div>
				<SegmentedToggle v-model="level" :options="levelOptions" :ariaLabel="ctrans('Level')" />
			</div>

			<div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
				<label class="block">
					<span class="text-xs font-semibold text-gray-600">{{ ctrans("Organisation") }}</span>
					<Select
						:modelValue="organisationId"
						:options="plan.organisations"
						optionValue="id"
						:optionLabel="(organisation) => `${organisation.code} (${organisation.products})`"
						:placeholder="ctrans('No SKO found')"
						class="mt-1 w-full"
						:class="fieldFocusClass"
						@update:modelValue="onChangeOrganisation"
					/>
				</label>
				<label class="block">
					<span class="text-xs font-semibold text-gray-600">{{ ctrans("Label size (mm)") }}</span>
					<Select v-model="selectedSize" :options="sizeOptions" optionLabel="label" optionValue="key" class="mt-1 w-full" :class="fieldFocusClass" />
				</label>
				<label class="block">
					<span class="text-xs font-semibold text-gray-600">{{ ctrans("Copies per product") }}</span>
					<InputNumber v-model="copies" :min="1" :max="plan.max_copies" showButtons class="mt-1 w-full" :class="fieldFocusClass" :pt="fullWidthPt" />
				</label>
			</div>

			<div v-if="level === 'unit' && plan.unit_content.length">
				<div class="mb-1 text-xs font-semibold text-gray-600">{{ ctrans("Print on the label") }}</div>
				<div class="grid grid-cols-1 gap-x-4 gap-y-1.5 sm:grid-cols-2">
					<label v-for="option in plan.unit_content" :key="option.key" class="flex cursor-pointer items-center gap-2 text-gray-700">
						<Checkbox v-model="unitContent[option.key]" binary :class="checkboxAccentClass" />
						{{ option.label }}
					</label>
				</div>
			</div>

			<div class="text-gray-700">
				{{ ctrans(":labels labels for :products of :selected products, one label per page", { labels: totalLabels, products: printableProducts.length, selected: plan.products.length }) }}
			</div>

			<div v-if="skippedProducts.length" class="max-h-56 overflow-y-auto rounded border border-amber-200">
				<table class="w-full text-xs">
					<thead class="whitespace-nowrap bg-amber-50 text-left text-amber-800">
						<tr>
							<th class="px-2 py-1 font-semibold">{{ ctrans("Not printed") }}</th>
							<th class="px-2 py-1 font-semibold">{{ ctrans("Reason") }}</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="product in skippedProducts" :key="product.id" class="border-t border-amber-100">
							<td class="whitespace-nowrap px-2 py-1 font-medium text-gray-800">{{ product.code }}</td>
							<td class="px-2 py-1 text-gray-600">{{ product.skipped[level] }}</td>
						</tr>
					</tbody>
				</table>
			</div>

			<p v-if="isOverLimit" class="text-xs text-red-600">
				{{ ctrans("One file holds at most :max labels, select fewer products or copies", { max: plan.max_labels }) }}
			</p>
		</div>

		<p v-if="errorMessage" class="text-xs text-red-600">{{ errorMessage }}</p>

		<template #footer>
			<Button type="tertiary" :label="ctrans('Close')" @click="visible = false">
				<template #icon>
					<FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
				</template>
			</Button>
			<Button
				type="tertiary"
				:label="ctrans('Print :count labels', { count: totalLabels })"
				:disabled="!printableProducts.length || isOverLimit || isLoading"
				@click="printLabels"
			>
				<template #icon>
					<FontAwesomeIcon icon="fal fa-print" class="text-green-600" fixed-width aria-hidden="true" />
				</template>
			</Button>
		</template>
	</Dialog>
</template>
