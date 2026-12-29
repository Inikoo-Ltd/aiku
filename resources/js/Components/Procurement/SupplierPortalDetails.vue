<script setup lang="ts">
import qs from "qs"
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import PillFilterBar from "@/Components/Utils/PillFilterBar.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SupplierPortalForms from "@/Components/Procurement/SupplierPortalForms.vue"
import type { EditedSubmission, PortalForms } from "@/Components/Procurement/SupplierPortalForms.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPen, faFileAlt, faDownload, faHandshake, faEdit } from "@fal"

library.add(faPen, faFileAlt, faDownload, faHandshake, faEdit)

interface ComplianceDetail {
	document: string | null
	product_code: string | null
	product_name: string | null
	expires_on: string | null
	note: string | null
	decided_at: string | null
	decided_by: string | null
	files: { name: string; ulid: string }[]
}

interface SupplierTerms {
	currency: { code: string; name: string } | null
	shipping_by: string | null
	incoterm: string | null
	preferred_port_of_import: string | null
	production_time_days: number | null
	deposit: string
	payment_terms: string | null
	note: string | null
	supplier_agreement: { version: number; accepted_at: string; accepted_by: string } | null
}

interface Details {
	currency: string | null
	supplier_terms?: SupplierTerms
	products: { id: number; code: string; name: string; price: number }[]
	terms: { term: string; product: string | null; value_type: string; amount: number | null; currency: string | null; text: string | null; agreed_on: string | null; valid_to: string | null }[]
	buyers: { organisations: string[]; name: string | null; email: string | null }[]
	compliance: { document_type: string | null; product: string | null; expires_on: string | null; days_left: number | null; expiring: boolean }[]
}

type SentSubmission = EditedSubmission & { type_label: string; state_label: string; summary: string; sent_at: string | null; created_at: string; editable: boolean; feedback?: string | null; detail?: ComplianceDetail | null }

const props = defineProps<{
	details: Details
	submissions: {
		data?: SentSubmission[]
		facets?: { state: { value: string; label: string; count: number }[] }
		active_facets?: { state: string | null }
	}
	submissionsTab: string
	forms: PortalForms
	submitted: string | null
	section: "agreement" | "grow"
	initialFormType?: string
	submissionFileRoute?: string | null
}>()

const editing = ref<EditedSubmission | null>(null)
const sent = ref(props.submitted)
watch(() => props.submitted, (submitted) => (sent.value = submitted))

const money = (amount: number | null, currency: string | null = props.details.currency) =>
	amount === null ? "—" : currency ? new Intl.NumberFormat(undefined, { style: "currency", currency, maximumFractionDigits: amount < 100 ? 2 : 0 }).format(amount) : String(amount)

const stateClass: Record<string, string> = {
	draft: "text-gray-500",
	received: "text-gray-700",
	under_review: "text-gray-700",
	more_information_requested: "text-amber-700",
	accepted: "text-green-700",
	not_proceeding: "text-red-600",
}

const openedSubmission = ref<SentSubmission | null>(null)
const fileUrl = (submission: SentSubmission, ulid: string): string | null =>
	props.submissionFileRoute ? props.submissionFileRoute.replace("/submissions/0/", `/submissions/${submission.id}/`).replace("/files/MEDIA", `/files/${ulid}`) : null

const sentCount = computed(() => (props.submissions.facets?.state ?? []).reduce((total, option) => total + option.count, 0))

const selectState = (value: string | null) => {
	const query = qs.parse(location.search.substring(1)) as Record<string, any>
	query[`${props.submissionsTab}_facets`] = { ...(query[`${props.submissionsTab}_facets`] ?? {}), state: value }
	delete query[`${props.submissionsTab}Page`]

	router.get(location.pathname + "?" + qs.stringify(query, { skipNulls: true, encodeValuesOnly: true }), {}, { preserveState: true, preserveScroll: true, replace: true, only: [props.submissionsTab] })
}

const isRequestingTermsChange = ref(false)

const termRows = computed(() => {
	const terms = props.details.supplier_terms
	if (!terms) {
		return []
	}

	return [
		{ key: "currency", label: ctrans("Currency"), value: terms.currency ? `${terms.currency.name} (${terms.currency.code})` : null },
		{ key: "shipping_by", label: ctrans("Shipping by"), value: terms.shipping_by },
		{ key: "incoterm", label: ctrans("Incoterm"), value: terms.incoterm },
		...(terms.preferred_port_of_import ? [{ key: "preferred_port_of_import", label: ctrans("Preferred port of import"), value: terms.preferred_port_of_import }] : []),
		{ key: "production_time", label: ctrans("Production time"), value: terms.production_time_days !== null ? ctrans(":days days", { days: terms.production_time_days }) : null },
		{ key: "deposit", label: ctrans("Deposit"), value: terms.deposit },
		{ key: "payment_terms", label: ctrans("Payment terms"), value: terms.payment_terms },
		{ key: "note", label: ctrans("Anything else agreed"), value: terms.note },
	]
})

const edit = (submission: EditedSubmission) => {
	editing.value = submission
	document.getElementById("grow-together")?.scrollIntoView({ behavior: "smooth" })
}
</script>

<template>
	<div class="space-y-4">
		<section v-if="section === 'agreement' && details.supplier_terms" class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
			<div class="flex flex-wrap items-center gap-2">
				<FontAwesomeIcon icon="fal fa-handshake" class="text-gray-400" fixed-width aria-hidden="true" />
				<h2 class="flex-1 text-sm font-semibold text-gray-700">{{ ctrans("Terms & Agreement") }}</h2>
				<Button v-if="!isRequestingTermsChange" type="tertiary" size="xs" :label="ctrans('Request a change')" @click="isRequestingTermsChange = true">
					<template #icon><FontAwesomeIcon icon="fal fa-edit" fixed-width aria-hidden="true" /></template>
				</Button>
			</div>
			<p class="mt-1 text-xs text-gray-500">{{ ctrans("What we agreed with you. Only our buyers can change it: ask for a change here.") }}</p>
			<table class="mt-2 w-full text-sm">
				<tbody class="divide-y divide-gray-100 text-gray-700">
					<tr v-for="row in termRows" :key="row.key">
						<td class="w-48 py-1.5 pr-3 align-top text-gray-500">{{ row.label }}</td>
						<td class="whitespace-pre-line py-1.5 text-right" :class="row.value ? '' : 'italic text-gray-400'">{{ row.value ?? ctrans("Not set") }}</td>
					</tr>
					<tr>
						<td class="w-48 py-1.5 pr-3 align-top text-gray-500">{{ ctrans("Supplier Agreement") }}</td>
						<td class="py-1.5 text-right" :class="details.supplier_terms.supplier_agreement ? '' : 'italic text-gray-400'">
							<template v-if="details.supplier_terms.supplier_agreement">
								{{ ctrans("v:version signed on :date", { version: details.supplier_terms.supplier_agreement.version, date: useFormatTime(details.supplier_terms.supplier_agreement.accepted_at) }) }}
								<div class="text-xs text-gray-400">{{ details.supplier_terms.supplier_agreement.accepted_by }}</div>
							</template>
							<template v-else>{{ ctrans("Not signed yet") }}</template>
						</td>
					</tr>
				</tbody>
			</table>
			<p v-if="sent === 'terms_change' && !isRequestingTermsChange" class="mt-3 rounded border border-green-200 bg-green-50 p-2 text-xs text-green-800">{{ ctrans("Thank you, we received your request. You can follow it in Grow together.") }}</p>
			<div v-if="isRequestingTermsChange" class="mt-3 border-t border-gray-100 pt-3">
				<SupplierPortalForms :forms="forms" :products="details.products" :currency="details.currency" :editing="null" locked-type="terms_change" @done="isRequestingTermsChange = false" />
			</div>
		</section>

		<div v-if="section === 'agreement'" class="grid gap-4 md:grid-cols-2">
			<section class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
				<h2 class="text-sm font-semibold text-gray-700">{{ ctrans("Agreed terms") }}</h2>
				<p v-if="!details.terms.length" class="py-4 text-center text-xs text-gray-400">{{ ctrans("No terms shared with you yet") }}</p>
				<table v-else class="mt-2 w-full text-sm">
					<tbody class="divide-y divide-gray-100 text-gray-700">
						<tr v-for="(term, index) in details.terms" :key="index">
							<td class="py-1.5 pr-3">
								{{ term.term }}<span v-if="term.product" class="whitespace-nowrap text-xs text-gray-400"> · {{ term.product }}</span>
							</td>
							<td class="py-1.5 text-right">
								<template v-if="term.amount !== null">{{ money(term.amount, term.currency) }} <span class="text-xs text-gray-400">{{ term.value_type }}</span></template>
								<template v-else>{{ term.text ?? term.value_type }}</template>
								<div v-if="term.valid_to" class="text-xs text-gray-400">{{ ctrans("Until :date", { date: useFormatTime(term.valid_to) }) }}</div>
							</td>
						</tr>
					</tbody>
				</table>
			</section>

			<section class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
				<h2 class="text-sm font-semibold text-gray-700">{{ ctrans("Compliance documents") }}</h2>
				<p v-if="!details.compliance.length" class="py-4 text-center text-xs text-gray-400">{{ ctrans("No documents accepted yet. Send them in Grow together.") }}</p>
				<table v-else class="mt-2 w-full text-sm">
					<tbody class="divide-y divide-gray-100 text-gray-700">
						<tr v-for="(document, index) in details.compliance" :key="index">
							<td class="py-1.5 pr-3">
								{{ document.document_type }}<span v-if="document.product" class="whitespace-nowrap text-xs text-gray-400"> · {{ document.product }}</span>
							</td>
							<td class="whitespace-nowrap py-1.5 text-right" :class="document.expiring ? 'text-amber-700' : 'text-gray-600'">
								<template v-if="document.expires_on">
									{{ document.days_left !== null && document.days_left < 0 ? ctrans("Expired :date", { date: useFormatTime(document.expires_on) }) : ctrans("Expires :date", { date: useFormatTime(document.expires_on) }) }}
								</template>
								<template v-else>{{ ctrans("No expiry") }}</template>
							</td>
						</tr>
					</tbody>
				</table>
			</section>
		</div>

		<section v-if="section === 'grow'" id="grow-together" class="scroll-mt-40 rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
			<h2 class="text-sm font-semibold text-gray-700">{{ ctrans("Let's grow together") }}</h2>
			<p class="mb-3 text-xs text-gray-500">{{ ctrans("Send us customers, better pictures, new products or updated details. Our team reviews everything and you can follow it below.") }}</p>
			<p v-if="sent" class="mb-3 rounded border border-green-200 bg-green-50 p-2 text-xs text-green-800">{{ ctrans("Thank you, we received it. You can follow it in the list below.") }}</p>
			<SupplierPortalForms :forms="forms" :products="details.products" :currency="details.currency" :editing="editing" :initial-type="initialFormType" @done="editing = null" />
		</section>

		<section v-if="section === 'grow'" class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
			<h2 class="px-4 pt-4 text-sm font-semibold text-gray-700">{{ ctrans("What you sent us") }}</h2>
			<p v-if="!sentCount" class="py-4 text-center text-xs text-gray-400">{{ ctrans("Nothing yet") }}</p>
			<template v-else>
				<div v-if="submissions.facets" class="mx-4 mt-4">
					<PillFilterBar :label="ctrans('Status')" :options="submissions.facets.state" :selected="submissions.active_facets?.state ?? null" @select="selectState" />
				</div>
				<Table :resource="submissions" :name="submissionsTab" withScrollArrows>
					<template #cell(sent_at)="{ item }: { item: SentSubmission }">
						<span class="whitespace-nowrap">{{ useFormatTime(item.sent_at ?? item.created_at) }}</span>
					</template>
					<template #cell(type)="{ item: { data: submission } }: { item: { data: SentSubmission } }">
						<button v-if="submission.detail" type="button" class="text-left hover:underline" v-tooltip="ctrans('See what you sent')" @click="openedSubmission = submission">
							{{ submission.type_label }}<span v-if="submission.summary" class="text-xs text-gray-400"> · {{ submission.summary }}</span>
						</button>
						<span v-else>{{ submission.type_label }}<span v-if="submission.summary" class="text-xs text-gray-400"> · {{ submission.summary }}</span></span>
					</template>
					<template #cell(state)="{ item }: { item: SentSubmission }">
						<span class="whitespace-nowrap" :class="stateClass[item.state]">{{ item.state_label }}</span>
					</template>
					<template #cell(feedback)="{ item }: { item: SentSubmission }">
						<span class="text-xs text-gray-600">{{ item.feedback ?? "" }}</span>
					</template>
					<template #cell(actions)="{ item: { data: submission } }: { item: { data: SentSubmission } }">
						<Button v-if="submission.editable" type="tertiary" size="xxs" :label="submission.state === 'draft' ? ctrans('Continue') : ctrans('Reply')" @click="edit(submission)">
							<template #icon><FontAwesomeIcon icon="fal fa-pen" fixed-width aria-hidden="true" /></template>
						</Button>
					</template>
				</Table>
			</template>
		</section>
		<Dialog
			:visible="!!openedSubmission"
			modal
			:header="openedSubmission?.type_label"
			:style="{ width: '32rem', maxWidth: 'calc(100vw - 2rem)' }"
			:draggable="false"
			@update:visible="(visible: boolean) => !visible && (openedSubmission = null)"
		>
			<div v-if="openedSubmission?.detail" class="space-y-3 text-sm">
				<dl class="grid grid-cols-[8rem_1fr] gap-x-3 gap-y-1.5">
					<dt class="text-gray-500">{{ ctrans("Document") }}</dt>
					<dd class="text-gray-800">{{ openedSubmission.detail.document ?? "-" }}</dd>
					<dt class="text-gray-500">{{ ctrans("Product") }}</dt>
					<dd class="text-gray-800">
						<span class="whitespace-nowrap font-medium">{{ openedSubmission.detail.product_code ?? "-" }}</span>
						<span v-if="openedSubmission.detail.product_name" class="text-gray-500"> · {{ openedSubmission.detail.product_name }}</span>
					</dd>
					<dt class="text-gray-500">{{ ctrans("Expires on") }}</dt>
					<dd class="text-gray-800">{{ openedSubmission.detail.expires_on ? useFormatTime(openedSubmission.detail.expires_on) : "-" }}</dd>
					<dt class="text-gray-500">{{ ctrans("Sent") }}</dt>
					<dd class="text-gray-800">{{ useFormatTime(openedSubmission.sent_at ?? openedSubmission.created_at) }}</dd>
					<dt class="text-gray-500">{{ ctrans("Status") }}</dt>
					<dd :class="stateClass[openedSubmission.state]">
						{{ openedSubmission.state_label }}<span v-if="openedSubmission.detail.decided_at" class="text-xs text-gray-400"> · {{ openedSubmission.detail.decided_by ? ctrans(":date by :user", { date: useFormatTime(openedSubmission.detail.decided_at), user: openedSubmission.detail.decided_by }) : useFormatTime(openedSubmission.detail.decided_at) }}</span>
					</dd>
					<template v-if="openedSubmission.detail.note">
						<dt class="text-gray-500">{{ ctrans("Your note") }}</dt>
						<dd class="whitespace-pre-line text-gray-800">{{ openedSubmission.detail.note }}</dd>
					</template>
				</dl>

				<div v-if="openedSubmission.feedback" class="rounded bg-gray-50 p-2">
					<p class="text-xs font-medium text-gray-500">{{ ctrans("Our reply") }}</p>
					<p class="whitespace-pre-line text-gray-700">{{ openedSubmission.feedback }}</p>
				</div>

				<div>
					<p class="mb-1 text-xs font-medium text-gray-500">{{ ctrans("Files") }}</p>
					<p v-if="!openedSubmission.detail.files.length" class="text-xs text-gray-400">{{ ctrans("No files") }}</p>
					<ul v-else class="divide-y divide-gray-100 rounded-md border border-gray-200">
						<li v-for="file in openedSubmission.detail.files" :key="file.ulid" class="flex items-center gap-2 px-3 py-1.5">
							<FontAwesomeIcon :icon="faFileAlt" class="text-gray-400" fixed-width aria-hidden="true" />
							<span class="min-w-0 flex-1 truncate text-gray-700">{{ file.name }}</span>
							<a
								v-if="fileUrl(openedSubmission, file.ulid)"
								:href="fileUrl(openedSubmission, file.ulid) as string"
								class="text-gray-400 hover:text-[var(--app-accent)]"
								v-tooltip="ctrans('Download')"
							>
								<FontAwesomeIcon :icon="faDownload" fixed-width aria-hidden="true" />
							</a>
						</li>
					</ul>
				</div>
			</div>
		</Dialog>
	</div>
</template>
