<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { Head, router } from "@inertiajs/vue3"
import Chart from "@/Components/Utils/Chart.vue"
import RadioButton from "@/Components/Pure/RadioButton.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCopy, faPlug, faCheck } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Table from "@/Components/Table/Table.vue"
import DashboardSettings from "@/Components/DataDisplay/Dashboard/DashboardSettings.vue"
import ComparePeriod from "@/Components/DataDisplay/Dashboard/ComparePeriod.vue"
import type { CompareProp } from "@/Components/DataDisplay/Dashboard/comparePeriod"
import SeoSiteWorkspace from "@/Components/Seo/SeoSiteWorkspace.vue"
import SeoCard from "@/Components/Seo/Ui/SeoCard.vue"
import SeoKpi from "@/Components/Seo/Ui/SeoKpi.vue"
import { staticTable } from "@/Components/Seo/Ui/seoUi"
import { accentColor, comparedWithText, dailyChartOptions, fillCalendar, formatDay } from "@/Components/Seo/seoCharts"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { Intervals, Settings } from "@/types/Components/Dashboard"
import { routeType } from "@/types/route"
import { Navigation } from "@/types/Tabs"

library.add(faCopy, faPlug, faCheck)

type Ga4Property = { property: string, name: string, account: string, hosts: string[], matches_domain: boolean }

type Totals = { days_with_data: number, sessions: number, users: number, new_users: number, engaged_sessions: number, conversions: number, revenue: number, organic_sessions: number }

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    site: { id: number, domain: string, ownership: string, status: string, plan: string | null, country_code: string | null, competitors: string[] }
    workspace: { current: string, navigation: Navigation, routes: Record<string, routeType> }
    intervals: Intervals
    settings: Settings
    compare: CompareProp
    domain: string
    connection: { connect: routeType, disconnect: routeType }
    traffic: {
        is_connected: boolean
        property: string | null
        service_account_email: string | null
        latest_day: string | null
        totals: Totals
        comparison: (Totals & { from: string, to: string, label: string | null }) | null
        daily: { day: string, sessions: number, organic_sessions: number }[]
        channels: { channel: string, sessions: number, users: number, conversions: number, revenue: number }[]
        landing_pages: { landing_page: string, sessions: number, conversions: number }[]
    }
    ga4_properties?: Ga4Property[]
}>()

const locale = useLocaleStore()

const number = (value: number | null | undefined) => value === null || value === undefined ? "-" : locale.number(Math.round(value))

const isSending = ref(false)
const connectionError = ref<string | null>(null)

const selectedProperty = ref<string | null>(null)

watch(() => props.ga4_properties, (properties) => {
    selectedProperty.value = properties?.find((property) => property.matches_domain)?.property ?? null
}, { immediate: true })

const send = (target: routeType, data: Record<string, string> = {}) => {
    router.visit(route(target.name, target.parameters), {
        method: target.method as "post" | "delete",
        data,
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            isSending.value = true
            connectionError.value = null
        },
        onError: (errors) => connectionError.value = Object.values(errors)[0] ?? null,
        onFinish: () => isSending.value = false,
    })
}

const copyEmail = () => navigator.clipboard?.writeText(props.traffic.service_account_email ?? "")

const compared = computed(() => props.traffic.comparison)

const kpis = computed(() => [
    { key: "sessions", label: ctrans("Sessions") },
    { key: "organic_sessions", label: ctrans("Organic sessions"), hint: ctrans("Sessions from Organic Search") },
    { key: "users", label: ctrans("Users"), hint: ctrans("Users per day, added up") },
    { key: "conversions", label: ctrans("Conversions"), hint: ctrans("Key events in GA4") },
    { key: "revenue", label: ctrans("Revenue") },
] as { key: keyof Totals, label: string, hint?: string }[])

const daily = computed(() => fillCalendar(props.traffic.daily, ["sessions", "organic_sessions"]))

const chartData = computed(() => ({
    labels: daily.value.map((record) => formatDay(record.day, "d MMM")),
    datasets: [
        { label: ctrans("Sessions"), data: daily.value.map((record) => record.sessions), borderColor: accentColor(), backgroundColor: accentColor(), borderWidth: 2, pointRadius: 0, tension: 0.25, spanGaps: false },
        { label: ctrans("Organic sessions"), data: daily.value.map((record) => record.organic_sessions), borderColor: "#9ca3af", backgroundColor: "#9ca3af", borderWidth: 1.5, pointRadius: 0, tension: 0.25, spanGaps: false },
    ],
}))

const reloadOnly = ["intervals", "compare", "traffic"]

const compareReloadOnly = ["compare", "traffic"]
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <SeoSiteWorkspace :site="site" :tabs="workspace" />

    <div class="pt-3">
        <DashboardSettings :intervals="intervals" :settings="settings" currentTab="seo" :reloadOnly="reloadOnly">
            <template #actions>
                <ComparePeriod :compare="compare" :reloadOnly="compareReloadOnly" />
            </template>
        </DashboardSettings>
    </div>

    <div class="space-y-4 p-4">
        <SeoCard :title="ctrans('Google Analytics 4')" :source="traffic.property ?? ctrans('Not connected')">
            <template #actions>
                <Button v-if="traffic.is_connected" type="tertiary" size="xs" :label="ctrans('Disconnect')" :loading="isSending" @click="send(connection.disconnect)" />
            </template>

            <div v-if="!traffic.is_connected" class="text-sm text-gray-600">
                <p>{{ ctrans("Aiku cannot read Google Analytics for :domain yet.", { domain }) }}</p>
                <template v-if="traffic.service_account_email">
                    <p class="mt-1">
                        {{ ctrans("Add this account as a Viewer on the domain's GA4 property:") }}
                        <span class="break-all font-mono text-xs text-gray-900">{{ traffic.service_account_email }}</span>
                        <Button type="tertiary" size="xs" icon="fal fa-copy" :label="ctrans('Copy')" class="ml-2" @click="copyEmail" />
                    </p>
                    <p class="mt-2">{{ ctrans("In GA4 open Admin, then Property access management, then Add users. Paste the account with the Viewer role, then check access here and pick the property of this site.") }}</p>
                    <Button type="secondary" class="mt-3" :label="ctrans('Check access')" icon="fal fa-plug" :loading="isSending" @click="send(connection.connect)" />
                    <fieldset v-if="ga4_properties?.length" class="mt-4 max-w-2xl">
                        <legend class="font-medium text-gray-900">{{ ctrans("GA4 properties our account can see") }}</legend>
                        <ul class="mt-2 divide-y divide-gray-100 rounded-lg ring-1 ring-gray-200">
                            <li v-for="option in ga4_properties" :key="option.property">
                                <label class="flex cursor-pointer items-start gap-3 px-3 py-2 hover:bg-gray-50">
                                    <RadioButton v-model="selectedProperty" :value="option.property" :inputId="option.property" name="ga4_property" class="mt-0.5" />
                                    <span class="min-w-0">
                                        <span class="flex flex-wrap items-baseline gap-x-2">
                                            <span class="text-gray-900">{{ option.name }}</span>
                                            <span class="whitespace-nowrap font-mono text-xs text-gray-500">{{ option.property }}</span>
                                            <span v-if="option.matches_domain" class="rounded bg-[var(--app-accent-soft)] px-1.5 text-xs text-[var(--app-accent-deep)]">{{ ctrans("Web stream on :domain", { domain }) }}</span>
                                        </span>
                                        <span class="block text-xs text-gray-500">
                                            {{ option.account }}<template v-if="option.hosts.length"> · {{ option.hosts.join(", ") }}</template>
                                        </span>
                                    </span>
                                </label>
                            </li>
                        </ul>
                        <Button type="tertiary" class="mt-3" :label="ctrans('Connect')" :disabled="!selectedProperty" :loading="isSending" @click="selectedProperty && send(connection.connect, { property: selectedProperty })">
                            <template #icon><FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" /></template>
                        </Button>
                    </fieldset>
                </template>
                <p v-else class="mt-1">{{ ctrans("No Google service account is set up on this installation.") }}</p>
                <p v-if="connectionError" role="alert" class="mt-2 text-red-700">{{ connectionError }}</p>
            </div>

            <p v-else-if="!traffic.latest_day" class="text-sm text-gray-600">
                {{ ctrans("GA4 data is fetched every night. The first fetch loads the last 16 months.") }}
            </p>

            <p v-else-if="!traffic.totals.days_with_data" class="text-sm text-gray-600">
                {{ ctrans("No GA4 data in this period. Latest day: :day", { day: formatDay(traffic.latest_day, "mdy") }) }}
            </p>

            <template v-else>
                <p v-if="compared" class="mb-3 text-xs text-gray-500">{{ comparedWithText(compared) }}</p>
                <dl class="grid grid-cols-2 gap-4 sm:grid-cols-5">
                    <SeoKpi
                        v-for="kpi in kpis"
                        :key="kpi.key"
                        :label="kpi.label"
                        :hint="kpi.hint"
                        :value="number(traffic.totals[kpi.key])"
                        :current="compared ? traffic.totals[kpi.key] : undefined"
                        :previous="compared ? compared[kpi.key] : undefined"
                        percent />
                </dl>
                <div v-if="traffic.daily.length > 1" class="mt-5 h-56 sm:h-64" role="img" :aria-label="ctrans('Sessions per day')">
                    <Chart type="line" :data="chartData" :options="dailyChartOptions" class="h-full" />
                </div>
            </template>
        </SeoCard>

        <div v-if="traffic.totals.days_with_data" class="grid gap-4 xl:grid-cols-2">
            <SeoCard :title="ctrans('Channels')" :source="ctrans('Default channel group, Google Analytics 4')" :padded="false">
                <Table :resource="staticTable(traffic.channels)" name="ga4_channels">
                    <template #cell(sessions)="{ item: row }"><span class="tabular-nums">{{ number(row.sessions) }}</span></template>
                    <template #cell(users)="{ item: row }"><span class="tabular-nums">{{ number(row.users) }}</span></template>
                    <template #cell(conversions)="{ item: row }"><span class="tabular-nums">{{ number(row.conversions) }}</span></template>
                    <template #cell(revenue)="{ item: row }"><span class="tabular-nums">{{ number(row.revenue) }}</span></template>
                    <template #pagination><span /></template>
                </Table>
            </SeoCard>
            <SeoCard :title="ctrans('Landing pages')" :source="ctrans('Top 50 by sessions, Google Analytics 4')" :padded="false">
                <Table :resource="staticTable(traffic.landing_pages)" name="ga4_landing_pages">
                    <template #cell(landing_page)="{ item: row }"><span class="block max-w-md truncate text-gray-900">{{ row.landing_page }}</span></template>
                    <template #cell(sessions)="{ item: row }"><span class="tabular-nums">{{ number(row.sessions) }}</span></template>
                    <template #cell(conversions)="{ item: row }"><span class="tabular-nums">{{ number(row.conversions) }}</span></template>
                    <template #pagination><span /></template>
                </Table>
            </SeoCard>
        </div>
    </div>
</template>
