<script setup lang="ts">
import { computed, ref, nextTick, defineAsyncComponent, onMounted, onUnmounted } from "vue"
import { Head, useForm } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import {
    faPlus,
    faXmark,
    faImage,
    faVideo,
    faFilePdf,
    faLink,
    faPhone,
    faReply,
    faCircleInfo,
    faUpload,
    faCopy,
    faArrowUp,
    faArrowDown,
    faCheck,
    faArrowUpRightFromSquare,
    faFaceSmile,
} from "@fortawesome/free-solid-svg-icons"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PureInput from "@/Components/Pure/PureInput.vue"
import PureMultiselect from "@/Components/Pure/PureMultiselect.vue"
import WhatsappTemplatePreview from "@/Components/Chat/WhatsappTemplatePreview.vue"
import { Textarea, Message } from "primevue"
import Select from "@/Components/Pure/Select.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import { capitalize } from "@/Composables/capitalize"
import { useCopyText } from "@/Composables/useCopyText"
import { notify } from "@kyvg/vue3-notification"

const EmojiPicker = defineAsyncComponent(() => import("@/Components/Messaging/EmojiPicker.vue"))

const props = defineProps<{
    title: string
    pageHead: object
    languages: { value: string; label: string; flag?: string | null; is_active?: boolean }[]
    mergeTags: { name: string; value: string; example: string; group: string }[]
    notificationOutboxes: { value: string; label: string; tags: string[] }[]
    mediaRules: Record<string, { mime_types: string[]; extensions: string[]; max_kb: number; accept: string }>
    submitRoute: { name: string; parameters: (string | number)[] | Record<string, any> }
    draftRoute: { name: string; parameters: (string | number)[] | Record<string, any> }
    sourceTemplateId?: number | null
    variantOf?: {
        name: string
        language: string
        languages: string[]
        input: Record<string, any>
        header_media?: { name: string; url?: any } | null
    } | null
    draft?: {
        id: number
        name: string
        category?: "MARKETING" | "UTILITY" | null
        outbox_code?: string | null
        language?: string | null
        header_format?: "NONE" | "TEXT" | "IMAGE" | "VIDEO" | "DOCUMENT" | null
        header_text?: string | null
        body?: string | null
        footer?: string | null
        buttons?: TemplateButton[] | null
        header_media?: { name: string; url?: any } | null
    } | null
    isConfigured: boolean
    canUploadMedia: boolean
    businessName: string
}>()

// Static and dynamic links are the same WhatsApp type; splitting them here makes the
// choice obvious, and they are folded back into URL on submit.
type ButtonKind = "QUICK_REPLY" | "URL" | "URL_DYNAMIC" | "PHONE_NUMBER"

interface TemplateButton {
    type: ButtonKind
    text: string
    url?: string
    url_example?: string
    phone_number?: string
}

// A draft carries the builder input it was saved with; a language variant carries the
// wording of the template it copies, minus the language itself.
const reusedHeaderMedia = computed(() => props.draft?.header_media ?? props.variantOf?.header_media ?? null)

const reusedHeaderMediaUrl = computed<string | null>(() => {
    const url = reusedHeaderMedia.value?.url

    if (!url) return null

    return typeof url === "string" ? url : url.original ?? null
})

const seed: Record<string, any> = props.draft ?? (props.variantOf ? { name: props.variantOf.name, ...props.variantOf.input } : {})

const form = useForm<{
    name: string
    category: "MARKETING" | "UTILITY"
    outbox_code: string | null
    language: string
    header_format: "NONE" | "TEXT" | "IMAGE" | "VIDEO" | "DOCUMENT"
    header_text: string
    header_example: string
    header_media: File | null
    body: string
    footer: string
    buttons: TemplateButton[]
    source_template_id: number | null
}>({
    name: seed.name ?? "",
    category: seed.category ?? "MARKETING",
    outbox_code: seed.outbox_code ?? null,
    language: props.draft?.language ?? props.languages[0]?.value ?? "en_GB",
    header_format: seed.header_format ?? "NONE",
    header_text: seed.header_text ?? "",
    header_example: "",
    header_media: null,
    body: seed.body ?? "",
    footer: seed.footer ?? "",
    buttons: seed.buttons ?? [],
    source_template_id: props.sourceTemplateId ?? null,
})

const CATEGORIES = [
    {
        value: "MARKETING",
        label: ctrans("Marketing"),
        hint: ctrans("Offers, promotions, announcements, newsletters. Customers can opt out."),
    },
    {
        value: "UTILITY",
        label: ctrans("Utility"),
        hint: ctrans("About an existing order or account — confirmations, updates, reminders."),
    },
] as const

const HEADER_FORMATS = [
    { value: "NONE", label: ctrans("None"), icon: null },
    { value: "TEXT", label: ctrans("Text"), icon: null },
    { value: "IMAGE", label: ctrans("Image"), icon: faImage },
    { value: "VIDEO", label: ctrans("Video"), icon: faVideo },
    { value: "DOCUMENT", label: ctrans("PDF"), icon: faFilePdf },
] as const

const BUTTON_TYPES = [
    {
        value: "QUICK_REPLY",
        label: ctrans("Quick reply"),
        icon: faReply,
        hint: ctrans("Send response text — e.g. \"Yes\" or \"More info\""),
    },
    {
        value: "URL",
        label: ctrans("Static URL"),
        icon: faArrowUpRightFromSquare,
        hint: ctrans("Static link to a webpage"),
    },
    {
        value: "URL_DYNAMIC",
        label: ctrans("Dynamic URL"),
        icon: faLink,
        hint: ctrans("Link ending in a placeholder, e.g. an order id"),
    },
    {
        value: "PHONE_NUMBER",
        label: ctrans("Phone number"),
        icon: faPhone,
        hint: ctrans("Initiates a call on click"),
    },
] as const

const buttonTypeOptions = BUTTON_TYPES.map((type) => ({ value: type.value, label: type.label }))

const buttonHint = (type: ButtonKind) => BUTTON_TYPES.find((entry) => entry.value === type)?.hint ?? ""

const buttonIcon = (type: ButtonKind) => BUTTON_TYPES.find((entry) => entry.value === type)?.icon ?? faReply

const isLinkButton = (type: ButtonKind) => type === "URL" || type === "URL_DYNAMIC"

const linkButtonCount = computed(() => form.buttons.filter((button) => isLinkButton(button.type)).length)

const moveButton = (index: number, offset: number) => {
    const target = index + offset

    if (target < 0 || target >= form.buttons.length) return

    const buttons = [...form.buttons]
    const [moved] = buttons.splice(index, 1)
    buttons.splice(target, 0, moved)
    form.buttons = buttons
}

// The name is what Meta stores, and it only accepts lowercase, digits and underscores.
// Normalising as the user types beats rejecting their input afterwards.
const templateName = computed({
    get: () => form.name,
    set: (value: string) => {
        form.name = (value ?? "")
            .toLowerCase()
            .replace(/[^a-z0-9_\s]/g, "")
            .replace(/\s+/g, "_")
    },
})

const placeholders = (text: string): number[] => {
    const found = [...(text ?? "").matchAll(/\{\{(\d+)\}\}/g)]
    return found.map((m) => Number(m[1]))
}

const bodyRef = ref<any>()

// PrimeVue's Textarea is a component, so the underlying element comes from $el.
const bodyElement = (): HTMLTextAreaElement | null => bodyRef.value?.$el ?? bodyRef.value ?? null

const isTagPickerOpen = ref(false)
const tagSearch = ref("")
const tagPickerContainer = ref<HTMLElement | null>(null)

const selectedNotification = computed(() =>
    props.notificationOutboxes.find((outbox) => outbox.value === form.outbox_code) ?? null
)

const availableTags = computed(() =>
    selectedNotification.value
        ? props.mergeTags.filter((tag) => selectedNotification.value!.tags.includes(tag.value))
        : props.mergeTags
)

const filteredTags = computed(() => {
    const term = tagSearch.value.trim().toLowerCase()

    return term ? availableTags.value.filter((tag) => tag.name.toLowerCase().includes(term)) : availableTags.value
})

const unavailableTags = computed(() => {
    if (!selectedNotification.value) return []

    const found = [...`${form.body} ${form.header_format === "TEXT" ? form.header_text : ""}`.matchAll(/\[([^\[\]]+)\]/g)]
        .map((match) => `[${match[1]}]`)

    return [...new Set(found)].filter((token) =>
        props.mergeTags.some((tag) => tag.value === token) && !selectedNotification.value!.tags.includes(token)
    )
})

// With this many tags a flat list is hard to scan, so the picker keeps the grouping the
// enum already defines: Customer, Shop, Order, Invoice, Delivery, Agent.
const groupedTags = computed(() => {
    const groups: { group: string; tags: typeof props.mergeTags }[] = []

    filteredTags.value.forEach((tag) => {
        const existing = groups.find((entry) => entry.group === tag.group)

        if (existing) {
            existing.tags.push(tag)
        } else {
            groups.push({ group: tag.group, tags: [tag] })
        }
    })

    return groups
})

const insertTag = (token: string) => {
    const el = bodyElement()
    const at = el?.selectionStart ?? form.body.length
    const end = el?.selectionEnd ?? at

    form.body = form.body.slice(0, at) + token + form.body.slice(end)
    isTagPickerOpen.value = false
    tagSearch.value = ""

    nextTick(() => {
        el?.focus()
        const caret = at + token.length
        el?.setSelectionRange(caret, caret)
    })
}

// Only the tags actually used, in first-appearance order — the same order the backend
// turns into {{1}}, {{2}} when it submits to Meta.
const usedTags = computed(() => {
    const found = [...form.body.matchAll(/\[([^\[\]]+)\]/g)].map((match) => match[1])
    const seen: string[] = []

    found.forEach((name) => {
        if (!seen.includes(name)) seen.push(name)
    })

    return seen
        .map((name) => props.mergeTags.find((tag) => tag.value === `[${name}]`))
        .filter(Boolean) as { name: string; value: string; example: string }[]
})

const unknownTags = computed(() => {
    const found = [...form.body.matchAll(/\[([^\[\]]+)\]/g)].map((match) => match[1])

    return [...new Set(found)].filter((name) => !props.mergeTags.some((tag) => tag.value === `[${name}]`))
})

const isKnownTag = (name: string | undefined) => !!name && props.mergeTags.some((tag) => tag.value === `[${name}]`)

const bodyVariablePlacementError = computed(() => {
    const text = form.body.trim()

    if (isKnownTag(text.match(/^\[([^\[\]]+)\]/)?.[1])) {
        return ctrans("The message cannot start with a variable. Put some text before it.")
    }

    if (isKnownTag(text.match(/\[([^\[\]]+)\]$/)?.[1])) {
        return ctrans("The message cannot end with a variable. Put some text after it, even a full stop.")
    }

    return ""
})

const handleClickOutsideTags = (event: MouseEvent) => {
    if (isTagPickerOpen.value && tagPickerContainer.value && !tagPickerContainer.value.contains(event.target as Node)) {
        isTagPickerOpen.value = false
    }
}

// Meta reviews the template in the language it is written for, and a body in the wrong
// language is a common rejection, so every text field says which language it expects.
const languageLabel = computed(
    () => props.languages.find((language) => language.value === form.language)?.label ?? ""
)

const bodyPlaceholder = computed(() => ctrans("Enter text in :language", { language: languageLabel.value }))

const headerPlaceholder = computed(() =>
    ctrans("Add a short line of text to the header of your message in :language", { language: languageLabel.value })
)

const footerPlaceholder = computed(() =>
    ctrans("Add a short line of text to the bottom of your message in :language", { language: languageLabel.value })
)

/**
 * Wraps the selection in WhatsApp's markers, or drops an empty pair with the caret in
 * the middle so the agent can simply keep typing.
 */
const applyFormat = (marker: string, closing = marker) => {
    const el = bodyElement()

    if (!el) return

    const start = el.selectionStart ?? form.body.length
    const end = el.selectionEnd ?? start
    const selected = form.body.slice(start, end)

    form.body = form.body.slice(0, start) + marker + selected + closing + form.body.slice(end)

    nextTick(() => {
        el.focus()
        const caret = start + marker.length + selected.length
        el.setSelectionRange(caret, caret)
    })
}

const FORMAT_ACTIONS = [
    { label: "B", marker: "*", title: ctrans("Bold"), class: "font-bold" },
    { label: "I", marker: "_", title: ctrans("Italic"), class: "italic" },
    { label: "S", marker: "~", title: ctrans("Strikethrough"), class: "line-through" },
    { label: "</>", marker: "```", title: ctrans("Monospace"), class: "font-mono text-[10px]" },
]

const showEmojiPicker = ref(false)
const emojiPickerContainer = ref<HTMLElement | null>(null)

const pickEmoji = (emoji: string) => {
    const el = bodyElement()

    if (!el) {
        form.body += emoji
        return
    }

    const start = el.selectionStart ?? form.body.length
    const end = el.selectionEnd ?? start

    form.body = form.body.slice(0, start) + emoji + form.body.slice(end)

    nextTick(() => {
        el.focus()
        const caret = start + emoji.length
        el.setSelectionRange(caret, caret)
    })
}

const handleClickOutsideEmoji = (event: MouseEvent) => {
    if (showEmojiPicker.value && emojiPickerContainer.value && !emojiPickerContainer.value.contains(event.target as Node)) {
        showEmojiPicker.value = false
    }
}

onMounted(() => {
    document.addEventListener("click", handleClickOutsideEmoji)
    document.addEventListener("click", handleClickOutsideTags)
})

onUnmounted(() => {
    document.removeEventListener("click", handleClickOutsideEmoji)
    document.removeEventListener("click", handleClickOutsideTags)
})

const isFormatHelpOpen = ref(false)

// WhatsApp renders these markers on the customer's phone; in Aiku the agent sees the raw
// characters, which is exactly why this cheatsheet is worth showing. Each row styles its
// own label so the effect is demonstrated rather than described.
const FORMAT_HELP = [
    { style: ctrans("Italic"), syntax: "_text_", class: "italic" },
    { style: ctrans("Bold"), syntax: "*text*", class: "font-bold" },
    { style: ctrans("Strikethrough"), syntax: "~text~", class: "line-through" },
    { style: ctrans("Monospace"), syntax: "```text```", class: "font-mono" },
    { style: ctrans("Bullet list"), syntax: "- text", class: "", prefix: "•" },
    { style: ctrans("Numbered list"), syntax: "1. text", class: "", prefix: "1." },
    { style: ctrans("Quote"), syntax: "> text", class: "", quote: true },
    { style: ctrans("Inline code"), syntax: "`text`", class: "font-mono text-[#c7254e] bg-[#f9f2f4] rounded px-1 py-0.5" },
]

const addButton = (type: ButtonKind) => {
    if (form.buttons.length >= 10) return

    form.buttons.push({
        type,
        text: "",
        url: type === "URL_DYNAMIC" ? "https://www.ancientwisdom.biz/order/{{1}}" : "",
        url_example: "",
        phone_number: "",
    })
}

const removeButton = (index: number) => form.buttons.splice(index, 1)

const mediaPreview = ref<string | null>(null)

const headerImagePreview = computed<string | null>(() => {
    if (form.header_format !== "IMAGE") return null
    if (form.header_media) return mediaPreview.value

    return reusedHeaderMediaUrl.value
})

const headerMediaRule = computed(() => {
    const key = form.header_format.toLowerCase()

    return props.mediaRules?.[key === "document" ? "document" : key] ?? null
})

const headerAccept = computed(() => headerMediaRule.value?.accept ?? "")

const onMediaSelect = (event: Event) => {
    const file = (event.target as HTMLInputElement)?.files?.[0] ?? null

    if (file && headerMediaRule.value) {
        const rule = headerMediaRule.value

        if (!rule.mime_types.includes(file.type)) {
            notify({
                title: ctrans("Failed"),
                text: ctrans("WhatsApp accepts :formats here.", { formats: rule.extensions.join(", ") }),
                type: "error",
            })
            ;(event.target as HTMLInputElement).value = ""
            return
        }

        if (file.size > rule.max_kb * 1024) {
            notify({
                title: ctrans("Failed"),
                text: ctrans("Maximum size is :size MB.", { size: Math.round(rule.max_kb / 1024) }),
                type: "error",
            })
            ;(event.target as HTMLInputElement).value = ""
            return
        }
    }

    form.header_media = file

    if (mediaPreview.value) URL.revokeObjectURL(mediaPreview.value)
    mediaPreview.value = file && form.header_format === "IMAGE" ? URL.createObjectURL(file) : null
}

const nameError = computed(() => {
    if (!form.name) return ""
    return /^[a-z0-9_]+$/.test(form.name) ? "" : ctrans("Only lowercase letters, numbers and underscores.")
})

const canSubmit = computed(() =>
    props.isConfigured
    && !!form.name
    && !nameError.value
    && !!form.body.trim()
    && unknownTags.value.length === 0
    && !bodyVariablePlacementError.value
    && unavailableTags.value.length === 0
    && linkButtonCount.value <= 2
    && form.buttons.every((button) =>
        !!button.text.trim()
        && (!isLinkButton(button.type) || !!button.url?.trim())
        && (button.type !== "URL_DYNAMIC" || (!!button.url_example?.trim() && button.url!.trim().endsWith("{{1}}")))
        && (button.type !== "PHONE_NUMBER" || !!button.phone_number?.trim())
    )
)

const payload = (data: Record<string, any>) => ({
    ...data,
    header_text: data.header_format === "TEXT" ? data.header_text : "",
    header_media: ["IMAGE", "VIDEO", "DOCUMENT"].includes(data.header_format) ? data.header_media : null,
    buttons: data.buttons.map((button: TemplateButton) => ({
        ...button,
        type: button.type === "URL_DYNAMIC" ? "URL" : button.type,
    })),
})

// Both buttons drive the same form, so `form.processing` alone cannot say which one is
// running — each tracks its own flag to spin on its own.
const isSubmitting = ref(false)
const isSavingDraft = ref(false)

const submit = () => {
    isSubmitting.value = true

    form.transform(payload).post(route(props.submitRoute.name, props.submitRoute.parameters), {
        preserveScroll: true,
        forceFormData: true,
        onFinish: () => (isSubmitting.value = false),
    })
}

// A draft never reaches Meta, so it is saved even when the builder is incomplete — only
// the name is needed to tell one draft from another.
const saveDraft = () => {
    isSavingDraft.value = true

    form.transform(payload).post(route(props.draftRoute.name, props.draftRoute.parameters), {
        preserveScroll: true,
        forceFormData: true,
        onFinish: () => (isSavingDraft.value = false),
    })
}

// These carry literal {{n}} tokens, which Vue would try to interpret if they sat in the
// template, so they are built here and only referenced above.
const COPY = {
    dynamicUrlHint: ctrans("The link must end with {{1}} — WhatsApp appends the value, it does not replace inside the URL."),
    notificationTooltip: ctrans("Aiku sends some messages by itself, such as the order confirmation or the dispatch notice. Each one only knows its own details: a dispatch notice has tracking, a back in stock notice has the products. Choosing one here hides the variables it cannot fill, so the template never sends with an empty value. Leave it empty for templates you send by hand or in campaigns. You still link the approved template to the notification under Customer notifications > WhatsApp."),
    tagsExplainer: ctrans("WhatsApp only understands numbered slots, so Aiku turns the names above into {{1}}, {{2}} when submitting. The samples are what Meta's reviewer sees."),
}

const variableToken = (index: number) => `{{${index + 1}}}`

// Accent colours come from the tenant theme (the layout exposes them as CSS variables),
// so the page follows whatever palette the workspace uses instead of a hardcoded brand.
const themeText = { color: "var(--theme-color-4-ink, var(--theme-color-4))" }

const themeActiveCard = {
    borderColor: "var(--theme-color-4)",
    backgroundColor: "color-mix(in srgb, var(--theme-color-4) 5%, white)",
}

</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <div class="w-full max-w-5xl mx-auto px-4 sm:px-6 py-8">
        <Message v-if="!isConfigured" severity="warn" :closable="false" class="mb-6">
            {{ ctrans("Set the WhatsApp WABA ID in the shop settings before creating templates.") }}
        </Message>

        <div class="flex flex-col lg:flex-row gap-10 xl:gap-14">
            <!-- LEFT: builder -->
            <div class="flex-1 min-w-0 lg:max-w-[600px]">
                <!-- Basics -->
                <section class="space-y-6">
                    <Message v-if="variantOf" severity="info" :closable="false" class="text-xs">
                        {{ ctrans("Writing the :language version of :name. The wording below was copied from it — translate it, keep the same variables.", {
                            language: variantOf.language, name: variantOf.name,
                        }) }}
                    </Message>

                    <div>
                        <label class="block text-sm font-semibold text-gray-800">{{ ctrans("Template name") }} <span class="text-red-500">*</span></label>
                        <p class="text-xs text-gray-400 mt-0.5 mb-2">
                            {{ variantOf
                                ? ctrans("Every language of a template shares one name.")
                                : ctrans("The name is used for internal purposes only") }}
                        </p>
                        <PureInput v-model="templateName" placeholder="birthday_30_percent" :disabled="!!variantOf" />
                        <p v-if="nameError" class="mt-1.5 text-xs text-red-500">{{ nameError }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-800">{{ ctrans("Template category") }}</label>
                        <p class="text-xs text-gray-400 mt-0.5 mb-2">
                            {{ ctrans("Choose what kind of message this is — Meta reviews it against the category") }}
                        </p>
                        <div class="grid sm:grid-cols-2 gap-3">
                            <button v-for="category in CATEGORIES" :key="category.value" type="button"
                                @click="form.category = category.value"
                                class="relative text-left rounded-xl border p-3.5 transition"
                                :class="form.category === category.value ? '' : 'border-gray-200 hover:border-gray-300'"
                                :style="form.category === category.value ? themeActiveCard : {}">
                                <span v-if="form.category === category.value"
                                    class="absolute top-3 right-3 w-4 h-4 rounded-full flex items-center justify-center text-white"
                                    :style="{ backgroundColor: 'var(--theme-color-4)' }">
                                    <FontAwesomeIcon :icon="faCheck" class="text-[8px]" fixed-width />
                                </span>
                                <div class="text-sm font-medium text-gray-800 pr-6">{{ category.label }}</div>
                                <div class="text-xs text-gray-500 mt-1 leading-snug">{{ category.hint }}</div>
                            </button>
                        </div>
                    </div>

                    <div v-if="notificationOutboxes.length">
                        <label class="flex items-center gap-1.5 text-sm font-semibold text-gray-800">
                            {{ ctrans("Use for automatic notification") }}
                            <FontAwesomeIcon :icon="faCircleInfo" class="text-xs text-gray-400 cursor-help" fixed-width
                                v-tooltip="COPY.notificationTooltip" />
                        </label>
                        <p class="text-xs text-gray-400 mt-0.5 mb-2">
                            {{ ctrans("Pick the customer notification this template will be sent by, so only the variables it can fill in are offered") }}
                        </p>
                        <Select v-model="form.outbox_code" :options="notificationOutboxes" optionLabel="label"
                            optionValue="value" showClear class="w-full"
                            :placeholder="ctrans('Not used for automatic notifications')" />
                        <p v-if="selectedNotification && form.category !== 'UTILITY'" class="mt-1.5 text-xs text-amber-600">
                            {{ ctrans("Automatic notifications only send UTILITY templates. Choose Utility above.") }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-800">{{ ctrans("Language") }}</label>
                        <p class="text-xs text-gray-400 mt-0.5 mb-2">
                            {{ ctrans("Languages your shops already use are listed first") }}
                        </p>
                        <PureMultiselect v-model="form.language" :options="languages" searchable
                            :placeholder="ctrans('Search language…')" />
                    </div>
                </section>

                <hr class="border-gray-100 my-8" />

                <!-- Header -->
                <section class="space-y-3">
                    <div>
                        <label class="block text-sm font-semibold text-gray-800">
                            {{ ctrans("Header") }}
                            <span class="ml-1.5 text-xs font-normal text-gray-400">{{ ctrans("Optional") }}</span>
                        </label>
                        <p class="text-xs text-gray-400 mt-0.5">
                            {{ ctrans("A short title or a picture shown above the message") }}
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button v-for="format in HEADER_FORMATS" :key="format.value" type="button"
                            @click="form.header_format = format.value"
                            :disabled="!canUploadMedia && ['IMAGE', 'VIDEO', 'DOCUMENT'].includes(format.value)"
                            class="inline-flex items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-xs transition disabled:opacity-40 disabled:cursor-not-allowed"
                            :class="form.header_format === format.value ? 'font-medium' : 'border-gray-200 text-gray-600 hover:border-gray-300'"
                            :style="form.header_format === format.value ? { ...themeActiveCard, ...themeText } : {}">
                            <FontAwesomeIcon v-if="format.icon" :icon="format.icon" class="text-[11px]" fixed-width />
                            {{ format.label }}
                        </button>
                    </div>

                    <p v-if="!canUploadMedia" class="flex items-start gap-1.5 text-xs text-gray-400">
                        <FontAwesomeIcon :icon="faCircleInfo" class="mt-0.5" fixed-width />
                        {{ ctrans("Media headers need WHATSAPP_APP_ID configured, so only text headers are available right now.") }}
                    </p>

                    <div v-if="form.header_format === 'TEXT'" class="space-y-2">
                        <PureInput v-model="form.header_text" :maxLength="60" counter
                            :placeholder="headerPlaceholder" />
                        <div class="text-xs text-gray-400">
                            {{ ctrans("You can use one variable here — insert it from the message toolbar below.") }}
                        </div>
                    </div>

                    <div v-else-if="form.header_format !== 'NONE'" class="space-y-2">
                        <label
                            class="flex items-center justify-center gap-2 rounded-xl border border-dashed border-gray-300 px-4 py-6 text-xs text-gray-500 cursor-pointer hover:border-gray-400 hover:text-gray-600 transition">
                            <FontAwesomeIcon :icon="faUpload" class="text-sm" fixed-width />
                            {{ form.header_media
                                ? form.header_media.name
                                : reusedHeaderMedia
                                    ? ctrans("Replace :file", { file: reusedHeaderMedia.name })
                                    : ctrans("Upload a sample file for Meta to review") }}
                            <input type="file" class="hidden" @change="onMediaSelect"
                                :accept="headerAccept" />
                        </label>

                        <p v-if="draft?.header_media && !form.header_media" class="text-[11px] text-gray-400">
                            {{ ctrans("The saved file is kept unless you pick another one.") }}
                        </p>
                        <p v-else-if="variantOf?.header_media && !form.header_media" class="text-[11px] text-gray-400">
                            {{ ctrans("The file from :language is reused unless you pick another one.", {
                                language: variantOf.language,
                            }) }}
                        </p>
                        <p class="text-xs text-gray-400">
                            {{ ctrans("The real file is chosen when the template is sent.") }}
                        </p>
                    </div>
                </section>

                <hr class="border-gray-100 my-8" />

                <!-- Message -->
                <section class="space-y-3">
                    <div class="flex items-end justify-between gap-3">
                        <div>
                            <label class="block text-sm font-semibold text-gray-800">{{ ctrans("Message") }} <span class="text-red-500">*</span></label>
                            <p class="text-xs text-gray-400 mt-0.5">
                                {{ ctrans("This is the text your customer receives") }}
                            </p>
                        </div>
                        <button type="button" @click="isFormatHelpOpen = true"
                            class="text-xs hover:underline shrink-0 pb-0.5" :style="themeText">
                            {{ ctrans("Format text") }}
                        </button>
                    </div>

                    <div class="rounded-lg border border-gray-300 focus-within:border-gray-400 transition-colors">
                        <Textarea ref="bodyRef" v-model="form.body" rows="6" maxlength="1024"
                            :placeholder="bodyPlaceholder"
                            class="w-full text-sm !border-0 !rounded-b-none !shadow-none focus:!ring-0" />

                        <div class="flex items-center gap-1 border-t border-gray-200 bg-gray-50 rounded-b-lg px-2 py-1.5">
                            <div ref="emojiPickerContainer" class="relative">
                                <button type="button" @click.stop="showEmojiPicker = !showEmojiPicker"
                                    v-tooltip="ctrans('Emoji')"
                                    class="w-7 h-7 flex items-center justify-center rounded hover:bg-gray-200 transition-colors"
                                    :class="showEmojiPicker ? 'bg-gray-200 text-gray-700' : 'text-gray-500'">
                                    <FontAwesomeIcon :icon="faFaceSmile" class="text-xs" fixed-width />
                                </button>

                                <div v-if="showEmojiPicker" class="absolute bottom-full left-0 mb-1.5 z-30">
                                    <EmojiPicker @pick="pickEmoji" />
                                </div>
                            </div>

                            <span class="w-px h-4 bg-gray-300 mx-0.5"></span>

                            <button v-for="action in FORMAT_ACTIONS" :key="action.label" type="button"
                                @click="applyFormat(action.marker)" v-tooltip="action.title"
                                class="w-7 h-7 flex items-center justify-center rounded text-gray-500 hover:bg-gray-200 hover:text-gray-700 transition-colors text-xs"
                                :class="action.class">
                                {{ action.label }}
                            </button>

                            <div ref="tagPickerContainer" class="relative ml-auto">
                                <button type="button" @click.stop="isTagPickerOpen = !isTagPickerOpen"
                                    class="inline-flex items-center gap-1 px-2 h-7 rounded text-xs hover:bg-gray-200 transition-colors"
                                    :style="themeText">
                                    <FontAwesomeIcon :icon="faPlus" class="text-[9px]" fixed-width />
                                    {{ ctrans("Add variable") }}
                                </button>

                                <div v-if="isTagPickerOpen"
                                    class="absolute bottom-full right-0 mb-1.5 z-40 w-72 rounded-lg border border-gray-200 bg-white shadow-xl overflow-hidden">
                                    <div class="p-2 border-b border-gray-100">
                                        <input v-model="tagSearch" type="text" :placeholder="ctrans('Search…')" autofocus
                                            class="w-full rounded-md border-gray-200 text-xs focus:border-gray-300 focus:ring-0" />
                                    </div>
                                    <div class="max-h-72 overflow-y-auto py-1">
                                        <template v-for="entry in groupedTags" :key="entry.group">
                                            <div
                                                class="px-3 pt-2 pb-1 text-[10px] font-semibold uppercase tracking-wide text-gray-400">
                                                {{ entry.group }}
                                            </div>
                                            <button v-for="tag in entry.tags" :key="tag.value" type="button"
                                                @click="insertTag(tag.value)"
                                                class="w-full flex items-center justify-between gap-2 px-3 py-1.5 text-left text-xs hover:bg-gray-50 transition-colors">
                                                <span class="text-gray-700">{{ tag.name }}</span>
                                                <span class="text-[10px] text-gray-400 truncate max-w-[110px]">{{ tag.example }}</span>
                                            </button>
                                        </template>
                                        <div v-if="!filteredTags.length" class="px-3 py-3 text-xs text-gray-400 text-center">
                                            {{ ctrans("No variable found") }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between text-xs">
                        <span class="text-gray-400">{{ ctrans("Variables are replaced with real values when sending.") }}</span>
                        <span class="text-gray-400">{{ form.body.length }}/1024</span>
                    </div>

                    <Message v-if="unknownTags.length" severity="error" :closable="false" class="text-xs">
                        {{ ctrans("Not a known variable:") }} {{ unknownTags.map((tag) => `[${tag}]`).join(", ") }}
                    </Message>

                    <Message v-if="bodyVariablePlacementError" severity="error" :closable="false" class="text-xs">
                        {{ bodyVariablePlacementError }}
                    </Message>

                    <Message v-if="unavailableTags.length" severity="error" :closable="false" class="text-xs">
                        {{ ctrans(":tags cannot be filled in by the :notification notification.", {
                            tags: unavailableTags.join(", "),
                            notification: selectedNotification!.label,
                        }) }}
                    </Message>

                    <div v-if="usedTags.length" class="rounded-xl bg-gray-50 p-4 space-y-2">
                        <div class="text-xs font-medium text-gray-600">
                            {{ ctrans("Variables in this message") }}
                        </div>
                        <div v-for="(tag, index) in usedTags" :key="tag.value"
                            class="flex items-center gap-3 text-xs">
                            <span class="w-8 shrink-0 font-mono text-gray-400">{{ variableToken(index) }}</span>
                            <span class="font-medium text-gray-700">{{ tag.name }}</span>
                            <span class="ml-auto text-gray-400 truncate">{{ tag.example }}</span>
                        </div>
                        <p class="text-[11px] text-gray-400 pt-1 border-t border-gray-200">
                            {{ COPY.tagsExplainer }}
                        </p>
                    </div>
                </section>



                <hr class="border-gray-100 my-8" />

                <!-- Footer -->
                <section class="space-y-2">
                    <div>
                        <label class="block text-sm font-semibold text-gray-800">
                            {{ ctrans("Footer") }}
                            <span class="ml-1.5 text-xs font-normal text-gray-400">{{ ctrans("Optional") }}</span>
                        </label>
                        <p class="text-xs text-gray-400 mt-0.5 mb-2">
                            {{ ctrans("A small line under the message, e.g. how to opt out") }}
                        </p>
                    </div>
                    <PureInput v-model="form.footer" :maxLength="60" counter
                        :placeholder="footerPlaceholder" />
                </section>

                <hr class="border-gray-100 my-8" />

                <!-- Buttons -->
                <section class="space-y-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-800">
                            {{ ctrans("Buttons") }}
                            <span class="ml-1.5 text-xs font-normal text-gray-400">{{ ctrans("Optional, up to 10") }}</span>
                        </label>
                        <p class="text-xs text-gray-400 mt-0.5">
                            {{ ctrans("Let the customer respond or act with one tap") }}
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button v-for="type in BUTTON_TYPES" :key="type.value" type="button" @click="addButton(type.value)"
                            v-tooltip="type.hint"
                            class="inline-flex items-center gap-1.5 rounded-full border border-gray-200 px-3.5 py-1.5 text-xs text-gray-600 hover:border-gray-300 transition">
                            <FontAwesomeIcon :icon="type.icon" class="text-[11px] text-gray-400" fixed-width />
                            {{ type.label }}
                        </button>
                    </div>

                    <Message v-if="linkButtonCount > 2" severity="error" :closable="false" class="text-xs">
                        {{ ctrans("WhatsApp allows at most two link buttons.") }}
                    </Message>

                    <div v-for="(button, index) in form.buttons" :key="index"
                        class="rounded-xl border border-gray-200 p-4 space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="text-sm font-semibold text-gray-800">
                                    {{ ctrans("Button") }} {{ index + 1 }}
                                </div>
                                <div class="text-xs text-gray-400">
                                    {{ ctrans("Shown in position :position of :total", { position: index + 1, total: form.buttons.length }) }}
                                </div>
                            </div>

                            <div class="flex items-center gap-1 shrink-0">
                                <button type="button" @click="moveButton(index, -1)" :disabled="index === 0"
                                    v-tooltip="ctrans('Move up')"
                                    class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-600 disabled:opacity-30 disabled:hover:bg-transparent">
                                    <FontAwesomeIcon :icon="faArrowUp" class="text-[10px]" fixed-width />
                                </button>
                                <button type="button" @click="moveButton(index, 1)"
                                    :disabled="index === form.buttons.length - 1" v-tooltip="ctrans('Move down')"
                                    class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-600 disabled:opacity-30 disabled:hover:bg-transparent">
                                    <FontAwesomeIcon :icon="faArrowDown" class="text-[10px]" fixed-width />
                                </button>
                                <button type="button" @click="removeButton(index)" v-tooltip="ctrans('Remove')"
                                    class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-red-50 hover:text-red-500">
                                    <FontAwesomeIcon :icon="faXmark" class="text-xs" fixed-width />
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">{{ ctrans("Type") }}</label>
                            <PureMultiselect v-model="button.type" :options="buttonTypeOptions" :caret="true" />
                            <p class="mt-1 text-xs text-gray-400">{{ buttonHint(button.type) }}</p>
                        </div>

                        <PureInput v-model="button.text" :maxLength="25" counter :placeholder="ctrans('Button label')" />

                        <template v-if="isLinkButton(button.type)">
                            <PureInput v-model="button.url" type="url"
                                :placeholder="button.type === 'URL_DYNAMIC'
                                    ? 'https://www.ancientwisdom.biz/order/{{1}}'
                                    : 'https://www.ancientwisdom.biz/promotion'" />

                            <template v-if="button.type === 'URL_DYNAMIC'">
                                <p class="text-xs"
                                    :class="button.url?.trim().endsWith('{{1}}') ? 'text-gray-400' : 'text-red-500'">
                                    {{ COPY.dynamicUrlHint }}
                                </p>
                                <PureInput v-model="button.url_example"
                                    :placeholder="ctrans('Sample link, e.g. https://www.ancientwisdom.biz/order/12345')" />
                            </template>
                        </template>

                        <PureInput v-if="button.type === 'PHONE_NUMBER'" v-model="button.phone_number" type="tel"
                            placeholder="+44 1234 567890" />
                    </div>
                </section>

                <Message v-if="Object.keys(form.errors).length" severity="error" :closable="false" class="mt-6">
                    <div v-for="(error, key) in form.errors" :key="key" class="text-xs">{{ error }}</div>
                </Message>

                <div class="mt-8 pt-5 border-t border-gray-100 flex items-center justify-end gap-3">
                    <span class="mr-auto min-w-0 text-xs leading-relaxed text-gray-400">
                        {{ ctrans("A draft stays in Aiku. Meta only sees the template once you submit it.") }}
                    </span>

                    <Button type="tertiary" class="shrink-0 whitespace-nowrap" :label="ctrans('Save as draft')"
                        :loading="isSavingDraft" :disabled="form.processing || !form.name || !!nameError"
                        @click="saveDraft" />

                    <Button class="shrink-0 whitespace-nowrap" :label="ctrans('Submit for review')"
                        :loading="isSubmitting" :disabled="form.processing || !canSubmit" @click="submit" />
                </div>
            </div>

            <!-- RIGHT: live preview -->
            <div class="w-full lg:w-[330px] shrink-0">
                <div class="lg:sticky lg:top-6 space-y-4">
                    <WhatsappTemplatePreview
                        :body="form.body"
                        :header="{ format: form.header_format, text: form.header_text }"
                        :footer="form.footer"
                        :buttons="form.buttons"
                        :businessName="businessName"
                        :mergeTags="mergeTags"
                        :mediaPreview="headerImagePreview" />

                    <div class="rounded-xl bg-gray-50 border border-gray-200 p-4 text-xs text-gray-500 leading-relaxed">
                        <div class="font-medium text-gray-600 mb-1.5">{{ ctrans("Before you submit") }}</div>
                        <ul class="list-disc list-inside space-y-1">
                            <li>{{ ctrans("Marketing templates need customers to have opted in.") }}</li>
                            <li>{{ ctrans("Avoid promises Meta cannot verify, and keep links on your own domain.") }}</li>
                            <li>{{ ctrans("Sample values are only for the reviewer, never sent to customers.") }}</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <Dialog v-model:visible="isFormatHelpOpen" modal :header="ctrans('Text formatting for WhatsApp')"
        :style="{ width: '30rem' }">
        <p class="text-xs text-gray-500 mb-3">
            {{ ctrans("Formatting only shows on WhatsApp. In Aiku you see the characters, your customer sees the styling.") }}
        </p>
        <div class="rounded-lg border border-gray-200 overflow-hidden">
            <div
                class="grid grid-cols-[1fr_auto_28px] items-center gap-3 bg-gray-50 px-3 py-2 text-[11px] font-medium text-gray-500 border-b border-gray-200">
                <span>{{ ctrans("Style") }}</span>
                <span>{{ ctrans("How to write it") }}</span>
                <span></span>
            </div>

            <button v-for="row in FORMAT_HELP" :key="row.syntax" type="button" @click="useCopyText(row.syntax)"
                class="group w-full grid grid-cols-[1fr_auto_28px] items-center gap-3 px-3 py-2.5 border-b border-gray-100 last:border-b-0 text-sm text-left hover:bg-gray-50 transition-colors">
                <span class="flex items-center gap-2 min-w-0"
                    :class="row.quote ? 'border-l-[3px] border-gray-300 pl-2 text-gray-500' : ''">
                    <span v-if="row.prefix" class="text-gray-500">{{ row.prefix }}</span>
                    <span :class="row.class" class="text-gray-800">{{ row.style }}</span>
                </span>
                <code class="text-xs text-gray-500 whitespace-nowrap">{{ row.syntax }}</code>
                <FontAwesomeIcon :icon="faCopy"
                    class="justify-self-end text-xs text-gray-300 group-hover:text-gray-500 transition-colors" fixed-width />
            </button>
        </div>
    </Dialog>
</template>
