<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { Link, router, useForm } from "@inertiajs/vue3"
import axios from "axios"
import { route } from "ziggy-js"
import Column from "primevue/column"
import DataTable from "primevue/datatable"
import InputText from "primevue/inputtext"
import Select from "primevue/select"
import Dialog from "primevue/dialog"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import SeoExportButton from "@/Components/Seo/SeoExportButton.vue"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { routeType } from "@/types/route"

type Period = { from: string, to: string, previous_from: string, previous_to: string }

type WebsiteRow = {
    id: number
    name: string
    domain: string
    shop: string | null
    ownership: "internal" | "external"
    status: "active" | "inactive" | "research"
    plan: "paid" | "free" | null
    country_code: string | null
    brand_terms: string[]
    update_route: routeType
    overview_route: routeType
    audit_routes: { estimate: routeType, start: routeType }
    last_audit: { state: "running" | "completed" | "blocked" | "failed", cost: number | null, started_at: string, finished_at: string | null } | null
    route: routeType | null
    health: number | null
    previous_health: number | null
    visitors: number | null
    previous_visitors: number | null
    clicks: number | null
    previous_clicks: number | null
    position: number | null
    tracked_keywords: number
    checked_keywords: number
    top_10: number
    referring_domains: number | null
    new_referring: number | null
    lost_referring: number | null
    rank: number | null
    ai_answers: number
    ai_mentioned: number
}

type PortfolioData = {
    days: number
    traffic: Period
    search: Period | null
    websites: WebsiteRow[]
}

defineOptions({ inheritAttrs: false })

type Option = { value: string, label: string }

type AddSite = {
    route: routeType
    options: { countries: Option[], languages: Option[], statuses: Option[], plans: Option[] }
}

const props = defineProps<{
    data?: PortfolioData | null
    addSite?: AddSite | null
}>()

const ownershipOptions = [
    { value: "all", label: ctrans("All sites") },
    { value: "internal", label: ctrans("Internal") },
    { value: "external", label: ctrans("External") },
]
const statusOptions = [
    { value: "all", label: ctrans("Any status") },
    { value: "active", label: ctrans("Active") },
    { value: "inactive", label: ctrans("Inactive") },
    { value: "research", label: ctrans("Research") },
]
const planOptions = [
    { value: "all", label: ctrans("Any plan") },
    { value: "paid", label: ctrans("Paid") },
    { value: "free", label: ctrans("Free") },
]

const ownership = ref("all")
const status = ref("active")
const plan = ref("all")

const rows = computed(() => (props.data?.websites ?? []).filter((row) =>
    (ownership.value === "all" || row.ownership === ownership.value)
    && (status.value === "all" || row.status === status.value)
    && (plan.value === "all" || row.plan === plan.value)
))

const editing = ref<WebsiteRow | null>(null)
const editForm = useForm<{ status?: string, plan?: string, brand_terms: string }>({ brand_terms: "" })

const openEdit = (row: WebsiteRow) => {
    editing.value = row
    editForm.clearErrors()
    editForm.defaults({ status: row.status, plan: row.plan ?? "free", brand_terms: row.brand_terms.join(", ") })
    editForm.reset()
}

const saveEdit = () => {
    const row = editing.value

    if (!row) {
        return
    }

    editForm
        .transform((data) => row.ownership === "internal" ? { brand_terms: data.brand_terms } : data)
        .patch(route(row.update_route.name, row.update_route.parameters), {
            preserveScroll: true,
            onSuccess: () => { editing.value = null },
        })
}

type AuditEstimate = {
    domains: number
    competitors: number
    modules: { module: string, label: string, domains: number, cost: number }[]
    total: number
    budget_left: number
    budget_spent: boolean
}

const auditing = ref<WebsiteRow | null>(null)
const estimate = ref<AuditEstimate | null>(null)
const auditError = ref<string | null>(null)
const startingAudit = ref(false)

const openAudit = async (row: WebsiteRow) => {
    auditing.value = row
    estimate.value = null
    auditError.value = null

    try {
        estimate.value = (await axios.get(route(row.audit_routes.estimate.name, row.audit_routes.estimate.parameters))).data
    } catch {
        auditError.value = ctrans("The cost estimate could not be loaded.")
    }
}

const startAudit = () => {
    const row = auditing.value

    if (!row) {
        return
    }

    router.post(route(row.audit_routes.start.name, row.audit_routes.start.parameters), {}, {
        preserveScroll: true,
        onStart: () => { startingAudit.value = true },
        onFinish: () => { startingAudit.value = false },
        onSuccess: () => { auditing.value = null },
        onError: (errors) => { auditError.value = Object.values(errors)[0] as string },
    })
}

const money = (value: number) => "$" + locale.number(Math.round(value * 100) / 100)

const auditClass = (state: string) => ({ completed: "text-green-700", running: "text-amber-700", blocked: "text-red-700", failed: "text-red-700" } as Record<string, string>)[state] ?? "text-gray-500"

const showAddSite = ref(false)
const siteForm = useForm({ domain: "", country_code: "GB", language_code: "en", plan: "free", status: "research" })

const submitSite = () => {
    if (!props.addSite) {
        return
    }

    siteForm.post(route(props.addSite.route.name, props.addSite.route.parameters), {
        preserveScroll: true,
        onSuccess: () => {
            siteForm.reset("domain")
            showAddSite.value = false
            ownership.value = "external"
            status.value = "all"
        },
    })
}

const locale = useLocaleStore()

const MIN_FOR_PERCENT = 20

const change = (current: number | null, previous: number | null) => {
    if (current === null || previous === null || current === previous) {
        return null
    }

    const difference = current - previous

    if (previous === 0) {
        return { text: ctrans("New"), class: "text-green-700" }
    }

    const text = Math.max(current, previous) < MIN_FOR_PERCENT
        ? `${difference > 0 ? "+" : ""}${locale.number(difference)}`
        : `${difference > 0 ? "+" : ""}${locale.number(Math.round(difference / previous * 1000) / 10)}%`

    return { text, class: difference > 0 ? "text-green-700" : "text-red-700" }
}

const healthChange = (row: WebsiteRow) => {
    if (row.health === null || row.previous_health === null || row.health === row.previous_health) {
        return null
    }

    const difference = Math.round((row.health - row.previous_health) * 10) / 10

    return { text: `${difference > 0 ? "+" : ""}${locale.number(difference)}`, class: difference > 0 ? "text-green-700" : "text-red-700" }
}

const healthClass = (health: number) => health >= 90 ? "text-green-700" : health >= 70 ? "text-amber-700" : "text-red-700"

const totals = computed(() => {
    const websites = rows.value

    return {
        visitors: websites.reduce((sum, row) => sum + (row.visitors ?? 0), 0),
        clicks: websites.reduce((sum, row) => sum + (row.clicks ?? 0), 0),
        tracked: websites.reduce((sum, row) => sum + row.tracked_keywords, 0),
        top10: websites.reduce((sum, row) => sum + row.top_10, 0),
        withSearch: websites.filter((row) => row.clicks !== null).length,
        audited: websites.filter((row) => row.health !== null).length,
    }
})

const numericPt = { columnHeaderContent: { class: "justify-end" }, bodyCell: { class: "!text-right tabular-nums" } }
</script>

<template>
    <div v-if="data" class="space-y-4 px-4 py-4">
        <section :aria-label="ctrans('Portfolio totals')" class="rounded-xl bg-white ring-1 ring-gray-200">
            <dl class="flex flex-wrap items-start gap-x-10 gap-y-3 px-5 py-4">
                <div>
                    <dt class="text-xs text-gray-500">{{ ctrans("SEO sites") }}</dt>
                    <dd class="mt-0.5 text-2xl font-semibold tabular-nums text-gray-900">{{ locale.number(rows.length) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500">{{ ctrans("Visitors, last :days days", { days: data.days }) }}</dt>
                    <dd class="mt-0.5 text-2xl font-semibold tabular-nums text-gray-900">{{ locale.number(totals.visitors) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500">{{ ctrans("Google clicks, last :days days", { days: data.days }) }}</dt>
                    <dd class="mt-0.5 text-2xl font-semibold tabular-nums text-gray-900">{{ locale.number(totals.clicks) }}</dd>
                    <dd class="text-xs text-gray-500">{{ ctrans(":count websites with Search Console", { count: totals.withSearch }) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500">{{ ctrans("Tracked keywords in the top 10") }}</dt>
                    <dd class="mt-0.5 text-2xl font-semibold tabular-nums text-gray-900">{{ ctrans(":top of :tracked", { top: locale.number(totals.top10), tracked: locale.number(totals.tracked) }) }}</dd>
                </div>
                <div class="ml-auto">
                    <SeoExportButton routeName="grp.websites.seo.portfolio.export" />
                </div>
            </dl>
            <p class="border-t border-gray-100 px-5 py-2 text-xs text-gray-500">
                {{ ctrans("Visitors :from to :to against the :days days before.", { from: useFormatTime(data.traffic.from), to: useFormatTime(data.traffic.to), days: data.days }) }}
                <template v-if="data.search">{{ ctrans("Google clicks :from to :to, the last day Search Console has.", { from: useFormatTime(data.search.from), to: useFormatTime(data.search.to) }) }}</template>
                {{ ctrans("Site health from each website's latest audit; :count websites audited.", { count: totals.audited }) }}
            </p>
        </section>

        <section class="flex flex-wrap items-center gap-2" :aria-label="ctrans('Filters')">
            <Select v-model="ownership" :options="ownershipOptions" optionLabel="label" optionValue="value" class="h-10 w-40 items-center" :aria-label="ctrans('Ownership')" />
            <Select v-model="status" :options="statusOptions" optionLabel="label" optionValue="value" class="h-10 w-40 items-center" :aria-label="ctrans('Status')" />
            <Select v-model="plan" :options="planOptions" optionLabel="label" optionValue="value" class="h-10 w-40 items-center" :aria-label="ctrans('Plan')" />
            <Button v-if="addSite" class="ml-auto h-10" type="create" :label="ctrans('Add external site')" @click="showAddSite = !showAddSite" />
        </section>

        <form v-if="addSite && showAddSite" class="grid gap-3 rounded-xl bg-white p-4 ring-1 ring-gray-200 md:grid-cols-6" :aria-label="ctrans('Add external site')" @submit.prevent="submitSite">
            <label class="md:col-span-2">
                <span class="text-xs text-gray-500">{{ ctrans("Domain") }}</span>
                <InputText v-model="siteForm.domain" class="h-10 w-full" :placeholder="ctrans('For example: example.com')" />
            </label>
            <label>
                <span class="text-xs text-gray-500">{{ ctrans("Country") }}</span>
                <Select v-model="siteForm.country_code" class="h-10 w-full items-center" :options="addSite.options.countries" optionLabel="label" optionValue="value" filter />
            </label>
            <label>
                <span class="text-xs text-gray-500">{{ ctrans("Language") }}</span>
                <Select v-model="siteForm.language_code" class="h-10 w-full items-center" :options="addSite.options.languages" optionLabel="label" optionValue="value" filter />
            </label>
            <label>
                <span class="text-xs text-gray-500">{{ ctrans("Plan") }}</span>
                <Select v-model="siteForm.plan" class="h-10 w-full items-center" :options="addSite.options.plans" optionLabel="label" optionValue="value" />
            </label>
            <label>
                <span class="text-xs text-gray-500">{{ ctrans("Status") }}</span>
                <Select v-model="siteForm.status" class="h-10 w-full items-center" :options="addSite.options.statuses" optionLabel="label" optionValue="value" />
            </label>
            <div class="flex items-center gap-3 md:col-span-6">
                <Button class="h-10" type="create" :label="ctrans('Add site')" :loading="siteForm.processing" @click="submitSite" />
                <p v-if="Object.keys(siteForm.errors).length" role="alert" class="text-sm text-red-600">{{ Object.values(siteForm.errors)[0] }}</p>
            </div>
        </form>

        <section class="rounded-xl bg-white ring-1 ring-gray-200" :aria-label="ctrans('Websites')">
            <DataTable :value="rows" dataKey="id" sortField="visitors" :sortOrder="-1" removableSort size="small" class="text-sm">
                <Column field="name" :header="ctrans('Website')" sortable>
                    <template #body="{ data: row }">
                        <Link :href="row.route ? route(row.route.name, row.route.parameters) : route(row.overview_route.name, row.overview_route.parameters)" class="primaryLink">{{ row.domain }}</Link>
                        <div class="text-xs text-gray-500">
                            {{ row.shop ?? row.name }}
                            <span class="ml-1 capitalize">· {{ ctrans(row.ownership) }}</span>
                            <span v-if="row.status !== 'active'" class="capitalize">· {{ ctrans(row.status) }}</span>
                            <span v-if="row.plan" class="capitalize">· {{ ctrans(row.plan) }}</span>
                            <span v-if="row.country_code">· {{ row.country_code }}</span>
                        </div>
                    </template>
                </Column>
                <Column v-if="addSite" :header="ctrans('Actions')" class="w-40">
                    <template #body="{ data: row }">
                        <div class="flex gap-1">
                            <Button type="tertiary" size="xs" :label="ctrans('Edit')" @click="openEdit(row)" />
                            <Button type="tertiary" size="xs" :label="ctrans('Audit')" @click="openAudit(row)" />
                            <Link :href="route(row.overview_route.name, row.overview_route.parameters)">
                                <Button type="tertiary" size="xs" :label="ctrans('Overview')" />
                            </Link>
                        </div>
                    </template>
                </Column>
                <Column :header="ctrans('Last audit')">
                    <template #body="{ data: row }">
                        <template v-if="row.last_audit">
                            <span class="capitalize" :class="auditClass(row.last_audit.state)">{{ ctrans(row.last_audit.state) }}</span>
                            <span class="block text-xs text-gray-500">
                                {{ useFormatTime(row.last_audit.finished_at ?? row.last_audit.started_at) }}
                                <template v-if="row.last_audit.cost !== null"> · {{ money(row.last_audit.cost) }}</template>
                            </span>
                        </template>
                        <span v-else class="text-gray-400">-</span>
                    </template>
                </Column>
                <Column field="health" sortable :pt="numericPt">
                    <template #header><span v-tooltip="ctrans('Site health of the latest audit, with the change since the audit before')">{{ ctrans("Site health") }}</span></template>
                    <template #body="{ data: row }">
                        <span v-if="row.health !== null" :class="healthClass(row.health)">{{ locale.number(row.health) }}%</span>
                        <span v-else class="text-gray-400">-</span>
                        <span v-if="healthChange(row)" class="block text-xs" :class="healthChange(row)!.class">{{ healthChange(row)!.text }}</span>
                    </template>
                </Column>
                <Column field="visitors" sortable :pt="numericPt">
                    <template #header><span v-tooltip="ctrans('Unique visitors per day, added up, from Aiku tracking')">{{ ctrans("Visitors") }}</span></template>
                    <template #body="{ data: row }">
                        <span v-if="row.visitors === null" class="text-gray-400" v-tooltip="ctrans('Not an Aiku website, so no visitor tracking')">-</span>
                        <template v-else>{{ locale.number(row.visitors) }}</template>
                        <span v-if="change(row.visitors, row.previous_visitors)" class="block text-xs" :class="change(row.visitors, row.previous_visitors)!.class">{{ change(row.visitors, row.previous_visitors)!.text }}</span>
                    </template>
                </Column>
                <Column field="clicks" sortable :pt="numericPt">
                    <template #header><span v-tooltip="ctrans('Clicks from Google Search, from Search Console')">{{ ctrans("Google clicks") }}</span></template>
                    <template #body="{ data: row }">
                        <template v-if="row.clicks !== null">
                            {{ locale.number(row.clicks) }}
                            <span v-if="change(row.clicks, row.previous_clicks)" class="block text-xs" :class="change(row.clicks, row.previous_clicks)!.class">{{ change(row.clicks, row.previous_clicks)!.text }}</span>
                        </template>
                        <span v-else class="text-gray-400" v-tooltip="ctrans('No Search Console data for this website')">-</span>
                    </template>
                </Column>
                <Column field="position" sortable :pt="numericPt">
                    <template #header><span v-tooltip="ctrans('Average Google position, weighted by impressions')">{{ ctrans("Position") }}</span></template>
                    <template #body="{ data: row }">{{ row.position === null ? "-" : locale.number(row.position) }}</template>
                </Column>
                <Column field="top_10" sortable :pt="numericPt">
                    <template #header><span v-tooltip="ctrans('Tracked keywords in the top 10 at their latest check, of the keywords tracked for the shop')">{{ ctrans("Top 10 keywords") }}</span></template>
                    <template #body="{ data: row }">
                        <template v-if="row.tracked_keywords">{{ ctrans(":top of :tracked", { top: locale.number(row.top_10), tracked: locale.number(row.tracked_keywords) }) }}</template>
                        <span v-else class="text-gray-400" v-tooltip="ctrans('No keyword tracked for this shop')">-</span>
                    </template>
                </Column>
                <Column field="referring_domains" sortable :pt="numericPt">
                    <template #header><span v-tooltip="ctrans('Domains linking to the website, from the weekly backlink fetch, with the new and lost ones since the week before')">{{ ctrans("Referring domains") }}</span></template>
                    <template #body="{ data: row }">
                        <template v-if="row.referring_domains !== null">
                            {{ locale.number(row.referring_domains) }}
                            <span v-if="row.new_referring || row.lost_referring" class="block text-xs">
                                <span class="text-green-700">+{{ locale.number(row.new_referring ?? 0) }}</span>
                                <span class="ml-1 text-red-700">-{{ locale.number(row.lost_referring ?? 0) }}</span>
                            </span>
                        </template>
                        <span v-else class="text-gray-400">-</span>
                    </template>
                </Column>
                <Column field="rank" sortable :pt="numericPt">
                    <template #header><span v-tooltip="ctrans('DataForSEO domain rank, 0 to 100')">{{ ctrans("Rank") }}</span></template>
                    <template #body="{ data: row }">{{ row.rank ?? "-" }}</template>
                </Column>
                <Column field="ai_mentioned" sortable :pt="numericPt">
                    <template #header><span v-tooltip="ctrans('Answers of the last :days days to the shop\'s AI visibility prompts that name it, of all its answers', { days: data.days })">{{ ctrans("Named by ChatGPT") }}</span></template>
                    <template #body="{ data: row }">
                        <template v-if="row.ai_answers">{{ ctrans(":named of :total", { named: locale.number(row.ai_mentioned), total: locale.number(row.ai_answers) }) }}</template>
                        <span v-else class="text-gray-400" v-tooltip="ctrans('No AI visibility prompt answered for this shop')">-</span>
                    </template>
                </Column>
            </DataTable>
        </section>

        <Dialog :visible="!!auditing" modal :header="auditing ? ctrans('Audit :domain', { domain: auditing.domain }) : ''" class="w-full max-w-md" @update:visible="(visible: boolean) => { if (!visible) auditing = null }">
            <div v-if="auditing" class="grid gap-3 text-sm">
                <p v-if="!estimate && !auditError" class="text-gray-500">{{ ctrans("Estimating the cost…") }}</p>
                <template v-if="estimate">
                    <p class="text-gray-500">{{ ctrans("Data of the site and its :count competitors; data younger than 7 days is reused for free.", { count: estimate.competitors }) }}</p>
                    <table class="w-full">
                        <tbody>
                            <tr v-for="module in estimate.modules" :key="module.module" class="border-b border-gray-100">
                                <td class="py-1">{{ module.label }}</td>
                                <td class="py-1 text-right text-xs text-gray-500">{{ module.domains ? ctrans(":count to fetch", { count: module.domains }) : ctrans("up to date") }}</td>
                                <td class="py-1 text-right tabular-nums">{{ money(module.cost) }}</td>
                            </tr>
                            <tr class="font-semibold">
                                <td class="py-1">{{ ctrans("Estimated cost") }}</td>
                                <td></td>
                                <td class="py-1 text-right tabular-nums">{{ money(estimate.total) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="text-xs text-gray-500">{{ ctrans("SEO API budget left this month: :left", { left: money(estimate.budget_left) }) }}</p>
                </template>
                <p v-if="auditError" role="alert" class="text-red-600">{{ auditError }}</p>
                <div class="flex items-center gap-3">
                    <Button class="h-10" type="create" :label="ctrans('Run audit')" :loading="startingAudit" :disabled="!estimate || estimate.budget_spent" @click="startAudit" />
                    <span v-if="auditing.last_audit?.state === 'running'" class="text-xs text-amber-700">{{ ctrans("An audit of this site is already running.") }}</span>
                </div>
            </div>
        </Dialog>

        <Dialog :visible="!!editing" modal :header="editing ? editing.domain : ''" class="w-full max-w-md" @update:visible="(visible: boolean) => { if (!visible) editing = null }">
            <form v-if="editing && addSite" class="grid gap-3" @submit.prevent="saveEdit">
                <template v-if="editing.ownership === 'external'">
                    <label>
                        <span class="text-xs text-gray-500">{{ ctrans("Status") }}</span>
                        <Select v-model="editForm.status" class="h-10 w-full items-center" :options="addSite.options.statuses" optionLabel="label" optionValue="value" />
                    </label>
                    <label>
                        <span class="text-xs text-gray-500">{{ ctrans("Plan") }}</span>
                        <Select v-model="editForm.plan" class="h-10 w-full items-center" :options="addSite.options.plans" optionLabel="label" optionValue="value" />
                    </label>
                </template>
                <p v-else class="text-sm text-gray-500">{{ ctrans("Our own sites follow their website; only their brand terms can change here.") }}</p>
                <label>
                    <span class="text-xs text-gray-500">{{ ctrans("Brand terms, comma separated") }}</span>
                    <InputText v-model="editForm.brand_terms" class="h-10 w-full" :placeholder="ctrans('For example: awgifts, aw gifts')" />
                </label>
                <div class="flex items-center gap-3">
                    <Button class="h-10" type="save" :label="ctrans('Save')" :loading="editForm.processing" @click="saveEdit" />
                    <p v-if="Object.keys(editForm.errors).length" role="alert" class="text-sm text-red-600">{{ Object.values(editForm.errors)[0] }}</p>
                </div>
            </form>
        </Dialog>
    </div>
</template>
