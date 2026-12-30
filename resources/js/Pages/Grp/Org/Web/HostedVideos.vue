<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 07 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3"
import { computed, ref } from "vue"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import Select from "@/Components/Pure/Select.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faVideo, faImage, faPlay, faPencil, faCopy, faExternalLink, faLanguage, faSave, faRocket } from "@fal"

library.add(faVideo, faImage, faPlay, faPencil, faCopy, faExternalLink, faLanguage, faSave, faRocket)

const SOURCE_LANGUAGE = "en"

interface VideoPage {
    website_id: number
    website_name: string
    language: string
    language_name: string
    state: string
    url: string | null
    manage_url: string
    embed_code: string
}

interface HostedVideo {
    id: number
    url: string
    poster: string
    title: string | null
    description: string | null
    translations: Record<string, { title: string; description: string | null }>
    vimeo_id: string | null
    size: number | null
    created_at: string
    pages: VideoPage[]
}

const props = defineProps<{
    pageHead: object
    title: string
    data: object
    websites: { id: number; name: string; language: string; language_name: string }[]
    canEdit: boolean
}>()

const SPEED_TEST_BYTES = 2 * 1024 * 1024

const playing = ref<HostedVideo | null>(null)
const openedAt = ref(0)
const secondsToStart = ref<number | null>(null)
const downloadSpeed = ref<string | null>(null)

const formatSize = (bytes: number | null) => (bytes ? (bytes / 1024 / 1024).toFixed(1) + " MB" : "")

const play = (video: HostedVideo) => {
    playing.value = video
    openedAt.value = performance.now()
    secondsToStart.value = null
    downloadSpeed.value = null
    measureDownloadSpeed(video.url)
}

const onPlaying = () => {
    if (secondsToStart.value === null) {
        secondsToStart.value = (performance.now() - openedAt.value) / 1000
    }
}

const measureDownloadSpeed = async (url: string) => {
    try {
        const startedAt = performance.now()
        const response = await fetch(url, { headers: { Range: `bytes=0-${SPEED_TEST_BYTES - 1}` }, cache: "no-store" })
        const bytes = (await response.arrayBuffer()).byteLength
        const seconds = (performance.now() - startedAt) / 1000
        downloadSpeed.value = (bytes / 1024 / 1024 / seconds).toFixed(1) + " MB/s"
    } catch {
        downloadSpeed.value = ctrans("not measured")
    }
}

const editing = ref<HostedVideo | null>(null)
const editLanguage = ref(SOURCE_LANGUAGE)
const editTitle = ref("")
const editDescription = ref("")
const isTranslating = ref(false)
const isAiTranslation = ref(false)
const websiteToPublish = ref<number | null>(null)
const isSaving = ref(false)
const isPublishing = ref(false)
const saveError = ref<string | null>(null)
const publishError = ref<string | null>(null)
const copiedWebsiteId = ref<number | null>(null)

const savedText = (video: HostedVideo, language: string) => language === SOURCE_LANGUAGE
    ? { title: video.title ?? "", description: video.description ?? "" }
    : { title: video.translations[language]?.title ?? "", description: video.translations[language]?.description ?? "" }

const hasText = (video: HostedVideo, language: string) => language === SOURCE_LANGUAGE || !!video.translations[language]

const languageNames = computed(() => {
    const names: Record<string, string> = { [SOURCE_LANGUAGE]: "English" }
    props.websites.forEach(website => (names[website.language] = website.language_name))
    editing.value?.pages.forEach(page => (names[page.language] = page.language_name))
    return names
})

const languageOptions = computed(() => Object.entries(languageNames.value)
    .sort(([a, nameA], [b, nameB]) => (a === SOURCE_LANGUAGE ? -1 : b === SOURCE_LANGUAGE ? 1 : nameA.localeCompare(nameB)))
    .map(([code, name]) => ({
        code,
        label: editing.value && !hasText(editing.value, code) ? `${name} · ${ctrans("missing")}` : name,
    })))

const loadLanguage = (language: string) => {
    if (!editing.value) return
    editLanguage.value = language
    const text = savedText(editing.value, language)
    editTitle.value = text.title
    editDescription.value = text.description
    isAiTranslation.value = false
    saveError.value = null
}

const edit = (video: HostedVideo) => {
    editing.value = video
    loadLanguage(SOURCE_LANGUAGE)
    websiteToPublish.value = null
    saveError.value = null
    publishError.value = null
    copiedWebsiteId.value = null
}

const isChanged = computed(() => {
    if (!editing.value) return false
    const text = savedText(editing.value, editLanguage.value)
    return editTitle.value !== text.title || editDescription.value !== text.description
})

const translateWithAi = async () => {
    if (!editing.value) return
    isTranslating.value = true
    saveError.value = null
    try {
        const { data } = await axios.get(route("grp.json.hosted_video.translate", { hostedVideo: editing.value.id }), { params: { language: editLanguage.value } })
        editTitle.value = data.title
        editDescription.value = data.description ?? ""
        isAiTranslation.value = true
    } catch (error: any) {
        saveError.value = error?.response?.data?.errors ? firstError(error.response.data.errors) : ctrans("Something went wrong, try again.")
    } finally {
        isTranslating.value = false
    }
}

const websiteToPublishMissingLanguage = computed(() => {
    const website = props.websites.find(website => website.id === websiteToPublish.value)
    return website && editing.value && !hasText(editing.value, website.language) ? website : null
})

const websitesNotPublished = computed(() => props.websites.filter(
    website => !editing.value?.pages.some(page => page.website_id === website.id)
))

const firstError = (errors: Record<string, string>) => Object.values(errors)[0] ?? ctrans("Something went wrong, try again.")

const refreshEditing = () => {
    const id = editing.value?.id
    const fresh = ((props.data as { data?: HostedVideo[] })?.data ?? []).find(video => video.id === id)
    if (fresh) {
        editing.value = fresh
    }
}

const save = () => {
    if (!editing.value) return
    isSaving.value = true
    saveError.value = null
    router.patch(
        route("grp.models.hosted_video.update", { hostedVideo: editing.value.id }),
        { language: editLanguage.value, title: editTitle.value, description: editDescription.value || null },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                refreshEditing()
                isAiTranslation.value = false
            },
            onError: errors => (saveError.value = firstError(errors)),
            onFinish: () => (isSaving.value = false),
        }
    )
}

const publish = () => {
    if (!editing.value || !websiteToPublish.value) return
    isPublishing.value = true
    publishError.value = null
    router.post(
        route("grp.models.hosted_video.website.publish", { hostedVideo: editing.value.id, website: websiteToPublish.value }),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                websiteToPublish.value = null
                refreshEditing()
            },
            onError: errors => (publishError.value = firstError(errors)),
            onFinish: () => (isPublishing.value = false),
        }
    )
}

const copyEmbedCode = async (page: VideoPage) => {
    await navigator.clipboard.writeText(page.embed_code)
    copiedWebsiteId.value = page.website_id
    setTimeout(() => {
        if (copiedWebsiteId.value === page.website_id) {
            copiedWebsiteId.value = null
        }
    }, 3000)
}
</script>

<template>
    <Head :title="title" />
    <PageHeading :data="pageHead" />

    <Table :resource="data" class="mt-5">
        <template #cell(poster)="{ item }">
            <img :src="item.poster" loading="lazy" alt="" class="h-11 aspect-video object-contain bg-gray-100 rounded" />
        </template>

        <template #cell(title)="{ item }">
            {{ item.title || "-" }}
        </template>

        <template #cell(vimeo_id)="{ item }">
            <a v-if="item.vimeo_id" :href="`https://vimeo.com/${item.vimeo_id}`" target="_blank" class="secondaryLink">{{ item.vimeo_id }}</a>
        </template>

        <template #cell(pages)="{ item }">
            <div class="flex flex-wrap gap-x-3 gap-y-1">
                <a v-for="page in item.pages" :key="page.website_id" :href="page.url ?? undefined" target="_blank"
                    class="whitespace-nowrap text-gray-700 hover:underline" :class="{ 'text-gray-400 line-through': page.state !== 'live' }">
                    {{ page.website_name }}
                </a>
            </div>
        </template>

        <template #cell(size)="{ item }">
            {{ formatSize(item.size) }}
        </template>

        <template #cell(created_at)="{ item }">
            {{ useFormatTime(item.created_at) }}
        </template>

        <template #cell(actions)="{ item }">
            <div class="flex justify-end gap-2">
                <Button type="tertiary" size="xs" icon="fal fa-play" :label="ctrans('Play')" @click="play(item)" />
                <Button v-if="canEdit" type="tertiary" size="xs" icon="fal fa-pencil" :label="ctrans('Edit')" @click="edit(item)" />
            </div>
        </template>
    </Table>

    <Dialog :visible="!!playing" modal dismissableMask :header="playing?.title || playing?.vimeo_id || ctrans('Video')"
        :style="{ width: 'min(960px, 95vw)' }" @update:visible="(isVisible: boolean) => !isVisible && (playing = null)">
        <template v-if="playing">
            <video :key="playing.url" :src="playing.url" :poster="playing.poster" controls autoplay playsinline
                class="w-full max-h-[70vh] bg-black rounded" @playing="onPlaying" />
            <div class="mt-3 flex gap-6 text-sm text-gray-600 tabular-nums">
                <span>{{ ctrans("Started in") }}: {{ secondsToStart === null ? "…" : secondsToStart.toFixed(2) + " s" }}</span>
                <span>{{ ctrans("Download speed") }}: {{ downloadSpeed ?? "…" }}</span>
                <span>{{ formatSize(playing.size) }}</span>
                <a :href="playing.url" target="_blank" class="secondaryLink ml-auto">{{ ctrans("Open file") }}</a>
            </div>
        </template>
    </Dialog>

    <Dialog :visible="!!editing" modal dismissableMask :header="ctrans('Edit video')" position="top"
        :style="{ width: 'min(640px, 95vw)', marginTop: '10vh' }" @update:visible="(isVisible: boolean) => !isVisible && (editing = null)">
        <div v-if="editing" class="space-y-5 text-sm">
            <div class="flex gap-4">
                <img :src="editing.poster" alt="" class="h-20 aspect-video object-contain bg-gray-100 rounded shrink-0" />
                <div class="flex-1 space-y-3">
                    <div class="flex items-center gap-2">
                        <Select :modelValue="editLanguage" :options="languageOptions" optionLabel="label" optionValue="code"
                            size="small" class="flex-1" :aria-label="ctrans('Language')" @update:modelValue="loadLanguage" />
                        <Button v-if="editLanguage !== SOURCE_LANGUAGE" type="tertiary" size="xs" icon="fal fa-language"
                            :label="ctrans('Translate with AI')" :loading="isTranslating" @click="translateWithAi" />
                    </div>
                    <div>
                        <label for="video-title" class="block text-xs font-medium text-gray-600 mb-1">{{ ctrans("Title") }} <span class="text-red-500">*</span></label>
                        <InputText id="video-title" v-model="editTitle" class="w-full" size="small" />
                    </div>
                </div>
            </div>

            <div>
                <label for="video-description" class="block text-xs font-medium text-gray-600 mb-1">{{ ctrans("Text under the video") }}</label>
                <Textarea id="video-description" v-model="editDescription" rows="5" autoResize class="w-full" />
                <div class="mt-2 flex items-center justify-end gap-3">
                    <span v-if="isAiTranslation && !saveError" class="text-xs text-amber-600 mr-auto">{{ ctrans("AI translation: check it, then save.") }}</span>
                    <span v-if="saveError" class="text-xs text-red-600">{{ saveError }}</span>
                    <Button type="tertiary" size="xs" icon="fal fa-save" :label="ctrans('Save')" :disabled="!isChanged || !editTitle.trim()" :loading="isSaving" @click="save" />
                </div>
            </div>

            <div class="border-t border-gray-200 pt-4">
                <div class="text-xs font-medium text-gray-600 mb-2">{{ ctrans("Blog pages") }}</div>
                <div v-if="editing.pages.length" class="divide-y divide-gray-100 mb-3">
                    <div v-for="page in editing.pages" :key="page.website_id" class="flex items-center gap-3 py-2">
                        <a :href="page.url ?? undefined" target="_blank" class="font-medium text-gray-700 hover:underline">{{ page.website_name }}</a>
                        <span class="text-xs text-gray-400 uppercase">{{ page.language }}</span>
                        <span v-if="page.state !== 'live'" class="text-xs text-gray-400">{{ ctrans("offline") }}</span>
                        <Button v-if="!hasText(editing, page.language)" type="tertiary" size="xs" icon="fal fa-language"
                            :label="ctrans('Add :language text', { language: page.language_name })" @click="loadLanguage(page.language)" />
                        <a :href="page.manage_url" class="ml-auto text-xs text-gray-500 hover:underline">{{ ctrans("Manage") }}</a>
                        <Button type="tertiary" size="xs" icon="fal fa-copy"
                            :label="copiedWebsiteId === page.website_id ? ctrans('Copied') : ctrans('Copy embed code')" @click="copyEmbedCode(page)" />
                    </div>
                </div>
                <div v-if="websitesNotPublished.length" class="flex items-center gap-2">
                    <Select v-model="websiteToPublish" :options="websitesNotPublished" optionLabel="name" optionValue="id" filter autoFilterFocus
                        :placeholder="ctrans('Choose a website')" size="small" class="flex-1" />
                    <Button type="tertiary" size="xs" icon="fal fa-rocket" :label="ctrans('Publish')" :disabled="!websiteToPublish || !!websiteToPublishMissingLanguage" :loading="isPublishing" @click="publish" />
                </div>
                <div v-if="websiteToPublishMissingLanguage" class="mt-2 flex items-center gap-2 text-xs text-amber-600">
                    <span>{{ ctrans("This video has no :language title yet.", { language: websiteToPublishMissingLanguage.language_name }) }}</span>
                    <Button type="tertiary" size="xs" icon="fal fa-language" :label="ctrans('Add :language text', { language: websiteToPublishMissingLanguage.language_name })"
                        @click="loadLanguage(websiteToPublishMissingLanguage.language)" />
                </div>
                <div v-if="publishError" class="mt-2 text-xs text-red-600">{{ publishError }}</div>
            </div>
        </div>
    </Dialog>
</template>
