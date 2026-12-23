<script setup lang="ts">
import { computed, reactive, ref, watch } from "vue"
import InputText from "primevue/inputtext"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import type { InputNumberInputEvent } from "@/Composables/numberInputValue"
import Textarea from "primevue/textarea"
import Checkbox from "primevue/checkbox"
import RadioButton from "primevue/radiobutton"
import ToggleSwitch from "primevue/toggleswitch"
import DatePicker from "primevue/datepicker"
import FileUpload from "primevue/fileupload"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faArrowLeft, faArrowRight, faExclamationTriangle, faLock, faPaperclip, faTimes } from "@fal"
import { faCheckCircle } from "@fas"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import type { ProductionEstimate, ProductionEstimateInput, ProductionEnquiryResult } from "@/Components/CMS/Webpage/ProductionCalculator/productionEstimate"

library.add(faArrowLeft, faArrowRight, faExclamationTriangle, faLock, faPaperclip, faTimes, faCheckCircle)

const props = defineProps<{
    loginUrl?: string
    prefill?: { contact_name?: string, email?: string, business?: string }
    calculate: (input: ProductionEstimateInput) => Promise<ProductionEstimate>
    submit: (formData: FormData) => Promise<ProductionEnquiryResult>
}>()

const locale = useLocaleStore()
const money = (estimate: ProductionEstimate, amount?: number) => String(locale.currencyFormat(estimate.currency_code, amount ?? 0))

const productTypes = [{ value: "bath_bombs", label: ctrans("Bath bombs") }]
const piecePresets = [100, 350, 500, 1000, 2000]

const input = reactive<ProductionEstimateInput>({ product_type: "bath_bombs", designs: 1, pieces: 350, is_new: false })
const estimate = ref<ProductionEstimate | null>(null)
const isCalculating = ref(false)
const calculateError = ref<string | null>(null)

let calculateTimer: ReturnType<typeof setTimeout> | null = null
let calculation = 0
const recalculate = () => {
    if (calculateTimer) {
        clearTimeout(calculateTimer)
    }
    if (!input.designs || !input.pieces) {
        return
    }
    calculateTimer = setTimeout(async () => {
        const current = ++calculation
        isCalculating.value = true
        calculateError.value = null
        try {
            const result = await props.calculate({ ...input })
            if (current === calculation) {
                estimate.value = result
            }
        } catch {
            if (current === calculation) {
                calculateError.value = ctrans("We could not work this out right now. Please try again.")
            }
        }
        if (current === calculation) {
            isCalculating.value = false
        }
    }, 250)
}
watch(input, recalculate, { immediate: true, deep: true })

const levels = computed(() => [
    { key: "white_label", label: ctrans("White label") },
    { key: "library", label: ctrans("Made from our library") },
    { key: "bespoke", label: ctrans("Fully bespoke") },
])
const levelLabel = (key?: string | null) => levels.value.find(level => level.key === key)?.label ?? ""

const levelMessage = computed(() => {
    const result = estimate.value
    if (!result) {
        return ""
    }
    if (result.level === "white_label") {
        return ctrans("Ready-made products in normal trade quantities, finished with your own label. No production minimum.")
    }
    if (result.level === "library") {
        return ctrans("An existing fragrance, colour and shape from our library, made in your own packaging. Minimum one batch of :pieces pieces per design.", { pieces: result.batch_minimum })
    }
    return ctrans("Your own fragrance, shape or colour, made for you. From :amount per design.", { amount: money(result, result.bespoke_minimum) })
})

const setNumber = (key: "designs" | "pieces", event: InputNumberInputEvent) => {
    input[key] = typeof event.value === "number" ? event.value : 0
}

const step = ref(0)
const stepTitles = computed(() => [
    ctrans("About you"),
    ctrans("What you want"),
    ctrans("The product"),
    ctrans("Labels"),
    ctrans("Packaging"),
    ctrans("Timing and files"),
])
const stepFields: string[][] = [
    ["contact_name", "business", "email", "country", "sells_through"],
    ["product_type", "designs", "pieces", "is_new"],
    ["fragrance", "shape", "colour", "product_description"],
    ["labels"],
    ["packaging"],
    ["launch_date", "notes", "attachments"],
]

const form = reactive({
    contact_name: props.prefill?.contact_name ?? "",
    business: props.prefill?.business ?? "",
    email: props.prefill?.email ?? "",
    country: "",
    sells_through: [] as string[],
    fragrance: "library",
    shape: "",
    colour: "",
    product_description: "",
    labels: "",
    packaging: "",
    launch_date: null as Date | null,
    notes: "",
    website_url: "",
})
watch(() => props.prefill, (prefill) => {
    form.contact_name ||= prefill?.contact_name ?? ""
    form.email ||= prefill?.email ?? ""
    form.business ||= prefill?.business ?? ""
}, { deep: true })
const files = ref<File[]>([])
const errors = ref<Record<string, string>>({})
const isSubmitting = ref(false)
const result = ref<ProductionEnquiryResult | null>(null)

const sellsThroughOptions = computed(() => [
    { value: "online_shop", label: ctrans("Online shop") },
    { value: "marketplaces", label: ctrans("Marketplaces") },
    { value: "physical_shop", label: ctrans("Physical shop") },
    { value: "markets_fairs", label: ctrans("Markets / fairs") },
])
const fragranceOptions = computed(() => [
    { value: "library", label: ctrans("From your library") },
    { value: "new", label: ctrans("A new fragrance") },
])
const labelOptions = computed(() => [
    { value: "plain", label: ctrans("Your plain labels") },
    { value: "print_artwork", label: ctrans("You print my artwork") },
    { value: "own", label: ctrans("I supply my own labels") },
])
const packagingOptions = computed(() => [
    { value: "own", label: ctrans("I supply the packaging") },
    { value: "own_supplier", label: ctrans("I have a supplier") },
    { value: "aw_source", label: ctrans("I need you to source it") },
])
const productDetails = computed(() => [
    { label: ctrans("Shape"), value: form.shape },
    { label: ctrans("Colour"), value: form.colour },
    { label: ctrans("Description"), value: form.product_description },
].filter(detail => detail.value))
const optionLabel = (options: { value: string, label: string }[], value?: string | null) => options.find(option => option.value === value)?.label ?? "-"

const isEnquiryOpen = ref(false)
const openEnquiry = () => {
    if (input.is_new) {
        form.fragrance = "new"
    }
    isEnquiryOpen.value = true
    step.value = 0
}

const requiredByStep: Record<number, string[]> = {
    0: ["contact_name", "business", "email", "country"],
    3: ["labels"],
    4: ["packaging"],
}
const nextStep = () => {
    const missing = (requiredByStep[step.value] ?? []).filter(key => !String((form as Record<string, unknown>)[key] ?? "").trim())
    errors.value = Object.fromEntries(missing.map(key => [key, ["labels", "packaging"].includes(key) ? ctrans("Please choose one.") : ctrans("Please fill this in.")]))
    if (step.value === 1 && (!input.designs || !input.pieces)) {
        errors.value.pieces = ctrans("Please enter designs and pieces.")
    }
    if (!Object.keys(errors.value).length) {
        step.value++
    }
}

const onFilesSelected = (event: { files: File[] }) => {
    files.value = [...files.value, ...event.files].slice(0, 5)
}
const removeFile = (index: number) => files.value.splice(index, 1)

const toIsoDate = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`

const send = async () => {
    isSubmitting.value = true
    errors.value = {}
    const formData = new FormData()
    Object.entries({ ...input, is_new: input.is_new ? 1 : 0 }).forEach(([key, value]) => formData.append(key, String(value)))
    Object.entries(form).forEach(([key, value]) => {
        if (key === "sells_through") {
            form.sells_through.forEach(option => formData.append("sells_through[]", option))
        } else if (key === "launch_date") {
            if (form.launch_date) {
                formData.append("launch_date", toIsoDate(form.launch_date))
            }
        } else if (key === "website_url" || value) {
            formData.append(key, String(value ?? ""))
        }
    })
    files.value.forEach(file => formData.append("attachments[]", file))

    try {
        result.value = await props.submit(formData)
    } catch (error: any) {
        const serverErrors = error?.response?.data?.errors ?? {}
        errors.value = Object.fromEntries(Object.entries(serverErrors).map(([key, messages]) => [key.split(".")[0], Array.isArray(messages) ? String(messages[0]) : String(messages)]))
        if (error?.response?.status === 429) {
            errors.value.general = ctrans("Too many attempts. Please wait a minute and try again.")
        } else if (!Object.keys(errors.value).length) {
            errors.value.general = ctrans("Something went wrong. Please try again.")
        }
        const firstStepWithError = stepFields.findIndex(fields => fields.some(field => errors.value[field]))
        if (firstStepWithError >= 0) {
            step.value = firstStepWithError
        }
    }
    isSubmitting.value = false
}

const primaryButton = "inline-flex items-center justify-center gap-2 rounded-full bg-[var(--theme-color-0)] px-6 py-3 text-sm font-bold text-[var(--theme-color-1)] transition hover:opacity-90 disabled:opacity-60"
const secondaryButton = "inline-flex items-center justify-center gap-2 rounded-full border border-slate-300 bg-white px-5 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
const fieldPt = { root: { class: "w-full" } }
</script>

<template>
    <div class="w-full text-slate-700">
        <div v-if="result" class="mx-auto max-w-2xl rounded-lg border border-slate-200 bg-white px-6 py-10 shadow-[0_1px_8px_rgba(0,0,0,0.08)]">
            <div class="text-center">
                <FontAwesomeIcon icon="fas fa-check-circle" class="text-5xl text-green-500" fixed-width aria-hidden="true" />
                <h3 class="mt-4 text-xl font-bold text-slate-800">{{ ctrans("Thank you, your enquiry is sent") }}</h3>
                <p class="mt-1 text-sm text-slate-500">{{ ctrans("Our team will reply to :email.", { email: form.email }) }}</p>
            </div>
            <dl class="mt-6 grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 rounded-lg border border-slate-200 p-5 text-sm">
                <dt class="font-semibold text-slate-500">{{ ctrans("Name") }}</dt><dd>{{ form.contact_name }}, {{ form.business }}</dd>
                <dt class="font-semibold text-slate-500">{{ ctrans("Email") }}</dt><dd>{{ form.email }}</dd>
                <dt class="font-semibold text-slate-500">{{ ctrans("Country") }}</dt><dd>{{ form.country }}</dd>
                <dt class="font-semibold text-slate-500">{{ ctrans("Level") }}</dt><dd>{{ levelLabel(result.estimate.level) }}</dd>
                <dt class="font-semibold text-slate-500">{{ ctrans("Order") }}</dt><dd>{{ ctrans(":designs designs × :pieces pieces", { designs: result.estimate.designs, pieces: result.estimate.pieces }) }}</dd>
                <template v-if="result.estimate.shows_prices">
                    <dt class="font-semibold text-slate-500">{{ ctrans("Estimate") }}</dt>
                    <dd>{{ money(result.estimate, result.estimate.estimate_low) }} – {{ money(result.estimate, result.estimate.estimate_high) }}</dd>
                </template>
                <template v-if="form.sells_through.length">
                    <dt class="font-semibold text-slate-500">{{ ctrans("Sells through") }}</dt><dd>{{ form.sells_through.map(value => optionLabel(sellsThroughOptions, value)).join(", ") }}</dd>
                </template>
                <dt class="font-semibold text-slate-500">{{ ctrans("Fragrance") }}</dt><dd>{{ optionLabel(fragranceOptions, form.fragrance) }}</dd>
                <template v-for="detail in productDetails" :key="detail.label">
                    <dt class="font-semibold text-slate-500">{{ detail.label }}</dt><dd class="whitespace-pre-line">{{ detail.value }}</dd>
                </template>
                <dt class="font-semibold text-slate-500">{{ ctrans("Labels") }}</dt><dd>{{ optionLabel(labelOptions, form.labels) }}</dd>
                <dt class="font-semibold text-slate-500">{{ ctrans("Packaging") }}</dt><dd>{{ optionLabel(packagingOptions, form.packaging) }}</dd>
                <template v-if="form.launch_date">
                    <dt class="font-semibold text-slate-500">{{ ctrans("Target launch date") }}</dt><dd>{{ form.launch_date.toLocaleDateString() }}</dd>
                </template>
                <template v-if="form.notes">
                    <dt class="font-semibold text-slate-500">{{ ctrans("Notes") }}</dt><dd class="whitespace-pre-line">{{ form.notes }}</dd>
                </template>
                <template v-if="files.length">
                    <dt class="font-semibold text-slate-500">{{ ctrans("Files") }}</dt><dd>{{ files.map(file => file.name).join(", ") }}</dd>
                </template>
            </dl>
        </div>

        <div v-else-if="!isEnquiryOpen" class="mx-auto grid max-w-5xl gap-6 md:grid-cols-2">
            <div class="space-y-5 rounded-lg border border-slate-200 bg-white p-6 shadow-[0_1px_8px_rgba(0,0,0,0.08)]">
                <div v-if="productTypes.length > 1">
                    <div class="mb-1 text-sm font-semibold">{{ ctrans("Product") }}</div>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="type in productTypes" :key="type.value" type="button"
                            :class="[input.product_type === type.value ? 'border-[var(--theme-color-0)] bg-[color-mix(in_srgb,var(--theme-color-0)_12%,white)]' : 'border-slate-300', 'rounded-full border px-4 py-1.5 text-sm']"
                            @click="input.product_type = type.value">{{ type.label }}</button>
                    </div>
                </div>
                <div v-else class="text-lg font-bold text-slate-800">{{ productTypes[0].label }}</div>

                <div>
                    <label for="production-designs" class="mb-1 block text-sm font-semibold">{{ ctrans("Number of designs") }}</label>
                    <InputNumber inputId="production-designs" v-model="input.designs" :min="1" :max="100" showButtons
                        @input="(event: InputNumberInputEvent) => setNumber('designs', event)" class="w-full" />
                    <p class="mt-1 text-xs text-slate-500">{{ ctrans("One design is one fragrance, colour and shape.") }}</p>
                </div>

                <div>
                    <label for="production-pieces" class="mb-1 block text-sm font-semibold">{{ ctrans("Pieces per design") }}</label>
                    <InputNumber inputId="production-pieces" v-model="input.pieces" :min="1" :max="1000000"
                        @input="(event: InputNumberInputEvent) => setNumber('pieces', event)" class="w-full" />
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button v-for="preset in piecePresets" :key="preset" type="button"
                            :class="[input.pieces === preset ? 'border-[var(--theme-color-0)] bg-[color-mix(in_srgb,var(--theme-color-0)_12%,white)]' : 'border-slate-300', 'rounded-full border px-3 py-1 text-xs font-semibold']"
                            @click="input.pieces = preset">{{ preset }}</button>
                    </div>
                </div>

                <div class="flex items-center justify-between gap-4">
                    <label for="production-new" class="text-sm font-semibold">{{ ctrans("New fragrance or new mould?") }}</label>
                    <ToggleSwitch inputId="production-new" v-model="input.is_new" />
                </div>
            </div>

            <div class="flex flex-col rounded-lg border border-slate-200 bg-white p-6 shadow-[0_1px_8px_rgba(0,0,0,0.08)]">
                <div v-if="!estimate && isCalculating" class="flex flex-1 items-center justify-center text-2xl text-slate-400"><LoadingIcon /></div>
                <p v-else-if="calculateError" class="text-sm text-red-600">{{ calculateError }}</p>
                <template v-else-if="estimate">
                    <div class="flex gap-1">
                        <div v-for="level in levels" :key="level.key"
                            :class="[estimate.level === level.key ? 'bg-[var(--theme-color-0)] text-[var(--theme-color-1)]' : 'bg-slate-100 text-slate-500', 'flex-1 rounded px-2 py-1.5 text-center text-xs font-semibold']">
                            {{ level.label }}
                        </div>
                    </div>
                    <div class="mt-5 text-sm font-semibold text-slate-500">{{ ctrans("Your order reaches") }}</div>
                    <div class="text-2xl font-bold text-slate-800">{{ levelLabel(estimate.level) }}</div>
                    <p class="mt-2 text-sm">{{ levelMessage }}</p>

                    <p v-if="estimate.next_level && estimate.pieces_to_next_level" class="mt-3 text-sm text-slate-600">
                        {{ ctrans(":pieces more pieces per design reach :level.", { pieces: estimate.pieces_to_next_level, level: levelLabel(estimate.next_level) }) }}
                    </p>

                    <div v-if="estimate.needs_bespoke_for_new" class="mt-3 flex gap-2 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                        <FontAwesomeIcon icon="fal fa-exclamation-triangle" class="mt-0.5" fixed-width aria-hidden="true" />
                        <span>{{ ctrans("A new fragrance or mould needs Fully bespoke: at least :pieces pieces and :amount per design.", { pieces: estimate.bespoke_pieces_minimum, amount: money(estimate, estimate.bespoke_minimum) }) }}</span>
                    </div>

                    <div v-if="estimate.shows_prices" class="mt-5 space-y-1.5 rounded-md bg-slate-50 p-4 text-sm">
                        <div class="flex justify-between gap-4"><span>{{ ctrans("Price per piece") }}</span><span class="font-semibold">{{ money(estimate, estimate.price_per_piece_low) }} – {{ money(estimate, estimate.price_per_piece_high) }}</span></div>
                        <div class="flex justify-between gap-4"><span>{{ ctrans("Per design") }}</span><span class="font-semibold">{{ money(estimate, estimate.per_design_low) }} – {{ money(estimate, estimate.per_design_high) }}</span></div>
                        <div class="flex justify-between gap-4"><span>{{ ctrans("Products") }}</span><span class="font-semibold">{{ money(estimate, estimate.total_low) }} – {{ money(estimate, estimate.total_high) }}</span></div>
                        <div v-if="estimate.has_development_fee" class="flex justify-between gap-4">
                            <span>{{ ctrans("Development fee (:fee × :designs), deducted from your first order", { fee: money(estimate, estimate.development_fee), designs: estimate.designs }) }}</span>
                            <span class="whitespace-nowrap font-semibold">{{ money(estimate, estimate.development_fee_total) }}</span>
                        </div>
                        <div class="flex justify-between gap-4 border-t border-slate-200 pt-2 text-base"><span class="font-semibold">{{ ctrans("Estimated total") }}</span><span class="font-bold">{{ money(estimate, estimate.estimate_low) }} – {{ money(estimate, estimate.estimate_high) }}</span></div>
                        <p class="text-xs text-slate-500">{{ ctrans("This is an estimate. The team confirms the final price.") }}</p>
                    </div>
                    <div v-else class="mt-5 rounded-md bg-slate-50 p-4 text-sm">
                        <p v-if="estimate.has_development_fee">{{ ctrans("A development fee per design applies, deducted from your first order.") }}</p>
                        <a v-if="loginUrl" :href="loginUrl" class="inline-flex items-center gap-2 font-semibold underline">
                            <FontAwesomeIcon icon="fal fa-lock" fixed-width aria-hidden="true" />{{ ctrans("Log in or register to see prices") }}
                        </a>
                    </div>

                    <div class="mt-auto pt-6">
                        <button type="button" :class="[primaryButton, 'w-full']" @click="openEnquiry">
                            {{ ctrans("Send an enquiry") }}<FontAwesomeIcon icon="fal fa-arrow-right" fixed-width aria-hidden="true" />
                        </button>
                    </div>
                </template>
            </div>
        </div>

        <form v-else class="mx-auto max-w-2xl rounded-lg border border-slate-200 bg-white p-6 shadow-[0_1px_8px_rgba(0,0,0,0.08)]" @submit.prevent="step === 5 ? send() : nextStep()">
            <div class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ ctrans("Step :step of :total", { step: step + 1, total: 6 }) }}</div>
            <h3 class="mb-5 text-xl font-bold text-slate-800">{{ stepTitles[step] }}</h3>
            <input v-model="form.website_url" type="text" name="website_url" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true" />

            <div v-if="step === 0" class="space-y-4">
                <div>
                    <label for="enquiry-name" class="mb-1 block text-sm font-semibold">{{ ctrans("Your name") }} <span class="text-red-500">*</span></label>
                    <InputText id="enquiry-name" v-model="form.contact_name" class="w-full" autocomplete="name" />
                    <p v-if="errors.contact_name" class="mt-1 text-xs text-red-600">{{ errors.contact_name }}</p>
                </div>
                <div>
                    <label for="enquiry-business" class="mb-1 block text-sm font-semibold">{{ ctrans("Business name") }} <span class="text-red-500">*</span></label>
                    <InputText id="enquiry-business" v-model="form.business" class="w-full" autocomplete="organization" />
                    <p v-if="errors.business" class="mt-1 text-xs text-red-600">{{ errors.business }}</p>
                </div>
                <div>
                    <label for="enquiry-email" class="mb-1 block text-sm font-semibold">{{ ctrans("Email") }} <span class="text-red-500">*</span></label>
                    <InputText id="enquiry-email" v-model="form.email" type="email" class="w-full" autocomplete="email" />
                    <p v-if="errors.email" class="mt-1 text-xs text-red-600">{{ errors.email }}</p>
                </div>
                <div>
                    <label for="enquiry-country" class="mb-1 block text-sm font-semibold">{{ ctrans("Country") }} <span class="text-red-500">*</span></label>
                    <InputText id="enquiry-country" v-model="form.country" class="w-full" autocomplete="country-name" />
                    <p v-if="errors.country" class="mt-1 text-xs text-red-600">{{ errors.country }}</p>
                </div>
                <div>
                    <div class="mb-1 text-sm font-semibold">{{ ctrans("Where do you sell?") }}</div>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label v-for="option in sellsThroughOptions" :key="option.value" class="flex items-center gap-2 text-sm">
                            <Checkbox v-model="form.sells_through" :value="option.value" />{{ option.label }}
                        </label>
                    </div>
                </div>
            </div>

            <div v-else-if="step === 1" class="space-y-3 text-sm">
                <div><span class="font-semibold">{{ ctrans("Level") }}:</span> {{ levelLabel(estimate?.level) }}</div>
                <div><span class="font-semibold">{{ ctrans("Order") }}:</span> {{ ctrans(":designs designs × :pieces pieces", { designs: input.designs, pieces: input.pieces }) }}</div>
                <div><span class="font-semibold">{{ ctrans("New fragrance or mould") }}:</span> {{ input.is_new ? ctrans("Yes") : ctrans("No") }}</div>
                <div v-if="estimate?.shows_prices"><span class="font-semibold">{{ ctrans("Estimate") }}:</span> {{ money(estimate, estimate.estimate_low) }} – {{ money(estimate, estimate.estimate_high) }}</div>
                <p v-if="errors.pieces" class="text-xs text-red-600">{{ errors.pieces }}</p>
                <button type="button" :class="secondaryButton" @click="isEnquiryOpen = false">
                    <FontAwesomeIcon icon="fal fa-arrow-left" fixed-width aria-hidden="true" />{{ ctrans("Change in the calculator") }}
                </button>
            </div>

            <div v-else-if="step === 2" class="space-y-4">
                <div>
                    <div class="mb-1 text-sm font-semibold">{{ ctrans("Fragrance") }}</div>
                    <div class="flex flex-wrap gap-4">
                        <label v-for="option in fragranceOptions" :key="option.value" class="flex items-center gap-2 text-sm">
                            <RadioButton v-model="form.fragrance" :value="option.value" />{{ option.label }}
                        </label>
                    </div>
                </div>
                <div>
                    <label for="enquiry-shape" class="mb-1 block text-sm font-semibold">{{ ctrans("Shape") }}</label>
                    <InputText id="enquiry-shape" v-model="form.shape" class="w-full" />
                </div>
                <div>
                    <label for="enquiry-colour" class="mb-1 block text-sm font-semibold">{{ ctrans("Colour") }}</label>
                    <InputText id="enquiry-colour" v-model="form.colour" class="w-full" />
                </div>
                <div>
                    <label for="enquiry-description" class="mb-1 block text-sm font-semibold">{{ ctrans("Describe your product") }}</label>
                    <Textarea id="enquiry-description" v-model="form.product_description" rows="3" autoResize class="w-full" />
                </div>
            </div>

            <div v-else-if="step === 3" class="space-y-3">
                <label v-for="option in labelOptions" :key="option.value" class="flex items-center gap-2 text-sm">
                    <RadioButton v-model="form.labels" :value="option.value" />{{ option.label }}
                </label>
                <p class="text-xs text-slate-500">{{ ctrans("Please send print-ready artwork. We print and apply your labels, but we do not design them.") }}</p>
                <p v-if="errors.labels" class="text-xs text-red-600">{{ errors.labels }}</p>
            </div>

            <div v-else-if="step === 4" class="space-y-3">
                <label v-for="option in packagingOptions" :key="option.value" class="flex items-center gap-2 text-sm">
                    <RadioButton v-model="form.packaging" :value="option.value" />{{ option.label }}
                </label>
                <p class="text-xs text-slate-500">{{ ctrans("Developing packaging takes 4 to 8 weeks.") }}</p>
                <p v-if="errors.packaging" class="text-xs text-red-600">{{ errors.packaging }}</p>
            </div>

            <div v-else class="space-y-4">
                <div>
                    <label for="enquiry-launch" class="mb-1 block text-sm font-semibold">{{ ctrans("Target launch date") }}</label>
                    <DatePicker inputId="enquiry-launch" v-model="form.launch_date" dateFormat="dd/mm/yy" :minDate="new Date()" showIcon :pt="fieldPt" />
                    <p v-if="errors.launch_date" class="mt-1 text-xs text-red-600">{{ errors.launch_date }}</p>
                </div>
                <div>
                    <div class="mb-1 text-sm font-semibold">{{ ctrans("Artwork, logos, photos (up to 5 files)") }}</div>
                    <FileUpload mode="basic" multiple :auto="false" customUpload :chooseLabel="ctrans('Add files')" :disabled="files.length >= 5" @select="onFilesSelected" />
                    <ul v-if="files.length" class="mt-2 space-y-1 text-sm">
                        <li v-for="(file, index) in files" :key="file.name + index" class="flex items-center gap-2">
                            <FontAwesomeIcon icon="fal fa-paperclip" fixed-width aria-hidden="true" class="text-slate-400" />
                            <span class="truncate">{{ file.name }}</span>
                            <button type="button" class="text-red-500" :aria-label="ctrans('Remove')" @click="removeFile(index)"><FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" /></button>
                        </li>
                    </ul>
                    <p v-if="errors.attachments" class="mt-1 text-xs text-red-600">{{ errors.attachments }}</p>
                </div>
                <div>
                    <label for="enquiry-notes" class="mb-1 block text-sm font-semibold">{{ ctrans("Notes") }}</label>
                    <Textarea id="enquiry-notes" v-model="form.notes" rows="3" autoResize class="w-full" />
                </div>
            </div>

            <p v-if="errors.general" class="mt-4 text-sm text-red-600">{{ errors.general }}</p>

            <div class="mt-6 flex gap-2">
                <button type="button" :class="secondaryButton" @click="step === 0 ? (isEnquiryOpen = false) : step--">
                    <FontAwesomeIcon icon="fal fa-arrow-left" fixed-width aria-hidden="true" />{{ ctrans("Back") }}
                </button>
                <button type="submit" :class="[primaryButton, 'flex-1']" :disabled="isSubmitting">
                    <LoadingIcon v-if="isSubmitting" />
                    {{ step === 5 ? ctrans("Send enquiry") : ctrans("Next") }}
                    <FontAwesomeIcon v-if="step < 5" icon="fal fa-arrow-right" fixed-width aria-hidden="true" />
                </button>
            </div>
        </form>
    </div>
</template>
