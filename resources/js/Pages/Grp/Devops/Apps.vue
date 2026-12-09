<script setup lang="ts">
import { computed, ref } from "vue"
import { Head, router } from "@inertiajs/vue3"
import Dialog from "primevue/dialog"
import Select from "primevue/select"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import { PageHeadingTypes } from "@/types/PageHeading"
import { faMobile, faDesktop, faMobileAndroid, faExternalLink, faCodeCommit, faRocket } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

library.add(faMobile, faDesktop, faMobileAndroid, faExternalLink, faCodeCommit, faRocket)

type Build = { status: string, conclusion: string | null, title: string | null, branch: string | null, url: string | null, run_number: number | null, at: string | null }
type Change = { message: string, author: string | null, url: string | null, sha: string, at: string | null }
type WhatsNew = { version: string, date: string, title: string, sections: { heading: string, items: { lead?: string | null, text?: string | null }[] }[] }
type VersionChoice = { version: string, built_at: string | null, whats_new: WhatsNew | null }
type StaffApp = {
    key: "aiku_droid" | "aiku_ios" | "verba_desktop"
    label: string
    platform: string
    folder: string
    has_build_workflow: boolean
    build: Build | null
    live_version: string | null
    minimum_version: string | null
    lowest_version?: string | null
    version_choices?: VersionChoice[]
    last_change: Change | null
    whats_new: WhatsNew | null
}

defineProps<{ title: string; pageHead: PageHeadingTypes; apps: StaffApp[] }>()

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

const appIcon = (key: StaffApp["key"]) => (key === "verba_desktop" ? faDesktop : key === "aiku_droid" ? faMobileAndroid : faMobile)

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
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <div class="grid gap-4 p-4 lg:grid-cols-3">
        <section v-for="app in apps" :key="app.key" class="flex flex-col rounded-lg border border-gray-200 bg-white">
            <header class="flex items-center gap-3 border-b border-gray-100 px-4 py-3">
                <span class="grid h-9 w-9 place-items-center rounded-lg bg-[var(--app-accent-soft)] text-[var(--app-accent)]">
                    <FontAwesomeIcon :icon="appIcon(app.key)" fixed-width aria-hidden="true" />
                </span>
                <div class="min-w-0 flex-1">
                    <h2 class="truncate text-sm font-semibold text-gray-900">{{ app.label }}</h2>
                    <p class="text-xs text-gray-500">{{ app.platform }} · <span class="font-mono">{{ app.folder }}</span></p>
                </div>
            </header>

            <dl class="divide-y divide-gray-100 text-sm">
                <div class="flex items-start justify-between gap-3 px-4 py-2.5">
                    <dt class="text-gray-500">{{ ctrans("Build") }}</dt>
                    <dd class="text-right">
                        <template v-if="app.has_build_workflow">
                            <a v-if="app.build?.url" :href="app.build.url" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 font-medium hover:underline" :class="outcome(app.build).text">
                                <span class="h-2 w-2 rounded-full" :class="outcome(app.build).dot" />
                                {{ outcome(app.build).label }}
                                <span v-if="app.build.run_number" class="text-gray-500">#{{ app.build.run_number }}</span>
                            </a>
                            <span v-else class="inline-flex items-center gap-1.5" :class="outcome(app.build).text"><span class="h-2 w-2 rounded-full" :class="outcome(app.build).dot" />{{ outcome(app.build).label }}</span>
                            <span v-if="app.build?.at" class="block text-xs text-gray-500">{{ app.build.branch }} · {{ ago(app.build.at) }}</span>
                        </template>
                        <span v-else class="text-gray-500">{{ ctrans("No build workflow yet") }}</span>
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                    <dt class="text-gray-500">{{ ctrans("Live version") }}</dt>
                    <dd class="font-mono font-medium text-gray-900">{{ app.live_version ?? ctrans("Not released") }}</dd>
                </div>
                <div class="px-4 py-2.5">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-gray-500">{{ ctrans("Oldest version allowed") }}</dt>
                        <dd class="flex items-center gap-2">
                            <span class="font-mono text-gray-900">{{ app.minimum_version ?? "-" }}</span>
                            <button
                                v-if="app.key === 'verba_desktop'"
                                type="button"
                                class="text-xs font-medium text-[var(--app-accent)] hover:text-[var(--app-accent-strong)] hover:underline"
                                @click="openMinimumDialog(app)">
                                {{ ctrans("Change") }}
                            </button>
                        </dd>
                    </div>
                </div>
                <div class="px-4 py-2.5">
                    <dt class="mb-1 flex items-center gap-1.5 text-gray-500"><FontAwesomeIcon :icon="faCodeCommit" fixed-width aria-hidden="true" /> {{ ctrans("Last change") }}</dt>
                    <dd v-if="app.last_change">
                        <a v-if="app.last_change.url" :href="app.last_change.url" target="_blank" rel="noopener" class="line-clamp-2 text-gray-900 hover:underline">{{ app.last_change.message }}</a>
                        <p v-else class="line-clamp-2 text-gray-900">{{ app.last_change.message }}</p>
                        <p class="mt-0.5 text-xs text-gray-500"><span class="font-mono">{{ app.last_change.sha }}</span> · {{ app.last_change.author }} · {{ ago(app.last_change.at) }}</p>
                    </dd>
                    <dd v-else class="text-gray-500">{{ ctrans("No changes yet") }}</dd>
                </div>
                <div v-if="app.key === 'verba_desktop'" class="px-4 py-2.5">
                    <dt class="mb-1 flex items-center gap-1.5 text-gray-500"><FontAwesomeIcon :icon="faRocket" fixed-width aria-hidden="true" /> {{ ctrans("What's new") }}</dt>
                    <dd v-if="app.whats_new">
                        <p class="font-medium text-gray-900">{{ app.whats_new.title }} <span class="font-mono text-xs font-normal text-gray-500">{{ app.whats_new.version }} · {{ app.whats_new.date }}</span></p>
                        <ul class="mt-1 list-disc space-y-0.5 pl-4 text-xs text-gray-600">
                            <li v-for="section in app.whats_new.sections" :key="section.heading">{{ section.heading }}</li>
                        </ul>
                    </dd>
                    <dd v-else class="text-gray-500">{{ ctrans("Published with the first release") }}</dd>
                </div>
            </dl>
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
