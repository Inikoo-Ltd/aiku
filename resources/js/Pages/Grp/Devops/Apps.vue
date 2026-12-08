<script setup lang="ts">
import { ref } from "vue"
import { Head, router } from "@inertiajs/vue3"
import InputText from "primevue/inputtext"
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
type StaffApp = {
    key: "aiku_droid" | "aiku_ios" | "verba_desktop"
    label: string
    platform: string
    folder: string
    has_build_workflow: boolean
    build: Build | null
    live_version: string | null
    minimum_version: string | null
    last_change: Change | null
    whats_new: WhatsNew | null
}

defineProps<{ title: string; pageHead: PageHeadingTypes; apps: StaffApp[] }>()

const editingMinimum = ref<string | null>(null)
const minimumError = ref("")
const isSavingMinimum = ref(false)

const editMinimum = (app: StaffApp) => {
    editingMinimum.value = app.minimum_version ?? ""
    minimumError.value = ""
}

const saveMinimum = (version: string | null) => {
    if (!version) return
    isSavingMinimum.value = true
    minimumError.value = ""
    router.patch(route("grp.devops.apps.verba_desktop.minimum_version"), { version: version.trim() }, {
        preserveScroll: true,
        onSuccess: () => { editingMinimum.value = null },
        onError: (errors) => { minimumError.value = errors.version ?? ctrans("Could not save the oldest version allowed") },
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
                                v-if="app.key === 'verba_desktop' && editingMinimum === null"
                                type="button"
                                class="text-xs font-medium text-[var(--app-accent)] hover:text-[var(--app-accent-strong)] hover:underline"
                                @click="editMinimum(app)">
                                {{ ctrans("Change") }}
                            </button>
                        </dd>
                    </div>
                    <div v-if="app.key === 'verba_desktop' && editingMinimum !== null" class="mt-2 space-y-2">
                        <p class="text-xs text-gray-500">{{ ctrans("Anyone on an older version must update before they can use the app again.") }}</p>
                        <div class="flex items-center gap-2">
                            <InputText v-model="editingMinimum" size="small" class="w-28 font-mono" placeholder="0.2.10" :invalid="!!minimumError" @keydown.enter="saveMinimum(editingMinimum)" />
                            <Button type="save" size="xs" :label="ctrans('Save')" :loading="isSavingMinimum" :disabled="!editingMinimum" @click="saveMinimum(editingMinimum)" />
                            <Button type="tertiary" size="xs" :label="ctrans('Cancel')" :disabled="isSavingMinimum" @click="editingMinimum = null" />
                        </div>
                        <Button
                            v-if="app.live_version && app.live_version !== app.minimum_version"
                            type="tertiary"
                            size="xs"
                            :label="ctrans('Require the live version :version', { version: app.live_version })"
                            :disabled="isSavingMinimum"
                            @click="saveMinimum(app.live_version)" />
                        <p v-if="minimumError" class="text-xs text-red-600">{{ minimumError }}</p>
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
</template>
