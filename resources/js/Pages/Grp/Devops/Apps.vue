<script setup lang="ts">
import { computed, reactive, ref } from "vue"
import { Head, router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import Select from "@/Components/Pure/Select.vue"
import IconField from "@/Components/Pure/IconField.vue"
import InputIcon from "@/Components/Pure/InputIcon.vue"
import InputText from "@/Components/Pure/InputText.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import { PageHeadingTypes } from "@/types/PageHeading"
import { faMobile, faDesktop, faCodeCommit, faRocket, faCodeBranch, faSearch, faInfoCircle, faCheckCircle, faExclamationTriangle, faChevronRight } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { dateLocale } from "@/Composables/dateLocale"

library.add(faMobile, faDesktop, faCodeCommit, faRocket, faCodeBranch, faSearch, faInfoCircle, faCheckCircle, faExclamationTriangle, faChevronRight)

type Build = { status: string, conclusion: string | null, title: string | null, branch: string | null, url: string | null, run_number: number | null, at: string | null }
type Change = { message: string, author: string | null, url: string | null, sha: string, at: string | null }
type WhatsNew = { version: string, date: string, title: string, sections: { heading: string, items: { lead?: string | null, text?: string | null }[] }[] }
type VersionChoice = { version: string, built_at: string | null, whats_new: WhatsNew | null }
type VersionStatus = "latest" | "outdated" | "blocked" | "unknown"
type DeviceRow = { user_id?: number | null, user: string, device: string | null, os: string | null, version: string | null, version_status: VersionStatus, ip: string | null, first_seen_at: string, last_seen_at: string }
type Userbase = {
    people: number
    people_this_week: number
    devices: number
    on_latest: number
    versions: { version: string | null, people: number, status: VersionStatus }[]
    list: DeviceRow[]
}
type Platform = {
    key: "android" | "ios" | "windows" | "macos" | "linux"
    label: string
    folder: string | null
    folder_url: string | null
    availability: "released" | "not_released" | "not_started" | "retired"
    live_version: string | null
    released_at: string | null
    minimum_version: string | null
    file: string | null
    distribution: string
    identifier: string | null
    minimum_system: string | null
    last_change: Change | null
    userbase: Userbase
}
type StaffApp = {
    key: "pika" | "hiru" | "verba_mobile" | "verba_desktop"
    label: string
    description: string
    kind: "mobile" | "desktop"
    status: "live" | "in_development"
    has_build_workflow: boolean
    build: Build | null
    live_version: string | null
    released_at: string | null
    minimum_version: string | null
    lowest_version: string | null
    version_choices: VersionChoice[]
    whats_new: WhatsNew | null
    last_change: Change | null
    folder_url: string | null
    platforms: Platform[]
}

const props = defineProps<{ title: string; pageHead: PageHeadingTypes; apps: { mobile: StaffApp[], desktop: StaffApp[] } }>()

const kind = ref<"mobile" | "desktop">("mobile")
const peopleOf = (apps: StaffApp[]) => apps.reduce((sum, app) => sum + app.platforms.reduce((count, platform) => count + platform.userbase.people, 0), 0)
const kindOptions = computed(() => [
    { label: ctrans("Mobile"), value: "mobile" as const, icon: faMobile, count: peopleOf(props.apps.mobile) },
    { label: ctrans("Desktop"), value: "desktop" as const, icon: faDesktop, count: peopleOf(props.apps.desktop) },
])
const shownApps = computed(() => props.apps[kind.value])

const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)]"
const minimumFor = ref<StaffApp | null>(null)
const chosenVersion = ref<string | null>(null)
const isConfirming = ref(false)
const isSavingMinimum = ref(false)
const minimumError = ref("")

const isMinimumDialogOpen = computed({
    get: () => minimumFor.value !== null,
    set: (isOpen: boolean) => {
        if (!isOpen && !isSavingMinimum.value) minimumFor.value = null
    },
})

const versionOptions = computed(() => {
    const app = minimumFor.value
    if (!app) return []
    const choices = (app.version_choices ?? []).map((choice) => ({
        value: choice.version,
        label: choice.version === app.live_version ? ctrans(":version (live)", { version: choice.version }) : choice.version,
        title: choice.whats_new?.title ?? null,
    }))
    const lowest = app.lowest_version
    if (lowest && !choices.some((choice) => choice.value === lowest)) {
        choices.push({ value: lowest, label: ctrans("Every version (no update required)"), title: null })
    }
    return choices
})

const chosenChoice = computed(() => minimumFor.value?.version_choices?.find((choice) => choice.version === chosenVersion.value) ?? null)
const isNoRequirement = computed(() => !!chosenVersion.value && chosenVersion.value === minimumFor.value?.lowest_version && !chosenChoice.value)
const isUnchanged = computed(() => chosenVersion.value === minimumFor.value?.minimum_version)

const openMinimumDialog = (app: StaffApp) => {
    minimumFor.value = app
    chosenVersion.value = app.minimum_version
    isConfirming.value = false
    minimumError.value = ""
}

const applyMinimum = () => {
    if (!chosenVersion.value) return
    isSavingMinimum.value = true
    minimumError.value = ""
    router.patch(route("grp.devops.apps.verba_desktop.minimum_version"), { version: chosenVersion.value }, {
        preserveScroll: true,
        onSuccess: () => { minimumFor.value = null },
        onError: (errors) => {
            minimumError.value = errors.version ?? ctrans("Could not save the oldest version allowed")
            isConfirming.value = false
        },
        onFinish: () => { isSavingMinimum.value = false },
    })
}

const FIRST_DESKTOP_VERSION_SENT = "0.2.14"

const appIcon = (app: StaffApp) => (app.kind === "desktop" ? faDesktop : faMobile)

const statusOf = (app: StaffApp) => app.status === "live"
    ? { label: ctrans("Live"), classes: "bg-emerald-50 text-emerald-700" }
    : { label: ctrans("In development"), classes: "bg-amber-50 text-amber-800" }

const availabilityOf = (platform: Platform) => ({
    released: { label: ctrans("Released"), classes: "bg-emerald-50 text-emerald-700" },
    not_released: { label: ctrans("In development"), classes: "bg-amber-50 text-amber-800" },
    not_started: { label: ctrans("Not started"), classes: "bg-gray-100 text-gray-600" },
    retired: { label: ctrans("Retired"), classes: "bg-gray-100 text-gray-600" },
}[platform.availability])

const versionLabel = (app: StaffApp, version: string | null) => version ?? (app.kind === "desktop" ? ctrans("Before :version", { version: FIRST_DESKTOP_VERSION_SENT }) : ctrans("Unknown"))

const versionBadge = (app: StaffApp, status: VersionStatus) => ({
    latest: { label: ctrans("Up to date"), classes: "bg-emerald-50 text-emerald-700", bar: "bg-emerald-600" },
    outdated: { label: ctrans("Needs update"), classes: "bg-amber-50 text-amber-800", bar: "bg-amber-500" },
    blocked: { label: ctrans("Must update"), classes: "bg-red-50 text-red-700", bar: "bg-red-500" },
    unknown: app.kind === "desktop"
        ? { label: ctrans("Needs update"), classes: "bg-amber-50 text-amber-800", bar: "bg-amber-500" }
        : { label: ctrans("Unknown"), classes: "bg-gray-100 text-gray-600", bar: "bg-gray-400" },
}[status])

const outcome = (build: Build | null) => {
    if (!build) return { label: ctrans("No builds yet"), dot: "bg-gray-300", text: "text-gray-500" }
    if (build.conclusion === "success") return { label: ctrans("Passed"), dot: "bg-emerald-500", text: "text-emerald-700" }
    if (build.conclusion === "failure" || build.conclusion === "timed_out") return { label: ctrans("Failed"), dot: "bg-red-500", text: "text-red-700" }
    if (build.conclusion === "cancelled" || build.conclusion === "skipped") return { label: ctrans("Cancelled"), dot: "bg-gray-400", text: "text-gray-600" }
    if (["queued", "waiting", "requested", "pending"].includes(build.status)) return { label: ctrans("Queued"), dot: "bg-amber-400", text: "text-amber-700" }
    return { label: ctrans("Building"), dot: "bg-sky-500 animate-pulse", text: "text-sky-700" }
}

const ago = (iso: string | null) => {
    if (!iso) return ""
    const diff = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 1000))
    if (diff < 60) return ctrans("just now")
    if (diff < 3600) return ctrans(":count min ago", { count: String(Math.floor(diff / 60)) })
    if (diff < 86400) return ctrans(":count h ago", { count: String(Math.floor(diff / 3600)) })
    return ctrans(":count d ago", { count: String(Math.floor(diff / 86400)) })
}

const shortDate = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(dateLocale(), { day: "numeric", month: "short", year: "numeric" }) : "")

const totalsOf = (app: StaffApp) => app.platforms.reduce(
    (sum, platform) => ({
        people: sum.people + platform.userbase.people,
        week: sum.week + platform.userbase.people_this_week,
        devices: sum.devices + platform.userbase.devices,
        onLatest: sum.onLatest + platform.userbase.on_latest,
    }),
    { people: 0, week: 0, devices: 0, onLatest: 0 },
)

const versionsOf = (app: StaffApp) => {
    const merged = new Map<string, { version: string | null, status: VersionStatus, people: number }>()
    for (const platform of app.platforms) {
        for (const row of platform.userbase.versions) {
            const key = row.version ?? ""
            const known = merged.get(key)
            merged.set(key, { version: row.version, status: row.status, people: (known?.people ?? 0) + row.people })
        }
    }
    return [...merged.values()].sort((one, other) => other.people - one.people)
}

const usedPlatforms = (app: StaffApp) => app.platforms.filter((platform) => platform.userbase.people > 0).map((platform) => platform.label)

const notStartedEverywhere = (app: StaffApp) => app.platforms.every((platform) => platform.availability === "not_started")

const noticeOf = (app: StaffApp) => {
    const totals = totalsOf(app)
    if (app.status !== "live") {
        return {
            tone: "gray" as const,
            title: ctrans(":app is not released yet.", { app: app.label }),
            text: notStartedEverywhere(app)
                ? ctrans("Work has not started on any platform yet.")
                : ctrans("Only the team tests it. People and versions show here once a release is out."),
        }
    }
    if (!totals.people) {
        return { tone: "gray" as const, title: ctrans("Nobody has used :app in the last 30 days.", { app: app.label }), text: "" }
    }
    const behind = totals.people - totals.onLatest
    if (!behind) {
        return { tone: "green" as const, title: app.live_version ? ctrans("Everyone is on the latest version, :version.", { version: app.live_version }) : ctrans("Everyone is up to date."), text: "" }
    }
    const unknown = versionsOf(app).filter((row) => row.status === "unknown").reduce((sum, row) => sum + row.people, 0)
    const parts = []
    if (app.kind === "desktop" && unknown) {
        parts.push(ctrans("Builds before :version do not send their version to aiku, so the exact number is not known.", { version: FIRST_DESKTOP_VERSION_SENT }))
    }
    if (app.live_version) {
        parts.push(ctrans("They get the latest version on their next start. To make them update now, set the oldest version allowed to :version.", { version: app.live_version }))
    }
    const title = app.live_version
        ? ctrans(":count of :total people are on a version older than :version.", { count: String(behind), total: String(totals.people), version: app.live_version })
        : ctrans(":count of :total people are not on the latest version.", { count: String(behind), total: String(totals.people) })
    return { tone: "amber" as const, title, text: parts.join(" ") }
}

const noticeClasses = {
    gray: { box: "border-gray-100 bg-gray-50", title: "text-gray-800", text: "text-gray-600", icon: "text-gray-400" },
    green: { box: "border-emerald-100 bg-emerald-50", title: "text-emerald-900", text: "text-emerald-800", icon: "text-emerald-600" },
    amber: { box: "border-amber-200 bg-amber-50", title: "text-amber-900", text: "text-amber-800", icon: "text-amber-600" },
} as const

const shownSystem = reactive<Record<string, string>>({})
const searchFor = reactive<Record<string, string>>({})

const systemOptions = (app: StaffApp) => [
    { label: ctrans("All"), value: "all", count: app.platforms.reduce((sum, platform) => sum + platform.userbase.list.length, 0) },
    ...app.platforms.map((platform) => ({ label: platform.label, value: platform.key as string, count: platform.userbase.list.length })),
]

const rowsOf = (app: StaffApp) => {
    const system = shownSystem[app.key] ?? "all"
    const query = (searchFor[app.key] ?? "").trim().toLowerCase()
    return app.platforms
        .filter((platform) => system === "all" || platform.key === system)
        .flatMap((platform) => platform.userbase.list.map((row) => ({ ...row, platformLabel: platform.label })))
        .filter((row) => !query || row.user.toLowerCase().includes(query))
        .sort((one, other) => other.last_seen_at.localeCompare(one.last_seen_at))
}

const STALE_DAYS = 7

const openPeople = reactive<Record<string, boolean>>({})

const personRowsOf = (app: StaffApp) => {
    const isSearching = !!(searchFor[app.key] ?? "").trim()
    const people = new Map<string, ReturnType<typeof rowsOf>>()
    for (const row of rowsOf(app)) {
        const key = row.user_id ? `id:${row.user_id}` : `name:${row.user}`
        people.set(key, [...(people.get(key) ?? []), row])
    }
    return [...people.entries()].map(([key, rows]) => {
        const newest = rows[0]
        const openKey = `${app.key}:${key}`
        const staleBefore = Date.now() - STALE_DAYS * 86400 * 1000
        const olderVersions = [...new Set(rows.slice(1).map((row) => versionLabel(app, row.version)))].filter((version) => version !== versionLabel(app, newest.version))
        return {
            key,
            openKey,
            user: newest.user,
            newest,
            rows: rows.map((row, index) => ({ ...row, isInUse: index === 0, isOld: index > 0 && new Date(row.last_seen_at).getTime() < staleBefore })),
            hasSeveral: rows.length > 1,
            isOpen: rows.length > 1 && (isSearching || !!openPeople[openKey]),
            olderVersions,
            addresses: new Set(rows.map((row) => row.ip).filter(Boolean)).size,
            systems: [...new Set(rows.map((row) => row.platformLabel))].join(", "),
        }
    })
}

const severalOf = (app: StaffApp) => personRowsOf(app).filter((person) => person.hasSeveral)

const areAllOpen = (app: StaffApp) => severalOf(app).every((person) => openPeople[person.openKey])

const toggleAllPeople = (app: StaffApp) => {
    const open = !areAllOpen(app)
    severalOf(app).forEach((person) => (openPeople[person.openKey] = open))
}

const barWidth = (people: number, total: number) => `${total ? Math.max(4, Math.round((people / total) * 100)) : 0}%`
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <div class="space-y-5 p-4">
        <SegmentedToggle v-model="kind" :options="kindOptions" :ariaLabel="ctrans('Kind of app')" />

        <section v-for="app in shownApps" :key="app.key" class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <header class="flex flex-wrap items-start gap-x-4 gap-y-3 border-b border-gray-100 px-5 py-4">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-[var(--app-accent-soft)] text-lg text-[var(--app-accent)]">
                    <FontAwesomeIcon :icon="appIcon(app)" fixed-width aria-hidden="true" />
                </span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-base font-semibold text-gray-900">{{ app.label }}</h2>
                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="statusOf(app).classes">{{ statusOf(app).label }}</span>
                    </div>
                    <p class="mt-0.5 text-sm text-gray-600">
                        {{ app.description }}
                        <template v-if="app.live_version"> · {{ ctrans("Latest") }} <span class="font-mono text-gray-900">{{ app.live_version }}</span><template v-if="app.released_at">, {{ ctrans("released :date", { date: shortDate(app.released_at) }) }}</template></template>
                        <template v-if="app.platforms[0]?.identifier"> · <span class="font-mono text-xs">{{ app.platforms[0].identifier }}</span></template>
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a v-if="app.whats_new" :href="`#whats-new-${app.key}`" class="px-2 py-1.5 text-sm font-medium text-[var(--app-accent)] hover:text-[var(--app-accent-strong)] hover:underline">{{ ctrans("What's new in :version", { version: app.whats_new.version }) }}</a>
                    <button v-if="app.kind === 'desktop' && app.status === 'live'" type="button" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-900 hover:border-[var(--app-accent-muted)] hover:text-[var(--app-accent)]" @click="openMinimumDialog(app)">
                        {{ ctrans("Oldest version allowed: :version", { version: app.minimum_version ?? ctrans("none") }) }}
                    </button>
                </div>
            </header>

            <div class="flex gap-3 border-b px-5 py-3.5" :class="noticeClasses[noticeOf(app).tone].box">
                <FontAwesomeIcon :icon="noticeOf(app).tone === 'amber' ? faExclamationTriangle : noticeOf(app).tone === 'green' ? faCheckCircle : faInfoCircle" fixed-width class="mt-0.5 shrink-0" :class="noticeClasses[noticeOf(app).tone].icon" aria-hidden="true" />
                <p class="text-sm leading-relaxed">
                    <span class="font-semibold" :class="noticeClasses[noticeOf(app).tone].title">{{ noticeOf(app).title }}</span>
                    <span v-if="noticeOf(app).text" class="block" :class="noticeClasses[noticeOf(app).tone].text">{{ noticeOf(app).text }}</span>
                </p>
            </div>

            <div class="grid grid-cols-2 gap-3 px-5 pt-4 xl:grid-cols-4">
                <div class="rounded-lg border border-gray-100 px-4 py-3">
                    <p class="text-xs font-medium text-gray-500">{{ ctrans("People, last 30 days") }}</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums" :class="totalsOf(app).people ? 'text-gray-900' : 'text-gray-400'">{{ totalsOf(app).people }}</p>
                    <p class="text-xs text-gray-500">{{ usedPlatforms(app).length ? usedPlatforms(app).join(", ") : (app.status === "live" ? ctrans("Nobody yet") : ctrans("Not released")) }}</p>
                </div>
                <div class="rounded-lg border border-gray-100 px-4 py-3">
                    <p class="text-xs font-medium text-gray-500">{{ ctrans("People this week") }}</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums" :class="totalsOf(app).week ? 'text-gray-900' : 'text-gray-400'">{{ totalsOf(app).week }}</p>
                    <p class="text-xs text-gray-500">{{ ctrans("Seen in the last 7 days") }}</p>
                </div>
                <div class="rounded-lg border border-gray-100 px-4 py-3">
                    <p class="text-xs font-medium text-gray-500">{{ app.kind === "desktop" ? ctrans("Computers") : ctrans("Phones") }}</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums" :class="totalsOf(app).devices ? 'text-gray-900' : 'text-gray-400'">{{ totalsOf(app).devices }}</p>
                    <p class="text-xs text-gray-500">{{ ctrans("Used in the last 30 days") }}</p>
                </div>
                <div class="rounded-lg border border-gray-100 px-4 py-3">
                    <p class="text-xs font-medium text-gray-500">{{ ctrans("Up to date") }}</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums" :class="totalsOf(app).people ? 'text-gray-900' : 'text-gray-400'">
                        <template v-if="totalsOf(app).people">{{ totalsOf(app).onLatest }} <span class="text-sm font-medium text-gray-500">{{ ctrans("of :total · :percent%", { total: String(totalsOf(app).people), percent: String(Math.round((totalsOf(app).onLatest / totalsOf(app).people) * 100)) }) }}</span></template>
                        <template v-else>-</template>
                    </p>
                    <div v-if="totalsOf(app).people" class="mt-1.5 flex h-2 gap-0.5 overflow-hidden rounded-full" role="img" :aria-label="ctrans(':count of :total up to date', { count: String(totalsOf(app).onLatest), total: String(totalsOf(app).people) })">
                        <div class="bg-emerald-600" :style="{ flexGrow: totalsOf(app).onLatest }" />
                        <div class="bg-amber-500" :style="{ flexGrow: totalsOf(app).people - totalsOf(app).onLatest }" />
                    </div>
                    <p v-else class="text-xs text-gray-500">{{ app.status === "live" ? ctrans("Nobody yet") : ctrans("After the first release") }}</p>
                </div>
            </div>

            <div class="grid gap-5 px-5 py-5 lg:grid-cols-3">
                <div class="min-w-0">
                    <h3 class="text-sm font-semibold text-gray-900">{{ ctrans("Versions in use") }}</h3>
                    <div v-if="versionsOf(app).length" class="mt-2 space-y-2.5 rounded-lg border border-gray-100 px-4 py-3">
                        <div v-for="row in versionsOf(app)" :key="row.version ?? 'unknown'" class="grid grid-cols-[minmax(0,9rem)_1fr_auto] items-center gap-3 text-sm">
                            <span class="truncate"><span :class="row.version ? 'font-mono text-gray-900' : 'text-gray-900'">{{ versionLabel(app, row.version) }}</span> <span v-if="row.status === 'latest'" class="text-[11px] font-semibold text-emerald-700">{{ ctrans("Latest") }}</span></span>
                            <div class="h-2 rounded-full bg-gray-100"><div class="h-2 rounded-full" :class="versionBadge(app, row.status).bar" :style="{ width: barWidth(row.people, totalsOf(app).people) }" /></div>
                            <span class="whitespace-nowrap text-right tabular-nums text-gray-700">{{ row.people === 1 ? ctrans("1 person") : ctrans(":count people", { count: String(row.people) }) }}</span>
                        </div>
                    </div>
                    <p v-else class="mt-2 rounded-lg border border-dashed border-gray-200 px-4 py-3 text-sm text-gray-500">{{ app.status === "live" ? ctrans("Nobody has used it in the last 30 days.") : ctrans("No version published yet. Once people use a release, each version shows here with how many people are on it.") }}</p>
                </div>

                <div class="min-w-0 lg:col-span-2">
                    <h3 class="text-sm font-semibold text-gray-900">{{ ctrans("Platforms") }}</h3>
                    <div class="mt-2 overflow-x-auto rounded-lg border border-gray-100">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 text-left text-xs text-gray-500">
                                <tr class="whitespace-nowrap">
                                    <th scope="col" class="px-4 py-2 font-semibold">{{ ctrans("Platform") }}</th>
                                    <th scope="col" class="px-4 py-2 font-semibold">{{ ctrans("Status") }}</th>
                                    <th scope="col" class="px-4 py-2 font-semibold">{{ app.status === "live" ? ctrans("Version") : ctrans("Latest build") }}</th>
                                    <th scope="col" class="px-4 py-2 font-semibold">{{ app.kind === "desktop" ? ctrans("Download") : ctrans("Oldest version allowed") }}</th>
                                    <th scope="col" class="px-4 py-2 font-semibold">{{ ctrans("Runs on") }}</th>
                                    <th scope="col" class="px-4 py-2 text-right font-semibold">{{ ctrans("People") }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="platform in app.platforms" :key="platform.key">
                                    <th scope="row" class="whitespace-nowrap px-4 py-2.5 text-left font-semibold text-gray-900">{{ platform.label }}</th>
                                    <td class="whitespace-nowrap px-4 py-2.5"><span class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="availabilityOf(platform).classes">{{ availabilityOf(platform).label }}</span></td>
                                    <td class="whitespace-nowrap px-4 py-2.5"><span class="font-mono text-xs text-gray-900">{{ platform.live_version ?? "-" }}</span></td>
                                    <td class="px-4 py-2.5">
                                        <template v-if="app.kind === 'desktop'">
                                            <p class="font-mono text-xs text-gray-900">{{ platform.file ?? "-" }}</p>
                                            <p class="text-xs text-gray-500">{{ platform.distribution }}</p>
                                        </template>
                                        <span v-else class="font-mono text-xs text-gray-900">{{ platform.minimum_version ?? "-" }}</span>
                                    </td>
                                    <td class="px-4 py-2.5 text-gray-600">{{ platform.minimum_system ?? ctrans("Not set") }}</td>
                                    <td class="px-4 py-2.5 text-right tabular-nums" :class="platform.userbase.people ? 'font-semibold text-gray-900' : 'text-gray-400'">{{ platform.userbase.people }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="grid gap-px border-t border-gray-100 bg-gray-100 sm:grid-cols-2">
                <div class="bg-white px-5 py-3">
                    <p class="text-xs font-medium text-gray-500">{{ ctrans("Last build") }}</p>
                    <a v-if="app.build?.url" :href="app.build.url" target="_blank" rel="noopener" class="mt-0.5 inline-flex items-center gap-1.5 text-sm font-semibold hover:underline" :class="outcome(app.build).text">
                        <span class="h-2 w-2 rounded-full" :class="outcome(app.build).dot" aria-hidden="true" />
                        {{ outcome(app.build).label }} <span v-if="app.build.run_number" class="font-normal text-gray-500">#{{ app.build.run_number }}</span>
                    </a>
                    <p v-else class="mt-0.5 inline-flex items-center gap-1.5 text-sm font-semibold" :class="outcome(app.build).text"><span class="h-2 w-2 rounded-full" :class="outcome(app.build).dot" aria-hidden="true" />{{ app.has_build_workflow ? outcome(app.build).label : ctrans("No build workflow yet") }}</p>
                    <p v-if="app.build?.at" class="truncate font-mono text-xs text-gray-500">{{ app.build.branch }} · {{ ago(app.build.at) }}</p>
                </div>
                <div class="min-w-0 bg-white px-5 py-3">
                    <p class="flex items-center gap-1.5 text-xs font-medium text-gray-500"><FontAwesomeIcon :icon="faCodeCommit" fixed-width aria-hidden="true" /> {{ ctrans("Last change") }}
                        <a v-if="app.folder_url ?? app.platforms[0]?.folder_url" :href="app.folder_url ?? app.platforms[0]?.folder_url ?? ''" target="_blank" rel="noopener" class="ml-auto inline-flex items-center gap-1 font-mono text-[var(--app-accent)] hover:underline"><FontAwesomeIcon :icon="faCodeBranch" fixed-width aria-hidden="true" /> {{ app.platforms[0]?.folder }}</a>
                    </p>
                    <template v-if="app.last_change ?? app.platforms.find((platform) => platform.last_change)?.last_change">
                        <template v-for="change in [app.last_change ?? app.platforms.find((platform) => platform.last_change)!.last_change!]" :key="change.sha">
                            <a v-if="change.url" :href="change.url" target="_blank" rel="noopener" class="mt-0.5 line-clamp-1 text-sm text-gray-900 hover:underline">{{ change.message }}</a>
                            <p v-else class="mt-0.5 line-clamp-1 text-sm text-gray-900">{{ change.message }}</p>
                            <p class="text-xs text-gray-500"><span class="font-mono">{{ change.sha }}</span> · {{ change.author }} · {{ ago(change.at) }}</p>
                        </template>
                    </template>
                    <p v-else class="mt-0.5 text-sm text-gray-500">{{ ctrans("No changes yet") }}</p>
                </div>
            </div>

            <div class="border-t border-gray-100 px-5 pb-5 pt-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-900">{{ ctrans("Who uses it") }}</h3>
                        <p class="text-xs text-gray-500">{{ app.kind === "desktop" ? ctrans("Everyone seen in the last 90 days, one row per person. Open a person to see each computer.") : ctrans("Everyone seen in the last 90 days, one row per person. Open a person to see each phone.") }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Button v-if="severalOf(app).length" type="tertiary" size="s" :label="areAllOpen(app) ? ctrans('Close all') : ctrans('Open all')" @click="toggleAllPeople(app)" />
                        <SegmentedToggle :modelValue="shownSystem[app.key] ?? 'all'" :options="systemOptions(app)" :ariaLabel="ctrans('Operating system')" @update:modelValue="(value) => (shownSystem[app.key] = value as string)" />
                        <IconField>
                            <InputIcon><FontAwesomeIcon :icon="faSearch" fixed-width aria-hidden="true" /></InputIcon>
                            <InputText v-model="searchFor[app.key]" size="small" :placeholder="ctrans('Find a person')" :aria-label="ctrans('Find a person')" class="w-48" :class="fieldFocusClass" />
                        </IconField>
                    </div>
                </div>
                <div v-if="rowsOf(app).length" class="mt-3 max-h-[28rem] overflow-auto rounded-lg border border-gray-100">
                    <table class="w-full min-w-[52rem] text-sm">
                        <thead class="sticky top-0 bg-gray-50 text-left text-xs text-gray-500">
                            <tr class="whitespace-nowrap">
                                <th scope="col" class="w-[24%] px-4 py-2 font-semibold">{{ ctrans("Person") }}</th>
                                <th scope="col" class="w-[22%] px-4 py-2 font-semibold">{{ ctrans("Version") }}</th>
                                <th scope="col" class="w-[22%] px-4 py-2 font-semibold">{{ app.kind === "desktop" ? ctrans("Computer") : ctrans("Phone") }}</th>
                                <th scope="col" class="w-[12%] px-4 py-2 font-semibold">{{ ctrans("Last seen") }}</th>
                                <th scope="col" class="w-[20%] px-4 py-2 font-semibold">{{ ctrans("IP address") }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <template v-for="person in personRowsOf(app)" :key="person.key">
                                <tr :class="person.isOpen ? 'bg-gray-50' : ''">
                                    <th scope="row" class="px-4 py-2.5 text-left font-semibold text-gray-900">
                                        <div class="flex items-center gap-2">
                                            <button
                                                v-if="person.hasSeveral"
                                                type="button"
                                                class="grid h-6 w-6 shrink-0 place-items-center rounded-md text-gray-500 hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)]"
                                                :aria-expanded="person.isOpen"
                                                :aria-label="person.isOpen ? ctrans('Hide the devices of :name', { name: person.user }) : ctrans('Show the devices of :name', { name: person.user })"
                                                @click="openPeople[person.openKey] = !person.isOpen">
                                                <FontAwesomeIcon :icon="faChevronRight" fixed-width class="text-xs transition-transform" :class="person.isOpen ? 'rotate-90' : ''" aria-hidden="true" />
                                            </button>
                                            <span v-else class="w-6 shrink-0" aria-hidden="true" />
                                            <span>{{ person.user }}</span>
                                            <span v-if="person.hasSeveral" class="whitespace-nowrap rounded-full bg-[var(--app-accent-soft)] px-2 py-0.5 text-[11px] font-semibold text-[var(--app-accent-strong)]">
                                                {{ app.kind === "desktop" ? ctrans(":count computers", { count: String(person.rows.length) }) : ctrans(":count phones", { count: String(person.rows.length) }) }}
                                            </span>
                                        </div>
                                    </th>
                                    <td class="px-4 py-2.5">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span :class="person.newest.version ? 'font-mono text-xs text-gray-900' : 'text-gray-900'">{{ versionLabel(app, person.newest.version) }}</span>
                                            <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="versionBadge(app, person.newest.version_status).classes">{{ versionBadge(app, person.newest.version_status).label }}</span>
                                        </div>
                                        <p v-if="person.olderVersions.length" class="text-xs text-gray-500">{{ ctrans("Older: :versions", { versions: person.olderVersions.join(", ") }) }}</p>
                                    </td>
                                    <td class="px-4 py-2.5 text-gray-600">
                                        <template v-if="person.hasSeveral">
                                            <p>{{ app.kind === "desktop" ? ctrans(":count computers", { count: String(person.rows.length) }) : ctrans(":count phones", { count: String(person.rows.length) }) }}</p>
                                            <p class="truncate text-xs text-gray-400">{{ person.systems }}</p>
                                        </template>
                                        <template v-else>
                                            <p>{{ person.newest.platformLabel }}<template v-if="person.newest.os"> · {{ person.newest.os }}</template></p>
                                            <p v-if="person.newest.device" class="truncate text-xs text-gray-400" :title="person.newest.device">{{ person.newest.device }}</p>
                                        </template>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-2.5 text-gray-600" :title="ctrans('First seen :date', { date: shortDate(person.newest.first_seen_at) })">{{ ago(person.newest.last_seen_at) }}</td>
                                    <td class="px-4 py-2.5">
                                        <span class="block max-w-[16rem] truncate font-mono text-xs text-gray-600" :title="person.newest.ip ?? ''">{{ person.newest.ip ?? "-" }}</span>
                                        <span v-if="person.addresses > 1" class="text-xs text-gray-500">{{ ctrans(":count addresses", { count: String(person.addresses) }) }}</span>
                                    </td>
                                </tr>
                                <template v-if="person.isOpen">
                                    <tr v-for="(row, index) in person.rows" :key="`${person.key}-${index}`" class="bg-gray-50/70">
                                        <th scope="row" class="py-2 pl-12 pr-4 text-left text-xs font-medium text-gray-600">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span>{{ app.kind === "desktop" ? ctrans("Computer :number", { number: String(index + 1) }) : ctrans("Phone :number", { number: String(index + 1) }) }}</span>
                                                <span v-if="row.isInUse" class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">{{ ctrans("In use") }}</span>
                                                <span v-else-if="row.isOld" class="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-semibold text-gray-600">{{ ctrans("Old entry") }}</span>
                                            </div>
                                        </th>
                                        <td class="px-4 py-2" :class="row.isOld ? 'opacity-60' : ''">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span :class="row.version ? 'font-mono text-xs text-gray-900' : 'text-xs text-gray-900'">{{ versionLabel(app, row.version) }}</span>
                                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="versionBadge(app, row.version_status).classes">{{ versionBadge(app, row.version_status).label }}</span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-2 text-xs text-gray-600" :class="row.isOld ? 'opacity-60' : ''">
                                            <p>{{ row.platformLabel }}<template v-if="row.os"> · {{ row.os }}</template></p>
                                            <p v-if="row.device" class="truncate text-gray-400" :title="row.device">{{ row.device }}</p>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-2 text-xs text-gray-600" :class="row.isOld ? 'opacity-60' : ''" :title="ctrans('First seen :date', { date: shortDate(row.first_seen_at) })">{{ ago(row.last_seen_at) }}</td>
                                        <td class="px-4 py-2" :class="row.isOld ? 'opacity-60' : ''"><span class="block max-w-[16rem] truncate font-mono text-xs text-gray-600" :title="row.ip ?? ''">{{ row.ip ?? "-" }}</span></td>
                                    </tr>
                                </template>
                            </template>
                        </tbody>
                    </table>
                </div>
                <p v-else class="mt-3 rounded-lg border border-dashed border-gray-200 px-4 py-3 text-sm text-gray-500">
                    {{ (searchFor[app.key] ?? "").trim() ? ctrans("Nobody matches.") : app.kind === "desktop" ? ctrans("Nobody yet. Each computer that opens the app shows here with its person, version, system, last seen and IP address.") : ctrans("Nobody yet. Each phone that signs in shows here with its person, version, Android or iOS version, last seen and IP address.") }}
                </p>
            </div>

            <div v-if="app.whats_new" :id="`whats-new-${app.key}`" class="border-t border-gray-100 bg-gray-50/60 px-5 py-4">
                <p class="flex flex-wrap items-baseline gap-x-2 text-sm">
                    <FontAwesomeIcon :icon="faRocket" fixed-width class="text-[var(--app-accent)]" aria-hidden="true" />
                    <span class="font-semibold text-gray-900">{{ ctrans("What's new") }}: {{ app.whats_new.title }}</span>
                    <span class="font-mono text-xs text-gray-500">{{ app.whats_new.version }} · {{ app.whats_new.date }}</span>
                </p>
                <div class="mt-3 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <div v-for="section in app.whats_new.sections" :key="section.heading">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ section.heading }}</p>
                        <ul class="mt-1.5 space-y-1.5">
                            <li v-for="(item, index) in section.items" :key="index" class="text-xs leading-snug text-gray-600">
                                <span v-if="item.lead" class="font-semibold text-gray-900">{{ item.lead }}</span> {{ item.text }}
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <Dialog v-model:visible="isMinimumDialogOpen" modal :header="ctrans('Oldest Verba Desktop version allowed')" :style="{ width: '34rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div v-if="minimumFor && !isConfirming" class="space-y-4 text-sm">
            <p class="text-xs text-gray-500">{{ ctrans("Anyone on an older version must update before they can use the app again. Only versions whose build passed are listed.") }}</p>
            <div>
                <label for="verba-minimum-version" class="text-xs font-medium text-gray-700">{{ ctrans("Version") }}</label>
                <Select
                    v-model="chosenVersion"
                    input-id="verba-minimum-version"
                    :options="versionOptions"
                    option-label="label"
                    option-value="value"
                    :placeholder="ctrans('Choose a version')"
                    :empty-message="ctrans('No passed builds found')"
                    class="mt-1 w-full font-mono"
                    :class="fieldFocusClass">
                    <template #option="{ option }">
                        <div class="min-w-0">
                            <span class="font-mono">{{ option.label }}</span>
                            <span v-if="option.title" class="ml-2 text-xs text-gray-500">{{ option.title }}</span>
                        </div>
                    </template>
                </Select>
            </div>

            <div class="max-h-72 overflow-y-auto rounded-md border border-gray-200 bg-gray-50 px-3 py-2.5">
                <p class="mb-1 flex items-center gap-1.5 text-xs font-medium text-gray-500"><FontAwesomeIcon :icon="faRocket" fixed-width aria-hidden="true" /> {{ ctrans("What's new") }}</p>
                <template v-if="chosenChoice?.whats_new">
                    <p class="font-medium text-gray-900">{{ chosenChoice.whats_new.title }} <span class="font-mono text-xs font-normal text-gray-500">{{ chosenChoice.whats_new.version }} · {{ chosenChoice.whats_new.date }}</span></p>
                    <div v-for="section in chosenChoice.whats_new.sections" :key="section.heading" class="mt-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-600">{{ section.heading }}</p>
                        <ul class="mt-0.5 list-disc space-y-0.5 pl-4 text-xs text-gray-700">
                            <li v-for="(item, index) in section.items" :key="index"><span v-if="item.lead" class="font-medium text-gray-900">{{ item.lead }}</span> {{ item.text }}</li>
                        </ul>
                    </div>
                </template>
                <p v-else-if="isNoRequirement" class="text-gray-600">{{ ctrans("Nobody is made to update; every version can still be used.") }}</p>
                <p v-else-if="chosenVersion" class="text-gray-600">{{ ctrans("No notes were published with this version.") }}</p>
                <p v-else class="text-gray-600">{{ ctrans("Choose a version to see what it brought.") }}</p>
            </div>

            <p v-if="minimumError" class="text-xs text-red-600">{{ minimumError }}</p>

            <div class="flex justify-end gap-2">
                <Button type="tertiary" :label="ctrans('Cancel')" @click="minimumFor = null" />
                <Button type="save" :label="ctrans('Save')" :disabled="!chosenVersion || isUnchanged" @click="isConfirming = true" />
            </div>
        </div>

        <div v-else-if="minimumFor" class="space-y-4 text-sm">
            <p v-if="isNoRequirement" class="text-gray-700">{{ ctrans("Every version of Verba Desktop will be allowed again. Nobody is made to update.") }}</p>
            <p v-else class="text-gray-700">{{ ctrans("Everyone on a Verba Desktop older than :version must update before they can use it again. Open apps are told straight away.", { version: chosenVersion ?? "" }) }}</p>
            <p class="font-mono text-xs text-gray-500">{{ minimumFor.minimum_version }} → {{ chosenVersion }}</p>
            <div class="flex justify-end gap-2">
                <Button type="tertiary" :label="ctrans('Back')" :disabled="isSavingMinimum" @click="isConfirming = false" />
                <Button type="save" :label="ctrans('Apply')" :loading="isSavingMinimum" @click="applyMinimum" />
            </div>
        </div>
    </Dialog>
</template>
