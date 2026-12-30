<script setup lang="ts">
import { computed, ref } from "vue"
import { Head, Link, router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import Select from "@/Components/Pure/Select.vue"
import InputText from "@/Components/Pure/InputText.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { SupplierOptionFields, supplierOptionFilterFields } from "@/types/supplier"
import SupplierSelectOption from "@/Components/SupplyChain/SupplierSelectOption.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faInboxIn, faFileCode, faLink, faTimes, faCheck, faExclamationTriangle, faCopy, faTag, faUnlink, faShippingFast, faUserLock } from "@fal"
import { faFilePdf } from "@fas"
library.add(faInboxIn, faFileCode, faFilePdf, faLink, faTimes, faCheck, faExclamationTriangle, faCopy, faTag, faUnlink, faShippingFast, faUserLock)

interface Supplier extends SupplierOptionFields {
    id: number
    name: string
}

interface ReceivedEInvoice {
    id: number
    received_at: string
    sender_name: string | null
    sender_peppol_id: string | null
    document_type: "invoice" | "credit_note" | null
    document_number: string | null
    issue_date: string | null
    due_date: string | null
    currency_code: string | null
    total_amount: number | null
    order_reference: string | null
    parse_error: string | null
    acknowledged: boolean
    match_state: "unmatched" | "matched" | "ignored"
    suggestion: { supplier_id: number | null; supplier_reason: string | null; purchase_order_id: number | null; stock_delivery_id: number | null } | null
    decided_by: string | null
    decided_note: string | null
    supplier_id: number | null
    supplier_code: string | null
    supplier_name: string | null
    purchase_order_reference: string | null
    stock_delivery_reference: string | null
    xml_url: string | null
    pdf_url: string | null
    supplier_vat_number: string | null
    has_tax_id: boolean
    bank_payee_id: number | null
    vendor_name: string | null
    vendor_category: string | null
    duplicate_of_id: number | null
    original_document_number: string | null
    carrier_lines_url: string | null
}

interface Vendor {
    id: number
    name: string
    category: string
}

const props = defineProps<{
    data: object
    title: string
    pageHead: PageHeadingTypes
    canEdit: boolean
    organisationId: number
    matchStates: Record<string, string>
    suppliers: Supplier[]
    vendors: Vendor[]
    vendorCategories: Record<string, string>
    hiddenDocuments: number
}>()

const locale = useLocaleStore()

const suppliersById = computed(() => Object.fromEntries(props.suppliers.map((supplier) => [supplier.id, supplier])))
const supplierOptions = computed(() => props.suppliers.map((supplier) => ({ ...supplier, value: supplier.id, label: [supplier.code, supplier.company_name, supplier.contact_name, supplier.nickname].filter(Boolean).join(" · ") })))
const supplierSearch = ref("")

const reasonLabels: Record<string, string> = {
    peppol_id: ctrans("same Peppol id"),
    tax_number: ctrans("same tax number"),
    name: ctrans("same name"),
}

const editing = ref<ReceivedEInvoice | null>(null)
const visible = computed({
    get: () => editing.value !== null,
    set: (value: boolean) => {
        if (!value) editing.value = null
    },
})
const form = ref({ match_state: "matched", supplier_id: null as number | null, purchase_order_reference: "", stock_delivery_reference: "", note: "" })
const errors = ref<Record<string, string>>({})
const isSaving = ref(false)

const stateOptions = computed(() => Object.entries(props.matchStates).map(([value, label]) => ({ value, label })))

const openMatch = (item: ReceivedEInvoice) => {
    editing.value = item
    errors.value = {}
    form.value = {
        match_state: item.match_state === "unmatched" ? "matched" : item.match_state,
        supplier_id: item.supplier_id ?? item.suggestion?.supplier_id ?? null,
        purchase_order_reference: item.purchase_order_reference ?? (item.suggestion?.purchase_order_id ? item.order_reference ?? "" : ""),
        stock_delivery_reference: item.stock_delivery_reference ?? (item.suggestion?.stock_delivery_id ? item.order_reference ?? "" : ""),
        note: item.decided_note ?? "",
    }
}

const canSubmit = computed(() => form.value.match_state !== "matched" || form.value.supplier_id !== null)

const submit = () => {
    if (!editing.value) return
    isSaving.value = true
    router.post(route("grp.models.org.received_e_invoice.match", [props.organisationId, editing.value.id]), form.value, {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
        onError: (formErrors) => (errors.value = formErrors as Record<string, string>),
        onFinish: () => (isSaving.value = false),
    })
}

const vendorOptions = computed(() => props.vendors.map((vendor) => ({ value: vendor.id, label: vendor.name, category: props.vendorCategories[vendor.category] ?? "" })))
const categoryOptions = computed(() => Object.entries(props.vendorCategories).map(([value, label]) => ({ value, label })))
const vendorModeOptions = [
    { value: "existing", label: ctrans("Existing vendor") },
    { value: "new", label: ctrans("New vendor") },
]

const needsVendor = (item: ReceivedEInvoice) =>
    item.match_state !== "ignored" && item.duplicate_of_id === null && item.supplier_id === null && (item.document_type === "invoice" || item.document_type === "credit_note")

const vendorEditing = ref<ReceivedEInvoice | null>(null)
const vendorVisible = computed({
    get: () => vendorEditing.value !== null,
    set: (value: boolean) => {
        if (!value) vendorEditing.value = null
    },
})
const vendorForm = ref({ mode: "existing", bank_payee_id: null as number | null, name: "", category: "services" })
const vendorErrors = ref<Record<string, string>>({})
const isSavingVendor = ref(false)

const openVendor = (item: ReceivedEInvoice) => {
    vendorEditing.value = item
    vendorErrors.value = {}
    vendorForm.value = {
        mode: item.bank_payee_id ? "existing" : "new",
        bank_payee_id: item.bank_payee_id,
        name: item.sender_name ?? "",
        category: "services",
    }
}

const canSaveVendor = computed(() => (vendorForm.value.mode === "existing" ? vendorForm.value.bank_payee_id !== null : vendorForm.value.name.trim() !== "" && !!vendorForm.value.category))

const saveVendor = (clear = false) => {
    if (!vendorEditing.value) return
    isSavingVendor.value = true
    const payload = clear
        ? { clear: true }
        : vendorForm.value.mode === "existing"
          ? { bank_payee_id: vendorForm.value.bank_payee_id }
          : { name: vendorForm.value.name, category: vendorForm.value.category }
    router.post(route("grp.models.org.received_e_invoice.vendor", [props.organisationId, vendorEditing.value.id]), payload, {
        preserveScroll: true,
        onSuccess: () => (vendorEditing.value = null),
        onError: (formErrors) => (vendorErrors.value = formErrors as Record<string, string>),
        onFinish: () => (isSavingVendor.value = false),
    })
}

const stateClass = (state: string) =>
    ({ matched: "bg-green-50 text-green-700", ignored: "bg-gray-100 text-gray-500", unmatched: "bg-amber-50 text-amber-700" })[state] ?? ""
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <p v-if="hiddenDocuments > 0" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-500">
        <FontAwesomeIcon icon="fal fa-user-lock" class="text-gray-400" fixed-width aria-hidden="true" />
        {{ ctrans(":count documents that are not stock are shown only to people given sensitive information for this organisation.", { count: hiddenDocuments }) }}
    </p>
    <Table :resource="data">
        <template #cell(received_at)="{ item }">
            <span class="whitespace-nowrap">{{ useFormatTime(item.received_at, { formatTime: "dd MMM yyyy HH:mm" }) }}</span>
        </template>
        <template #cell(sender_name)="{ item }">
            <div>{{ item.sender_name ?? "-" }}</div>
            <div class="whitespace-nowrap text-xs text-gray-400">{{ item.sender_peppol_id }}</div>
        </template>
        <template #cell(document_number)="{ item }">
            <span class="whitespace-nowrap">{{ item.document_number ?? "-" }}</span>
            <span v-if="item.document_type === 'credit_note'" class="ml-1 rounded bg-red-50 px-1 text-xs text-red-600">{{ ctrans("Credit note") }}</span>
            <div v-if="item.carrier_lines_url">
                <Link :href="item.carrier_lines_url" class="whitespace-nowrap text-xs font-medium text-gray-600 hover:underline">
                    <FontAwesomeIcon :icon="faShippingFast" fixed-width aria-hidden="true" />
                    {{ ctrans("Shipments billed") }}
                </Link>
            </div>
            <div v-if="item.parse_error" class="text-xs text-red-500" :title="item.parse_error">
                <FontAwesomeIcon :icon="faExclamationTriangle" fixed-width aria-hidden="true" />
                {{ ctrans("Could not be read, open the file") }}
            </div>
        </template>
        <template #cell(issue_date)="{ item }">
            <span class="whitespace-nowrap">{{ useFormatTime(item.issue_date) }}</span>
        </template>
        <template #cell(due_date)="{ item }">
            <span class="whitespace-nowrap">{{ useFormatTime(item.due_date) }}</span>
        </template>
        <template #cell(total_amount)="{ item }">
            <span class="whitespace-nowrap tabular-nums">{{ item.total_amount === null || !item.currency_code ? "-" : locale.currencyFormat(item.currency_code, item.total_amount) }}</span>
        </template>
        <template #cell(vendor)="{ item }">
            <div v-if="item.duplicate_of_id" class="whitespace-nowrap text-xs text-gray-400">
                <FontAwesomeIcon :icon="faCopy" fixed-width aria-hidden="true" />
                {{ ctrans("Copy of :number, not counted", { number: item.original_document_number ?? "" }) }}
            </div>
            <template v-else-if="item.vendor_name">
                <component :is="canEdit ? 'button' : 'div'" type="button" class="whitespace-nowrap text-left" :class="canEdit ? 'hover:underline' : ''" @click="canEdit && openVendor(item)">{{ item.vendor_name }}</component>
                <div class="whitespace-nowrap text-xs text-gray-400">{{ vendorCategories[item.vendor_category ?? ""] ?? item.vendor_category }}</div>
            </template>
            <template v-else-if="needsVendor(item)">
                <Button v-if="canEdit" type="tertiary" size="xs" :label="ctrans('Set vendor')" @click="openVendor(item)">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTag" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <span v-else class="whitespace-nowrap rounded bg-amber-50 px-1.5 py-0.5 text-xs text-amber-700">{{ ctrans("No vendor") }}</span>
            </template>
        </template>
        <template #cell(match)="{ item }">
            <span v-if="item.match_state !== 'unmatched' || (!item.bank_payee_id && !item.duplicate_of_id)" class="whitespace-nowrap rounded px-1.5 py-0.5 text-xs" :class="stateClass(item.match_state)">{{ matchStates[item.match_state] }}</span>
            <template v-if="item.match_state === 'matched'">
                <div class="whitespace-nowrap">{{ item.supplier_name }} <span class="text-xs text-gray-400">{{ item.supplier_code }}</span></div>
                <div v-if="item.purchase_order_reference || item.stock_delivery_reference" class="whitespace-nowrap text-xs text-gray-500">
                    {{ [item.purchase_order_reference, item.stock_delivery_reference].filter(Boolean).join(" · ") }}
                </div>
            </template>
            <div v-else-if="item.match_state === 'unmatched' && item.suggestion?.supplier_id && suppliersById[item.suggestion.supplier_id]" class="text-xs text-gray-500">
                {{ ctrans("Suggested: :supplier (:reason)", { supplier: suppliersById[item.suggestion.supplier_id].name, reason: reasonLabels[item.suggestion.supplier_reason ?? ""] ?? "" }) }}
            </div>
            <div v-if="item.decided_note" class="text-xs text-gray-400">{{ item.decided_note }}</div>
        </template>
        <template #cell(files)="{ item }">
            <div class="flex gap-2 whitespace-nowrap">
                <a v-if="item.pdf_url" :href="item.pdf_url" target="_blank" class="text-gray-600 hover:text-[var(--app-accent)]" :title="ctrans('PDF')">
                    <FontAwesomeIcon :icon="faFilePdf" class="text-red-500" fixed-width aria-hidden="true" /> PDF
                </a>
                <a v-if="item.xml_url" :href="item.xml_url" class="text-gray-600 hover:text-[var(--app-accent)]" :title="ctrans('XML as received')">
                    <FontAwesomeIcon :icon="faFileCode" fixed-width aria-hidden="true" /> XML
                </a>
            </div>
        </template>
        <template #cell(actions)="{ item }">
            <Button v-if="canEdit" type="tertiary" size="xs" :label="item.match_state === 'unmatched' ? ctrans('Match') : ctrans('Change')" @click="openMatch(item)">
                <template #icon>
                    <FontAwesomeIcon :icon="faLink" fixed-width aria-hidden="true" />
                </template>
            </Button>
        </template>
    </Table>

    <Dialog v-model:visible="vendorVisible" modal :header="ctrans('Vendor of :number', { number: vendorEditing?.document_number ?? '' })" :style="{ width: '30rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div v-if="vendorEditing" class="space-y-3 text-sm">
            <div class="text-xs text-gray-500">
                {{ vendorEditing.sender_name }}<template v-if="vendorEditing.supplier_vat_number"> · {{ vendorEditing.supplier_vat_number }}</template>
            </div>
            <SegmentedToggle v-if="vendors.length" v-model="vendorForm.mode" :options="vendorModeOptions" :ariaLabel="ctrans('Vendor')" />
            <label v-if="vendorForm.mode === 'existing' && vendors.length" class="block">
                <span class="text-xs text-gray-600">{{ ctrans("Vendor") }} <span class="text-red-500">*</span></span>
                <Select v-model="vendorForm.bank_payee_id" :options="vendorOptions" optionLabel="label" optionValue="value" filter class="w-full" :placeholder="ctrans('Choose a vendor')">
                    <template #option="{ option }">
                        <div class="flex w-full justify-between gap-3">
                            <span>{{ option.label }}</span>
                            <span class="text-xs text-gray-400">{{ option.category }}</span>
                        </div>
                    </template>
                </Select>
                <span v-if="vendorErrors.bank_payee_id" class="text-xs text-red-500">{{ vendorErrors.bank_payee_id }}</span>
            </label>
            <template v-else>
                <label class="block">
                    <span class="text-xs text-gray-600">{{ ctrans("Name") }} <span class="text-red-500">*</span></span>
                    <InputText v-model="vendorForm.name" class="w-full" />
                    <span v-if="vendorErrors.name" class="text-xs text-red-500">{{ vendorErrors.name }}</span>
                </label>
                <label class="block">
                    <span class="text-xs text-gray-600">{{ ctrans("Cost category") }} <span class="text-red-500">*</span></span>
                    <Select v-model="vendorForm.category" :options="categoryOptions" optionLabel="label" optionValue="value" class="w-full" />
                    <span v-if="vendorErrors.category" class="text-xs text-red-500">{{ vendorErrors.category }}</span>
                    <span v-else-if="vendorForm.category === 'suppliers' || vendorForm.category === 'own_companies'" class="text-xs text-amber-700">{{ ctrans("Not counted in running costs: stock is in the cost of goods.") }}</span>
                </label>
            </template>
            <p class="text-xs text-gray-500">
                {{ vendorEditing.has_tax_id ? ctrans("Every document with VAT number :vat, received before or after, gets this vendor.", { vat: vendorEditing.supplier_vat_number ?? "" }) : ctrans("This document has no VAT number: only it gets this vendor.") }}
            </p>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="vendorVisible = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button v-if="vendorEditing?.bank_payee_id" type="tertiary" class="shrink-0" :label="ctrans('Remove vendor')" :loading="isSavingVendor" @click="saveVendor(true)">
                    <template #icon>
                        <FontAwesomeIcon :icon="faUnlink" class="text-amber-600" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="ctrans('Save')" :loading="isSavingVendor" :disabled="!canSaveVendor" @click="saveVendor()">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>

    <Dialog v-model:visible="visible" modal :header="ctrans('Match :number', { number: editing?.document_number ?? '' })" :style="{ width: '30rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div v-if="editing" class="space-y-3 text-sm">
            <div class="text-xs text-gray-500">{{ editing.sender_name }} · {{ editing.sender_peppol_id }}</div>
            <SegmentedToggle v-model="form.match_state" :options="stateOptions" :ariaLabel="ctrans('Match state')" />
            <template v-if="form.match_state === 'matched'">
                <label class="block">
                    <span class="text-xs text-gray-600">{{ ctrans("Supplier") }} <span class="text-red-500">*</span></span>
                    <Select
                        v-model="form.supplier_id"
                        :options="supplierOptions"
                        optionLabel="label"
                        optionValue="value"
                        filter
                        :filterFields="supplierOptionFilterFields"
                        resetFilterOnHide
                        :filterPlaceholder="ctrans('Code, name, contact or product code')"
                        class="w-full"
                        :placeholder="ctrans('Choose a supplier')"
                        @filter="(event) => supplierSearch = event.value"
                        @hide="supplierSearch = ''"
                    >
                        <template #option="{ option }">
                            <SupplierSelectOption :supplier="option" :search="supplierSearch" />
                        </template>
                    </Select>
                    <span v-if="errors.supplier_id" class="text-xs text-red-500">{{ errors.supplier_id }}</span>
                </label>
                <label class="block">
                    <span class="text-xs text-gray-600">{{ ctrans("Purchase order reference") }} ({{ ctrans("optional") }})</span>
                    <InputText v-model="form.purchase_order_reference" class="w-full" />
                    <span v-if="errors.purchase_order_reference" class="text-xs text-red-500">{{ errors.purchase_order_reference }}</span>
                </label>
                <label class="block">
                    <span class="text-xs text-gray-600">{{ ctrans("Delivery reference") }} ({{ ctrans("optional") }})</span>
                    <InputText v-model="form.stock_delivery_reference" class="w-full" />
                    <span v-if="errors.stock_delivery_reference" class="text-xs text-red-500">{{ errors.stock_delivery_reference }}</span>
                </label>
            </template>
            <label class="block">
                <span class="text-xs text-gray-600">{{ ctrans("Note") }} ({{ ctrans("optional") }})</span>
                <InputText v-model="form.note" class="w-full" />
                <span v-if="errors.note" class="text-xs text-red-500">{{ errors.note }}</span>
            </label>
            <p v-if="errors.match_state" class="text-xs text-red-500">{{ errors.match_state }}</p>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="ctrans('Save')" :loading="isSaving" :disabled="!canSubmit" @click="submit">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
