<script setup lang="ts">
import { onBeforeUnmount, ref } from "vue"
import axios from "axios"
import Select from "@/Components/Pure/Select.vue"
import Popover from "primevue/popover"
import Checkbox from "primevue/checkbox"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck } from "@fal"
import { ctrans } from "@/Composables/useTrans"

interface DocumentsOffer {
    title: string
    body: string
    checkbox: string
    hint: string
    continue: string
    back: string
    error: string
}

interface WebsiteLanguage {
    id: number
    code: string
    name: string
    native_name?: string | null
    documents_offer?: DocumentsOffer | null
}

const props = defineProps<{
    languages: WebsiteLanguage[]
    currentCode: string
    shopLanguageCode: string
    saveToProfileUrl?: string | null
    documentsLanguage?: string | null
    keepInUrl?: boolean
    inTopBar?: boolean
}>()

const countryOfLanguage: Record<string, string> = { en: "gb", "en-gb": "gb", cs: "cz", sv: "se", uk: "ua", da: "dk", el: "gr", et: "ee", sl: "si", ja: "jp", nb: "no", hi: "in", ne: "np", "zh-hans": "cn", ar: "ae", he: "il", ko: "kr", "zh-hant": "tw", vi: "vn", ms: "my", ur: "pk", bn: "bd" }
const flagUrl = (code: string) => `/flags/${countryOfLanguage[code.toLowerCase()] ?? code.toLowerCase()}.png`
const languageLabel = (code: string) => {
    const language = props.languages.find((option) => option.code === code)
    return language?.native_name || language?.name
}

const selectedCode = ref(props.currentCode)
const isSaving = ref(false)
const errorMessage = ref<string | null>(null)

const documentsOffer = ref<{ code: string; texts: DocumentsOffer } | null>(null)
const alsoDocuments = ref(false)
const documentsError = ref<string | null>(null)
const isSavingDocuments = ref(false)
const switchAnchor = ref<HTMLElement | null>(null)
const documentsPopover = ref<InstanceType<typeof Popover> | null>(null)
let languageSaved: Promise<{ saved: boolean; offersDocuments: boolean }> | null = null
let continueToLanguage: (() => void) | null = null

const goToLanguageInUrl = (code: string) => {
    const url = new URL(window.location.href)
    if (code === props.shopLanguageCode) {
        url.searchParams.delete("locale")
    } else {
        url.searchParams.set("locale", code)
    }
    window.location.assign(url.toString())
}

const cannotSave = () => {
    isSaving.value = false
    selectedCode.value = props.currentCode
    errorMessage.value = ctrans("The language could not be changed, please try again")
}

const closeDocumentsOffer = () => {
    documentsOffer.value = null
    documentsPopover.value?.hide()
}

const showDocumentsOffer = (code: string, texts: DocumentsOffer) => {
    alsoDocuments.value = false
    documentsError.value = null
    documentsOffer.value = { code, texts }
    documentsPopover.value?.show({ currentTarget: switchAnchor.value } as unknown as Event, switchAnchor.value)
}

let documentsOfferListeners: AbortController | null = null

const closeOnPressOutside = (event: MouseEvent) => {
    const isInsideOffer = event.target instanceof Element && event.target.closest(".p-popover")
    if (!isInsideOffer && !isSavingDocuments.value) {
        documentsPopover.value?.hide()
    }
}

const onDocumentsOfferShown = () => {
    const popover = documentsPopover.value as unknown as {
        alignOverlay: () => void
        unbindScrollListener: () => void
        unbindResizeListener: () => void
    }
    popover.unbindScrollListener()
    popover.unbindResizeListener()

    documentsOfferListeners?.abort()
    documentsOfferListeners = new AbortController()
    const { signal } = documentsOfferListeners
    document.addEventListener("mousedown", closeOnPressOutside, { capture: true, signal })
    document.addEventListener("scroll", () => popover.alignOverlay(), { capture: true, passive: true, signal })
    window.addEventListener("resize", () => popover.alignOverlay(), { signal })
}

onBeforeUnmount(() => documentsOfferListeners?.abort())

const onDocumentsOfferHidden = () => {
    documentsOfferListeners?.abort()
    if (documentsOffer.value && !isSavingDocuments.value) {
        backFromDocumentsOffer()
    }
}

const onChange = async (code: string) => {
    errorMessage.value = null
    const language = props.languages.find((option) => option.code === code)
    if (!language) {
        return
    }

    if (!props.saveToProfileUrl) {
        goToLanguageInUrl(code)
        return
    }

    isSaving.value = true
    const goOn = () => (props.keepInUrl ? goToLanguageInUrl(code) : window.location.reload())
    const saving = axios.patch(props.saveToProfileUrl, { language_id: language.id }).then(
        (response) => ({ saved: true, offersDocuments: !!response.data?.document_language_offer }),
        () => ({ saved: false, offersDocuments: false })
    )

    if (language.documents_offer && props.documentsLanguage && code !== props.documentsLanguage) {
        languageSaved = saving
        continueToLanguage = goOn
        showDocumentsOffer(code, language.documents_offer)

        const { saved, offersDocuments } = await saving
        if (documentsOffer.value?.code !== code || offersDocuments) {
            return
        }
        closeDocumentsOffer()
        if (!saved && !props.keepInUrl) {
            cannotSave()
            return
        }
        goOn()
        return
    }

    const { saved, offersDocuments } = await saving
    if (!saved && !props.keepInUrl) {
        cannotSave()
        return
    }
    if (offersDocuments && language.documents_offer) {
        languageSaved = saving
        continueToLanguage = goOn
        showDocumentsOffer(code, language.documents_offer)
        return
    }
    goOn()
}

const backFromDocumentsOffer = async () => {
    if (isSavingDocuments.value || !documentsOffer.value) {
        return
    }
    const previousLanguage = props.languages.find((option) => option.code === props.currentCode)
    isSavingDocuments.value = true
    try {
        const { saved } = (await languageSaved) ?? { saved: false }
        if (saved && previousLanguage && props.saveToProfileUrl) {
            await axios.patch(props.saveToProfileUrl, { language_id: previousLanguage.id })
        }
    } catch {
        closeDocumentsOffer()
        continueToLanguage?.()
        return
    } finally {
        isSavingDocuments.value = false
    }

    closeDocumentsOffer()
    isSaving.value = false
    selectedCode.value = props.currentCode
}

const continueFromDocumentsOffer = async () => {
    if (isSavingDocuments.value || !documentsOffer.value) {
        return
    }
    isSavingDocuments.value = true
    try {
        await languageSaved
        if (alsoDocuments.value && props.saveToProfileUrl) {
            await axios.patch(props.saveToProfileUrl, { document_language: documentsOffer.value.code })
        }
    } catch {
        alsoDocuments.value = false
        documentsError.value = documentsOffer.value.texts.error
        return
    } finally {
        isSavingDocuments.value = false
    }

    closeDocumentsOffer()
    continueToLanguage?.()
}
</script>

<template>
    <div class="flex flex-col items-end">
        <div ref="switchAnchor">
            <Select
                v-model="selectedCode"
                :options="languages"
                optionLabel="name"
                optionValue="code"
                :loading="isSaving"
                :disabled="isSaving"
                :aria-label="ctrans('Language')"
                size="small"
                :class="inTopBar ? 'website-language-switch-topbar' : ''"
                @update:modelValue="onChange"
            >
                <template #option="{ option }">
                    <span class="flex w-full items-center gap-2">
                        <img :src="flagUrl(option.code)" alt="" class="h-3 w-4 rounded-sm object-cover" />
                        {{ option.native_name || option.name }}
                        <FontAwesomeIcon v-if="option.code === selectedCode" :icon="faCheck" class="ml-auto pl-3 text-gray-500" fixed-width aria-hidden="true" />
                    </span>
                </template>
                <template #value="{ value }">
                    <span class="flex items-center gap-2 whitespace-nowrap">
                        <img :src="flagUrl(value)" alt="" class="h-3 w-4 rounded-sm object-cover" />
                        {{ languageLabel(value) }}
                    </span>
                </template>
            </Select>
        </div>
        <div v-if="errorMessage" class="text-red-500 text-xs mt-1">{{ errorMessage }}</div>

        <Popover ref="documentsPopover" :dismissable="false" :closeOnEscape="!isSavingDocuments" @show="onDocumentsOfferShown" @hide="onDocumentsOfferHidden">
            <div v-if="documentsOffer" class="w-80 max-w-[calc(100vw-2rem)] space-y-3 text-sm text-gray-700">
                <div class="font-semibold text-gray-900">{{ documentsOffer.texts.title }}</div>
                <p>{{ documentsOffer.texts.body }}</p>
                <label class="flex cursor-pointer items-center gap-2">
                    <Checkbox v-model="alsoDocuments" binary inputId="also-documents-language" />
                    <span>{{ documentsOffer.texts.checkbox }}</span>
                </label>
                <p class="text-xs text-gray-500">{{ documentsOffer.texts.hint }}</p>
                <div v-if="documentsError" class="text-red-500 text-xs">{{ documentsError }}</div>
                <div class="flex gap-2">
                    <Button type="tertiary" :label="documentsOffer.texts.back" :disabled="isSavingDocuments" @click="backFromDocumentsOffer" />
                    <Button type="primary" full :label="documentsOffer.texts.continue" :loading="isSavingDocuments" @click="continueFromDocumentsOffer">
                        <template #icon>
                            <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </div>
            </div>
        </Popover>
    </div>
</template>

<style scoped>
.website-language-switch-topbar {
    background: transparent;
    border-color: transparent;
    box-shadow: none;
}

.website-language-switch-topbar :deep(.app-select-label),
.website-language-switch-topbar :deep(.app-select-dropdown) {
    color: inherit;
}

.website-language-switch-topbar :deep(.app-select-label) {
    flex: none;
    width: auto;
    padding-right: 0.375rem;
    font-size: inherit;
    line-height: inherit;
}

.website-language-switch-topbar :deep(.app-select-dropdown) {
    width: auto;
    padding-right: 0.5rem;
}

.website-language-switch-topbar.app-select-disabled {
    background: transparent;
    opacity: 1;
}

.website-language-switch-topbar.app-select-disabled :deep(.app-select-label),
.website-language-switch-topbar.app-select-disabled :deep(.app-select-dropdown) {
    color: inherit;
}

.website-language-switch-topbar:hover,
.website-language-switch-topbar.app-select-focus,
.website-language-switch-topbar.app-select-open {
    border-color: transparent;
}
</style>
