<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { useForm, usePage } from "@inertiajs/vue3"
import InputText from "@/Components/Pure/InputText.vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import Select from "@/Components/Pure/Select.vue"
import DatePicker from "@/Components/Pure/PureDatePicker.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import FileUpload from "primevue/fileupload"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCalendarPlus, faExclamationTriangle, faLightbulbOn, faPaperPlane, faSave, faTimes, faCheck } from "@fal"
import SupplierPortalProductProposalUpload from "@/Components/Procurement/SupplierPortalProductProposalUpload.vue"

library.add(faCalendarPlus, faExclamationTriangle, faLightbulbOn, faPaperPlane, faSave, faTimes, faCheck)

export interface PriceSuggestion {
	price: number
	change_percent: number
	sales: { sold: number; last_year: number; change_percent: number } | null
	competitor: { gap_percent: number; on_sale: boolean } | null
}

export interface PortalForms {
	submit: Record<string, string>
	update: string
	product_proposals: { template: string; preview: string; import: string; max_rows: number; products_per_request: number }
	document_types: { value: string; label: string }[]
	max_files: number
	max_file_mb: number
	designations: { value: string; label: string }[]
	cannot_make_reasons?: { value: string; label: string }[]
}

interface CompanyNow {
	name: string
	contact_name: string | null
	email: string | null
	phone: string | null
	contact_website: string | null
	address: string | null
	contacts: { name: string | null; designation: string | null; email: string; mobile: string | null; whatsapp: string | null; wechat: string | null }[]
}

export interface EditedSubmission {
	id: number
	type: string
	state: string
	data: Record<string, any> | null
	feedback: string | null
}

const props = defineProps<{
	forms: PortalForms
	products: { id: number; code: string; name: string; price?: number; moq?: number | null; units_per_carton?: number | null }[]
	currency: string | null
	editing: EditedSubmission | null
	initialType?: string
	lockedType?: string
	suggestion?: PriceSuggestion | null
}>()

const emit = defineEmits<{ (e: "done"): void }>()

const types = computed(() => [
	{ value: "referral", label: ctrans("Refer a customer") },
	{ value: "photos", label: ctrans("Improve pictures") },
	{ value: "product_proposal", label: ctrans("Suggest a product") },
	{ value: "company_details", label: ctrans("Company details") },
	{ value: "contact", label: ctrans("Add a contact") },
	{ value: "compliance_document", label: ctrans("Compliance document") },
])
const pictureKinds = computed(() => [
	{ value: "product", label: ctrans("Product") },
	{ value: "detail", label: ctrans("Detail") },
	{ value: "packaging", label: ctrans("Packaging") },
	{ value: "lifestyle", label: ctrans("Lifestyle") },
])

const type = ref(props.lockedType ?? props.initialType ?? "referral")
const company = computed(() => usePage().props.company as CompanyNow | undefined)
const companyNow = computed<Record<string, string>>(() => ({
	company_phone: company.value?.phone ?? "",
	company_website: company.value?.contact_website ?? "",
	company_address: company.value?.address ?? "",
}))
const sentAs: Record<string, string> = { company_phone: "phone", company_website: "contact_website", company_address: "address" }
const fileKey = ref(0)
const isPreviewingSpreadsheet = ref(false)

const blank = () => ({
	supplier_product_id: null as number | null,
	picture_kind: "product",
	note: "",
	name: "",
	contact_name: "",
	email: "",
	phone: "",
	contact_website: "",
	address: "",
	company_name: "",
	country: "",
	products_of_interest: "",
	permission_confirmed: false,
	description: "",
	proposed_price: null as number | null,
	currency: props.currency ?? "",
	unit_basis: "",
	moq: null as string | number | null,
	lead_time_days: null as number | null,
	materials: "",
	dimensions: "",
	packaging: "",
	document_type: null as string | null,
	expires_on: null as Date | null,
	effective_from: null as Date | null,
	effective_until: null as Date | null,
	reason: "",
	material: "",
	reserve_by: null as Date | null,
	designation: null as string | null,
	mobile: "",
	whatsapp: "",
	wechat: "",
	requested_change: "",
	cannot_make_reason: null as string | null,
	...companyNow.value,
	draft: false,
	files: [] as File[],
})

const form = useForm(blank())

watch(
	() => props.editing,
	(editing) => {
		form.defaults(blank())
		form.reset()
		if (!editing && props.lockedType === "price_change" && props.products.length === 1) {
			form.supplier_product_id = props.products[0].id
			form.moq = props.products[0].moq ?? null
		}
		if (!editing && (props.lockedType === "material_planning" || props.lockedType === "cannot_make") && props.products.length === 1) {
			form.supplier_product_id = props.products[0].id
		}
		if (editing) {
			type.value = editing.type
			Object.assign(form, editing.data ?? {})
			if (editing.type === "company_details") {
				for (const [field, key] of Object.entries(sentAs)) {
					(form as Record<string, any>)[field] = editing.data?.[key] ?? companyNow.value[field]
				}
			}
			for (const field of ["expires_on", "effective_from", "effective_until", "reserve_by"] as const) {
				if (typeof form[field] === "string") {
					form[field] = new Date(form[field] as unknown as string)
				}
			}
		}
		form.defaults()
	},
	{ immediate: true }
)

watch(type, () => {
	isPreviewingSpreadsheet.value = false
	if (props.editing) {
		return
	}
	form.reset()
	form.clearErrors()
	fileKey.value++
})

const productOptions = computed(() => props.products.map((product) => ({ value: product.id, label: `${product.code} · ${product.name}` })))
const locale = useLocaleStore()
const currentPrice = computed(() => props.products.find((product) => product.id === form.supplier_product_id)?.price ?? null)
const unitsPerCarton = computed(() => props.products.find((product) => product.id === form.supplier_product_id)?.units_per_carton ?? null)
const estimatedMoqUnits = computed(() => (unitsPerCarton.value && typeof form.moq === "number" && form.moq > 0 ? form.moq * unitsPerCarton.value : null))
const oneYearAfter = (date: Date) => new Date(date.getFullYear() + 1, date.getMonth(), date.getDate())
const isSameDay = (first: Date, second: Date) => first.toDateString() === second.toDateString()

watch(
	() => form.effective_from,
	(since, previousSince) => {
		if (!since) {
			return
		}
		const untilFollowedSince = !form.effective_until || (previousSince && isSameDay(form.effective_until, oneYearAfter(previousSince)))
		if (untilFollowedSince) {
			form.effective_until = oneYearAfter(since)
		}
	}
)

const typedNumber = (value: string | number | undefined) => (typeof value === "number" ? value : null)

const INFLATION_PERCENT = 6
const priceIncreasePercent = computed(() =>
	currentPrice.value && form.proposed_price !== null ? Math.round(((form.proposed_price - currentPrice.value) / currentPrice.value) * 1000) / 10 : null
)
const isAboveInflation = computed(() => priceIncreasePercent.value !== null && priceIncreasePercent.value > INFLATION_PERCENT)

const suggestionReasons = computed(() => {
	const suggestion = props.suggestion
	if (!suggestion) {
		return []
	}
	const reasons: string[] = []
	if (suggestion.sales) {
		reasons.push(
			ctrans("Our sales of this product fell :percent% in the last 12 months: :now at your price, against :before the 12 months before.", {
				percent: Math.abs(suggestion.sales.change_percent),
				now: String(locale.currencyFormat(props.currency ?? "", suggestion.sales.sold)),
				before: String(locale.currencyFormat(props.currency ?? "", suggestion.sales.last_year)),
			})
		)
	}
	if (suggestion.competitor) {
		reasons.push(ctrans("Another wholesaler sells the same item :percent% cheaper than we do, at its regular price.", { percent: Math.abs(suggestion.competitor.gap_percent) }))
	}
	reasons.push(ctrans("At a lower price we can sell it for less and order more from you."))

	return reasons
})

const supplierReason = (suggestion: PriceSuggestion) => {
	const reasons = [ctrans("We lower the price as you suggested.")]
	if (suggestion.sales) {
		reasons.push(
			ctrans("Your sales of this product fell :percent% in the last 12 months: :now at our price, against :before the 12 months before.", {
				percent: Math.abs(suggestion.sales.change_percent),
				now: String(locale.currencyFormat(props.currency ?? "", suggestion.sales.sold)),
				before: String(locale.currencyFormat(props.currency ?? "", suggestion.sales.last_year)),
			})
		)
	}
	if (suggestion.competitor) {
		reasons.push(ctrans("Another wholesaler sells the same item :percent% cheaper than you, at its regular price.", { percent: Math.abs(suggestion.competitor.gap_percent) }))
	}
	reasons.push(ctrans("We hope the lower price helps you sell more and order more from us."))

	return reasons.join(" ")
}

const useSuggestion = () => {
	if (!props.suggestion) {
		return
	}
	form.proposed_price = props.suggestion.price
	form.reason = supplierReason(props.suggestion)
}
const fieldsFor: Record<string, string[]> = {
	company_details: ["company_phone", "company_website", "company_address", "note"],
	contact: ["designation", "name", "email", "mobile", "whatsapp", "wechat", "note"],
	photos: ["supplier_product_id", "picture_kind", "note", "files"],
	referral: ["company_name", "country", "contact_website", "contact_name", "email", "phone", "products_of_interest", "note", "permission_confirmed"],
	product_proposal: ["name", "description", "proposed_price", "currency", "unit_basis", "moq", "lead_time_days", "materials", "dimensions", "packaging", "draft", "files"],
	compliance_document: ["document_type", "supplier_product_id", "expires_on", "note", "files"],
	price_change: ["supplier_product_id", "proposed_price", "moq", "effective_from", "effective_until", "reason"],
	material_planning: ["supplier_product_id", "material", "reserve_by", "note", "files"],
	terms_change: ["requested_change"],
	cannot_make: ["supplier_product_id", "cannot_make_reason", "note", "files"],
}

const isoDate = (date: Date | null) => (date ? `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}` : null)

const send = (asDraft = false) => {
	if (!form.isDirty) {
		return
	}
	form.draft = asDraft
	const url = props.editing ? props.forms.update.replace("/submissions/0/", `/submissions/${props.editing.id}/`) : props.forms.submit[type.value]
	form
		.transform((data) => {
			const picked: Record<string, any> = {}
			for (const field of fieldsFor[type.value]) {
				const value = (data as Record<string, any>)[field]
				if (field in sentAs && value === companyNow.value[field]) {
					continue
				}
				picked[sentAs[field] ?? field] = value instanceof Date ? isoDate(value) : typeof value === "boolean" ? (value ? 1 : 0) : value
			}
			return picked
		})
		.post(url, {
			forceFormData: true,
			preserveScroll: true,
			onSuccess: () => {
				form.reset()
				fileKey.value++
				emit("done")
			},
		})
}

const label = "flex flex-col gap-1 text-sm"
const caption = "font-medium text-gray-700"
</script>

<template>
	<div class="space-y-3">
		<div v-if="editing" class="flex flex-wrap items-center justify-between gap-2 rounded border border-amber-200 bg-amber-50 p-2 text-xs text-amber-800">
			<span>
				{{
					editing.state === "draft"
						? ctrans("You are completing your draft.")
						: editing.state === "more_information_requested"
							? ctrans("We asked for more information: :feedback", { feedback: editing.feedback ?? "" })
							: editing.type === "material_planning"
								? ctrans("You are editing your material planning. Our buyers are told again when you send something new.")
								: ctrans("You are editing your proposed price change. Your contacts are notified again when you send it.")
				}}
			</span>
			<Button type="tertiary" size="xxs" :label="ctrans('Cancel')" @click="emit('done')">
				<template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
			</Button>
		</div>
		<template v-else-if="!lockedType">
			<div class="md:hidden">
				<Select v-model="type" :options="types" optionLabel="label" optionValue="value" class="w-full" :aria-label="ctrans('What to send')" />
			</div>
			<div class="hidden md:block">
				<SegmentedToggle v-model="type" :options="types" :aria-label="ctrans('What to send')" />
			</div>
		</template>

		<template v-if="type === 'product_proposal' && !editing">
			<SupplierPortalProductProposalUpload :routes="forms.product_proposals" :maxFiles="forms.max_files" :maxFileMb="forms.max_file_mb" @previewing="(isPreviewing) => (isPreviewingSpreadsheet = isPreviewing)" />
			<p v-if="!isPreviewingSpreadsheet" class="text-xs text-gray-500">{{ ctrans("Or tell us about one product here:") }}</p>
		</template>

		<form v-if="!(type === 'product_proposal' && isPreviewingSpreadsheet)" class="grid gap-3 md:grid-cols-2" @submit.prevent="send(false)">
			<template v-if="type === 'referral'">
				<p class="text-xs text-gray-500 md:col-span-2">{{ ctrans("Small shops that cannot reach your minimum order can buy your products from us. Tell us who they are and we will contact them.") }}</p>
				<label :class="label"><span :class="caption">{{ ctrans("Business name") }} <span class="text-red-500">*</span></span><InputText v-model="form.company_name" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Country") }} <span class="text-red-500">*</span></span><InputText v-model="form.country" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Contact person") }}</span><InputText v-model="form.contact_name" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Website") }}</span><InputText v-model="form.contact_website" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Email") }}</span><InputText v-model="form.email" type="email" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Phone") }}</span><InputText v-model="form.phone" /></label>
				<label :class="[label, 'md:col-span-2']"><span :class="caption">{{ ctrans("Products they are interested in") }}</span><Textarea v-model="form.products_of_interest" rows="2" autoResize /></label>
				<label :class="[label, 'md:col-span-2']"><span :class="caption">{{ ctrans("Anything useful to know") }}</span><Textarea v-model="form.note" rows="2" autoResize /></label>
				<label class="flex items-center gap-2 text-sm md:col-span-2"><Checkbox v-model="form.permission_confirmed" binary />{{ ctrans("This business agreed that I share their details with :group", { group: String(usePage().props.group ?? "") }) }}</label>
			</template>

			<template v-else-if="type === 'photos'">
				<label :class="label"><span :class="caption">{{ ctrans("Product") }} <span class="text-red-500">*</span></span><Select v-model="form.supplier_product_id" :options="productOptions" optionLabel="label" optionValue="value" filter /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Kind of picture") }}</span><Select v-model="form.picture_kind" :options="pictureKinds" optionLabel="label" optionValue="value" /></label>
				<label :class="[label, 'md:col-span-2']"><span :class="caption">{{ ctrans("Note") }}</span><Textarea v-model="form.note" rows="2" autoResize /></label>
			</template>

			<template v-else-if="type === 'product_proposal'">
				<label :class="[label, 'md:col-span-2']"><span :class="caption">{{ ctrans("Product name") }} <span class="text-red-500">*</span></span><InputText v-model="form.name" /></label>
				<label :class="[label, 'md:col-span-2']"><span :class="caption">{{ ctrans("Description") }} <span class="text-red-500">*</span></span><Textarea v-model="form.description" rows="3" autoResize /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Proposed price") }} <span class="text-red-500">*</span></span><InputNumber v-model="form.proposed_price" v-bind="locale.unitCostInputOptions(form.currency)" @input="(event) => (form.proposed_price = typedNumber(event.value))" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Currency") }} <span class="text-red-500">*</span></span><InputText v-model="form.currency" maxlength="3" class="uppercase" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Price is per") }} <span class="text-red-500">*</span></span><InputText v-model="form.unit_basis" :placeholder="ctrans('e.g. piece, pack of 6')" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Minimum order") }}</span><InputText v-model="form.moq" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Lead time, days") }}</span><InputNumber v-model="form.lead_time_days" :min="0" @input="(event) => (form.lead_time_days = typedNumber(event.value))" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Dimensions") }}</span><InputText v-model="form.dimensions" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Materials") }}</span><Textarea v-model="form.materials" rows="2" autoResize /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Packaging") }}</span><Textarea v-model="form.packaging" rows="2" autoResize /></label>
			</template>

			<template v-else-if="type === 'company_details'">
				<p class="text-xs text-gray-500 md:col-span-2">{{ ctrans("These are the details we have. Change what is wrong; we check every change before it is saved. To change the company name, main contact or email, ask your contact at :group.", { group: String(usePage().props.group ?? "") }) }}</p>
				<dl v-if="company" class="grid gap-3 text-sm md:col-span-2 md:grid-cols-3">
					<div class="flex flex-col gap-1"><dt :class="caption">{{ ctrans("Company name") }}</dt><dd class="text-gray-800">{{ company.name }}</dd></div>
					<div class="flex flex-col gap-1"><dt :class="caption">{{ ctrans("Main contact") }}</dt><dd class="text-gray-800">{{ company.contact_name ?? "—" }}</dd></div>
					<div class="flex flex-col gap-1"><dt :class="caption">{{ ctrans("Email") }}</dt><dd class="break-all text-gray-800">{{ company.email ?? "—" }}</dd></div>
				</dl>
				<label :class="label"><span :class="caption">{{ ctrans("Phone, with country code") }}</span><InputText v-model="form.company_phone" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Website") }}</span><InputText v-model="form.company_website" /></label>
				<label :class="[label, 'md:col-span-2']"><span :class="caption">{{ ctrans("Address") }}</span><Textarea v-model="form.company_address" rows="3" autoResize /></label>
				<label :class="[label, 'md:col-span-2']"><span :class="caption">{{ ctrans("Note") }}</span><Textarea v-model="form.note" rows="2" autoResize /></label>
			</template>

			<template v-else-if="type === 'contact'">
				<p class="text-xs text-gray-500 md:col-span-2">{{ ctrans("Add the people who work with us, so we write to the right person. Once we check it, they can sign in to this page and get our newsletter.") }}</p>
				<div v-if="company?.contacts.length" class="text-sm md:col-span-2">
					<span :class="caption">{{ ctrans("People we have") }}</span>
					<ul class="mt-1 divide-y divide-gray-100 rounded border border-gray-200">
						<li v-for="person in company.contacts" :key="person.email" class="flex flex-wrap items-baseline gap-x-3 gap-y-0.5 px-3 py-2">
							<span class="font-medium text-gray-800">{{ person.name ?? person.email }}</span>
							<span v-if="person.designation" class="text-xs text-gray-500">{{ person.designation }}</span>
							<span class="break-all text-xs text-gray-600">{{ person.email }}</span>
							<span v-if="person.mobile" class="text-xs text-gray-600">{{ ctrans("Mobile number") }}: {{ person.mobile }}</span>
							<span v-if="person.whatsapp" class="text-xs text-gray-600">WhatsApp: {{ person.whatsapp }}</span>
							<span v-if="person.wechat" class="text-xs text-gray-600">WeChat: {{ person.wechat }}</span>
						</li>
					</ul>
				</div>
				<label :class="label"><span :class="caption">{{ ctrans("Designation") }} <span class="text-red-500">*</span></span><Select v-model="form.designation" :options="forms.designations" optionLabel="label" optionValue="value" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Full name") }} <span class="text-red-500">*</span></span><InputText v-model="form.name" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Email") }} <span class="text-red-500">*</span></span><InputText v-model="form.email" type="email" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Mobile number") }}</span><InputText v-model="form.mobile" /></label>
				<label :class="label"><span :class="caption">WhatsApp</span><InputText v-model="form.whatsapp" /></label>
				<label :class="label"><span :class="caption">WeChat</span><InputText v-model="form.wechat" /></label>
				<label :class="[label, 'md:col-span-2']"><span :class="caption">{{ ctrans("Note") }}</span><Textarea v-model="form.note" rows="2" autoResize /></label>
			</template>

			<template v-else-if="type === 'compliance_document'">
				<label :class="label"><span :class="caption">{{ ctrans("Document") }} <span class="text-red-500">*</span></span><Select v-model="form.document_type" :options="forms.document_types" optionLabel="label" optionValue="value" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Product") }} <span class="text-red-500">*</span></span><Select v-model="form.supplier_product_id" :options="productOptions" optionLabel="label" optionValue="value" filter /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Expires on") }}</span><DatePicker v-model="form.expires_on" dateFormat="dd M yy" showIcon /></label>
				<label :class="[label, 'md:col-span-2']"><span :class="caption">{{ ctrans("Note") }}</span><Textarea v-model="form.note" rows="2" autoResize /></label>
			</template>

			<template v-else-if="type === 'price_change'">
				<div v-if="suggestion" class="space-y-2 rounded-lg border border-[var(--app-accent-muted)] bg-[var(--app-accent-soft)] p-3 text-sm md:col-span-2">
					<div class="flex flex-wrap items-center justify-between gap-2">
						<span class="flex items-center gap-2 font-semibold text-gray-900">
							<FontAwesomeIcon icon="fal fa-lightbulb-on" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
							{{ ctrans("AI suggested price: :price", { price: String(locale.currencyFormatUnitCost(currency, suggestion.price)) }) }}
							<span class="whitespace-nowrap font-normal tabular-nums text-gray-500">{{ suggestion.change_percent }}%</span>
						</span>
						<Button type="secondary" size="xs" :label="ctrans('Use AI suggested price')" @click="useSuggestion">
							<template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
						</Button>
					</div>
					<ul class="list-disc space-y-0.5 pl-5 text-gray-700">
						<li v-for="reason in suggestionReasons" :key="reason">{{ reason }}</li>
					</ul>
				</div>
				<label :class="label">
					<span :class="caption">{{ ctrans("Current price per unit, in :currency", { currency: currency ?? "" }) }}</span>
					<InputNumber :modelValue="currentPrice" v-bind="locale.unitCostInputOptions(currency)" disabled />
				</label>
				<label :class="label">
					<span :class="caption">{{ ctrans("New price per unit, in :currency", { currency: currency ?? "" }) }} <span class="text-red-500">*</span></span>
					<InputNumber v-model="form.proposed_price" v-bind="locale.unitCostInputOptions(currency)" @input="(event) => (form.proposed_price = typedNumber(event.value))" />
					<span v-if="isAboveInflation" class="flex items-center gap-1.5 text-xs font-medium text-amber-700">
						<FontAwesomeIcon icon="fal fa-exclamation-triangle" fixed-width aria-hidden="true" />
						{{ ctrans("Price higher than inflation") }}
					</span>
				</label>
				<label :class="label">
					<span :class="caption">{{ ctrans("MOQ, in cartons") }}</span>
					<InputNumber v-model="form.moq" :min="1" :useGrouping="false" @input="(event) => (form.moq = typedNumber(event.value))" />
					<span v-if="unitsPerCarton" class="text-xs text-gray-500">
						{{ ctrans(":units units per carton", { units: unitsPerCarton.toLocaleString() }) }}<template v-if="estimatedMoqUnits"> · {{ ctrans("about :units units", { units: estimatedMoqUnits.toLocaleString() }) }}</template>
					</span>
				</label>
				<label :class="label"><span :class="caption">{{ ctrans("From") }}</span><DatePicker v-model="form.effective_from" dateFormat="dd M yy" showIcon /></label>
				<div :class="label">
					<label for="price-change-until" :class="caption">{{ ctrans("Until") }}</label>
					<DatePicker v-model="form.effective_until" inputId="price-change-until" dateFormat="dd M yy" :minDate="form.effective_from ?? undefined" showIcon showClear />
					<Button type="tertiary" size="xxs" class="self-start" :label="ctrans('1 year from now')" @click="form.effective_until = oneYearAfter(new Date())">
						<template #icon><FontAwesomeIcon icon="fal fa-calendar-plus" fixed-width aria-hidden="true" /></template>
					</Button>
				</div>
				<label :class="[label, 'md:col-span-2']"><span :class="caption">{{ ctrans("Why") }} <span class="text-red-500">*</span></span><Textarea v-model="form.reason" rows="2" autoResize /></label>
			</template>

			<template v-else-if="type === 'material_planning'">
				<p class="text-xs text-gray-500 md:col-span-2">{{ ctrans("Tell our buyers which material you plan to buy or reserve for this product, and until when you can hold it. Documents you add here are for planning only and do not approve any compliance.") }}</p>
				<label :class="[label, 'md:col-span-2']"><span :class="caption">{{ ctrans("Material") }} <span class="text-red-500">*</span></span><InputText v-model="form.material" :placeholder="ctrans('e.g. EUDR compliant mango wood, 4 m³')" /></label>
				<label :class="label"><span :class="caption">{{ ctrans("Reserved until") }}</span><DatePicker v-model="form.reserve_by" dateFormat="dd M yy" :minDate="new Date()" showIcon showClear /></label>
				<label :class="[label, 'md:col-span-2']"><span :class="caption">{{ ctrans("Note") }}</span><Textarea v-model="form.note" rows="3" autoResize /></label>
			</template>

			<template v-else-if="type === 'terms_change'">
				<p class="text-xs text-gray-500 md:col-span-2">{{ ctrans("Tell us what you would like to change in the terms and why. Our buyers review it and change the terms if we agree.") }}</p>
				<label :class="[label, 'md:col-span-2']"><span :class="caption">{{ ctrans("What to change") }} <span class="text-red-500">*</span></span><Textarea v-model="form.requested_change" rows="4" autoResize :placeholder="ctrans('e.g. Production time is now 90 days')" /></label>
			</template>

			<template v-else-if="type === 'cannot_make'">
				<p class="text-xs text-gray-500 md:col-span-2">{{ ctrans("Tell our buyers you can no longer make this product, and why. Nothing changes on your product list: our buyers will look for another way and answer you here.") }}</p>
				<label :class="[label, 'md:col-span-2']"><span :class="caption">{{ ctrans("Why") }} <span class="text-red-500">*</span></span><Select v-model="form.cannot_make_reason" :options="forms.cannot_make_reasons ?? []" optionLabel="label" optionValue="value" /></label>
				<label :class="[label, 'md:col-span-2']"><span :class="caption">{{ ctrans("Note") }} <span v-if="form.cannot_make_reason === 'other'" class="text-red-500">*</span></span><Textarea v-model="form.note" rows="3" autoResize :placeholder="ctrans('e.g. The moulds broke and will not be remade')" /></label>
			</template>

			<div v-if="fieldsFor[type].includes('files')" class="flex flex-col gap-1 text-sm md:col-span-2">
				<span :class="caption">{{ type === "photos" ? ctrans("Pictures") : type === "compliance_document" ? ctrans("Files") : type === "material_planning" ? ctrans("Sourcing documents") : ctrans("Pictures and documents") }} <span v-if="(type === 'compliance_document' || type === 'photos') && !editing" class="text-red-500">*</span></span>
				<FileUpload :key="fileKey" mode="basic" :auto="false" customUpload multiple :chooseLabel="ctrans('Choose files')" @select="(event) => (form.files = event.files)" />
				<span class="text-xs text-gray-400">{{ ctrans("Up to :count files, :mb MB each. JPG, PNG or PDF.", { count: String(forms.max_files), mb: String(forms.max_file_mb) }) }}</span>
				<progress v-if="form.progress" :value="form.progress.percentage" max="100" class="w-full">{{ form.progress.percentage }}%</progress>
			</div>

			<div v-if="Object.keys(form.errors).length" class="rounded border border-red-200 bg-red-50 p-2 text-xs text-red-700 md:col-span-2">
				<p v-for="(error, field) in form.errors" :key="field">{{ error }}</p>
			</div>

			<div v-if="lockedType" class="flex w-full gap-2 md:col-span-2">
				<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="emit('done')">
					<template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
				</Button>
				<Button type="primary" full :label="ctrans('Send to :group', { group: String(usePage().props.group ?? '') })" :loading="form.processing" :disabled="!form.isDirty" @click="send(false)">
					<template #icon><FontAwesomeIcon icon="fal fa-paper-plane" fixed-width aria-hidden="true" /></template>
				</Button>
			</div>
			<div v-else class="flex justify-end gap-2 md:col-span-2">
				<Button v-if="type === 'product_proposal' && (!editing || editing.state === 'draft')" type="tertiary" size="xs" :label="ctrans('Save draft')" :loading="form.processing" :disabled="!form.isDirty" @click="send(true)">
					<template #icon><FontAwesomeIcon icon="fal fa-save" fixed-width aria-hidden="true" /></template>
				</Button>
				<Button type="primary" size="xs" :label="ctrans('Send to :group', { group: String(usePage().props.group ?? '') })" :loading="form.processing" :disabled="!form.isDirty" @click="send(false)">
					<template #icon><FontAwesomeIcon icon="fal fa-paper-plane" fixed-width aria-hidden="true" /></template>
				</Button>
			</div>
		</form>
	</div>
</template>
