<script setup lang="ts">
import { ref } from "vue"
import axios from "axios"
import Select from "primevue/select"
import Dialog from "primevue/dialog"
import Checkbox from "primevue/checkbox"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck } from "@fal"
import { ctrans } from "@/Composables/useTrans"

interface WebsiteLanguage {
    id: number
    code: string
    name: string
    native_name?: string | null
}

const props = defineProps<{
    languages: WebsiteLanguage[]
    currentCode: string
    shopLanguageCode: string
    saveToProfileUrl?: string | null
    keepInUrl?: boolean
    inTopBar?: boolean
}>()

const countryOfLanguage: Record<string, string> = { en: "gb", "en-gb": "gb", cs: "cz", sv: "se", uk: "ua", da: "dk", el: "gr", et: "ee", sl: "si", ja: "jp" }
const flagUrl = (code: string) => `/flags/${countryOfLanguage[code.toLowerCase()] ?? code.toLowerCase()}.png`
const languageLabel = (code: string) => {
    const language = props.languages.find((option) => option.code === code)
    return language?.native_name || language?.name
}

const selectedCode = ref(props.currentCode)
const isSaving = ref(false)
const errorMessage = ref<string | null>(null)

const documentLanguageOffer = ref<{ code: string; name: string } | null>(null)
const alsoDocuments = ref(false)
const documentsError = ref<string | null>(null)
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
    let offer = null
    try {
        const response = await axios.patch(props.saveToProfileUrl, { language_id: language.id })
        offer = response.data?.document_language_offer ?? null
    } catch {
        if (!props.keepInUrl) {
            isSaving.value = false
            selectedCode.value = props.currentCode
            errorMessage.value = ctrans("The language could not be changed, please try again")
            return
        }
    }

    const goOn = () => (props.keepInUrl ? goToLanguageInUrl(code) : window.location.reload())

    if (offer) {
        alsoDocuments.value = false
        documentsError.value = null
        continueToLanguage = goOn
        documentLanguageOffer.value = offer
        return
    }

    goOn()
}

const isSavingDocuments = ref(false)

const closeDocumentsDialog = async () => {
    if (isSavingDocuments.value) {
        return
    }
    if (alsoDocuments.value && documentLanguageOffer.value && props.saveToProfileUrl) {
        isSavingDocuments.value = true
        try {
            await axios.patch(props.saveToProfileUrl, { document_language: documentLanguageOffer.value.code })
        } catch {
            alsoDocuments.value = false
            documentsError.value = ctrans("Your invoices language could not be changed. Try again, or change it later in your profile.")
            return
        } finally {
            isSavingDocuments.value = false
        }
    }

    documentLanguageOffer.value = null
    continueToLanguage?.()
}
</script>

<template>
    <div class="flex flex-col items-end">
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
                <span class="flex items-center gap-2">
                    <img :src="flagUrl(option.code)" alt="" class="h-3 w-4 rounded-sm object-cover" />
                    {{ option.native_name || option.name }}
                </span>
            </template>
            <template #value="{ value }">
                <span class="flex items-center gap-2 whitespace-nowrap">
                    <img :src="flagUrl(value)" alt="" class="h-3 w-4 rounded-sm object-cover" />
                    {{ languageLabel(value) }}
                </span>
            </template>
        </Select>
        <div v-if="errorMessage" class="text-red-500 text-xs mt-1">{{ errorMessage }}</div>

        <Dialog
            :visible="!!documentLanguageOffer"
            modal
            :closable="false"
            :header="ctrans('Invoices and documents')"
            :style="{ width: '26rem', maxWidth: 'calc(100vw - 2rem)' }"
            :draggable="false"
        >
            <div class="space-y-3 text-sm text-gray-700">
                <p>{{ ctrans("Your invoices and documents stay in their current language unless you choose otherwise.") }}</p>
                <label class="flex cursor-pointer items-center gap-2">
                    <Checkbox v-model="alsoDocuments" binary inputId="also-documents-language" />
                    <span>{{ ctrans("Also issue my invoices and documents in :language", { language: documentLanguageOffer?.name ?? "" }) }}</span>
                </label>
                <p class="text-xs text-gray-500">{{ ctrans("You can change this any time in your profile.") }}</p>
                <div v-if="documentsError" class="text-red-500 text-xs">{{ documentsError }}</div>
            </div>
            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="primary" full :label="ctrans('Continue')" :loading="isSavingDocuments" @click="closeDocumentsDialog">
                        <template #icon>
                            <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </div>
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.website-language-switch-topbar {
    background: transparent;
    border-color: transparent;
    box-shadow: none;
}

.website-language-switch-topbar :deep(.p-select-label),
.website-language-switch-topbar :deep(.p-select-dropdown) {
    color: inherit;
}

.website-language-switch-topbar :deep(.p-select-label) {
    flex: none;
    width: auto;
    padding-right: 0.375rem;
    font-size: inherit;
    line-height: inherit;
}

.website-language-switch-topbar :deep(.p-select-dropdown) {
    width: auto;
    padding-right: 0.5rem;
}

.website-language-switch-topbar.p-disabled {
    background: transparent;
    opacity: 1;
}

.website-language-switch-topbar.p-disabled :deep(.p-select-label),
.website-language-switch-topbar.p-disabled :deep(.p-select-dropdown) {
    color: inherit;
}

.website-language-switch-topbar {
    --p-select-hover-border-color: transparent;
    --p-select-focus-border-color: transparent;
}
</style>
