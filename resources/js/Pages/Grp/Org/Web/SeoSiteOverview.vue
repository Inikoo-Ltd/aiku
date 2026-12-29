<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { Head, Link, router } from "@inertiajs/vue3"
import { route } from "ziggy-js"
import Select from "primevue/select"
import Column from "primevue/column"
import DataTable from "primevue/datatable"
import ToggleSwitch from "primevue/toggleswitch"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import SeoSiteWorkspace from "@/Components/Seo/SeoSiteWorkspace.vue"
import SeoCard from "@/Components/Seo/Ui/SeoCard.vue"
import SeoKpi from "@/Components/Seo/Ui/SeoKpi.vue"
import Table from "@/Components/Table/Table.vue"
import SeoDelta from "@/Components/Seo/Ui/SeoDelta.vue"
import SeoScoreGauge from "@/Components/Seo/Ui/SeoScoreGauge.vue"
import SeoBarList from "@/Components/Seo/Ui/SeoBarList.vue"
import { compact, positionClass, staticTable, youTag } from "@/Components/Seo/Ui/seoUi"
import { accentColor } from "@/Components/Seo/seoCharts"
import Chart from "@/Components/Utils/Chart.vue"
import { coreWebVitalRating, ratingStyles } from "@/Components/DataDisplay/coreWebVitals"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faFilePdf, faExclamationTriangle, faChevronRight } from "@fal"
import { Navigation } from "@/types/Tabs"
import { ctrans } from "@/Composables/useTrans"
import { capitalize } from "@/Composables/capitalize"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { routeType } from "@/types/route"
import { PageHeadingTypes } from "@/types/PageHeading"

type Component = { key?: string, group?: string, label?: string, pillar?: string, weight?: number, weight_used?: number, score?: number, value?: number, benchmark_median?: number, points_lost: number, pages?: number, share?: number }

type Score = {
    score: number | null
    previous_score: number | null
    band: string | null
    gate: string | null
    margin: number | null
    components: Component[]
    missing: string[]
    benchmark: { type: string, domains: number } | null
    details: Record<string, any> | null
    issues_route: routeType | null
}

type DomainFigures = Record<string, number | string | null | Record<string, string | null>> & { domain: string }

type TopKeyword = { keyword: string, position: number, search_volume: number | null, estimated_traffic: number | null, url: string | null, intent: string | null, serp_features: string[], in_ai_overview?: boolean }

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    site: { id: number, domain: string, ownership: string, status: string, plan: string | null, country_code: string | null, competitors: string[] }
    tabs: { current: string, navigation: Navigation, routes: Record<string, routeType> }
    audits: { id: number, date: string, cost: number | null, scheduled: boolean }[]
    audit: { id: number, date: string, formula_version: string | null, summary: { sentences: string[], recommendations: { text: string, score: string, points: number | null, route: routeType | null }[] }, chrome_answered: boolean, figures: { site: DomainFigures, competitors: DomainFigures[], top_keywords?: TopKeyword[], top_pages?: { url: string, keywords: number, estimated_traffic: number }[] } | null, scores: Record<string, Score> } | null
    comparison: { previous_audit_id: number, previous_date: string | null, formula_changed: boolean, figures: Record<string, { current: number | null, previous: number | null, change: number | null }> } | null
    routes: { self: routeType, portfolio: routeType, pdf: routeType | null }
}>()

library.add(faFilePdf, faExclamationTriangle, faChevronRight)

const locale = useLocaleStore()

const SCORES = computed(() => [
    { key: "site_health", label: ctrans("Site Health"), source: ctrans("Aiku crawler") },
    { key: "visibility", label: ctrans("Visibility"), source: ctrans("DataForSEO Labs and AI mentions, tracked keywords") },
    { key: "authority_rating", label: ctrans("Authority Rating"), source: ctrans("DataForSEO Backlinks") },
])

const FIGURES = computed<Record<string, string>>(() => ({
    keywords: ctrans("Organic keywords"),
    estimated_traffic: ctrans("Estimated traffic"),
    traffic_value: ctrans("Traffic value (USD)"),
    top_3: ctrans("Keywords in the top 3"),
    top_10: ctrans("Keywords in the top 10"),
    new_keywords: ctrans("New keywords"),
    up_keywords: ctrans("Keywords moved up"),
    down_keywords: ctrans("Keywords moved down"),
    lost_keywords: ctrans("Lost keywords"),
    paid_keywords: ctrans("Paid keywords"),
    paid_traffic: ctrans("Paid traffic"),
    paid_traffic_value: ctrans("Paid traffic cost (USD)"),
    rank: ctrans("DataForSEO rank (includes group links)"),
    backlinks: ctrans("Backlinks"),
    referring_domains: ctrans("Referring domains"),
    referring_main_domains: ctrans("Referring main domains"),
    broken_backlinks: ctrans("Broken backlinks"),
    spam_score: ctrans("Spam score"),
    ai_mentions: ctrans("AI mentions"),
    ai_search_volume: ctrans("AI search volume"),
    ai_overview_keywords: ctrans("AI Overview citations"),
    ai_overview_traffic: ctrans("AI Overview traffic"),
    chatgpt_mention_rate: ctrans("Named by ChatGPT (%)"),
    chatgpt_citation_rate: ctrans("Cited by ChatGPT (%)"),
    cannibalised_keywords: ctrans("Keywords lost to our other domains"),
    cannibalised_traffic: ctrans("Traffic at stake to our other domains"),
    ga4_organic_sessions: ctrans("Organic sessions, last 28 days (GA4)"),
    ga4_organic_conversions: ctrans("Organic conversions, last 28 days (GA4)"),
}))

const COMPONENT_LABELS = computed<Record<string, string>>(() => ({
    O1: ctrans("Non-brand traffic"),
    O2: ctrans("Keywords in the top 10"),
    O3: ctrans("Share of voice, tracked keywords"),
    A1: ctrans("AI mentions"),
    A2: ctrans("AI Overview share"),
    link_power: ctrans("Link power"),
    link_health: ctrans("Link health"),
    crawl: ctrans("Audit crawl"),
}))

const REASONS = computed<Record<string, string>>(() => ({
    too_few_pages: ctrans("Not shown: fewer than 50 pages were crawled."),
    no_audit_crawl: ctrans("Not shown yet: the site has not been crawled. An audit of an external site starts its crawl, which takes a while."),
    blocked_by_site: ctrans("Blocked by site: it refused our crawler (401/403 or a firewall). We don't try again as a browser."),
    blocked: ctrans("Blocked: the site kept answering 429 or 503, so the crawl stopped."),
    blocked_by_robots: ctrans("Not shown: robots.txt does not let our crawler open any page."),
}))

const GATES = computed<Record<string, string>>(() => ({
    homepage_blocked_by_robots: ctrans("robots.txt blocks the homepage"),
    homepage_unavailable: ctrans("The homepage does not answer 200 or is not indexable"),
    error_urls: ctrans("A fifth or more of the crawled URLs fail"),
    homepage_not_https: ctrans("The homepage is not served over HTTPS"),
}))

const auditOptions = computed(() => {
    const scheduled = ctrans("scheduled")

    return props.audits.map((audit) => ({ value: audit.id, label: useFormatTime(audit.date) + (audit.cost !== null ? ` · $${locale.number(audit.cost)}` : "") + (audit.scheduled ? ` · ${scheduled}` : "") }))
})

const selectPt = { label: { class: "!w-auto !whitespace-normal" } }

const pick = (audit: number, compare?: number | null) => router.get(route(props.routes.self.name, props.routes.self.parameters), { audit, ...(compare ? { compare } : {}) }, { preserveScroll: true })

const bandClass = (band: string | null) => ({ excellent: "text-green-700", good: "text-green-600", fair: "text-amber-700", weak: "text-red-700" } as Record<string, string>)[band ?? ""] ?? "text-gray-500"

const number = (value: unknown) => typeof value === "number" ? locale.number(Math.round(value * 100) / 100) : "-"

const change = (current: number | null, previous: number | null) => {
    if (current === null || previous === null || current === previous) {
        return null
    }

    const difference = Math.round((current - previous) * 100) / 100

    return { text: (difference > 0 ? "+" : "") + locale.number(difference), class: difference > 0 ? "text-green-700" : "text-red-700" }
}

const topLost = (score: Score) => [...score.components].sort((a, b) => b.points_lost - a.points_lost).filter((component) => component.points_lost > 0).slice(0, 5)

const topTenOnly = ref(false)

const SUMMARY = ["keywords", "estimated_traffic", "traffic_value", "paid_traffic"]

const SUMMARY_HINTS = computed<Record<string, string>>(() => ({
    estimated_traffic: ctrans("Monthly visits from Google, estimated from positions and search volume"),
    traffic_value: ctrans("What the estimated traffic would cost in Google Ads"),
    paid_traffic: ctrans("Monthly visits from Google Ads"),
}))

type PageSpeed = { date: string, url: string, field_scope: string | null, lcp_ms: number | null, inp_ms: number | null, cls: number | null }

const performance = computed(() => (props.audit?.figures as { performance?: Record<string, PageSpeed | null> } | null)?.performance ?? null)

const vitals = (speed: PageSpeed) => [
    { label: "LCP", value: speed.lcp_ms === null ? "-" : `${locale.number(Math.round(speed.lcp_ms / 100) / 10)} s`, rating: coreWebVitalRating("lcp", speed.lcp_ms) },
    { label: "INP", value: speed.inp_ms === null ? "-" : `${locale.number(speed.inp_ms)} ms`, rating: coreWebVitalRating("inp", speed.inp_ms) },
    { label: "CLS", value: speed.cls === null ? "-" : locale.number(speed.cls), rating: coreWebVitalRating("cls", speed.cls) },
]

const verdict = (speed: PageSpeed) => {
    const ratings = vitals(speed).map((vital) => vital.rating).filter((rating) => rating !== null)

    return ratings.includes("poor") ? "poor" : ratings.includes("needs_improvement") ? "needs_improvement" : ratings.length ? "good" : null
}

const VERDICTS = computed(() => ({
    good: { text: ctrans("Passes Core Web Vitals"), class: "bg-green-50 text-green-800 ring-green-600/20" },
    needs_improvement: { text: ctrans("Needs improvement"), class: "bg-amber-50 text-amber-800 ring-amber-600/20" },
    poor: { text: ctrans("Fails Core Web Vitals"), class: "bg-red-50 text-red-800 ring-red-600/20" },
}))

type DomainProfile = { technologies: Record<string, Record<string, string[]>> | null, technologies_date: string | null, whois_included?: boolean, registrar: string | null, registered_at: string | null, expires_at: string | null, whois_date: string | null }

const profile = computed(() => (props.audit?.figures as { profile?: DomainProfile | null } | null)?.profile ?? null)

const technologies = computed(() => Object.values(profile.value?.technologies ?? {})
    .flatMap((kinds) => Object.entries(kinds).map(([kind, names]) => ({ kind: kind.replaceAll("_", " "), names: names.join(", ") }))))

const POSITION_BARS: Record<string, string> = { "1": "bg-green-500", "2_3": "bg-green-400", "4_10": "bg-[var(--app-accent)]", "11_20": "bg-[var(--app-accent-muted)]", "21_30": "bg-[var(--app-accent-muted)]" }

const positions = computed(() => {
    const counts = props.audit?.figures?.site.positions as Record<string, number> | null | undefined
    if (!counts) {
        return []
    }

    return Object.entries(counts).map(([range, count]) => ({ key: range, label: range.replace("_", "–"), value: count, display: number(count), barClass: POSITION_BARS[range] ?? "bg-gray-300" }))
})

const movements = computed(() => props.audit?.figures ? [
    { key: "new", label: ctrans("New"), value: props.audit.figures.site.new_keywords, class: "bg-green-50 text-green-800 ring-green-600/20" },
    { key: "up", label: ctrans("Up"), value: props.audit.figures.site.up_keywords, class: "bg-green-50 text-green-800 ring-green-600/20" },
    { key: "down", label: ctrans("Down"), value: props.audit.figures.site.down_keywords, class: "bg-red-50 text-red-800 ring-red-600/20" },
    { key: "lost", label: ctrans("Lost"), value: props.audit.figures.site.lost_keywords, class: "bg-red-50 text-red-800 ring-red-600/20" },
] : [])

const short = (value: number | null | undefined) => compact(value, locale.locale_iso || locale.language.code)

const figure = (key: string) => {
    const value = props.audit?.figures?.site[key]

    return typeof value === "number" ? value : null
}

const KPIS = computed(() => [
    { key: "keywords", label: ctrans("Organic keywords"), hint: ctrans("Keywords the site ranks for in Google, in its country") },
    { key: "estimated_traffic", label: ctrans("Organic traffic"), hint: SUMMARY_HINTS.value.estimated_traffic },
    { key: "traffic_value", label: ctrans("Traffic value"), hint: SUMMARY_HINTS.value.traffic_value, money: true },
    { key: "referring_domains", label: ctrans("Referring domains"), hint: ctrans("Domains linking to the site") },
    { key: "backlinks", label: ctrans("Backlinks"), hint: ctrans("Links to the site") },
    { key: "ai_mentions", label: ctrans("AI mentions"), hint: ctrans("Times AI answers mention the site, from DataForSEO LLM Mentions") },
])

const lostRows = (score: Score) => topLost(score).map((component) => ({
    key: component.key ?? component.group ?? "",
    label: componentLabel(component) ?? "",
    value: component.points_lost,
    display: `−${number(component.points_lost)}`,
    note: component.pages ? ctrans(":count pages", { count: component.pages }) : undefined,
    barClass: "bg-red-300",
}))


const positioning = computed(() => staticTable(props.audit?.figures ? [{ ...props.audit.figures.site, ours: true }, ...(props.audit.figures.competitors ?? []).map((competitor) => ({ ...competitor, ours: false }))] : []))

const allFigures = computed(() => staticTable(Object.keys(FIGURES.value).map((figure) => ({ figure, current: props.audit?.figures?.site[figure] ?? null, previous: props.comparison?.figures[figure]?.previous ?? null }))))

const competitorMax = (key: string) => Math.max(...positioning.value.data.map((row) => typeof row[key] === "number" ? row[key] as number : 0), 1)

const POSITIONING_FIGURES = ["keywords", "estimated_traffic", "top_10", "referring_main_domains", "ai_mentions", "ai_overview_keywords"]

const AI_VISIBILITY = computed(() => [
    { key: "ai_overview_keywords", label: ctrans("AI Overview citations"), hint: ctrans("Google searches whose AI Overview cites the site, from DataForSEO Labs"), sub: "ai_overview_traffic", subLabel: (value: string) => ctrans(":value visits a month", { value }), rate: false },
    { key: "ai_mentions", label: ctrans("AI mentions"), hint: ctrans("Times AI answers mention the site, from DataForSEO LLM Mentions"), sub: "ai_search_volume", subLabel: (value: string) => ctrans(":value AI searches a month", { value }), rate: false },
    { key: "chatgpt_mention_rate", label: ctrans("Named by ChatGPT"), hint: ctrans("Share of ChatGPT's answers to our prompts that name the site, last 28 days"), sub: "chatgpt_answers", subLabel: (value: string) => ctrans(":value answers", { value }), rate: true },
])

const aiVisibility = computed(() => AI_VISIBILITY.value.filter((item) => figure(item.key) !== null))

const cannibalised = computed(() => ((props.audit?.figures as { cannibalisation?: { keyword: string, position: number | null, sibling_domain: string, sibling_position: number }[] } | null)?.cannibalisation ?? []))

const citedKeywords = computed(() => (props.audit?.figures?.top_keywords ?? []).filter((keyword) => keyword.in_ai_overview).slice(0, 5))

const day = (date: string, formatTime?: string) => useFormatTime(`${date.slice(0, 10)}T00:00:00`, formatTime ? { formatTime } : undefined)

const dataDate = (key: string) => {
    const date = (props.audit?.figures?.site.data_dates as Record<string, string | null> | undefined)?.[key]

    return date ? day(date) : "-"
}

const aiVisibilitySource = computed(() => ctrans("DataForSEO Labs :overview, LLM Mentions :ai, ChatGPT answers to our prompts in the 28 days to :audit", { overview: dataDate("overview"), ai: dataDate("ai"), audit: props.audit ? useFormatTime(props.audit.date) : "-" }))

type Extras = {
    traffic_trend?: { month: string, organic_traffic: number | null, paid_traffic: number | null }[]
    authority?: { is_partial?: boolean, stored_referring_domains?: number, external_referring_domains: number, new_30: number, lost_30: number, own_backlinks_share: number | null, top_referring_domains: { domain: string, rank: number | null, backlinks: number | null }[], date: string } | null
    search_console?: { clicks: number, impressions: number, position: number | null, from: string, to: string } | null
    keyword_overlap?: { domain: string, keywords: number, shared: number }[]
}

const extras = computed(() => (props.audit?.figures ?? {}) as Extras)

const trafficTrendChart = computed(() => {
    const months = extras.value.traffic_trend ?? []
    if (months.length < 2) {
        return null
    }

    const series = [
        { key: "organic_traffic", label: ctrans("Organic"), colour: accentColor() },
        { key: "paid_traffic", label: ctrans("Paid"), colour: "#9ca3af" },
    ] as const

    return {
        labels: months.map((month) => day(month.month, "MMM yy")),
        datasets: series.map((line) => ({ label: line.label, data: months.map((month) => month[line.key]), borderColor: line.colour, backgroundColor: line.colour, borderWidth: 2, pointRadius: 2, tension: 0.2 })),
    }
})

const trafficTrendOptions = {
    responsive: true,
    maintainAspectRatio: false,
    animation: false,
    interaction: { mode: "index", intersect: false },
    plugins: {
        legend: { position: "bottom", labels: { boxWidth: 10, color: "#4b5563" } },
        tooltip: { callbacks: { label: (context: { dataset: { label: string }, raw: number | null }) => `${context.dataset.label}: ${context.raw === null ? "-" : locale.number(context.raw)}` } },
    },
    scales: {
        x: { grid: { display: false }, ticks: { color: "#6b7280", maxRotation: 0, autoSkipPadding: 16 } },
        y: { min: 0, border: { display: false }, grid: { color: "#f3f4f6" }, ticks: { color: "#6b7280", callback: (value: number) => locale.number(value) } },
    },
}

const overlapRows = computed(() => (extras.value.keyword_overlap ?? []).map((row) => ({ key: row.domain, label: row.domain, value: row.shared, display: number(row.shared), note: ctrans("of :count", { count: number(row.keywords) }) })))

const BETTER_DOWN = ["lost_keywords", "down_keywords", "broken_backlinks", "spam_score", "cannibalised_keywords", "cannibalised_traffic"]

const topPages = computed(() => (props.audit?.figures?.top_pages ?? []).map((page) => ({ key: page.url, label: page.url.replace(/^https?:\/\/(www\.)?/, ""), value: page.estimated_traffic, display: short(page.estimated_traffic), note: ctrans(":count kw", { count: page.keywords }) })))

const topKeywords = computed(() => (props.audit?.figures?.top_keywords ?? []).filter((keyword) => !topTenOnly.value || keyword.position <= 10))

const numericPt = { columnHeaderContent: { class: "justify-end" }, bodyCell: { class: "!text-right tabular-nums" } }

const componentLabel = (component: Component) => component.label ?? COMPONENT_LABELS.value[component.key ?? ""] ?? component.key
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <SeoSiteWorkspace :site="site" :tabs="tabs" />

    <div class="space-y-4 bg-gray-50/60 px-4 py-4">
        <section v-if="audit" class="flex flex-wrap items-end justify-between gap-3" :aria-label="ctrans('Snapshots')">
            <div class="flex flex-wrap items-end gap-3 text-sm">
                <label class="flex max-w-full shrink-0 flex-col gap-1">
                    <span class="text-xs font-medium text-gray-500">{{ ctrans("Audit") }}</span>
                    <Select :modelValue="audit.id" :options="auditOptions" optionLabel="label" optionValue="value" class="min-h-10 max-w-full items-center" :pt="selectPt" @update:modelValue="(id: number) => pick(id)" />
                </label>
                <label v-if="audits.length > 1" class="flex max-w-full shrink-0 flex-col gap-1">
                    <span class="text-xs font-medium text-gray-500">{{ ctrans("Compared with") }}</span>
                    <Select :modelValue="comparison?.previous_audit_id ?? null" :options="auditOptions.filter((option) => option.value !== audit!.id)" optionLabel="label" optionValue="value" class="min-h-10 max-w-full items-center" :pt="selectPt" @update:modelValue="(id: number) => pick(audit!.id, id)" />
                </label>
            </div>
            <a v-if="routes.pdf" :href="route(routes.pdf.name, routes.pdf.parameters)" target="_blank" rel="noopener" class="inline-flex h-10 items-center gap-2 rounded-lg bg-white px-3 text-sm font-medium text-gray-700 shadow-sm ring-1 ring-gray-300 hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--app-accent)]">
                <FontAwesomeIcon icon="fal fa-file-pdf" aria-hidden="true" />
                {{ ctrans("Export PDF") }}
            </a>
        </section>

        <p v-if="comparison?.formula_changed" role="alert" class="flex items-center gap-2 rounded-lg bg-amber-50 px-4 py-2 text-sm text-amber-800 ring-1 ring-amber-600/20">
            <FontAwesomeIcon icon="fal fa-exclamation-triangle" aria-hidden="true" />
            {{ ctrans("The two audits were scored with different formula versions, so their scores are not directly comparable.") }}
        </p>

        <section v-if="!audit" class="rounded-xl bg-white px-5 py-10 text-center text-sm text-gray-500 shadow-sm ring-1 ring-gray-200">
            {{ ctrans("No SEO audit yet: it scores keywords, traffic, backlinks and AI mentions against the competitors.") }}
            <Link :href="route(routes.portfolio.name, routes.portfolio.parameters)" class="primaryLink">{{ ctrans("Run one from the list of SEO sites.") }}</Link>
            <template v-if="site.ownership === 'internal'">
                <br>
                {{ ctrans("The crawl of the site's pages is in") }}
                <Link :href="route('grp.seo.sites.site_audit', [site.id])" class="primaryLink">{{ ctrans("Site audit") }}</Link>.
            </template>
        </section>

        <template v-else>
            <SeoCard v-if="audit.summary.sentences.length" :title="ctrans('Summary and recommendations')" :source="ctrans('Written by fixed rules from the figures of this audit')">
                <p class="max-w-5xl text-sm text-gray-700">{{ audit.summary.sentences.join(" ") }}</p>
                <template v-if="audit.summary.recommendations.length">
                    <h3 class="mt-4 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("What to do first") }}</h3>
                    <ol class="mt-1 divide-y divide-gray-100 text-sm">
                        <li v-for="(recommendation, index) in audit.summary.recommendations" :key="index" class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 py-2">
                            <span class="flex min-w-0 flex-1 basis-72 gap-2 text-gray-900">
                                <span class="shrink-0 tabular-nums text-gray-500">{{ index + 1 }}.</span>
                                <Link v-if="recommendation.route" :href="route(recommendation.route.name, recommendation.route.parameters)" class="hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--app-accent)]">{{ recommendation.text }}</Link>
                                <span v-else>{{ recommendation.text }}</span>
                            </span>
                            <span class="shrink-0 text-xs text-gray-500">
                                {{ recommendation.score }}
                                <span v-if="recommendation.points !== null" class="ml-1 font-medium tabular-nums text-red-700">−{{ number(recommendation.points) }}</span>
                            </span>
                        </li>
                    </ol>
                </template>
            </SeoCard>

            <section v-if="audit.figures" class="rounded-xl bg-white px-5 py-4 shadow-sm ring-1 ring-gray-200" :aria-label="ctrans('Key figures')">
                <dl class="grid grid-cols-2 gap-x-6 gap-y-4 sm:grid-cols-3 xl:grid-cols-6 xl:divide-x xl:divide-gray-100 [&>*:not(:first-child)]:xl:pl-6">
                    <SeoKpi
                        v-for="kpi in KPIS"
                        :key="kpi.key"
                        :label="kpi.label"
                        :hint="kpi.hint"
                        :value="(kpi.money ? '$' : '') + short(figure(kpi.key))"
                        :current="comparison?.figures[kpi.key]?.current"
                        :previous="comparison?.figures[kpi.key]?.previous"
                        percent />
                </dl>
            </section>

            <section class="grid gap-4 lg:grid-cols-3" :aria-label="ctrans('Scores')">
                <SeoCard v-for="meta in SCORES" :key="meta.key" :title="meta.label" :source="meta.source">
                    <template v-if="audit.scores[meta.key]">
                        <p v-if="audit.scores[meta.key].gate" class="mb-3 flex items-center gap-2 rounded-lg bg-red-50 px-3 py-1.5 text-xs text-red-800 ring-1 ring-red-600/20">
                            <FontAwesomeIcon icon="fal fa-exclamation-triangle" aria-hidden="true" />
                            {{ GATES[audit.scores[meta.key].gate!] ?? audit.scores[meta.key].gate }}
                        </p>

                        <div class="flex items-center gap-4">
                            <SeoScoreGauge :score="audit.scores[meta.key].score" :band="audit.scores[meta.key].band" :label="meta.label" />
                            <div class="min-w-0 space-y-1 text-xs text-gray-500">
                                <p v-if="audit.scores[meta.key].score === null" class="text-sm text-gray-600">
                                    {{ REASONS[audit.scores[meta.key].details?.reason ?? ""] ?? ctrans("Not available for this audit.") }}
                                </p>
                                <p v-if="change(audit.scores[meta.key].score, audit.scores[meta.key].previous_score)" class="flex items-center gap-1">
                                    <SeoDelta :current="audit.scores[meta.key].score" :previous="audit.scores[meta.key].previous_score" />
                                    {{ ctrans("since the previous audit") }}
                                </p>
                                <p v-if="audit.scores[meta.key].margin">± {{ number(audit.scores[meta.key].margin) }} {{ ctrans("margin") }}</p>
                                <p v-if="audit.scores[meta.key].details?.sub_scores">
                                    {{ ctrans("Technical :technical · On-page :on_page", { technical: number(audit.scores[meta.key].details!.sub_scores.technical), on_page: number(audit.scores[meta.key].details!.sub_scores.on_page) }) }}
                                </p>
                                <p v-if="audit.scores[meta.key].benchmark">
                                    {{ audit.scores[meta.key].benchmark!.type === "competitors" ? ctrans("Against :count competitors", { count: audit.scores[meta.key].benchmark!.domains }) : audit.scores[meta.key].benchmark!.type === "country" ? ctrans("Against :count sites of the same country", { count: audit.scores[meta.key].benchmark!.domains }) : ctrans("No benchmark: fewer than 3 domains to compare with") }}
                                </p>
                                <p v-if="audit.scores[meta.key].missing.length" class="text-amber-700">
                                    {{ ctrans("Not available: :parts", { parts: audit.scores[meta.key].missing.map((key) => COMPONENT_LABELS[key] ?? key).join(", ") }) }}
                                </p>
                            </div>
                        </div>

                        <template v-if="topLost(audit.scores[meta.key]).length">
                            <h3 class="mb-2 mt-4 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("Most points lost") }}</h3>
                            <SeoBarList :rows="lostRows(audit.scores[meta.key])" label-width="minmax(0, 9rem)" capitalize />
                        </template>

                        <div v-if="meta.key === 'visibility' && extras.search_console" class="mt-4 rounded-lg bg-gray-50 p-3">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("Google Search Console") }}</h3>
                            <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">
                                <div>
                                    <dt class="text-xs text-gray-500">{{ ctrans("Clicks") }}</dt>
                                    <dd class="font-semibold tabular-nums text-gray-900">{{ short(extras.search_console.clicks) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-gray-500">{{ ctrans("Impressions") }}</dt>
                                    <dd class="font-semibold tabular-nums text-gray-900">{{ short(extras.search_console.impressions) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-gray-500">{{ ctrans("Avg. position") }}</dt>
                                    <dd class="font-semibold tabular-nums text-gray-900">{{ number(extras.search_console.position) }}</dd>
                                </div>
                            </dl>
                            <p class="mt-2 text-xs text-gray-500">{{ ctrans("Context, not scored. :from to :to.", { from: day(extras.search_console.from), to: day(extras.search_console.to) }) }}</p>
                        </div>

                        <div v-if="meta.key === 'authority_rating' && extras.authority" class="mt-4 rounded-lg bg-gray-50 p-3">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("Not scored") }}</h3>
                            <dl class="mt-2 grid grid-cols-[1fr_auto] gap-x-3 gap-y-1 text-sm">
                                <dt class="text-gray-500">{{ ctrans("Referring domains outside our group") }}</dt>
                                <dd class="text-right tabular-nums text-gray-900">{{ number(extras.authority.external_referring_domains) }}</dd>
                                <dt class="text-gray-500">{{ ctrans("New and lost, last 30 days") }}</dt>
                                <dd class="text-right tabular-nums"><span class="text-green-700">+{{ number(extras.authority.new_30) }}</span> / <span class="text-red-700">−{{ number(extras.authority.lost_30) }}</span></dd>
                                <dt class="text-gray-500">{{ ctrans("Backlinks from our group sites") }}</dt>
                                <dd class="text-right tabular-nums text-gray-900">{{ extras.authority.own_backlinks_share === null ? "-" : `${number(extras.authority.own_backlinks_share)}%` }}</dd>
                                <dt class="text-gray-500">{{ ctrans("DataForSEO rank (includes group links)") }}</dt>
                                <dd class="text-right tabular-nums text-gray-900">{{ number(figure("rank")) }}</dd>
                            </dl>
                            <template v-if="extras.authority.top_referring_domains.length">
                                <h3 class="mt-3 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("Top 10 referring domains") }}</h3>
                                <ol class="mt-1 divide-y divide-gray-100 text-sm">
                                    <li v-for="row in extras.authority.top_referring_domains" :key="row.domain" class="flex items-center justify-between gap-3 py-1">
                                        <span class="min-w-0 truncate text-gray-900">{{ row.domain }}</span>
                                        <span class="shrink-0 text-xs tabular-nums text-gray-500">{{ ctrans("rank :rank", { rank: row.rank ?? "-" }) }}</span>
                                    </li>
                                </ol>
                            </template>
                            <p v-if="extras.authority.is_partial" class="mt-2 text-xs text-amber-700">{{ ctrans("Counted on the :count strongest referring domains we store, not all of them.", { count: number(extras.authority.stored_referring_domains) }) }}</p>
                            <p class="mt-2 text-xs text-gray-500">{{ ctrans("DataForSEO Backlinks, :date.", { date: day(extras.authority.date) }) }}</p>
                        </div>
                    </template>
                    <p v-else class="text-sm text-gray-500">{{ ctrans("Not available for this audit.") }}</p>

                    <template v-if="audit.scores[meta.key]?.issues_route" #footer>
                        <Link :href="route(audit.scores[meta.key].issues_route!.name, audit.scores[meta.key].issues_route!.parameters)" class="inline-flex items-center gap-1 font-medium text-[var(--app-accent-strong)] hover:underline">
                            {{ ctrans("See the issues of the audit crawl") }}
                            <FontAwesomeIcon icon="fal fa-chevron-right" class="text-[10px]" aria-hidden="true" />
                        </Link>
                    </template>
                </SeoCard>
            </section>

            <section class="grid gap-4 lg:grid-cols-2">
                <SeoCard v-if="positions.length" :title="ctrans('Organic positions')" :source="ctrans('Keywords per position range, DataForSEO Labs')">
                    <SeoBarList :rows="positions" label-width="3.5rem" />
                    <ul class="mt-4 flex flex-wrap gap-2" :aria-label="ctrans('Since the previous DataForSEO update')">
                        <li v-for="movement in movements" :key="movement.key" class="rounded-md px-2 py-1 text-xs ring-1 ring-inset" :class="movement.class">
                            <span class="font-semibold tabular-nums">{{ number(movement.value) }}</span> {{ movement.label }}
                        </li>
                        <li class="self-center text-xs text-gray-500">{{ ctrans("since the previous update") }}</li>
                    </ul>
                </SeoCard>

                <SeoCard v-if="performance" :title="ctrans('Core Web Vitals')" :source="performance.mobile || performance.desktop ? ctrans('Real users over 28 days, :date', { date: performance.mobile?.date ?? performance.desktop?.date }) : ctrans('Chrome UX Report')">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <article v-for="device in ['mobile', 'desktop']" :key="device" class="rounded-lg bg-gray-50 p-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ device === "mobile" ? ctrans("Mobile") : ctrans("Desktop") }}</h3>
                                <span v-if="performance[device] && verdict(performance[device]!)" class="rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset" :class="VERDICTS[verdict(performance[device]!)!].class">{{ VERDICTS[verdict(performance[device]!)!].text }}</span>
                            </div>
                            <template v-if="performance[device]">
                                <dl class="mt-3 grid grid-cols-3 gap-2 text-sm">
                                    <div v-for="vital in vitals(performance[device]!)" :key="vital.label">
                                        <dt class="text-xs text-gray-500">{{ vital.label }}</dt>
                                        <dd class="font-semibold tabular-nums" :class="vital.rating ? ratingStyles[vital.rating].text : 'text-gray-400'">{{ vital.value }}</dd>
                                    </div>
                                </dl>
                                <p class="mt-2 text-xs text-gray-500">
                                    {{ performance[device]!.field_scope === "visitors" ? ctrans("Measured in our own visitors' browsers: Chrome has too few users of this site.") : ctrans("Chrome users of the whole site, from the Chrome UX Report.") }}
                                </p>
                            </template>
                            <p v-else class="mt-2 text-sm text-gray-500">{{ audit?.chrome_answered ? ctrans("Chrome has too few users of this site to report it.") : ctrans("Not measured: the Chrome UX Report did not answer for this audit.") }}</p>
                        </article>
                    </div>
                </SeoCard>
            </section>

            <section v-if="trafficTrendChart || overlapRows.length" class="grid gap-4 lg:grid-cols-3">
                <SeoCard v-if="trafficTrendChart" class="lg:col-span-2" :title="ctrans('Traffic trend')" :source="ctrans('Estimated monthly visits from Google in the site\'s market, DataForSEO Labs, to :month', { month: day(extras.traffic_trend![extras.traffic_trend!.length - 1].month, 'MMM yy') })">
                    <div class="h-64" role="img" :aria-label="ctrans('Estimated organic and paid visits per month')">
                        <Chart type="line" :data="trafficTrendChart" :options="trafficTrendOptions" class="h-full" />
                    </div>
                </SeoCard>
                <SeoCard v-if="overlapRows.length" :title="ctrans('Keyword overlap')" :source="ctrans('Keywords of each competitor the site also ranks for, among the top keywords stored for both, DataForSEO Labs :date', { date: dataDate('overview') })">
                    <SeoBarList :rows="overlapRows" label-width="minmax(0, 11rem)" />
                </SeoCard>
            </section>

            <section v-if="aiVisibility.length || figure('cannibalised_keywords') !== null || figure('ga4_organic_sessions') !== null" class="grid gap-4 lg:grid-cols-2">
                <SeoCard v-if="aiVisibility.length" :title="ctrans('AI visibility')" :source="aiVisibilitySource">
                    <dl class="grid gap-4 sm:grid-cols-3">
                        <SeoKpi
                            v-for="item in aiVisibility"
                            :key="item.key"
                            :label="item.label"
                            :hint="item.hint"
                            :value="item.rate ? `${number(figure(item.key))}%` : short(figure(item.key))"
                            :current="comparison?.figures[item.key]?.current"
                            :previous="comparison?.figures[item.key]?.previous"
                            :percent="!item.rate"
                            :sub="figure(item.sub) !== null ? item.subLabel(short(figure(item.sub))) : undefined" />
                    </dl>
                    <div v-if="citedKeywords.length" class="mt-4">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("Top keywords citing the site in an AI Overview") }}</h3>
                        <ul class="mt-2 divide-y divide-gray-100 text-sm">
                            <li v-for="keyword in citedKeywords" :key="keyword.keyword" class="flex items-center justify-between gap-3 py-1.5">
                                <span class="min-w-0 truncate text-gray-900">{{ keyword.keyword }}</span>
                                <span class="shrink-0 tabular-nums text-gray-500">{{ ctrans(":volume searches", { volume: short(keyword.search_volume) }) }}</span>
                            </li>
                        </ul>
                    </div>
                    <template #footer>
                        <Link :href="route('grp.seo.sites.ai_visibility', [site.id])" class="inline-flex items-center gap-1 font-medium text-[var(--app-accent-strong)] hover:underline">
                            {{ ctrans("Open AI visibility") }}
                            <FontAwesomeIcon icon="fal fa-chevron-right" class="text-[10px]" aria-hidden="true" />
                        </Link>
                    </template>
                </SeoCard>

                <SeoCard v-if="figure('ga4_organic_sessions') !== null" :title="ctrans('Google Analytics 4')" :source="ctrans('Google Analytics 4, last 28 days before the audit')">
                    <dl class="grid gap-4 sm:grid-cols-2">
                        <SeoKpi
                            :label="ctrans('Organic sessions')"
                            :hint="ctrans('Sessions from Organic Search in the site\'s GA4 property')"
                            :value="short(figure('ga4_organic_sessions'))"
                            :current="comparison?.figures.ga4_organic_sessions?.current"
                            :previous="comparison?.figures.ga4_organic_sessions?.previous"
                            percent />
                        <SeoKpi
                            :label="ctrans('Organic conversions')"
                            :hint="ctrans('Key events of those sessions')"
                            :value="short(figure('ga4_organic_conversions'))"
                            :current="comparison?.figures.ga4_organic_conversions?.current"
                            :previous="comparison?.figures.ga4_organic_conversions?.previous"
                            percent />
                    </dl>
                    <template #footer>
                        <Link :href="route('grp.seo.sites.traffic', [site.id])" class="inline-flex items-center gap-1 font-medium text-[var(--app-accent-strong)] hover:underline">
                            {{ ctrans("Open Traffic") }}
                            <FontAwesomeIcon icon="fal fa-chevron-right" class="text-[10px]" aria-hidden="true" />
                        </Link>
                    </template>
                </SeoCard>

                <SeoCard v-if="figure('cannibalised_keywords') !== null" :title="ctrans('Cannibalisation')" :source="ctrans('Our domains in the same language, DataForSEO Labs')">
                    <dl class="grid gap-4 sm:grid-cols-2">
                        <SeoKpi
                            :label="ctrans('Keywords lost to our other domains')"
                            :hint="ctrans('Keywords where another of our domains ranks above this site in its market')"
                            :value="short(figure('cannibalised_keywords'))"
                            :current="comparison?.figures.cannibalised_keywords?.current"
                            :previous="comparison?.figures.cannibalised_keywords?.previous"
                            better="down"
                            percent />
                        <SeoKpi
                            :label="ctrans('Traffic at stake')"
                            :hint="ctrans('Monthly visits those keywords bring to our other domains')"
                            :value="short(figure('cannibalised_traffic'))"
                            :current="comparison?.figures.cannibalised_traffic?.current"
                            :previous="comparison?.figures.cannibalised_traffic?.previous"
                            better="down"
                            percent />
                    </dl>
                    <ul v-if="cannibalised.length" class="mt-4 divide-y divide-gray-100 text-sm">
                        <li v-for="row in cannibalised" :key="row.keyword" class="flex items-center justify-between gap-3 py-1.5">
                            <span class="min-w-0 truncate text-gray-900">{{ row.keyword }}</span>
                            <span class="shrink-0 text-xs text-gray-500">{{ ctrans(":domain at :position, us at :ours", { domain: row.sibling_domain, position: row.sibling_position, ours: row.position ?? "-" }) }}</span>
                        </li>
                    </ul>
                    <template #footer>
                        <Link :href="route('grp.seo.sites.keywords', { seoSite: site.id, tab: 'cannibalisation' })" class="inline-flex items-center gap-1 font-medium text-[var(--app-accent-strong)] hover:underline">
                            {{ ctrans("See every keyword") }}
                            <FontAwesomeIcon icon="fal fa-chevron-right" class="text-[10px]" aria-hidden="true" />
                        </Link>
                    </template>
                </SeoCard>
            </section>

            <section v-if="audit.figures?.top_keywords?.length" class="grid gap-4 xl:grid-cols-3">
                <SeoCard class="xl:col-span-2" :title="ctrans('Top organic keywords')" :source="ctrans('By estimated traffic, DataForSEO Labs')" :padded="false">
                    <template #actions>
                        <label class="flex items-center gap-2 text-xs text-gray-600">
                            <ToggleSwitch v-model="topTenOnly" />
                            {{ ctrans("Top 10 only") }}
                        </label>
                    </template>
                    <div class="overflow-x-auto">
                        <DataTable :value="topKeywords" dataKey="keyword" sortField="estimated_traffic" :sortOrder="-1" removableSort size="small" class="text-sm" paginator :rows="20">
                            <Column field="keyword" :header="ctrans('Keyword')" sortable>
                                <template #body="{ data: row }">
                                    <span class="font-medium text-gray-900">{{ row.keyword }}</span>
                                    <span v-if="row.serp_features.includes('ai_overview')" class="ml-1 rounded bg-[var(--app-accent-soft)] px-1 text-xs text-[var(--app-accent-deep)]" v-tooltip="row.in_ai_overview ? ctrans('The AI Overview of this search cites the site') : ctrans('The results page shows an AI Overview')">{{ row.in_ai_overview ? ctrans("AI, cited") : ctrans("AI") }}</span>
                                    <a v-if="row.url" :href="row.url" target="_blank" rel="noopener" class="block max-w-md truncate text-xs text-gray-500 hover:underline">{{ row.url }}</a>
                                </template>
                            </Column>
                            <Column field="position" :header="ctrans('Position')" sortable :pt="numericPt">
                                <template #body="{ data: row }">
                                    <span class="inline-block min-w-[2rem] rounded-md px-1.5 py-0.5 text-center text-xs font-semibold tabular-nums" :class="positionClass(row.position)">{{ row.position }}</span>
                                </template>
                            </Column>
                            <Column field="search_volume" :header="ctrans('Volume')" sortable :pt="numericPt">
                                <template #body="{ data: row }">{{ number(row.search_volume) }}</template>
                            </Column>
                            <Column field="estimated_traffic" :header="ctrans('Est. traffic')" sortable :pt="numericPt">
                                <template #body="{ data: row }">{{ short(row.estimated_traffic) }}</template>
                            </Column>
                        </DataTable>
                    </div>
                </SeoCard>
                <SeoCard v-if="topPages.length" :title="ctrans('Top pages')" :source="ctrans('Estimated traffic of the stored keywords landing on each page')">
                    <SeoBarList :rows="topPages" label-width="minmax(0, 11rem)" />
                </SeoCard>
            </section>

            <SeoCard v-if="audit.figures?.competitors?.length" :title="ctrans('Competitive positioning')" :source="ctrans('This site against its competitors, same audit')" :padded="false">
                <Table :resource="positioning" name="positioning">
                    <template #pagination><span /></template>
                    <template #cell(domain)="{ item: row }">
                        <span :class="row.ours ? 'font-semibold text-gray-900' : 'text-gray-900'">{{ row.domain }}</span>
                        <span v-if="row.ours" :class="youTag">{{ ctrans("You") }}</span>
                    </template>
                    <template v-for="key in POSITIONING_FIGURES" :key="key" #[`cell(${key})`]="{ item: row }">
                        <div class="flex items-center justify-end gap-2 tabular-nums">
                            <span class="hidden h-1.5 w-10 shrink-0 overflow-hidden rounded-full bg-gray-100 xl:block" aria-hidden="true">
                                <span class="block h-full rounded-full" :class="row.ours ? 'bg-[var(--app-accent)]' : 'bg-gray-400'" :style="{ width: `${(typeof row[key] === 'number' ? row[key] as number : 0) / competitorMax(key) * 100}%` }" />
                            </span>
                            {{ short(typeof row[key] === "number" ? row[key] as number : null) }}
                        </div>
                    </template>
                </Table>
            </SeoCard>

            <SeoCard v-if="profile" :title="ctrans('Domain and technologies')">
                <div class="grid gap-6 md:grid-cols-3">
                    <div>
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("Domain") }}</h3>
                        <p v-if="profile.whois_included === false" class="mt-2 text-sm text-gray-500">{{ ctrans("WHOIS is included in the Paid plan.") }}</p>
                        <dl v-else class="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                            <dt class="text-gray-500">{{ ctrans("Registrar") }}</dt>
                            <dd class="text-gray-900">{{ profile.registrar ?? "-" }}</dd>
                            <dt class="text-gray-500">{{ ctrans("Registered") }}</dt>
                            <dd class="text-gray-900">{{ profile.registered_at ? useFormatTime(profile.registered_at) : "-" }}</dd>
                            <dt class="text-gray-500">{{ ctrans("Expires") }}</dt>
                            <dd class="text-gray-900">{{ profile.expires_at ? useFormatTime(profile.expires_at) : "-" }}</dd>
                        </dl>
                        <p v-if="profile.whois_included !== false" class="mt-2 text-xs text-gray-500">{{ ctrans("WHOIS from DataForSEO, :date.", { date: profile.whois_date ?? "-" }) }}</p>
                    </div>
                    <div class="md:col-span-2">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("Technologies") }}</h3>
                        <dl v-if="technologies.length" class="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                            <template v-for="row in technologies" :key="row.kind">
                                <dt class="capitalize text-gray-500">{{ row.kind }}</dt>
                                <dd class="text-gray-900">{{ row.names }}</dd>
                            </template>
                        </dl>
                        <p v-else class="mt-2 text-sm text-gray-500">{{ ctrans("DataForSEO has not detected the technologies of this site.") }}</p>
                        <p class="mt-2 text-xs text-gray-500">{{ ctrans("Source: DataForSEO Domain Analytics, :date.", { date: profile.technologies_date ?? "-" }) }}</p>
                    </div>
                </div>
            </SeoCard>

            <details v-if="audit.figures" class="group rounded-xl bg-white shadow-sm ring-1 ring-gray-200">
                <summary class="flex cursor-pointer list-none items-center justify-between rounded-xl px-5 py-3 text-sm font-semibold text-gray-900 hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-[var(--app-accent)]">
                    {{ ctrans("All figures of this audit") }}
                    <FontAwesomeIcon icon="fal fa-chevron-right" class="text-xs text-gray-500 transition-transform group-open:rotate-90 motion-reduce:transition-none" aria-hidden="true" />
                </summary>
                <div class="border-t border-gray-100">
                    <Table :resource="allFigures" name="all_figures">
                        <template #pagination><span /></template>
                        <template #cell(figure)="{ item: row }">{{ FIGURES[row.figure] ?? row.figure }}</template>
                        <template #cell(current)="{ item: row }"><span class="tabular-nums text-gray-900">{{ number(row.current) }}</span></template>
                        <template #cell(previous)="{ item: row }"><span class="tabular-nums text-gray-500">{{ number(row.previous) }}</span></template>
                        <template #cell(change)="{ item: row }"><SeoDelta :current="row.current" :previous="row.previous" :better="BETTER_DOWN.includes(row.figure) ? 'down' : 'up'" /></template>
                    </Table>
                </div>
                <p class="border-t border-gray-100 px-5 py-2 text-xs text-gray-500">
                    {{ ctrans("Source: DataForSEO. Keywords from :overview, backlinks from :backlinks, AI mentions from :ai. Figures differ from Semrush, which uses other data.", { overview: audit.figures.site.data_dates?.overview ?? "-", backlinks: audit.figures.site.data_dates?.backlinks ?? "-", ai: audit.figures.site.data_dates?.ai ?? "-" }) }}
                </p>
            </details>
        </template>
    </div>
</template>
