<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 05 Nov 2026 Mijas, Spain
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import ProductDialogHeader from "@/Components/Product/ProductDialogHeader.vue"
import Select from "@/Components/Pure/Select.vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import type { InputNumberInputEvent } from "@/Composables/numberInputValue"
import InputText from "@/Components/Pure/InputText.vue"
import AutoComplete from "@/Components/Pure/AutoComplete.vue"
import Checkbox from "primevue/checkbox"
import RadioButton from "primevue/radiobutton"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes, faExclamationTriangle, faPlus, faExternalLink, faCodeBranch } from "@fal"
import Image from "@common/Components/Image.vue"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { routeType } from "@/types/route"
import { SupplierOptionFields, supplierOptionFilterFields } from "@/types/supplier"
import SupplierSelectOption from "@/Components/SupplyChain/SupplierSelectOption.vue"

type SupplierProduct = { code: string; cost: number; units_per_carton: number }

type UnsettledPurchaseOrder = {
	reference: string
	state: string
	state_label: string
	number_of_items: number
	can_take_lines: boolean
}

type SupplierOption = SupplierOptionFields & {
	org_supplier_id: number
	slug: string
	is_current: boolean
	name: string
	currency: string | null
	reference: string
	new_reference: string
	open_purchase_orders: string[]
	unsettled_purchase_orders: UnsettledPurchaseOrder[]
	products: Record<number, SupplierProduct | null>
	products_count: number
}

type MoveItem = {
	id: number
	code: string
	name?: string | null
	image_thumbnail?: object | null
	image_preview?: object | null
	quantity_ordered: number | string
	unit_cost: number | string | null
	net_currency: string | null
	units_per_carton: number | string | null
	moveRoute: routeType & { quantity?: number }
}

type LineForm = {
	quantity: number | null
	code: string
	name: string
	cost: number | null
	unitsPerCarton: number | null
}

const props = withDefaults(defineProps<{
	items?: MoveItem[]
	splitPurchaseOrderId?: number | null
}>(), {
	items: () => [],
	splitPurchaseOrderId: null,
})

const emit = defineEmits<{
	(e: "moved"): void
}>()

const visible = defineModel<boolean>("visible", { default: false })

const locale = useLocaleStore()

const checkboxAccentClass = "[&.p-checkbox-checked_.p-checkbox-box]:!border-[var(--app-accent)] [&.p-checkbox-checked_.p-checkbox-box]:!bg-[var(--app-accent)] [&.p-checkbox-checked_.p-checkbox-icon]:!text-[var(--app-accent-text)]"

const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)] focus:!border-[var(--app-accent)]"
const productFields = ["code", "name", "cost", "units_per_carton"]

type MoveTarget = "other_supplier" | "same_supplier"

const suppliers = ref<SupplierOption[]>([])
const isFetching = ref(false)
const moveTarget = ref<MoveTarget>("other_supplier")
const onlySuppliersWithProducts = ref(false)
const orgSupplierId = ref<number | null>(null)
const supplierSearch = ref("")
const purchaseOrderReference = ref("")
const referenceSuggestions = ref<string[]>([])
const lines = ref<Record<number, LineForm>>({})
const isSaving = ref(false)
const errors = ref<Record<string, string>>({})

const splitItems = ref<MoveItem[]>([])
const copyStages = ref(false)

const isSplit = computed(() => props.splitPurchaseOrderId !== null)
const dialogItems = computed(() => isSplit.value ? splitItems.value : props.items)
const itemsToMove = computed(() => isSplit.value ? dialogItems.value.filter((item) => !!lines.value[item.id]?.quantity) : dialogItems.value)
const itemsToMatch = computed(() => itemsToMove.value.length ? itemsToMove.value : dialogItems.value)
const isMany = computed(() => isSplit.value || dialogItems.value.length > 1)
const purchaseOrderId = computed(() => props.splitPurchaseOrderId ?? props.items[0]?.moveRoute.parameters.purchaseOrder)
const typedValue = (event: InputNumberInputEvent) => (typeof event.value === "number" ? event.value : null)
const isSameSupplier = computed(() => moveTarget.value === "same_supplier")
const currentSupplier = computed(() => suppliers.value.find((option) => option.is_current) ?? null)
const otherSuppliers = computed(() => suppliers.value.filter((option) => !option.is_current))
const supplier = computed(() => isSameSupplier.value
	? currentSupplier.value
	: otherSuppliers.value.find((option) => option.org_supplier_id === orgSupplierId.value) ?? null)
const typedReference = computed(() => purchaseOrderReference.value.trim())
const joinsOpenOrder = computed(() => !!supplier.value && supplier.value.open_purchase_orders.some((reference) => reference.toLowerCase() === typedReference.value.toLowerCase()))
const createsNewOrder = computed(() => !!supplier.value && !!typedReference.value && !joinsOpenOrder.value)

const supplierUrl = computed(() => {
	if (!supplier.value) {
		return null
	}

	return route("grp.org.procurement.org_suppliers.show", { organisation: route().params.organisation, orgSupplier: supplier.value.slug })
})

const defaultReference = (option: SupplierOption | null) => (isSplit.value ? option?.new_reference : option?.reference) ?? ""
const productsCount = (option: SupplierOption) => itemsToMatch.value.filter((item) => option.products[item.id]).length
const sellsEveryProduct = (option: SupplierOption) => productsCount(option) === itemsToMatch.value.length
const sellsSomeProducts = (option: SupplierOption) => productsCount(option) > 0 && !sellsEveryProduct(option)
const supplierOptions = computed(() =>
	otherSuppliers.value
		.filter((option) => !onlySuppliersWithProducts.value || sellsEveryProduct(option))
		.sort((first, second) => productsCount(second) - productsCount(first))
		.map((option) => ({
			...option,
			label: [option.code, option.company_name, option.contact_name, option.nickname].filter(Boolean).join(" · "),
		}))
)

const ordered = (item: MoveItem) => Number(item.moveRoute?.quantity ?? item.quantity_ordered)
const leftOnOrder = (item: MoveItem, moving: number) => Math.round((Number(item.quantity_ordered) - moving) * 1000) / 1000
const agreedCost = (item: MoveItem) => Number(item.unit_cost ?? 0)
const productOf = (item: MoveItem) => isSameSupplier.value ? null : supplier.value?.products[item.id] ?? null
const needsProduct = (item: MoveItem) => !isSameSupplier.value && !!supplier.value && !productOf(item)
const newCost = (item: MoveItem) => productOf(item)?.cost ?? lines.value[item.id]?.cost ?? null
const isCostDifferent = (item: MoveItem) => {
	if (isSameSupplier.value) {
		return false
	}

	const cost = newCost(item)

	return cost !== null && cost > 0 && Math.round(cost * 1e6) !== Math.round(agreedCost(item) * 1e6)
}
const lineError = (item: MoveItem, field: string) => errors.value[`lines.${item.id}.${field}`] ?? null

const isLineReady = (item: MoveItem) => {
	const line = lines.value[item.id]

	return !!line
		&& !!line.quantity
		&& line.quantity > 0
		&& line.quantity <= ordered(item)
		&& (!needsProduct(item) || (!!line.code.trim() && line.cost !== null && !!line.unitsPerCarton))
}

const canSubmit = computed(() => !!supplier.value && !!typedReference.value && itemsToMove.value.length > 0 && itemsToMove.value.every(isLineReady))

const otherErrors = computed(() => {
	const shown = new Set(isSameSupplier.value ? ["reference"] : ["org_supplier_id", "reference"])
	dialogItems.value.forEach((item) => {
		shown.add(`lines.${item.id}.quantity`)
		if (needsProduct(item)) {
			productFields.forEach((field) => shown.add(`lines.${item.id}.${field}`))
		}
	})

	return Object.entries(errors.value).filter(([field]) => !shown.has(field)).map(([, message]) => message)
})

watch(supplier, (selected) => {
	purchaseOrderReference.value = defaultReference(selected)
})

watch(onlySuppliersWithProducts, () => {
	if (orgSupplierId.value !== null && !supplierOptions.value.some((option) => option.org_supplier_id === orgSupplierId.value)) {
		orgSupplierId.value = null
	}
})

const unsettledPurchaseOrderOf = (reference: string) =>
	supplier.value?.unsettled_purchase_orders?.find((unsettledPurchaseOrder) => unsettledPurchaseOrder.reference.toLowerCase() === reference.toLowerCase()) ?? null
const cannotTakeLines = (reference: string) => unsettledPurchaseOrderOf(reference)?.can_take_lines === false

function suggestReferences(event: { query: string }) {
	const options = [...new Set([
		defaultReference(supplier.value),
		...(supplier.value?.open_purchase_orders ?? []),
		...(supplier.value?.unsettled_purchase_orders ?? []).map((unsettledPurchaseOrder) => unsettledPurchaseOrder.reference),
	].filter(Boolean))]
	const query = event.query.trim().toLowerCase()
	referenceSuggestions.value = query ? options.filter((reference) => reference.toLowerCase().includes(query)) : options
}

function fillLines() {
	lines.value = Object.fromEntries(dialogItems.value.map((item) => [item.id, {
		quantity: isSplit.value ? null : ordered(item),
		code: item.code,
		name: item.name ?? "",
		cost: agreedCost(item) || null,
		unitsPerCarton: Number(item.units_per_carton) || null,
	}]))
}

watch(visible, async (isVisible) => {
	if (!isVisible) {
		return
	}

	moveTarget.value = isSplit.value ? "same_supplier" : "other_supplier"
	copyStages.value = false
	splitItems.value = []
	orgSupplierId.value = null
	purchaseOrderReference.value = ""
	onlySuppliersWithProducts.value = false
	errors.value = {}
	fillLines()

	isFetching.value = true
	suppliers.value = []
	try {
		if (isSplit.value) {
			const { data } = await axios.get(route("grp.models.purchase-order.transaction.split.show", { purchaseOrder: purchaseOrderId.value }))
			splitItems.value = data.items
			fillLines()
			suppliers.value = data.suppliers
			return
		}

		const response = await axios.get(route("grp.models.purchase-order.transaction.move.suppliers", {
			purchaseOrder: purchaseOrderId.value,
			transactions: props.items.map((item) => item.id),
		}))
		suppliers.value = response.data
	} catch (error: any) {
		errors.value = { [isSplit.value ? "lines" : "org_supplier_id"]: error?.response?.data?.message || ctrans("Could not load the suppliers") }
	} finally {
		isFetching.value = false
	}
}, { immediate: true })

function submit() {
	if (!canSubmit.value) {
		return
	}

	router.post(
		route(isSplit.value ? "grp.models.purchase-order.transaction.split" : "grp.models.purchase-order.transaction.move_many", { purchaseOrder: purchaseOrderId.value }),
		{
			org_supplier_id: supplier.value?.org_supplier_id,
			reference: typedReference.value,
			...(isSplit.value ? { copy_stages: copyStages.value && createsNewOrder.value } : {}),
			lines: itemsToMove.value.map((item) => {
				const line = lines.value[item.id]

				return {
					id: item.id,
					quantity: line.quantity,
					...(needsProduct(item) ? { code: line.code, name: line.name || null, cost: line.cost, units_per_carton: line.unitsPerCarton } : {}),
				}
			}),
		},
		{
			preserveScroll: true,
			onStart: () => {
				isSaving.value = true
				errors.value = {}
			},
			onFinish: () => (isSaving.value = false),
			onSuccess: () => {
				visible.value = false
				emit("moved")
			},
			onError: (responseErrors: Record<string, string>) => (errors.value = responseErrors ?? {}),
		}
	)
}
</script>

<template>
	<Dialog
		v-model:visible="visible"
		modal
		:header="isSplit ? ctrans('Split PO') : isMany ? ctrans('Move :count items', { count: dialogItems.length }) : ctrans('Move :code', { code: dialogItems[0]?.code })"
		:style="{ width: isMany ? '38rem' : '30rem', maxWidth: 'calc(100vw - 2rem)' }"
		:draggable="false"
	>
		<div class="space-y-4 text-sm">
			<ProductDialogHeader v-if="!isMany && dialogItems[0]" :code="dialogItems[0].code" :name="dialogItems[0].name" :image="dialogItems[0].image_preview ?? dialogItems[0].image_thumbnail" />
			<p v-if="isSplit" class="text-xs text-gray-600">
				{{ ctrans("Fill the units of the products the supplier can not make with this order. Leave the others empty: they stay, and so do the deposits.") }}
			</p>
			<div class="space-y-1">
				<span class="block text-xs text-gray-500">{{ ctrans("Move to") }}</span>
				<div class="flex flex-wrap gap-x-5 gap-y-2">
					<label class="flex cursor-pointer items-center gap-2">
						<RadioButton v-model="moveTarget" inputId="move-target-other" value="other_supplier" size="small" />
						<span>{{ ctrans("Another supplier") }}</span>
					</label>
					<label class="flex items-center gap-2" :class="currentSupplier ? 'cursor-pointer' : 'cursor-not-allowed opacity-50'">
						<RadioButton v-model="moveTarget" inputId="move-target-same" value="same_supplier" size="small" :disabled="!currentSupplier" />
						<span>{{ currentSupplier ? ctrans("Same supplier (:supplier)", { supplier: currentSupplier.code }) : ctrans("Same supplier") }}</span>
					</label>
				</div>
			</div>

			<div v-if="!isSameSupplier" class="space-y-1">
				<span class="block text-xs text-gray-500">{{ ctrans("Supplier") }} <span class="text-red-500">*</span></span>
				<Select
					v-model="orgSupplierId"
					:options="supplierOptions"
					optionLabel="label"
					optionValue="org_supplier_id"
					filter
					autoFilterFocus
					:filterFields="supplierOptionFilterFields"
					resetFilterOnHide
					:loading="isFetching"
					:placeholder="ctrans('Choose a supplier of the same agent')"
					:filterPlaceholder="ctrans('Code, name, contact or product code')"
					@filter="(event) => supplierSearch = event.value"
					@hide="supplierSearch = ''"
					:emptyMessage="isFetching
						? ctrans('Loading…')
						: onlySuppliersWithProducts
							? ctrans('No other supplier of the agent sells these products: untick the box to see them all')
							: ctrans('The agent has no other supplier')"
					:class="fieldFocusClass"
					fluid
				>
					<template #option="{ option }">
						<SupplierSelectOption :supplier="option" :search="supplierSearch">
							<template #aside>
								<span
									v-if="sellsEveryProduct(option)"
									class="flex items-center gap-1 whitespace-nowrap rounded-full bg-green-50 px-2 py-0.5 text-xs text-green-700"
								>
									<FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
									{{ itemsToMatch.length > 1 ? ctrans("Has all products") : ctrans("Has this product") }}
								</span>
								<span
									v-else-if="sellsSomeProducts(option)"
									class="whitespace-nowrap rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600"
								>
									{{ ctrans("Has :count of :total", { count: productsCount(option), total: itemsToMatch.length }) }}
								</span>
							</template>
						</SupplierSelectOption>
					</template>
				</Select>
				<a
					v-if="supplierUrl"
					:href="supplierUrl"
					target="_blank"
					rel="noopener"
					class="flex w-fit items-center gap-1 text-xs text-[var(--app-accent)] hover:text-[var(--app-accent-strong)] hover:underline"
				>
					{{ ctrans("Open supplier :supplier", { supplier: supplier?.code ?? "" }) }}
					<FontAwesomeIcon :icon="faExternalLink" fixed-width aria-hidden="true" />
				</a>
				<label class="flex cursor-pointer items-center gap-2 text-xs text-gray-600 w-fit">
					<Checkbox v-model="onlySuppliersWithProducts" binary size="small" :class="checkboxAccentClass" />
					{{ itemsToMatch.length > 1
						? ctrans("Only suppliers that sell all :count products", { count: itemsToMatch.length })
						: ctrans("Only suppliers that sell this product") }}
				</label>
				<p v-if="errors.org_supplier_id" class="text-xs text-red-600">{{ errors.org_supplier_id }}</p>
			</div>

			<div v-if="supplier" class="space-y-1">
				<span class="block text-xs text-gray-500">{{ ctrans("Purchase order") }} <span class="text-red-500">*</span></span>
				<AutoComplete
					v-model="purchaseOrderReference"
					:suggestions="referenceSuggestions"
					dropdown
					completeOnFocus
					:optionDisabled="cannotTakeLines"
					:emptySearchMessage="ctrans('Create a new purchase order :reference for :supplier', { reference: typedReference, supplier: supplier.code })"
					:class="fieldFocusClass"
					fluid
					@complete="suggestReferences"
				>
					<template #option="{ option }">
						<div class="flex w-full min-w-0 items-center gap-2">
							<span class="truncate font-medium">{{ option }}</span>
							<template v-if="unsettledPurchaseOrderOf(option)">
								<span
									v-if="cannotTakeLines(option)"
									v-tooltip="ctrans('This order can not take these items: it is in another currency, in production or already has a delivery')"
									class="ml-auto shrink-0 whitespace-nowrap text-xs text-gray-400"
								>
									{{ ctrans("Can not take these items") }}
								</span>
								<span
									class="shrink-0 whitespace-nowrap rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600"
									:class="{ 'ml-auto': !cannotTakeLines(option) }"
								>
									{{ unsettledPurchaseOrderOf(option)!.state_label }}
								</span>
								<span class="shrink-0 whitespace-nowrap text-xs text-gray-500">
									{{ ctransChoice(":count item|:count items", unsettledPurchaseOrderOf(option)!.number_of_items) }}
								</span>
							</template>
							<span v-else class="ml-auto shrink-0 whitespace-nowrap rounded-full bg-[var(--app-accent-soft)] px-2 py-0.5 text-xs text-[var(--app-accent-deep)]">
								{{ ctrans("New") }}
							</span>
						</div>
					</template>
					<template #empty>
						<div class="flex items-center gap-2 px-3 py-2 text-sm text-gray-700">
							<FontAwesomeIcon :icon="faPlus" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
							<span>{{ ctrans("Create a new purchase order :reference for :supplier", { reference: typedReference, supplier: supplier.code }) }}</span>
						</div>
					</template>
				</AutoComplete>
				<span class="block text-xs text-gray-500">
					{{ joinsOpenOrder
						? ctrans("Added to :reference, an open order of :supplier", { reference: typedReference, supplier: supplier.code })
						: ctrans("A new purchase order :reference is created for :supplier", { reference: typedReference, supplier: supplier.code }) }}
				</span>
				<p v-if="errors.reference" class="text-xs text-red-600">{{ errors.reference }}</p>
			</div>

			<div v-if="isSplit && isFetching" class="space-y-3">
				<div class="skeleton h-20 rounded" />
				<div class="skeleton h-20 rounded" />
			</div>
			<p v-else-if="isSplit && !dialogItems.length && !otherErrors.length" class="text-xs text-gray-500">
				{{ ctrans("No item of this order can be split: they are received at the agent or in a container already shipped.") }}
			</p>

			<div :class="isMany ? 'max-h-[50vh] space-y-3 overflow-y-auto pr-1' : 'space-y-4'">
				<div v-for="item in dialogItems" :key="item.id" :class="isMany ? 'space-y-3 rounded-md border border-gray-200 p-3' : 'space-y-4'">
					<div v-if="isMany" class="flex min-w-0 items-center gap-2">
						<Image v-if="item.image_thumbnail" :src="item.image_thumbnail" :alt="item.code" class="h-8 w-8 shrink-0 overflow-hidden rounded" imageCover />
						<span class="whitespace-nowrap font-medium">{{ item.code }}</span>
						<span v-if="item.name" class="truncate text-xs text-gray-500">{{ item.name }}</span>
					</div>

					<div v-if="lines[item.id]" class="space-y-1">
						<span class="block text-xs text-gray-500">{{ isSplit ? ctrans("Units to split off") : ctrans("Units to move") }} <span v-if="!isSplit" class="text-red-500">*</span></span>
						<InputNumber v-model="lines[item.id].quantity" @input="(event: InputNumberInputEvent) => (lines[item.id].quantity = typedValue(event))" :placeholder="isSplit ? ctrans('Up to :quantity', { quantity: locale.number(ordered(item)) }) : undefined" :min="0" :max="ordered(item)" :maxFractionDigits="3" :suffix="` ${ctrans('units')}`" :class="fieldFocusClass" fluid />
						<span v-if="!isSplit || lines[item.id].quantity" class="block text-xs text-gray-500">
							{{ lines[item.id].quantity !== null && leftOnOrder(item, lines[item.id].quantity!) > 0
								? ctrans(":left units stay on this order", { left: locale.number(leftOnOrder(item, lines[item.id].quantity!)) })
								: ctrans("The whole line moves, it is cancelled here") }}
						</span>
						<p v-if="lineError(item, 'quantity')" class="text-xs text-red-600">{{ lineError(item, "quantity") }}</p>
						<p v-if="productOf(item)" class="text-xs text-gray-500">
							{{ ctrans("Their product :code, :cost a unit", { code: productOf(item)!.code, cost: locale.currencyFormatUnitCost(supplier?.currency ?? "", productOf(item)!.cost) }) }}
						</p>
					</div>

					<div v-if="needsProduct(item) && lines[item.id] && itemsToMove.includes(item)" class="space-y-3 rounded-md border border-gray-200 p-3">
						<p class="text-xs text-gray-600">{{ ctrans(":supplier does not sell this SKO yet: its product is created for the same SKO", { supplier: supplier?.code ?? "" }) }}</p>
						<div class="grid grid-cols-2 gap-3">
							<label class="space-y-1">
								<span class="block text-xs text-gray-500">{{ ctrans("Code") }} <span class="text-red-500">*</span></span>
								<InputText v-model="lines[item.id].code" :class="fieldFocusClass" fluid />
								<span v-if="lineError(item, 'code')" class="block text-xs text-red-600">{{ lineError(item, "code") }}</span>
							</label>
							<label class="space-y-1">
								<span class="block text-xs text-gray-500">{{ ctrans("Unit cost") }} <span class="text-red-500">*</span></span>
								<InputNumber
									v-model="lines[item.id].cost"
									@input="(event: InputNumberInputEvent) => (lines[item.id].cost = typedValue(event))"
									v-bind="locale.unitCostInputOptions(supplier?.currency)"
									:min="0"
									:class="fieldFocusClass"
									fluid
								/>
								<span v-if="lineError(item, 'cost')" class="block text-xs text-red-600">{{ lineError(item, "cost") }}</span>
							</label>
							<label class="col-span-2 space-y-1">
								<span class="block text-xs text-gray-500">{{ ctrans("Name") }}</span>
								<InputText v-model="lines[item.id].name" :class="fieldFocusClass" fluid />
								<span v-if="lineError(item, 'name')" class="block text-xs text-red-600">{{ lineError(item, "name") }}</span>
							</label>
							<label class="space-y-1">
								<span class="block text-xs text-gray-500">{{ ctrans("Units per carton") }} <span class="text-red-500">*</span></span>
								<InputNumber v-model="lines[item.id].unitsPerCarton" @input="(event: InputNumberInputEvent) => (lines[item.id].unitsPerCarton = typedValue(event))" :min="0" :maxFractionDigits="3" :class="fieldFocusClass" fluid />
								<span v-if="lineError(item, 'units_per_carton')" class="block text-xs text-red-600">{{ lineError(item, "units_per_carton") }}</span>
							</label>
						</div>
					</div>

					<p v-if="isCostDifferent(item) && itemsToMove.includes(item)" class="flex gap-2 rounded-md border border-amber-200 bg-amber-50 p-2 text-xs text-amber-800">
						<FontAwesomeIcon :icon="faExclamationTriangle" class="mt-0.5 text-amber-500" fixed-width aria-hidden="true" />
						<span>{{ ctrans("The line keeps the agreed :old a unit and the buyer is asked to accept the new :new", {
							old: locale.currencyFormatUnitCost(item.net_currency ?? "", agreedCost(item)),
							new: locale.currencyFormatUnitCost(item.net_currency ?? "", newCost(item) ?? 0),
						}) }}</span>
					</p>
				</div>
			</div>

			<div v-if="isSplit && createsNewOrder" class="space-y-1">
				<label class="flex w-fit cursor-pointer items-center gap-2 text-xs text-gray-700">
					<Checkbox v-model="copyStages" binary size="small" :class="checkboxAccentClass" />
					{{ ctrans("Copy the sample and production start dates") }}
				</label>
				<span class="block text-xs text-gray-500">{{ ctrans("Later dates, like QC and hand over, are never copied.") }}</span>
			</div>

			<p v-for="(message, index) in otherErrors" :key="index" class="text-xs text-red-600">{{ message }}</p>
		</div>

		<template #footer>
			<div class="flex w-full gap-2">
				<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
					<template #icon>
						<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button
					type="primary"
					full
					:label="isSplit
						? (typedReference && itemsToMove.length
							? ctransChoice('Split :count item to :reference|Split :count items to :reference', itemsToMove.length, { reference: typedReference })
							: ctrans('Split'))
						: createsNewOrder
							? (isMany ? ctransChoice('Move :count item (new PO)|Move :count items (new PO)', dialogItems.length) : ctrans('Move (new PO)'))
							: (isMany ? ctransChoice('Move :count item|Move :count items', dialogItems.length) : ctrans('Move'))"
					:loading="isSaving"
					:disabled="!canSubmit"
					@click="submit"
				>
					<template #icon>
						<FontAwesomeIcon :icon="isSplit ? faCodeBranch : faCheck" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</template>
	</Dialog>
</template>
