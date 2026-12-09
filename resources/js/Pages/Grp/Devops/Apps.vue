<script setup lang="ts">
import { computed, ref } from "vue"
import { Head, router } from "@inertiajs/vue3"
import Dialog from "primevue/dialog"
import Select from "primevue/select"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import { PageHeadingTypes } from "@/types/PageHeading"
import { faMobile, faDesktop, faMobileAndroid, faExternalLink, faCodeCommit, faRocket, faUsers, faLaptop, faCodeBranch, faBox, faTag, faCalendarAlt } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

library.add(faMobile, faDesktop, faMobileAndroid, faExternalLink, faCodeCommit, faRocket, faUsers, faLaptop, faCodeBranch, faBox, faTag, faCalendarAlt)

type Build = { status: string, conclusion: string | null, title: string | null, branch: string | null, url: string | null, run_number: number | null, at: string | null }
type Change = { message: string, author: string | null, url: string | null, sha: string, at: string | null }
type WhatsNew = { version: string, date: string, title: string, sections: { heading: string, items: { lead?: string | null, text?: string | null }[] }[] }
type VersionChoice = { version: string, built_at: string | null, whats_new: WhatsNew | null }
type VersionStatus = "latest" | "outdated" | "blocked" | "unknown"
type DeviceRow = { user: string, device: string | null, os: string | null, version: string | null, version_status: VersionStatus, ip: string | null, first_seen_at: string, last_seen_at: string }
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
    availability: "released" | "not_released" | "not_started"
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

const appIcon = (app: StaffApp) => (app.kind === "desktop" ? faDesktop : faMobile)
const platformIcon = (platform: Platform) => (platform.key === "android" ? faMobileAndroid : platform.key === "ios" ? faMobile : faLaptop)

const statusOf = (app: StaffApp) => app.status === "live"
    ? { label: ctrans("Live"), classes: "border-emerald-200 bg-emerald-50 text-emerald-700", dot: "bg-emerald-500" }
    : { label: ctrans("In development"), classes: "border-amber-200 bg-amber-50 text-amber-700", dot: "bg-amber-400" }

const availabilityOf = (platform: Platform) => ({
    released: { label: ctrans("Released"), classes: "bg-emerald-50 text-emerald-700" },
    not_released: { label: ctrans("Not released"), classes: "bg-gray-100 text-gray-600" },
    not_started: { label: ctrans("Not started yet"), classes: "bg-gray-100 text-gray-500" },
}[platform.availability])

const versionBadge = (status: VersionStatus) => ({
    latest: { label: ctrans("Latest"), classes: "bg-emerald-50 text-emerald-700" },
    outdated: { label: ctrans("Outdated"), classes: "bg-amber-50 text-amber-700" },
    blocked: { label: ctrans("Must update"), classes: "bg-red-50 text-red-700" },
    unknown: { label: ctrans("Unknown"), classes: "bg-gray-100 text-gray-500" },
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

const shortDate = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(undefined, { day: "numeric", month: "short", year: "numeric" }) : "")
const latestShare = (userbase: Userbase) => (userbase.people ? Math.round((userbase.on_latest / userbase.people) * 100) : 0)
const barWidth = (people: number, userbase: Userbase) => `${userbase.people ? Math.max(4, Math.round((people / userbase.people) * 100)) : 0}%`
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <div class="space-y-5 p-4">
        <SegmentedToggle v-model="kind" :options="kindOptions" :ariaLabel="ctrans('Kind of app')" />

        <section v-for="app in shownApps" :key="app.key" class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <header class="flex flex-wrap items-center gap-3 px-5 py-4">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-[var(--app-accent-soft)] text-lg text-[var(--app-accent)]">
                    <FontAwesomeIcon :icon="appIcon(app)" fixed-width aria-hidden="true" />
                </span>
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-semibold text-gray-900">{{ app.label }}</h2>
                    <p class="text-sm text-gray-500">{{ app.description }}</p>
                </div>
                <a v-if="app.folder_url" :href="app.folder_url" target="_blank" rel="noopener" class="hidden items-center gap-1.5 rounded-md border border-gray-200 px-2 py-1 font-mono text-xs text-gray-600 hover:border-[var(--app-accent-muted)] hover:text-[var(--app-accent)] sm:inline-flex">
                    <FontAwesomeIcon :icon="faCodeBranch" fixed-width aria-hidden="true" /> {{ app.platforms[0]?.folder }}
                </a>
                <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold" :class="statusOf(app).classes">
                    <span class="h-1.5 w-1.5 rounded-full" :class="statusOf(app).dot" aria-hidden="true" />
                    {{ statusOf(app).label }}
                </span>
            </header>

            <template v-if="app.kind === 'desktop'">
                <div class="grid gap-px border-y border-gray-100 bg-gray-100 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="bg-white px-5 py-3">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Build") }}</p>
                        <a v-if="app.build?.url" :href="app.build.url" target="_blank" rel="noopener" class="mt-1 inline-flex items-center gap-1.5 text-sm font-semibold hover:underline" :class="outcome(app.build).text">
                            <span class="h-2 w-2 rounded-full" :class="outcome(app.build).dot" />
                            {{ outcome(app.build).label }} <span v-if="app.build.run_number" class="font-normal text-gray-500">#{{ app.build.run_number }}</span>
                        </a>
                        <p v-else class="mt-1 inline-flex items-center gap-1.5 text-sm font-semibold" :class="outcome(app.build).text"><span class="h-2 w-2 rounded-full" :class="outcome(app.build).dot" />{{ outcome(app.build).label }}</p>
                        <p v-if="app.build?.at" class="mt-0.5 truncate font-mono text-xs text-gray-500">{{ app.build.branch }} · {{ ago(app.build.at) }}</p>
                    </div>
                    <div class="bg-white px-5 py-3">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Live version") }}</p>
                        <p class="mt-1 font-mono text-lg font-semibold text-gray-900">{{ app.live_version ?? ctrans("Not released") }}</p>
                        <p v-if="app.released_at" class="text-xs text-gray-500">{{ ctrans("Released :date", { date: shortDate(app.released_at) }) }}</p>
                    </div>
                    <div class="bg-white px-5 py-3">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Oldest version allowed") }}</p>
                        <p class="mt-1 flex items-baseline gap-2">
                            <span class="font-mono text-lg font-semibold text-gray-900">{{ app.minimum_version ?? "-" }}</span>
                            <button type="button" class="text-xs font-medium text-[var(--app-accent)] hover:text-[var(--app-accent-strong)] hover:underline" @click="openMinimumDialog(app)">{{ ctrans("Change") }}</button>
                        </p>
                        <p class="text-xs text-gray-500">{{ ctrans("Older versions must update") }}</p>
                    </div>
                    <div class="bg-white px-5 py-3">
                        <p class="flex items-center gap-1.5 text-xs font-medium uppercase tracking-wide text-gray-400"><FontAwesomeIcon :icon="faCodeCommit" fixed-width aria-hidden="true" /> {{ ctrans("Last change") }}</p>
                        <template v-if="app.last_change">
                            <a v-if="app.last_change.url" :href="app.last_change.url" target="_blank" rel="noopener" class="mt-1 line-clamp-2 text-sm text-gray-900 hover:underline">{{ app.last_change.message }}</a>
                            <p v-else class="mt-1 line-clamp-2 text-sm text-gray-900">{{ app.last_change.message }}</p>
                            <p class="mt-0.5 text-xs text-gray-500"><span class="font-mono">{{ app.last_change.sha }}</span> · {{ app.last_change.author }} · {{ ago(app.last_change.at) }}</p>
                        </template>
                        <p v-else class="mt-1 text-sm text-gray-500">{{ ctrans("No changes yet") }}</p>
                    </div>
                </div>

                <div v-if="app.whats_new" class="border-b border-gray-100 bg-gray-50/60 px-5 py-4">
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
            </template>

            <div class="grid gap-px border-t border-gray-100 bg-gray-100" :class="app.kind === 'desktop' ? 'lg:grid-cols-3' : 'lg:grid-cols-2'">
                <div v-for="platform in app.platforms" :key="platform.key" class="flex min-w-0 flex-col bg-white">
                    <div class="flex items-center gap-2 px-5 pt-4">
                        <FontAwesomeIcon :icon="platformIcon(platform)" fixed-width class="text-gray-400" aria-hidden="true" />
                        <h3 class="text-sm font-semibold text-gray-900">{{ platform.label }}</h3>
                        <span class="ml-auto rounded-full px-2 py-0.5 text-[11px] font-medium" :class="availabilityOf(platform).classes">{{ availabilityOf(platform).label }}</span>
                    </div>

                    <div class="grid gap-2 px-5 pt-3" :class="app.kind === 'desktop' ? 'grid-cols-2 2xl:grid-cols-4' : 'grid-cols-2 xl:grid-cols-4'">
                        <div class="rounded-lg bg-gray-50 px-2.5 py-2">
                            <p class="text-lg font-semibold tabular-nums text-gray-900">{{ platform.userbase.people }}</p>
                            <p class="text-[11px] leading-tight text-gray-500">{{ ctrans("People, 30 days") }}</p>
                        </div>
                        <div class="rounded-lg bg-gray-50 px-2.5 py-2">
                            <p class="text-lg font-semibold tabular-nums text-gray-900">{{ platform.userbase.people_this_week }}</p>
                            <p class="text-[11px] leading-tight text-gray-500">{{ ctrans("This week") }}</p>
                        </div>
                        <div class="rounded-lg bg-gray-50 px-2.5 py-2">
                            <p class="text-lg font-semibold tabular-nums text-gray-900">{{ platform.userbase.devices }}</p>
                            <p class="text-[11px] leading-tight text-gray-500">{{ ctrans("Devices") }}</p>
                        </div>
                        <div class="rounded-lg bg-gray-50 px-2.5 py-2">
                            <p class="text-lg font-semibold tabular-nums text-gray-900">{{ platform.userbase.people ? `${latestShare(platform.userbase)}%` : "-" }}</p>
                            <p class="text-[11px] leading-tight text-gray-500">{{ ctrans("On latest") }}</p>
                        </div>
                    </div>

                    <dl class="mt-3 divide-y divide-gray-100 border-y border-gray-100 text-sm">
                        <div class="flex items-center justify-between gap-3 px-5 py-2">
                            <dt class="text-gray-500">{{ app.status === "live" ? ctrans("Live version") : ctrans("Latest build") }}</dt>
                            <dd class="font-mono text-gray-900">{{ platform.live_version ?? "-" }}</dd>
                        </div>
                        <div v-if="platform.released_at" class="flex items-center justify-between gap-3 px-5 py-2">
                            <dt class="text-gray-500">{{ ctrans("Released") }}</dt>
                            <dd class="text-gray-900">{{ shortDate(platform.released_at) }}</dd>
                        </div>
                        <div v-if="app.kind === 'mobile'" class="flex items-center justify-between gap-3 px-5 py-2">
                            <dt class="text-gray-500">{{ ctrans("Oldest version allowed") }}</dt>
                            <dd class="font-mono text-gray-900">{{ platform.minimum_version ?? "-" }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 px-5 py-2">
                            <dt class="text-gray-500">{{ ctrans("Distribution") }}</dt>
                            <dd class="text-right text-gray-900">{{ platform.distribution }}</dd>
                        </div>
                        <div v-if="platform.file" class="flex items-center justify-between gap-3 px-5 py-2">
                            <dt class="text-gray-500">{{ ctrans("Download") }}</dt>
                            <dd class="truncate font-mono text-xs text-gray-900">{{ platform.file }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 px-5 py-2">
                            <dt class="text-gray-500">{{ ctrans("App identifier") }}</dt>
                            <dd class="font-mono text-xs text-gray-900">{{ platform.identifier ?? "-" }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 px-5 py-2">
                            <dt class="text-gray-500">{{ ctrans("Runs on") }}</dt>
                            <dd class="text-gray-900">{{ platform.minimum_system ?? "-" }}</dd>
                        </div>
                        <div v-if="app.kind === 'mobile'" class="flex items-center justify-between gap-3 px-5 py-2">
                            <dt class="text-gray-500">{{ ctrans("Code") }}</dt>
                            <dd>
                                <a v-if="platform.folder_url" :href="platform.folder_url" target="_blank" rel="noopener" class="font-mono text-xs text-[var(--app-accent)] hover:underline">{{ platform.folder }}</a>
                                <span v-else class="text-gray-500">{{ ctrans("Not started yet") }}</span>
                            </dd>
                        </div>
                        <div v-if="app.kind === 'mobile'" class="px-5 py-2">
                            <dt class="flex items-center gap-1.5 text-gray-500"><FontAwesomeIcon :icon="faCodeCommit" fixed-width aria-hidden="true" /> {{ ctrans("Last change") }}</dt>
                            <dd v-if="platform.last_change" class="mt-0.5">
                                <a v-if="platform.last_change.url" :href="platform.last_change.url" target="_blank" rel="noopener" class="line-clamp-2 text-gray-900 hover:underline">{{ platform.last_change.message }}</a>
                                <p v-else class="line-clamp-2 text-gray-900">{{ platform.last_change.message }}</p>
                                <p class="mt-0.5 text-xs text-gray-500"><span class="font-mono">{{ platform.last_change.sha }}</span> · {{ platform.last_change.author }} · {{ ago(platform.last_change.at) }}</p>
                            </dd>
                            <dd v-else class="mt-0.5 text-gray-500">-</dd>
                        </div>
                    </dl>

                    <div class="px-5 py-3">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Versions in use") }}</p>
                        <ul v-if="platform.userbase.versions.length" class="mt-2 space-y-1.5">
                            <li v-for="row in platform.userbase.versions" :key="row.version ?? 'unknown'" class="text-xs" :title="ctrans(':count people on :version', { count: String(row.people), version: row.version ?? ctrans('Unknown') })">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-gray-900">{{ row.version ?? ctrans("Unknown") }}</span>
                                    <span class="rounded px-1.5 py-px text-[10px] font-medium" :class="versionBadge(row.status).classes">{{ versionBadge(row.status).label }}</span>
                                    <span class="ml-auto tabular-nums text-gray-500">{{ row.people }}</span>
                                </div>
                                <div class="mt-1 h-1.5 rounded-full bg-gray-100">
                                    <div class="h-1.5 rounded-full bg-[var(--app-accent)]" :style="{ width: barWidth(row.people, platform.userbase) }" />
                                </div>
                            </li>
                        </ul>
                        <p v-else class="mt-1 text-xs text-gray-400">{{ ctrans("Nobody yet") }}</p>
                    </div>

                    <div class="mt-auto border-t border-gray-100 px-5 py-3">
                        <p class="flex items-center gap-1.5 text-xs font-medium uppercase tracking-wide text-gray-400">
                            <FontAwesomeIcon :icon="faUsers" fixed-width aria-hidden="true" /> {{ ctrans("Userbase") }}
                            <span class="ml-auto font-normal normal-case tracking-normal">{{ ctrans(":count people in the last 30 days", { count: String(platform.userbase.people) }) }}</span>
                        </p>
                        <div v-if="platform.userbase.list.length" class="mt-2 max-h-72 overflow-auto rounded-lg border border-gray-100">
                            <table class="w-full text-xs">
                                <thead class="sticky top-0 bg-gray-50 text-left text-gray-500">
                                    <tr class="whitespace-nowrap">
                                        <th class="px-2.5 py-1.5 font-medium">{{ ctrans("Person") }}</th>
                                        <th class="px-2.5 py-1.5 font-medium">{{ ctrans("Device") }}</th>
                                        <th class="px-2.5 py-1.5 font-medium">{{ ctrans("Version") }}</th>
                                        <th class="px-2.5 py-1.5 font-medium">{{ ctrans("IP") }}</th>
                                        <th class="px-2.5 py-1.5 text-right font-medium">{{ ctrans("Last seen") }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="(row, index) in platform.userbase.list" :key="index" class="align-top">
                                        <td class="px-2.5 py-1.5 font-medium text-gray-900">{{ row.user }}</td>
                                        <td class="px-2.5 py-1.5 text-gray-600">
                                            <p class="max-w-40 truncate" :title="row.device ?? ''">{{ row.device ?? ctrans("Unknown device") }}</p>
                                            <p v-if="row.os" class="text-gray-400">{{ row.os }}</p>
                                        </td>
                                        <td class="whitespace-nowrap px-2.5 py-1.5">
                                            <p class="font-mono text-gray-900">{{ row.version ?? "-" }}</p>
                                            <span class="rounded px-1.5 py-px text-[10px] font-medium" :class="versionBadge(row.version_status).classes">{{ versionBadge(row.version_status).label }}</span>
                                        </td>
                                        <td class="whitespace-nowrap px-2.5 py-1.5 font-mono text-gray-600">{{ row.ip ?? "-" }}</td>
                                        <td class="whitespace-nowrap px-2.5 py-1.5 text-right text-gray-600" :title="ctrans('First seen :date', { date: shortDate(row.first_seen_at) })">{{ ago(row.last_seen_at) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p v-else class="mt-1 text-xs text-gray-400">{{ ctrans("Nobody yet") }}</p>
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
