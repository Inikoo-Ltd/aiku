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
import { ctrans } from "@/Composables/useTrans"
import { capitalize } from "@/Composables/capitalize"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { routeType } from "@/types/route"
import { PageHeadingTypes } from "@/types/PageHeading"

type Component = { key?: string, group?: string, pillar?: string, weight?: number, weight_used?: number, score?: number, value?: number, benchmark_median?: number, points_lost: number, pages?: number, share?: number }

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

type TopKeyword = { keyword: string, position: number, search_volume: number | null, estimated_traffic: number | null, url: string | null, intent: string | null, serp_features: string[] }

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    site: { id: number, domain: string, ownership: string, status: string, plan: string | null, country_code: string | null, competitors: string[] }
    audits: { id: number, date: string, cost: number | null }[]
    audit: { id: number, date: string, formula_version: string | null, figures: { site: DomainFigures, competitors: DomainFigures[], top_keywords?: TopKeyword[], top_pages?: { url: string, keywords: number, estimated_traffic: number }[] } | null, scores: Record<string, Score> } | null
    comparison: { previous_audit_id: number, previous_date: string | null, formula_changed: boolean, figures: Record<string, { current: number | null, previous: number | null, change: number | null }> } | null
    routes: { self: routeType, portfolio: routeType, pdf: routeType | null }
}>()

const locale = useLocaleStore()

const SCORES = [
    { key: "site_health", label: ctrans("Site Health"), source: ctrans("Aiku crawler") },
    { key: "visibility", label: ctrans("Visibility"), source: ctrans("DataForSEO Labs and AI mentions, tracked keywords") },
    { key: "authority_rating", label: ctrans("Authority Rating"), source: ctrans("DataForSEO Backlinks") },
]

const FIGURES: Record<string, string> = {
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
}

const COMPONENT_LABELS: Record<string, string> = {
    O1: ctrans("Non-brand traffic"),
    O2: ctrans("Keywords in the top 10"),
    O3: ctrans("Share of voice, tracked keywords"),
    A1: ctrans("AI mentions"),
    A2: ctrans("AI Overview share"),
    link_power: ctrans("Link power"),
    link_health: ctrans("Link health"),
    crawl: ctrans("Audit crawl"),
}

const REASONS: Record<string, string> = {
    too_few_pages: ctrans("Not shown: fewer than 50 pages were crawled."),
    no_audit_crawl: ctrans("Not shown yet: the site has not been crawled. An audit of an external site starts its crawl, which takes a while."),
    blocked_by_site: ctrans("Blocked by site: it refused our crawler (401/403 or a firewall). We don't try again as a browser."),
    blocked: ctrans("Blocked: the site kept answering 429 or 503, so the crawl stopped."),
    blocked_by_robots: ctrans("Not shown: robots.txt does not let our crawler open any page."),
}

const GATES: Record<string, string> = {
    homepage_blocked_by_robots: ctrans("robots.txt blocks the homepage"),
    homepage_unavailable: ctrans("The homepage does not answer 200 or is not indexable"),
    error_urls: ctrans("A fifth or more of the crawled URLs fail"),
    homepage_not_https: ctrans("The homepage is not served over HTTPS"),
}

const auditOptions = computed(() => props.audits.map((audit) => ({ value: audit.id, label: useFormatTime(audit.date) + (audit.cost !== null ? ` · $${locale.number(audit.cost)}` : "") })))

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

const SUMMARY_HINTS: Record<string, string> = {
    estimated_traffic: ctrans("Monthly visits from Google, estimated from positions and search volume"),
    traffic_value: ctrans("What the estimated traffic would cost in Google Ads"),
    paid_traffic: ctrans("Monthly visits from Google Ads"),
}

type PageSpeed = { date: string, url: string, score: number | null, field_scope: string | null, lcp_ms: number | null, inp_ms: number | null, cls: number | null, lab_lcp_ms: number | null, lab_cls: number | null, lab_tbt_ms: number | null }

const performance = computed(() => (props.audit?.figures as { performance?: Record<string, PageSpeed | null> } | null)?.performance ?? null)

// Google's thresholds: good up to the first value, poor above the second
const rate = (value: number | null, good: number, poor: number) => value === null ? "text-gray-400" : value <= good ? "text-green-700" : value <= poor ? "text-amber-700" : "text-red-700"

const vitals = (speed: PageSpeed) => {
    const field = speed.field_scope !== null
    const lcp = field ? speed.lcp_ms : speed.lab_lcp_ms
    const cls = field ? speed.cls : speed.lab_cls

    return [
        { label: "LCP", value: lcp === null ? "-" : `${locale.number(Math.round(lcp / 100) / 10)} s`, class: rate(lcp, 2500, 4000) },
        { label: "INP", value: field && speed.inp_ms !== null ? `${locale.number(speed.inp_ms)} ms` : "-", class: rate(field ? speed.inp_ms : null, 200, 500) },
        { label: "CLS", value: cls === null ? "-" : locale.number(cls), class: rate(cls, 0.1, 0.25) },
    ]
}

type DomainProfile = { technologies: Record<string, Record<string, string[]>> | null, technologies_date: string | null, whois_included?: boolean, registrar: string | null, registered_at: string | null, expires_at: string | null, whois_date: string | null }

const profile = computed(() => (props.audit?.figures as { profile?: DomainProfile | null } | null)?.profile ?? null)

// "web_development" > "javascript_frameworks": ["React"] becomes one row per kind of technology
const technologies = computed(() => Object.values(profile.value?.technologies ?? {})
    .flatMap((kinds) => Object.entries(kinds).map(([kind, names]) => ({ kind: kind.replaceAll("_", " "), names: names.join(", ") }))))

const positions = computed(() => {
    const counts = props.audit?.figures?.site.positions as Record<string, number> | null | undefined
    if (!counts) {
        return []
    }
    const max = Math.max(...Object.values(counts), 1)

    return Object.entries(counts).map(([range, count]) => ({ label: range.replace("_", "–"), count, width: `${(count / max) * 100}%` }))
})

const topKeywords = computed(() => (props.audit?.figures?.top_keywords ?? []).filter((keyword) => !topTenOnly.value || keyword.position <= 10))

const numericPt = { columnHeaderContent: { class: "justify-end" }, bodyCell: { class: "!text-right tabular-nums" } }

const componentLabel = (component: Component) => component.group ? ctrans(component.group.replaceAll("_", " ")) : (COMPONENT_LABELS[component.key ?? ""] ?? component.key)
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <div class="space-y-4 px-4 py-4">
        <section class="flex flex-wrap items-center gap-3 text-sm" :aria-label="ctrans('Snapshots')">
            <span class="text-gray-500">
                <span class="capitalize">{{ ctrans(site.ownership) }}</span>
                <span v-if="site.plan" class="capitalize"> · {{ ctrans(site.plan) }}</span>
                <span v-if="site.country_code"> · {{ site.country_code }}</span>
                <span> · {{ ctrans(":count competitors", { count: site.competitors.length }) }}</span>
            </span>
            <template v-if="audit">
                <label class="ml-auto flex items-center gap-2">
                    <span class="text-xs text-gray-500">{{ ctrans("Audit") }}</span>
                    <Select :modelValue="audit.id" :options="auditOptions" optionLabel="label" optionValue="value" class="h-10 w-56 items-center" @update:modelValue="(id: number) => pick(id)" />
                </label>
                <label v-if="audits.length > 1" class="flex items-center gap-2">
                    <span class="text-xs text-gray-500">{{ ctrans("Compared with") }}</span>
                    <Select :modelValue="comparison?.previous_audit_id ?? null" :options="auditOptions.filter((option) => option.value !== audit!.id)" optionLabel="label" optionValue="value" class="h-10 w-56 items-center" @update:modelValue="(id: number) => pick(audit!.id, id)" />
                </label>
                <a v-if="routes.pdf" :href="route(routes.pdf.name, routes.pdf.parameters)" target="_blank" rel="noopener" class="primaryLink text-sm">{{ ctrans("Export PDF") }}</a>
            </template>
        </section>

        <p v-if="comparison?.formula_changed" role="alert" class="rounded-lg bg-amber-50 px-4 py-2 text-sm text-amber-800">
            {{ ctrans("The two audits were scored with different formula versions, so their scores are not directly comparable.") }}
        </p>

        <section v-if="!audit" class="rounded-xl bg-white px-5 py-8 text-center text-sm text-gray-500 ring-1 ring-gray-200">
            {{ ctrans("No completed audit yet.") }}
            <Link :href="route(routes.portfolio.name, routes.portfolio.parameters)" class="primaryLink">{{ ctrans("Run one from the list of SEO sites.") }}</Link>
        </section>

        <template v-else>
            <section class="grid gap-4 lg:grid-cols-3" :aria-label="ctrans('Scores')">
                <article v-for="meta in SCORES" :key="meta.key" class="rounded-xl bg-white p-5 ring-1 ring-gray-200">
                    <template v-if="audit.scores[meta.key]">
                        <header class="flex items-baseline justify-between">
                            <h2 class="text-sm font-semibold text-gray-700">{{ meta.label }}</h2>
                            <span class="text-xs text-gray-400">{{ meta.source }}</span>
                        </header>

                        <p v-if="audit.scores[meta.key].gate" class="mt-2 rounded bg-red-50 px-2 py-1 text-xs text-red-700">{{ GATES[audit.scores[meta.key].gate!] ?? audit.scores[meta.key].gate }}</p>

                        <div v-if="audit.scores[meta.key].score !== null" class="mt-2 flex items-baseline gap-2">
                            <span class="text-4xl font-semibold tabular-nums" :class="bandClass(audit.scores[meta.key].band)">{{ Math.round(audit.scores[meta.key].score!) }}</span>
                            <span class="capitalize" :class="bandClass(audit.scores[meta.key].band)">{{ ctrans(audit.scores[meta.key].band ?? "") }}</span>
                            <span v-if="audit.scores[meta.key].margin" class="text-xs text-gray-500">± {{ number(audit.scores[meta.key].margin) }}</span>
                            <span v-if="change(audit.scores[meta.key].score, audit.scores[meta.key].previous_score)" class="text-sm" :class="change(audit.scores[meta.key].score, audit.scores[meta.key].previous_score)!.class">{{ change(audit.scores[meta.key].score, audit.scores[meta.key].previous_score)!.text }}</span>
                        </div>
                        <p v-else class="mt-2 text-sm text-gray-500">
                            {{ REASONS[audit.scores[meta.key].details?.reason ?? ""] ?? ctrans("Not available for this audit.") }}
                        </p>

                        <p v-if="audit.scores[meta.key].details?.sub_scores" class="mt-1 text-xs text-gray-500">
                            {{ ctrans("Technical :technical · On-page :on_page", { technical: number(audit.scores[meta.key].details!.sub_scores.technical), on_page: number(audit.scores[meta.key].details!.sub_scores.on_page) }) }}
                        </p>
                        <p v-if="audit.scores[meta.key].benchmark" class="mt-1 text-xs text-gray-500">
                            {{ audit.scores[meta.key].benchmark!.type === "competitors" ? ctrans("Against :count competitors", { count: audit.scores[meta.key].benchmark!.domains }) : audit.scores[meta.key].benchmark!.type === "country" ? ctrans("Against :count sites of the same country", { count: audit.scores[meta.key].benchmark!.domains }) : ctrans("No benchmark: fewer than 3 domains to compare with") }}
                        </p>
                        <p v-if="audit.scores[meta.key].missing.length" class="mt-1 text-xs text-amber-700">
                            {{ ctrans("Not available: :parts", { parts: audit.scores[meta.key].missing.map((key) => COMPONENT_LABELS[key] ?? key).join(", ") }) }}
                        </p>

                        <template v-if="topLost(audit.scores[meta.key]).length">
                            <h3 class="mt-4 text-xs font-semibold uppercase text-gray-500">{{ ctrans("Most points lost") }}</h3>
                            <ul class="mt-1 divide-y divide-gray-100 text-sm">
                                <li v-for="component in topLost(audit.scores[meta.key])" :key="component.key ?? component.group" class="flex justify-between gap-2 py-1">
                                    <span class="capitalize">
                                        {{ componentLabel(component) }}
                                        <span v-if="component.pages" class="text-xs text-gray-500">· {{ ctrans(":count pages", { count: component.pages }) }}</span>
                                        <span v-else-if="component.value !== undefined" class="text-xs text-gray-500">· {{ number(component.value) }}<template v-if="component.benchmark_median !== undefined"> / {{ ctrans("median") }} {{ number(component.benchmark_median) }}</template></span>
                                    </span>
                                    <span class="tabular-nums text-red-700">−{{ number(component.points_lost) }}</span>
                                </li>
                            </ul>
                        </template>

                        <Link v-if="audit.scores[meta.key].issues_route" :href="route(audit.scores[meta.key].issues_route!.name, audit.scores[meta.key].issues_route!.parameters)" class="primaryLink mt-3 inline-block text-xs">{{ ctrans("See the issues of the audit crawl") }}</Link>
                    </template>
                </article>
            </section>

            <section v-if="audit.figures" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" :aria-label="ctrans('Summary')">
                <article v-for="key in SUMMARY" :key="key" class="rounded-xl bg-white p-4 ring-1 ring-gray-200">
                    <h2 class="text-xs text-gray-500" v-tooltip="SUMMARY_HINTS[key]">{{ FIGURES[key] }}</h2>
                    <p class="mt-1 flex items-baseline gap-2">
                        <span class="text-2xl font-semibold tabular-nums">{{ key.endsWith("value") ? "$" : "" }}{{ number(audit.figures.site[key]) }}</span>
                        <span v-if="comparison && change(comparison.figures[key]?.current ?? null, comparison.figures[key]?.previous ?? null)" class="text-sm" :class="change(comparison.figures[key]?.current ?? null, comparison.figures[key]?.previous ?? null)!.class">{{ change(comparison.figures[key]?.current ?? null, comparison.figures[key]?.previous ?? null)!.text }}</span>
                    </p>
                </article>
            </section>

            <section v-if="performance && (performance.mobile || performance.desktop)" class="rounded-xl bg-white p-5 ring-1 ring-gray-200" :aria-label="ctrans('Performance')">
                <h2 class="text-sm font-semibold text-gray-700">{{ ctrans("Performance of the home page") }}</h2>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <article v-for="device in ['mobile', 'desktop']" :key="device">
                        <h3 class="text-xs uppercase text-gray-500">{{ device === "mobile" ? ctrans("Mobile") : ctrans("Desktop") }}</h3>
                        <template v-if="performance[device]">
                            <p class="mt-1 flex items-baseline gap-2">
                                <span class="text-3xl font-semibold tabular-nums" :class="performance[device]!.score === null ? 'text-gray-400' : performance[device]!.score! >= 90 ? 'text-green-700' : performance[device]!.score! >= 50 ? 'text-amber-700' : 'text-red-700'">{{ performance[device]!.score ?? "-" }}</span>
                                <span class="text-xs text-gray-500">{{ ctrans("PageSpeed score") }}</span>
                            </p>
                            <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">
                                <div v-for="vital in vitals(performance[device]!)" :key="vital.label">
                                    <dt class="text-xs text-gray-500">{{ vital.label }}</dt>
                                    <dd class="tabular-nums font-medium" :class="vital.class">{{ vital.value }}</dd>
                                </div>
                            </dl>
                            <p class="mt-2 text-xs text-gray-500">
                                {{ performance[device]!.field_scope === "page" ? ctrans("Core Web Vitals of real Chrome users of this page, last 28 days.") : performance[device]!.field_scope === "origin" ? ctrans("Core Web Vitals of real Chrome users of the whole site, last 28 days.") : ctrans("Chrome has too few real users here: lab measures, no INP.") }}
                            </p>
                        </template>
                        <p v-else class="mt-1 text-sm text-gray-500">{{ ctrans("Not measured in this audit.") }}</p>
                    </article>
                </div>
                <p class="mt-3 text-xs text-gray-500">{{ ctrans("Source: Google PageSpeed Insights, :date.", { date: performance.mobile?.date ?? performance.desktop?.date ?? "-" }) }}</p>
            </section>

            <section v-if="profile" class="grid gap-4 rounded-xl bg-white p-5 ring-1 ring-gray-200 md:grid-cols-3" :aria-label="ctrans('Domain')">
                <div>
                    <h2 class="text-sm font-semibold text-gray-700">{{ ctrans("Domain") }}</h2>
                    <p v-if="profile.whois_included === false" class="mt-2 text-sm text-gray-500">{{ ctrans("WHOIS is included in the Paid plan.") }}</p>
                    <dl v-else class="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                        <dt class="text-gray-500">{{ ctrans("Registrar") }}</dt>
                        <dd>{{ profile.registrar ?? "-" }}</dd>
                        <dt class="text-gray-500">{{ ctrans("Registered") }}</dt>
                        <dd>{{ profile.registered_at ? useFormatTime(profile.registered_at) : "-" }}</dd>
                        <dt class="text-gray-500">{{ ctrans("Expires") }}</dt>
                        <dd>{{ profile.expires_at ? useFormatTime(profile.expires_at) : "-" }}</dd>
                    </dl>
                    <p v-if="profile.whois_included !== false" class="mt-2 text-xs text-gray-500">{{ ctrans("WHOIS from DataForSEO, :date.", { date: profile.whois_date ?? "-" }) }}</p>
                </div>
                <div class="md:col-span-2">
                    <h2 class="text-sm font-semibold text-gray-700">{{ ctrans("Technologies") }}</h2>
                    <dl v-if="technologies.length" class="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                        <template v-for="row in technologies" :key="row.kind">
                            <dt class="capitalize text-gray-500">{{ row.kind }}</dt>
                            <dd>{{ row.names }}</dd>
                        </template>
                    </dl>
                    <p v-else class="mt-2 text-sm text-gray-500">{{ ctrans("DataForSEO has not detected the technologies of this site.") }}</p>
                    <p class="mt-2 text-xs text-gray-500">{{ ctrans("Source: DataForSEO Domain Analytics, :date.", { date: profile.technologies_date ?? "-" }) }}</p>
                </div>
            </section>

            <section v-if="positions.length" class="rounded-xl bg-white p-5 ring-1 ring-gray-200" :aria-label="ctrans('Organic positions')">
                <h2 class="text-sm font-semibold text-gray-700">{{ ctrans("Organic positions") }}</h2>
                <ul class="mt-3 grid gap-1 text-xs">
                    <li v-for="row in positions" :key="row.label" class="grid grid-cols-[4rem_1fr_4rem] items-center gap-2">
                        <span class="text-gray-500">{{ row.label }}</span>
                        <span class="h-3 rounded bg-gray-100"><span class="block h-3 rounded bg-indigo-400" :style="{ width: row.width }" /></span>
                        <span class="text-right tabular-nums">{{ number(row.count) }}</span>
                    </li>
                </ul>
                <p class="mt-3 text-xs text-gray-500">
                    {{ ctrans("Since the previous DataForSEO update: :new new, :up up, :down down, :lost lost.", { new: number(audit.figures.site.new_keywords), up: number(audit.figures.site.up_keywords), down: number(audit.figures.site.down_keywords), lost: number(audit.figures.site.lost_keywords) }) }}
                </p>
            </section>

            <section v-if="audit.figures" class="rounded-xl bg-white ring-1 ring-gray-200" :aria-label="ctrans('Figures')">
                <table class="w-full text-sm">
                    <thead class="text-xs text-gray-500">
                        <tr>
                            <th class="px-5 py-2 text-left font-normal">{{ ctrans("Figure") }}</th>
                            <th class="px-5 py-2 text-right font-normal">{{ useFormatTime(audit.date) }}</th>
                            <th v-if="comparison" class="px-5 py-2 text-right font-normal">{{ comparison.previous_date ? useFormatTime(comparison.previous_date) : ctrans("Previous") }}</th>
                            <th v-if="comparison" class="px-5 py-2 text-right font-normal">{{ ctrans("Change") }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="(label, key) in FIGURES" :key="key">
                            <td class="px-5 py-1.5">{{ label }}</td>
                            <td class="px-5 py-1.5 text-right tabular-nums">{{ number(audit.figures.site[key]) }}</td>
                            <td v-if="comparison" class="px-5 py-1.5 text-right tabular-nums text-gray-500">{{ number(comparison.figures[key]?.previous) }}</td>
                            <td v-if="comparison" class="px-5 py-1.5 text-right tabular-nums" :class="change(comparison.figures[key]?.current ?? null, comparison.figures[key]?.previous ?? null)?.class">{{ change(comparison.figures[key]?.current ?? null, comparison.figures[key]?.previous ?? null)?.text ?? "" }}</td>
                        </tr>
                    </tbody>
                </table>
                <p class="border-t border-gray-100 px-5 py-2 text-xs text-gray-500">
                    {{ ctrans("Source: DataForSEO. Keywords from :overview, backlinks from :backlinks, AI mentions from :ai. Figures differ from Semrush, which uses other data.", { overview: audit.figures.site.data_dates?.overview ?? "-", backlinks: audit.figures.site.data_dates?.backlinks ?? "-", ai: audit.figures.site.data_dates?.ai ?? "-" }) }}
                </p>
            </section>

            <section v-if="audit.figures?.top_keywords?.length" class="grid gap-4 xl:grid-cols-3">
                <article class="rounded-xl bg-white ring-1 ring-gray-200 xl:col-span-2" :aria-label="ctrans('Top keywords')">
                    <header class="flex items-center justify-between px-5 pt-4">
                        <h2 class="text-sm font-semibold text-gray-700">{{ ctrans("Top organic keywords") }}</h2>
                        <label class="flex items-center gap-2 text-xs text-gray-500">
                            <ToggleSwitch v-model="topTenOnly" />
                            {{ ctrans("Top 10 only") }}
                        </label>
                    </header>
                    <DataTable :value="topKeywords" dataKey="keyword" sortField="estimated_traffic" :sortOrder="-1" removableSort size="small" class="mt-2 text-sm" paginator :rows="20">
                        <Column field="keyword" :header="ctrans('Keyword')" sortable>
                            <template #body="{ data: row }">
                                {{ row.keyword }}
                                <span v-if="row.serp_features.includes('ai_overview')" class="ml-1 rounded bg-indigo-50 px-1 text-xs text-indigo-700" v-tooltip="ctrans('The results page shows an AI Overview')">AI</span>
                                <a v-if="row.url" :href="row.url" target="_blank" rel="noopener" class="block truncate text-xs text-gray-500">{{ row.url }}</a>
                            </template>
                        </Column>
                        <Column field="position" :header="ctrans('Position')" sortable :pt="numericPt" />
                        <Column field="search_volume" :header="ctrans('Volume')" sortable :pt="numericPt">
                            <template #body="{ data: row }">{{ number(row.search_volume) }}</template>
                        </Column>
                        <Column field="estimated_traffic" :header="ctrans('Est. traffic')" sortable :pt="numericPt">
                            <template #body="{ data: row }">{{ number(row.estimated_traffic) }}</template>
                        </Column>
                    </DataTable>
                </article>
                <article v-if="audit.figures.top_pages?.length" class="rounded-xl bg-white ring-1 ring-gray-200" :aria-label="ctrans('Top pages')">
                    <h2 class="px-5 pt-4 text-sm font-semibold text-gray-700">{{ ctrans("Top pages") }}</h2>
                    <ul class="mt-2 divide-y divide-gray-100 text-sm">
                        <li v-for="page in audit.figures.top_pages" :key="page.url" class="flex justify-between gap-3 px-5 py-1.5">
                            <a :href="page.url" target="_blank" rel="noopener" class="truncate text-gray-700 hover:underline">{{ page.url.replace(/^https?:\/\/(www\.)?/, "") }}</a>
                            <span class="shrink-0 tabular-nums text-gray-500">{{ number(page.estimated_traffic) }} · {{ ctrans(":count kw", { count: page.keywords }) }}</span>
                        </li>
                    </ul>
                    <p class="px-5 py-2 text-xs text-gray-500">{{ ctrans("Estimated traffic of the stored keywords landing on each page; source: DataForSEO Labs.") }}</p>
                </article>
            </section>

            <section v-if="audit.figures?.competitors?.length" class="rounded-xl bg-white ring-1 ring-gray-200" :aria-label="ctrans('Competitors')">
                <h2 class="px-5 pt-4 text-sm font-semibold text-gray-700">{{ ctrans("Competitors") }}</h2>
                <table class="mt-2 w-full text-sm">
                    <thead class="text-xs text-gray-500">
                        <tr>
                            <th class="px-5 py-2 text-left font-normal">{{ ctrans("Domain") }}</th>
                            <th class="px-5 py-2 text-right font-normal">{{ FIGURES.keywords }}</th>
                            <th class="px-5 py-2 text-right font-normal">{{ FIGURES.estimated_traffic }}</th>
                            <th class="px-5 py-2 text-right font-normal">{{ FIGURES.top_10 }}</th>
                            <th class="px-5 py-2 text-right font-normal">{{ FIGURES.referring_main_domains }}</th>
                            <th class="px-5 py-2 text-right font-normal">{{ FIGURES.ai_mentions }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr class="font-semibold">
                            <td class="px-5 py-1.5">{{ audit.figures.site.domain }}</td>
                            <td class="px-5 py-1.5 text-right tabular-nums">{{ number(audit.figures.site.keywords) }}</td>
                            <td class="px-5 py-1.5 text-right tabular-nums">{{ number(audit.figures.site.estimated_traffic) }}</td>
                            <td class="px-5 py-1.5 text-right tabular-nums">{{ number(audit.figures.site.top_10) }}</td>
                            <td class="px-5 py-1.5 text-right tabular-nums">{{ number(audit.figures.site.referring_main_domains) }}</td>
                            <td class="px-5 py-1.5 text-right tabular-nums">{{ number(audit.figures.site.ai_mentions) }}</td>
                        </tr>
                        <tr v-for="competitor in audit.figures.competitors" :key="competitor.domain">
                            <td class="px-5 py-1.5">{{ competitor.domain }}</td>
                            <td class="px-5 py-1.5 text-right tabular-nums">{{ number(competitor.keywords) }}</td>
                            <td class="px-5 py-1.5 text-right tabular-nums">{{ number(competitor.estimated_traffic) }}</td>
                            <td class="px-5 py-1.5 text-right tabular-nums">{{ number(competitor.top_10) }}</td>
                            <td class="px-5 py-1.5 text-right tabular-nums">{{ number(competitor.referring_main_domains) }}</td>
                            <td class="px-5 py-1.5 text-right tabular-nums">{{ number(competitor.ai_mentions) }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </template>
    </div>
</template>
