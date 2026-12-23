<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 18 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { Head, Link, router } from "@inertiajs/vue3"
import ConfirmDialog from "primevue/confirmdialog"
import RemoveStockDeliveryAttachmentDialog from "@/Components/Procurement/RemoveStockDeliveryAttachmentDialog.vue"
import DatePicker from "primevue/datepicker"
import Dialog from "primevue/dialog"
import FileUpload from "primevue/fileupload"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import InputText from "primevue/inputtext"
import Select from "primevue/select"
import Textarea from "primevue/textarea"
import { useConfirm } from "primevue/useconfirm"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBook, faCheck, faCheckCircle, faCircle, faExclamationTriangle, faLock, faPaperclip, faPencil, faPlus, faShippingFast, faTimes, faTrashAlt } from "@fal"
import { faCheckCircle as fasCheckCircle } from "@fas"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Table from "@/Components/Table/Table.vue"
import AgentFeeCalculationInfo from "@/Components/Procurement/AgentFeeCalculationInfo.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { capitalize } from "@/Composables/capitalize"
import { useFormatTime } from "@/Composables/useFormatTime"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { routeType } from "@/types/route"
import { SupplierOptionFields, supplierOptionFilterFields } from "@/types/supplier"
import SupplierSelectOption from "@/Components/SupplyChain/SupplierSelectOption.vue"

library.add(faBook, faCheck, faCheckCircle, fasCheckCircle, faCircle, faExclamationTriangle, faLock, faPaperclip, faPencil, faPlus, faShippingFast, faTimes, faTrashAlt)

interface Wallet {
	organisation_id: number
	code: string
	name: string
	currency_code: string
	received: number
	paid: number
	balance: number
	org_agent_id: number | null
	agent_fee_percentage: number | null
	cho_penalty_percentage: number
	number_suppliers: number
	suppliers_with_different_fee: SupplierFee[]
}

interface SupplierFee extends Partial<SupplierOptionFields> {
	id: number
	code: string
	name: string | null
	agent_fee_percentage: number | null
}

interface Option {
	id: number
	organisation_id: number
	label: string
	skos?: { id: number; label: string | null }[]
}

interface EntryRow {
	id: number
	date: string | null
	client_code: string
	type_label: string
	money_in: number | null
	money_out: number | null
	currency_code: string
	original_amount: number | null
	imported?: boolean
	original_currency_code: string | null
	supplier_code: string | null
	purchase_order: { reference: string; route: routeType } | null
	funded_orders: { reference: string; route: routeType; amount: number; received: number; paid: number; status: "used" | "partly" | "unused" }[]
	stock_delivery: { reference: string; route: routeType } | null
	reference: string | null
	notes: string | null
	receipt: string | null
	from_bank?: boolean
	expected_arrival: string | null
	type: string
	organisation_id: number
	purchase_order_id: number | null
	stock_delivery_id: number | null
	org_stock_id: number | null
	org_stock_code: string | null
	needs_review: boolean
	review_reason: string | null
	remove_needs_reason: boolean
	delete_route: routeType | null
	update_route: routeType | null
	money_request_lock: string | null
}

const props = defineProps<{
	title: string
	pageHead: PageHeadingTypes
	wallets: Wallet[]
	supplier_fee_options?: Record<number, SupplierFee[]> | null
	agent_fee_explained: string[]
	monthly_invoices: { unpaid: { currency_code: string; amount: number; count: number }[]; url: string } | null
	form: {
		store_route: routeType
		agent_fee_route_name: string
		supplier_agent_fee_route_name: string
		currency_code: string
		clients: { id: number; label: string; currency_code: string }[]
		types: { value: string; label: string; money_in: boolean; needs_order: boolean; needs_receipt: boolean }[]
		purchase_orders: Option[]
		containers: Option[]
	} | null
	data: object
}>()

const locale = useLocaleStore()
const money = (code: string, amount: number) => locale.currencyFormat(code, amount)

const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)] focus:!border-[var(--app-accent)]"
const fullWidthInput = { pcInputText: { root: { class: "!w-full" } } }
const chooseFilePt = { pcChooseButton: { root: { class: "!border !border-gray-300 !bg-white !text-gray-700 hover:!bg-gray-50" } } }

const firstError = (errors: Record<string, string>) => Object.values(errors ?? {})[0] ?? ctrans("Something went wrong")

const feeWallet = ref<Wallet | null>(null)
const feePercentage = ref<number | null>(null)
const feeError = ref<string | null>(null)
const isFeeOpen = computed({ get: () => feeWallet.value !== null, set: (open: boolean) => !open && (feeWallet.value = null) })
const openFee = (wallet: Wallet) => {
	feeWallet.value = wallet
	feePercentage.value = wallet.agent_fee_percentage
	feeError.value = null
}
const saveFee = () => {
	if (!props.form || !feeWallet.value?.org_agent_id) return
	router.patch(route(props.form.agent_fee_route_name, { orgAgent: feeWallet.value.org_agent_id }), { agent_fee_percentage: feePercentage.value }, {
		preserveScroll: true,
		onSuccess: () => (feeWallet.value = null),
		onError: (errors) => (feeError.value = firstError(errors)),
	})
}

const supplierFeeWallet = ref<Wallet | null>(null)
const supplierFeeSupplierId = ref<number | null>(null)
const supplierFeePercentage = ref<number | null>(null)
const supplierFeeSearch = ref("")
const supplierFeeError = ref<string | null>(null)
const supplierFeeSaving = ref(false)
const isSupplierFeeOpen = computed({ get: () => supplierFeeWallet.value !== null, set: (open: boolean) => !open && (supplierFeeWallet.value = null) })
const clientFee = (wallet: Wallet | null) => wallet?.agent_fee_percentage ?? 2
const walletSuppliers = computed<SupplierFee[]>(() => (supplierFeeWallet.value ? props.supplier_fee_options?.[supplierFeeWallet.value.organisation_id] ?? [] : []))
const loadingSupplierOptions = ref(false)
const loadSupplierOptions = () => {
	if (!props.form) return
	loadingSupplierOptions.value = true
	router.reload({ only: ["supplier_fee_options"], onFinish: () => (loadingSupplierOptions.value = false) })
}
const supplierOptions = computed(() =>
	walletSuppliers.value.map((supplier) => ({
		...supplier,
		nickname: supplier.nickname ?? null,
		company_name: supplier.company_name ?? null,
		contact_name: supplier.contact_name ?? null,
		value: supplier.id,
		label: [supplier.code, supplier.name].filter(Boolean).join(" · ") + (supplier.agent_fee_percentage !== null ? ` (${supplier.agent_fee_percentage}%)` : ""),
	})),
)
const openSupplierFees = (wallet: Wallet) => {
	supplierFeeWallet.value = wallet
	supplierFeeSupplierId.value = null
	supplierFeePercentage.value = null
	supplierFeeError.value = null
	if (!props.supplier_fee_options) loadSupplierOptions()
}
const pickSupplierFee = (supplier: SupplierFee) => {
	supplierFeeSupplierId.value = supplier.id
	supplierFeePercentage.value = supplier.agent_fee_percentage
	supplierFeeError.value = null
}
watch(supplierFeeSupplierId, (supplierId) => {
	const supplier = walletSuppliers.value.find((option) => option.id === supplierId)
	supplierFeePercentage.value = supplier?.agent_fee_percentage ?? null
})
const removingSupplierFeeId = ref<number | null>(null)
const saveSupplierFee = () => {
	if (!supplierFeeSupplierId.value) return
	supplierFeeSaving.value = true
	patchSupplierFee(supplierFeeSupplierId.value, supplierFeePercentage.value, () => (supplierFeeSaving.value = false))
}
const removeSupplierFee = (supplier: SupplierFee) => {
	removingSupplierFeeId.value = supplier.id
	patchSupplierFee(supplier.id, null, () => (removingSupplierFeeId.value = null))
}
const patchSupplierFee = (supplierId: number, percentage: number | null, onFinish: () => void) => {
	if (!props.form) return
	router.patch(route(props.form.supplier_agent_fee_route_name, { supplier: supplierId }), { agent_fee_percentage: percentage }, {
		preserveScroll: true,
		onSuccess: () => {
			const organisationId = supplierFeeWallet.value?.organisation_id
			const currencyCode = supplierFeeWallet.value?.currency_code
			supplierFeeWallet.value = props.wallets.find((wallet) => wallet.organisation_id === organisationId && wallet.currency_code === currencyCode) ?? null
			supplierFeeSupplierId.value = null
			supplierFeePercentage.value = null
			supplierFeeError.value = null
			if (supplierFeeWallet.value) loadSupplierOptions()
		},
		onError: (errors) => (supplierFeeError.value = firstError(errors)),
		onFinish,
	})
}

const isOpen = ref(false)
const saving = ref(false)
const entryError = ref<string | null>(null)
const removeError = ref<string | null>(null)
const editing = ref<EntryRow | null>(null)

const emptyEntry = () => ({
	organisation_id: null as number | null,
	type: "supplier_deposit",
	date: new Date() as Date | null,
	amount: null as number | null,
	original_amount: null as number | null,
	purchase_order_id: null as number | null,
	stock_delivery_id: null as number | null,
	org_stock_id: null as number | null,
	reference: "",
	notes: "",
	receipt: null as File | null,
})
const entry = ref(emptyEntry())

watch(
	() => entry.value.organisation_id,
	(organisationId, previous) => {
		if (previous === undefined || editing.value) return
		entry.value.purchase_order_id = null
		entry.value.stock_delivery_id = null
	}
)

const selectedType = computed(() => props.form?.types.find((type) => type.value === entry.value.type))
const selectedClient = computed(() => props.form?.clients.find((client) => client.id === entry.value.organisation_id))
const withCurrent = (options: Option[], id: number | null | undefined, label: string | null | undefined) =>
	id && !options.some((option) => option.id === id) ? [{ id, organisation_id: entry.value.organisation_id as number, label: label ?? `#${id}` }, ...options] : options

const clientOrders = computed(() =>
	withCurrent(props.form?.purchase_orders.filter((order) => order.organisation_id === entry.value.organisation_id) ?? [], editing.value?.purchase_order_id, editing.value?.purchase_order?.reference)
)
const containerSkos = computed(() => props.form?.containers.find((container) => container.id === entry.value.stock_delivery_id)?.skos ?? [])

watch(
	() => entry.value.stock_delivery_id,
	() => {
		if (!containerSkos.value.some((sko) => sko.id === entry.value.org_stock_id)) entry.value.org_stock_id = null
	}
)

const clientContainers = computed(() =>
	withCurrent(props.form?.containers.filter((container) => container.organisation_id === entry.value.organisation_id) ?? [], editing.value?.stock_delivery_id, editing.value?.stock_delivery?.reference)
)

const reason = ref("")
const needsReason = computed(
	() =>
		!!editing.value?.remove_needs_reason &&
		(entry.value.purchase_order_id !== editing.value.purchase_order_id || !["supplier_deposit", "supplier_balance", "supplier_payment"].includes(entry.value.type))
)

const typeOptions = computed(() =>
	editing.value ? (props.form?.types ?? []).filter((type) => type.money_in === (editing.value!.money_in !== null)) : props.form?.types ?? []
)

const canSave = computed(
	() =>
		!!entry.value.organisation_id &&
		(!!entry.value.date || (!!editing.value && !editing.value.date)) &&
		!!entry.value.amount &&
		(!needsReason.value || reason.value.trim().length >= 5) &&
		(!selectedType.value?.needs_order || !!entry.value.purchase_order_id || !!editing.value?.imported) &&
		(!!editing.value || !selectedType.value?.needs_receipt || !!entry.value.receipt)
)

const toIsoDate = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`

const openEntry = () => {
	editing.value = null
	entry.value = emptyEntry()
	entryError.value = null
	isOpen.value = true
}

const openEdit = (row: EntryRow) => {
	editing.value = row
	reason.value = ""
	entry.value = {
		...emptyEntry(),
		organisation_id: row.organisation_id,
		type: row.type,
		date: row.date ? new Date(`${row.date}T00:00:00`) : null,
		amount: row.money_in ?? row.money_out,
		purchase_order_id: row.purchase_order_id,
		stock_delivery_id: row.stock_delivery_id,
		org_stock_id: row.org_stock_id,
		reference: row.reference ?? "",
		notes: row.notes ?? "",
	}
	entryError.value = null
	isOpen.value = true
}

const saveEdit = () => {
	const row = editing.value
	if (!row?.update_route || !canSave.value) return

	router.patch(
		route(row.update_route.name, row.update_route.parameters),
		{
			date: entry.value.date ? toIsoDate(entry.value.date) : null,
			type: entry.value.type,
			purchase_order_id: entry.value.purchase_order_id,
			stock_delivery_id: entry.value.stock_delivery_id,
			org_stock_id: entry.value.type === "packaging" ? entry.value.org_stock_id : null,
			reference: entry.value.reference || null,
			notes: entry.value.notes || null,
			reason: needsReason.value ? reason.value.trim() : null,
		},
		{
			preserveScroll: true,
			onStart: () => (saving.value = true),
			onFinish: () => (saving.value = false),
			onSuccess: () => (isOpen.value = false),
			onError: (errors) => (entryError.value = firstError(errors)),
		}
	)
}

const save = () => {
	if (!props.form || !canSave.value) return

	router.post(
		route(props.form.store_route.name, props.form.store_route.parameters),
		{
			organisation_id: entry.value.organisation_id,
			type: entry.value.type,
			date: toIsoDate(entry.value.date as Date),
			amount: entry.value.amount,
			original_amount: selectedType.value?.value === "transfer_received" ? entry.value.original_amount : null,
			purchase_order_id: entry.value.purchase_order_id,
			stock_delivery_id: entry.value.stock_delivery_id,
			org_stock_id: entry.value.type === "packaging" ? entry.value.org_stock_id : null,
			reference: entry.value.reference || null,
			notes: entry.value.notes || null,
			receipt: entry.value.receipt,
		},
		{
			preserveScroll: true,
			forceFormData: true,
			onStart: () => (saving.value = true),
			onFinish: () => (saving.value = false),
			onSuccess: () => (isOpen.value = false),
			onError: (errors) => (entryError.value = firstError(errors)),
		}
	)
}

const confirm = useConfirm()

const paymentToRemove = ref<{ name: string; removeRoute: routeType } | null>(null)

const confirmRemove = (row: EntryRow) => {
	if (row.remove_needs_reason && row.delete_route) {
		paymentToRemove.value = {
			name: [row.purchase_order?.reference, row.type_label, money(row.currency_code, row.money_out ?? 0)].filter(Boolean).join(" · "),
			removeRoute: row.delete_route,
		}
		return
	}

	confirm.require({
		group: "agent-ledger",
		header: ctrans("Remove this line"),
		message: ctrans("Remove the :type of :amount from :date?", {
			type: row.type_label,
			amount: money(row.currency_code, row.money_in ?? row.money_out ?? 0),
			date: row.date ? useFormatTime(row.date) : ctrans("Date not set yet"),
		}),
		rejectLabel: ctrans("Cancel"),
		acceptLabel: ctrans("Remove"),
		accept: () =>
			router.delete(route(row.delete_route!.name, row.delete_route!.parameters), {
				preserveScroll: true,
				onStart: () => (removeError.value = null),
				onError: (errors) => (removeError.value = firstError(errors)),
			}),
	})
}
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead">
		<template #other>
			<Button v-if="form" type="tertiary" :label="ctrans('Record money')" @click="openEntry">
				<template #icon>
					<FontAwesomeIcon icon="fal fa-plus" class="text-gray-500" fixed-width aria-hidden="true" />
				</template>
			</Button>
		</template>
	</PageHeading>

	<p v-if="removeError" class="mx-4 mt-2 text-xs text-red-600">{{ removeError }}</p>

	<div v-if="monthly_invoices" class="mx-4 mt-4 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-gray-200 bg-white px-4 py-2.5 text-sm">
		<span class="font-semibold text-gray-700">{{ ctrans("Commission & retainer invoices") }}</span>
		<span v-for="unpaid in monthly_invoices.unpaid" :key="unpaid.currency_code" class="font-semibold tabular-nums text-amber-600">
			{{ ctrans(":amount unpaid (:count)", { amount: money(unpaid.currency_code, unpaid.amount), count: unpaid.count }) }}
		</span>
		<span v-if="!monthly_invoices.unpaid.length" class="text-green-600">{{ ctrans("All paid") }}</span>
		<Link :href="monthly_invoices.url" class="ml-auto text-gray-600 underline hover:text-gray-900">{{ ctrans("See and mark paid") }}</Link>
	</div>

	<div class="mx-4 mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
		<div v-for="wallet in wallets" :key="`${wallet.organisation_id}-${wallet.currency_code}`" class="rounded-lg border border-gray-200 bg-white p-4">
			<div class="flex items-baseline justify-between gap-2">
				<span class="font-semibold uppercase text-gray-700">{{ wallet.code }} <span class="ml-1 text-xs font-normal text-gray-400">{{ wallet.currency_code }}</span></span>
				<span class="truncate text-xs text-gray-400">{{ wallet.name }}</span>
			</div>
			<div class="mt-2 text-xs text-gray-400">{{ ctrans("Balance") }}</div>
			<div class="text-lg font-semibold" :class="wallet.balance < 0 ? 'text-red-600' : 'text-gray-800'">
				{{ money(wallet.currency_code, wallet.balance) }}
			</div>
			<div class="mt-2 grid grid-cols-2 gap-2 text-xs text-gray-500">
				<div>
					<div class="text-gray-400">{{ ctrans("Received") }}</div>
					<div class="whitespace-nowrap">{{ money(wallet.currency_code, wallet.received) }}</div>
				</div>
				<div>
					<div class="text-gray-400">{{ ctrans("Paid out") }}</div>
					<div class="whitespace-nowrap">{{ money(wallet.currency_code, wallet.paid) }}</div>
				</div>
			</div>
			<div v-if="wallet.org_agent_id" class="mt-2 flex items-center justify-between border-t border-gray-100 pt-2 text-xs text-gray-500">
				<span>
					{{ ctrans("Agent fee") }} {{ wallet.agent_fee_percentage ?? 2 }}%
					<span v-if="wallet.cho_penalty_percentage > 0" class="text-gray-400" v-tooltip="ctrans('Taken off the agent fee on the goods of an order that missed clean hand over. Set by the client.')">· {{ ctrans("CHO penalty −:penalty%", { penalty: wallet.cho_penalty_percentage }) }}</span>
				</span>
				<button v-if="form" type="button" class="text-gray-400 hover:text-gray-700" :title="ctrans('Edit')" :aria-label="ctrans('Edit')" @click="openFee(wallet)">
					<FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
				</button>
			</div>
			<button
				v-if="wallet.org_agent_id && (wallet.suppliers_with_different_fee.length || (form && wallet.number_suppliers))"
				type="button"
				class="mt-1 text-left text-xs text-[var(--app-accent)] hover:underline"
				@click="openSupplierFees(wallet)">
				<template v-if="wallet.suppliers_with_different_fee.length">
					{{ ctrans(":count suppliers with a different agent fee", { count: wallet.suppliers_with_different_fee.length }) }}
				</template>
				<template v-else>{{ ctrans("Set a supplier's agent fee") }}</template>
			</button>
		</div>
	</div>

	<Table :resource="data" class="mt-5">
		<template #cell(date)="{ item }">
			<span v-if="item.date" class="whitespace-nowrap">{{ useFormatTime(item.date) }}</span>
			<span v-else class="whitespace-nowrap text-amber-700">{{ ctrans("Date not set yet") }}</span>
		</template>

		<template #cell(client_code)="{ item }">
			<span class="font-semibold uppercase text-gray-700">{{ item.client_code }}</span>
		</template>

		<template #cell(type)="{ item }">
			{{ item.type_label }}
		</template>

		<template #cell(for)="{ item }">
			<div class="flex flex-wrap items-center gap-x-2 text-sm">
				<span v-if="item.supplier_code" class="whitespace-nowrap text-gray-700">{{ item.supplier_code }}</span>
				<Link v-if="item.purchase_order" :href="route(item.purchase_order.route.name, item.purchase_order.route.parameters)" class="secondaryLink whitespace-nowrap">
					{{ item.purchase_order.reference }}
				</Link>
				<Link v-if="item.stock_delivery" :href="route(item.stock_delivery.route.name, item.stock_delivery.route.parameters)" class="secondaryLink whitespace-nowrap">
					{{ item.stock_delivery.reference }}
				</Link>
				<span v-if="item.org_stock_code" class="whitespace-nowrap text-gray-700">{{ item.org_stock_code }}</span>
				<span v-if="item.notes" class="text-xs text-gray-400">{{ item.notes }}</span>
			</div>
			<div v-if="item.funded_orders?.length" class="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-xs">
				<span
					v-for="order in item.funded_orders"
					:key="order.reference"
					class="inline-flex items-center gap-1 whitespace-nowrap"
					v-tooltip="order.status === 'used'
						? ctrans('Paid to the supplier: :paid', { paid: money(item.currency_code, order.paid) })
						: order.status === 'partly'
							? ctrans('Paid to the supplier: :paid of :received received', { paid: money(item.currency_code, order.paid), received: money(item.currency_code, order.received) })
							: ctrans('Not paid to the supplier yet')">
					<FontAwesomeIcon v-if="order.status === 'used'" icon="fas fa-check-circle" class="text-green-600" fixed-width aria-hidden="true" />
					<FontAwesomeIcon v-else-if="order.status === 'partly'" icon="fal fa-check-circle" class="text-green-600" fixed-width aria-hidden="true" />
					<FontAwesomeIcon v-else icon="fal fa-circle" class="text-gray-300" fixed-width aria-hidden="true" />
					<Link :href="route(order.route.name, order.route.parameters)" class="secondaryLink">{{ order.reference }}</Link>
				</span>
			</div>
			<div v-if="item.needs_review" class="mt-1 inline-flex items-center gap-1 rounded bg-amber-50 px-1.5 py-0.5 text-xs text-amber-700">
				<FontAwesomeIcon icon="fal fa-exclamation-triangle" fixed-width aria-hidden="true" />
				{{ ctrans("To review") }}: {{ item.review_reason }}
			</div>
		</template>

		<template #cell(money_in)="{ item }">
			<div v-if="item.money_in !== null" class="whitespace-nowrap text-right">
				{{ money(item.currency_code, item.money_in) }}
				<div v-if="item.original_amount" class="text-xs text-gray-400">
					{{ money(item.original_currency_code, item.original_amount) }}
				</div>
				<div v-if="item.expected_arrival" class="mt-1 inline-flex items-center gap-1 rounded bg-amber-50 px-1.5 py-0.5 text-xs text-amber-700">
					<FontAwesomeIcon icon="fal fa-shipping-fast" fixed-width aria-hidden="true" />
					{{ ctrans("On its way, expected around :date", { date: useFormatTime(item.expected_arrival) }) }}
				</div>
			</div>
		</template>

		<template #cell(money_out)="{ item }">
			<div
				v-if="item.money_out !== null"
				class="whitespace-nowrap text-right"
				:class="{ 'opacity-40': item.not_paid_yet }"
				v-tooltip="item.not_paid_yet ? ctrans('Not paid yet: left out of the balance until the line gets a date') : undefined">
				{{ money(item.currency_code, item.money_out) }}
			</div>
		</template>

		<template #cell(reference)="{ item }">
			<span class="inline-block max-w-xs whitespace-normal break-words align-top">{{ item.reference }}</span>
			<a v-if="item.receipt" :href="route('grp.media.download', { id: item.receipt })" target="_blank" class="ml-2 text-gray-500 hover:text-gray-800" :title="ctrans('Receipt')">
				<FontAwesomeIcon icon="fal fa-paperclip" fixed-width aria-hidden="true" />
			</a>
			<span v-else-if="item.from_bank" class="ml-2 whitespace-nowrap rounded border border-gray-200 bg-gray-50 px-1.5 text-xs text-gray-600" :title="ctrans('Read from the client\'s bank, which stands as the bank statement')">{{ ctrans("From the bank") }}</span>
			<span v-if="item.imported" class="ml-2 whitespace-nowrap rounded border border-gray-200 bg-gray-50 px-1.5 text-xs text-gray-600" v-tooltip="ctrans('Copied from the agent\'s own spreadsheet when the ledger was set up in Aiku. The agent did not enter this line here and can edit it like any other')">{{ ctrans("From the spreadsheet") }}</span>
		</template>

		<template #cell(actions)="{ item }">
			<button v-if="item.update_route" type="button" class="mr-2 text-gray-400 hover:text-gray-700" :title="ctrans('Edit')" :aria-label="ctrans('Edit')" @click="openEdit(item)">
				<FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
			</button>
			<button v-if="item.delete_route" type="button" class="text-gray-400 hover:text-red-600" :title="ctrans('Remove')" :aria-label="ctrans('Remove')" @click="confirmRemove(item)">
				<FontAwesomeIcon icon="fal fa-trash-alt" fixed-width aria-hidden="true" />
			</button>
			<span v-else-if="item.money_request_lock" class="text-gray-300" v-tooltip="item.money_request_lock" :aria-label="item.money_request_lock">
				<FontAwesomeIcon icon="fal fa-lock" fixed-width aria-hidden="true" />
			</span>
		</template>
	</Table>

	<Dialog v-if="form" v-model:visible="isOpen" modal :header="editing ? ctrans('Edit line') : ctrans('Record money')" :style="{ width: '32rem', maxWidth: 'calc(100vw - 2rem)' }">
		<div class="space-y-3">
			<label class="block text-sm">
				<span class="text-gray-600">{{ ctrans("Client") }} <span class="text-red-500">*</span></span>
				<Select v-model="entry.organisation_id" :options="form.clients" optionLabel="label" optionValue="id" :disabled="!!editing" class="mt-1 w-full" :class="fieldFocusClass" />
			</label>
			<label class="block text-sm">
				<span class="text-gray-600">{{ ctrans("Type") }} <span class="text-red-500">*</span></span>
				<Select v-model="entry.type" :options="typeOptions" optionLabel="label" optionValue="value" :disabled="!!editing?.money_request_lock" class="mt-1 w-full" :class="fieldFocusClass">
					<template #option="{ option }">
						<span>{{ option.label }}</span>
						<span class="ml-2 text-xs" :class="option.money_in ? 'text-green-600' : 'text-gray-400'">{{ option.money_in ? ctrans("In") : ctrans("Out") }}</span>
					</template>
				</Select>
			</label>
			<div class="grid grid-cols-2 gap-3">
				<label class="block text-sm">
					<span class="text-gray-600">{{ ctrans("Date") }} <span v-if="!editing || editing.date" class="text-red-500">*</span></span>
					<DatePicker v-model="entry.date" dateFormat="dd/mm/yy" :maxDate="new Date()" :manualInput="false" showIcon iconDisplay="input" class="mt-1 w-full" :class="fieldFocusClass" :pt="fullWidthInput" />
				</label>
				<label class="block text-sm">
					<span class="text-gray-600">{{ ctrans("Amount") }} <span class="text-red-500">*</span></span>
					<InputNumber v-model="entry.amount" v-bind="locale.currencyInputOptions(form.currency_code)" :min="0" :disabled="!!editing" class="mt-1 w-full" :class="fieldFocusClass" inputClass="!w-full" />
					<span v-if="editing" class="mt-1 block text-xs text-gray-400">{{ ctrans("To change the amount, remove the line and record it again.") }}</span>
				</label>
			</div>
			<label v-if="!editing && selectedType?.value === 'transfer_received' && selectedClient" class="block text-sm">
				<span class="text-gray-600">{{ ctrans("Amount the client sent (:currency)", { currency: selectedClient.currency_code }) }}</span>
				<InputNumber v-model="entry.original_amount" v-bind="locale.currencyInputOptions(selectedClient.currency_code)" :min="0" class="mt-1 w-full" :class="fieldFocusClass" inputClass="!w-full" />
			</label>
			<label class="block text-sm">
				<span class="text-gray-600">{{ selectedType?.needs_order ? ctrans("Supplier order") : ctrans("Supplier order (optional)") }} <span v-if="selectedType?.needs_order" class="text-red-500">*</span></span>
				<Select v-model="entry.purchase_order_id" :options="clientOrders" optionLabel="label" optionValue="id" filter showClear :disabled="!entry.organisation_id || !!editing?.money_request_lock" class="mt-1 w-full" :class="fieldFocusClass" />
				<span v-if="selectedType?.needs_order && entry.organisation_id && !clientOrders.length" class="mt-1 block text-xs text-amber-700">
					{{ ctrans("This client has no open order through you: record it as another type, or choose another client.") }}
				</span>
			</label>
			<label class="block text-sm">
				<span class="text-gray-600">{{ ctrans("Container (optional)") }}</span>
				<Select v-model="entry.stock_delivery_id" :options="clientContainers" optionLabel="label" optionValue="id" filter showClear :disabled="!entry.organisation_id || !!editing?.money_request_lock" class="mt-1 w-full" :class="fieldFocusClass" />
			</label>
			<p v-if="editing?.money_request_lock" class="text-xs text-amber-700">{{ editing.money_request_lock }}</p>
			<label v-if="entry.type === 'packaging' && containerSkos.length" class="block text-sm">
				<span class="text-gray-600">{{ ctrans("SKO it is for (optional)") }}</span>
				<Select v-model="entry.org_stock_id" :options="containerSkos" optionLabel="label" optionValue="id" filter showClear class="mt-1 w-full" :class="fieldFocusClass" />
			</label>
			<label class="block text-sm">
				<span class="text-gray-600">{{ ctrans("Reference") }}</span>
				<InputText v-model="entry.reference" maxlength="255" class="mt-1 w-full" :class="fieldFocusClass" />
			</label>
			<label class="block text-sm">
				<span class="text-gray-600">{{ ctrans("Notes") }}</span>
				<Textarea v-model="entry.notes" rows="2" autoResize class="mt-1 w-full" :class="fieldFocusClass" />
			</label>
			<label v-if="needsReason" class="block text-sm">
				<span class="text-gray-600">{{ ctrans("Reason for taking this payment off its order") }} <span class="text-red-500">*</span></span>
				<Textarea v-model="reason" rows="2" maxlength="1000" autoResize :placeholder="ctrans('At least 5 characters')" class="mt-1 w-full" :class="fieldFocusClass" />
			</label>
			<div v-if="!editing" class="block text-sm">
				<span v-if="!selectedType?.needs_receipt" class="text-gray-600">{{ ctrans("Receipt (optional)") }}</span>
				<span v-else class="text-gray-600">{{ ctrans("Receipt") }} <span class="text-red-500">*</span></span>
				<div class="mt-1">
					<FileUpload mode="basic" :auto="false" customUpload accept=".pdf,image/*" :maxFileSize="20000000" :chooseLabel="ctrans('Choose file')" :pt="chooseFilePt" @select="(event: { files: File[] }) => (entry.receipt = event.files[0] ?? null)">
						<template #chooseicon>
							<FontAwesomeIcon icon="fal fa-paperclip" class="text-gray-500" fixed-width aria-hidden="true" />
						</template>
					</FileUpload>
				</div>
			</div>
			<p v-if="entryError" class="text-xs text-red-600">{{ entryError }}</p>
		</div>
		<template #footer>
			<div class="flex w-full gap-2">
				<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isOpen = false">
					<template #icon>
						<FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button type="primary" full :label="editing ? ctrans('Save') : ctrans('Record entry')" :disabled="!canSave" :loading="saving" @click="editing ? saveEdit() : save()">
					<template #icon>
						<FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</template>
	</Dialog>

	<Dialog v-if="form" v-model:visible="isFeeOpen" modal :header="ctrans('Agent fee for :client', { client: feeWallet?.code ?? '' })" :style="{ width: '24rem', maxWidth: 'calc(100vw - 2rem)' }">
		<label class="block text-sm">
			<span class="text-gray-600">{{ ctrans("Share of the goods of each container (empty is 2%)") }}</span>
			<InputNumber v-model="feePercentage" :min="0" :max="100" :maxFractionDigits="2" suffix="%" class="mt-1 w-full" :class="fieldFocusClass" inputClass="!w-full" />
		</label>
		<AgentFeeCalculationInfo :items="agent_fee_explained" class="mt-3" />
		<p v-if="feeError" class="mt-2 text-xs text-red-600">{{ feeError }}</p>
		<template #footer>
			<div class="flex w-full gap-2">
				<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="feeWallet = null">
					<template #icon>
						<FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button type="primary" full :label="ctrans('Save')" @click="saveFee">
					<template #icon>
						<FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</template>
	</Dialog>

	<Dialog v-model:visible="isSupplierFeeOpen" modal :header="ctrans('Supplier agent fees for :client', { client: supplierFeeWallet?.code ?? '' })" :style="{ width: '34rem', maxWidth: 'calc(100vw - 2rem)' }">
		<div class="flex items-center justify-between rounded-md bg-gray-50 px-3 py-2 text-sm">
			<span class="text-gray-600">{{ ctrans(":client agent fee", { client: supplierFeeWallet?.code ?? "" }) }}</span>
			<span class="font-semibold text-gray-900">{{ clientFee(supplierFeeWallet) }}%</span>
		</div>
		<div class="mt-4 text-sm font-medium text-gray-700">{{ ctrans("Suppliers with their own fee") }}</div>
		<ul v-if="supplierFeeWallet?.suppliers_with_different_fee.length" class="mt-2 divide-y divide-gray-100 rounded-md border border-gray-200">
			<li v-for="supplier in supplierFeeWallet.suppliers_with_different_fee" :key="supplier.id" class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
				<span class="min-w-0 truncate">
					<span class="font-semibold uppercase text-gray-700">{{ supplier.code }}</span>
					<span v-if="supplier.name" class="ml-2 text-gray-500">{{ supplier.name }}</span>
				</span>
				<span class="flex shrink-0 items-center gap-2">
					<span class="font-semibold text-gray-900">{{ supplier.agent_fee_percentage }}%</span>
					<button v-if="form" type="button" class="text-gray-400 hover:text-gray-700" :title="ctrans('Edit')" :aria-label="ctrans('Edit')" @click="pickSupplierFee(supplier)">
						<FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
					</button>
					<button
						v-if="form"
						type="button"
						class="text-gray-400 hover:text-red-600 disabled:opacity-50"
						:disabled="removingSupplierFeeId === supplier.id"
						:title="ctrans('Remove agent fee')"
						:aria-label="ctrans('Remove agent fee')"
						@click="removeSupplierFee(supplier)">
						<FontAwesomeIcon icon="fal fa-trash-alt" fixed-width aria-hidden="true" />
					</button>
				</span>
			</li>
		</ul>
		<p v-else class="mt-2 text-sm text-gray-400">{{ ctrans("No supplier has a different agent fee.") }}</p>
		<AgentFeeCalculationInfo :items="agent_fee_explained" class="mt-3" />

		<div v-if="form" class="mt-5 border-t border-gray-100 pt-4">
			<div class="flex items-center gap-2 text-sm font-medium text-gray-700">{{ ctrans("Set a supplier's agent fee") }} <LoadingIcon v-if="loadingSupplierOptions" /></div>
			<div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-[1fr_8rem]">
				<Select
					v-model="supplierFeeSupplierId"
					:options="supplierOptions"
					optionLabel="label"
					optionValue="value"
					filter
					:filterFields="supplierOptionFilterFields"
					:filterPlaceholder="ctrans('Code, name, contact or product code')"
					:placeholder="ctrans('Select a supplier')"
					class="w-full"
					:class="fieldFocusClass"
					@filter="(event) => supplierFeeSearch = event.value"
					@hide="supplierFeeSearch = ''">
					<template #option="{ option }">
						<SupplierSelectOption :supplier="option" :search="supplierFeeSearch">
							<template v-if="option.agent_fee_percentage !== null" #aside>
								<span class="whitespace-nowrap text-xs tabular-nums text-gray-500">{{ option.agent_fee_percentage }}%</span>
							</template>
						</SupplierSelectOption>
					</template>
				</Select>
				<InputNumber
					v-model="supplierFeePercentage"
					:min="0"
					:max="100"
					:maxFractionDigits="2"
					suffix="%"
					:placeholder="`${clientFee(supplierFeeWallet)}%`"
					:disabled="!supplierFeeSupplierId"
					:class="fieldFocusClass" inputClass="!w-full" />
			</div>
			<p class="mt-2 text-xs text-gray-400">{{ ctrans("Empty follows each client's agent fee. A supplier's fee applies to every client that buys from it.") }}</p>
			<p v-if="supplierFeeError" class="mt-2 text-xs text-red-600">{{ supplierFeeError }}</p>
		</div>
		<template #footer>
			<div class="flex w-full gap-2">
				<Button type="tertiary" :class="form ? 'shrink-0' : ''" :full="!form" :label="ctrans('Close')" @click="supplierFeeWallet = null">
					<template #icon>
						<FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button v-if="form" type="primary" full :label="ctrans('Save')" :disabled="!supplierFeeSupplierId" :loading="supplierFeeSaving" @click="saveSupplierFee">
					<template #icon>
						<FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</template>
	</Dialog>

	<RemoveStockDeliveryAttachmentDialog v-model:file="paymentToRemove" :title="ctrans('Remove this payment')" :note="ctrans('The order\'s paid dates are worked out again. The receipt stays in Attachments. Your name and the reason are kept in the order\'s history.')" />

	<ConfirmDialog group="agent-ledger" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }">
		<template #container="{ message, acceptCallback, rejectCallback }">
			<div class="rounded-lg bg-white p-5">
				<div class="flex items-center gap-2 font-semibold text-gray-900">
					<FontAwesomeIcon icon="fal fa-exclamation-triangle" class="text-amber-500" fixed-width aria-hidden="true" />
					{{ message.header }}
				</div>
				<p class="mt-3 text-sm text-gray-600">{{ message.message }}</p>
				<div class="mt-5 flex w-full gap-2">
					<Button type="tertiary" class="shrink-0" :label="message.rejectLabel" @click="rejectCallback">
						<template #icon>
							<FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
						</template>
					</Button>
					<Button type="tertiary" full :label="message.acceptLabel" @click="acceptCallback">
						<template #icon>
							<FontAwesomeIcon icon="fal fa-trash-alt" class="text-amber-500" fixed-width aria-hidden="true" />
						</template>
					</Button>
				</div>
			</div>
		</template>
	</ConfirmDialog>
</template>
