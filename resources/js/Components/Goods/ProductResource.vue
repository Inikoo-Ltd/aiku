<script setup lang="ts">
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ref, computed } from "vue"
import { router } from "@inertiajs/vue3"
import { faCircle, faPlay, faTrash, faPlus, faBarcode, faCheckCircle } from "@fas"
import { ctrans } from "@/Composables/useTrans"
import { useStringToHex } from "@/Composables/useStringToHex"
import { routeType } from "@/types/route"
import Accordion from "@/Components/Pure/Accordion/Accordion.vue"
import AccordionPanel from "@/Components/Pure/Accordion/AccordionPanel.vue"
import AccordionHeader from "@/Components/Pure/Accordion/AccordionHeader.vue"
import AccordionContent from "@/Components/Pure/Accordion/AccordionContent.vue"
import { faTag } from "@far"
import { faFileCheck, faFilePdf, faFileWord, faTrash as falTrash, faEdit, faExternalLink, faPuzzlePiece, faShieldAlt, faInfoCircle, faChevronDown, faChevronUp, faBox, faVideo, faStamp, faTimesCircle, faGlobe } from "@fal"

interface TariffCodeByOrganisation {
    organisation_code: string
    organisation_name: string
    tariff_code: string | null
    national_extension: string | null
    reason: string | null
    approved_by: string | null
    approved_at: string | null
    can_edit: boolean
    update_route: routeType
    delete_route: routeType
}

interface Stats {
    amount: number | null
    amount_ly: number | null
    name: string
    percentage: number | null
}

interface TradeUnit {
    brand: Record<string, unknown>
    brand_routes: {
        index_brand: routeType
        store_brand: routeType
        update_brand: routeType
        delete_brand: routeType
        attach_brand: routeType
        detach_brand: routeType
    }
    tag_routes: {
        index_tag: routeType
        store_tag: routeType
        update_tag: routeType
        delete_tag: routeType
        attach_tag: routeType
        detach_tag: routeType
    }
    tags: Record<string, unknown>[]
    tags_selected_id: number[]
}

interface Gpsr {
    acute_toxicity: boolean
    corrosive: boolean
    eu_responsible: string | null
    explosive: boolean
    flammable: boolean
    gas_under_pressure: boolean
    gpsr_class_category_danger: string | null
    hazard_environment: boolean
    health_hazard: boolean | null
    how_to_use: string
    manufacturer: string | null
    oxidising: boolean
    product_languages: string | null
    warnings: string | null
}

interface LabelInfoPresence {
    ce_marking?: { show: boolean }
    ukca_marking?: { show: boolean }
    weee_symbol?: { show: boolean }
    ip_rating?: { show: boolean }
    sorting_recycling_information?: { show: boolean }
    batch_number?: { show: boolean }
}

interface LabelInfo extends LabelInfoPresence {
    label_info_approved?: { show: boolean }
    safety_icons?: { show: boolean }
    markets?: { show: boolean, value: { value: string, label: string }[] }
    languages?: { show: boolean, value: { code: string, name: string, flag?: string }[] }
    best_before?: { show: boolean, value: { value: string, label: string } | null }
    packaging_material_codes?: { show: boolean, value: { value: string, code: string, material: string }[] }
}

interface Attachment {
    label?: string
    attachment?: {
        name: string
        type?: string
    }
    download_route: routeType
}

interface PropsData {
    stockImagesRoute: routeType
    uploadImageRoute: routeType
    attachImageRoute: routeType
    deleteImageRoute: routeType
    imagesUploadedRoutes: routeType
    acute_toxicity: boolean
    corrosive: boolean
    eu_responsible: string | null
    explosive: boolean
    flammable: boolean
    gas_under_pressure: boolean
    gpsr_class_category_danger: string | null
    hazard_environment: boolean
    health_hazard: boolean | null
    how_to_use: string
    manufacturer: string | null
    oxidising: boolean
    product_languages: string | null
    warnings: string | null
    stats: Stats[] | null
    trade_units: TradeUnit[]
}

const props = withDefaults(
    defineProps<{
        data: PropsData
        gpsr?: Gpsr
        labelInfo?: LabelInfo
        hide?: string[]
        // publicAttachment: array<any>
        attachments: {
            public: Attachment[]
            private: Attachment[]
        }
        properties?: {
            countries_of_origin?: { code: string; name: string }[]
            ingredients?: (string | { name: string })[]
            tariff_code?: string
            tariff_code_heading?: string | null
            tariff_code_by_organisation?: TariffCodeByOrganisation[]
            duty_rate?: string
            hts_us?: string
        }
    }>(),
    {
    }
)

const editingOrganisation = ref<string | null>(null)
const overrideForm = ref({ national_extension: "", reason: "" })
const overrideError = ref<string | null>(null)

const startEditing = (row: TariffCodeByOrganisation) => {
    overrideForm.value = { national_extension: row.national_extension || "", reason: row.reason || "" }
    overrideError.value = null
    editingOrganisation.value = row.organisation_code
}

const saveOverride = (row: TariffCodeByOrganisation) => {
    router.patch(route(row.update_route.name, row.update_route.parameters), overrideForm.value, {
        preserveScroll: true,
        onSuccess: () => (editingOrganisation.value = null),
        onError: (errors) => (overrideError.value = Object.values(errors)[0] as string),
    })
}

const removeOverride = (row: TariffCodeByOrganisation) => {
    router.delete(route(row.delete_route.name, row.delete_route.parameters), { preserveScroll: true })
}

library.add(
    faCircle,
    faTrash,
    falTrash,
    faEdit,
    faExternalLink,
    faPlay,
    faPlus,
    faBarcode,
    faPuzzlePiece,
    faShieldAlt,
    faInfoCircle,
    faChevronDown,
    faChevronUp,
    faBox,
    faVideo
)


const labelInfoLabels: Record<keyof LabelInfoPresence, string> = {
    ce_marking: ctrans("CE Markings"),
    ukca_marking: ctrans("UKCA Markings"),
    weee_symbol: ctrans("WEEE Symbol"),
    ip_rating: ctrans("IP Rating"),
    sorting_recycling_information: ctrans("Sorting / Recycling Information"),
    batch_number: ctrans("Batch Number"),
}

const getChipStyle = (label: string) => {
    const hex = useStringToHex(label)

    return {
        backgroundColor: `color-mix(in srgb, ${hex} 30%, white)`,
        border: `1px solid color-mix(in srgb, ${hex} 80%, black)`,
        color: `color-mix(in srgb, ${hex} 70%, black)`,
    }
}

const showFullWarnings = ref(false)
const showFullInstructions = ref(false)

const countriesOfOrigin = computed(() =>
    (props.properties?.countries_of_origin || []).filter(country => country?.code)
)

const materials = computed(() =>
    (props.properties?.ingredients || [])
        .map(ingredient => (typeof ingredient === "string" ? ingredient : ingredient?.name))
        .filter(name => !!name?.trim())
)


const hazardDefinitions = ref([
    { key: "acuteToxicity", name: ctrans("Acute Toxicity"), icon: "toxic-icon.png" },
    { key: "corrosive", name: ctrans("Corrosive"), icon: "corrosive-icon.png" },
    { key: "explosive", name: ctrans("Explosive"), icon: "explosive.jpg" },
    { key: "flammable", name: ctrans("Flammable"), icon: "flammable.png" },
    { key: "gasUnderPressure", name: ctrans("Gas under pressure"), icon: "gas.png" },
    { key: "environmentHazard", name: ctrans("Hazards to the environment"), icon: "hazard-env.png" },
    { key: "healthHazard", name: ctrans("Health hazard"), icon: "health-hazard.png" },
    { key: "oxidising", name: ctrans("Oxidising"), icon: "oxidising.png" },
    { key: "seriousHealthHazard", name: ctrans("Serious Health hazard"), icon: "serious-health-hazard.png" }
])

const getHazardIconPath = (iconName: string) => `/hazardIcon/${iconName}`

const getActiveHazards = () => {
    return hazardDefinitions.value.filter((hazard) => {
        switch (hazard.key) {
            case "acuteToxicity":
                return props?.gpsr?.acute_toxicity
            case "corrosive":
                return props?.gpsr?.corrosive
            case "explosive":
                return props?.gpsr?.explosive
            case "flammable":
                return props?.gpsr?.flammable
            case "gasUnderPressure":
                return props?.gpsr?.gas_under_pressure
            case "environmentHazard":
                return props?.gpsr?.hazard_environment
            case "healthHazard":
                return props?.gpsr?.health_hazard
            case "oxidising":
                return props?.gpsr?.oxidising
            default:
                return false
        }
    })
}


const getIcon = (type?: string) => {
    if (!type) return faFileCheck
    switch (type.toLowerCase()) {
        case "pdf":
            return faFilePdf
        case "doc":
        case "docx":
            return faFileWord
        default:
            return faFileCheck
    }
}
</script>


<template>
    <div class="space-y-3">
        <Accordion multiple>
            <AccordionPanel value="2">
                <AccordionHeader>
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-semibold text-gray-700">{{ ctrans("Brands & Tags") }}</span>
                        <FontAwesomeIcon :icon="faTag" class="text-orange-500" fixed-width />
                    </div>
                </AccordionHeader>
                <AccordionContent>
                    <div class="space-y-3 py-2">
                        <!-- Brands -->
                        <div class="flex justify-between items-start gap-3">
                            <dt class="text-gray-500 whitespace-nowrap">{{ ctrans("Brands") }}</dt>
                            <dd class="font-medium flex flex-wrap gap-1 justify-end">
                                <template v-if="data.brands?.length">
                                    <span v-for="brand in data.brands" :key="brand.id" v-tooltip="'brand'"
                                        class="px-2 py-0.5 rounded-full text-xs bg-blue-50 text-blue-600 border border-blue-100">
                                        {{ brand.name }}
                                    </span>
                                </template>
                                <span v-else class="opacity-40 font-normal italic text-xs">
                                    {{ ctrans("No brand") }}
                                </span>
                            </dd>
                        </div>

                        <!-- Tags -->
                        <div class="flex justify-between items-start gap-3">
                            <dt class="text-gray-500 whitespace-nowrap">{{ ctrans("Tags") }}</dt>
                            <dd class="font-medium flex flex-wrap gap-1 justify-end">
                                <template v-if="data.tags?.length">
                                    <span v-for="tag in data.tags" :key="tag.id" v-tooltip="'tag'"
                                        class="px-2 py-0.5 rounded-full text-xs bg-green-50 border border-blue-100">
                                        {{ tag.name }}
                                    </span>
                                </template>
                                <span v-else class="opacity-40 font-normal italic text-xs">
                                    {{ ctrans("No tag") }}
                                </span>
                            </dd>
                        </div>
                    </div>
                </AccordionContent>
            </AccordionPanel>

            <AccordionPanel v-if="!hide?.includes('properties')" value="4">
                <AccordionHeader>
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-semibold text-gray-700">{{ ctrans("Properties") }}</span>
                        <FontAwesomeIcon icon="fal fa-puzzle-piece" class="text-indigo-500" fixed-width />
                    </div>
                </AccordionHeader>
                <AccordionContent>
                    <div class="space-y-3 py-2">
                        <div>
                            <dt class="text-gray-500">{{ ctrans("Materials/Ingredients") }}</dt>
                            <ul v-if="materials.length" class="list-disc list-inside text-gray-700 mt-1 space-y-1">
                                <li v-for="material in materials" :key="material">
                                    {{ material }}
                                </li>
                            </ul>
                            <div v-else class="opacity-40 font-normal italic text-xs mt-1">
                                {{ ctrans("No materials") }}
                            </div>
                        </div>

                        <div class="flex justify-between">
                            <dt class="text-gray-500">{{ ctrans("Countries of origin") }} <span v-if="countriesOfOrigin.length > 0">({{ countriesOfOrigin.length }})</span></dt>
                            <dd class="font-medium">
                                <template v-if="countriesOfOrigin.length">
                                    <div v-for="country in countriesOfOrigin" :key="country.code" class="text-right">
                                        <img class="inline-block h-[14px] w-[20px] object-cover rounded-sm"
                                            :src="'/flags/' + country.code.toLowerCase() + '.png'"
                                            loading="lazy" />
                                        <span class="ml-2">{{ country.name }}</span>
                                    </div>
                                </template>
                                <div v-else class="opacity-40 font-normal italic text-xs">
                                    {{ ctrans("No countries of origin") }}
                                </div>

                            </dd>
                        </div>
                        <div v-if="!hide?.includes('cpnp')" class="flex justify-between flex-wrap gap-1">
                            <dt class="text-gray-500">{{ ctrans("CPNP Number") }}</dt>
                            <dd class="font-medium">{{ data?.cpnp_number || '-' }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-gray-500">{{ ctrans("Tariff code") }}</dt>
                            <dd class="font-medium">
                                {{ properties?.tariff_code || '-' }}
                            </dd>
                        </div>
                        <div v-if="properties?.tariff_code_by_organisation?.length" class="space-y-1">
                            <dt class="text-gray-500 text-xs">{{ ctrans("Tariff code by organisation") }} <span class="opacity-60">({{ ctrans("HS heading") }} {{ properties?.tariff_code_heading || '-' }} {{ ctrans("shared, national digits 7-10 per country") }})</span></dt>
                            <div v-for="row in properties.tariff_code_by_organisation" :key="row.organisation_code" class="flex justify-between items-start gap-2 text-xs">
                                <dt class="text-gray-500">{{ row.organisation_code }}</dt>
                                <dd class="text-right">
                                    <template v-if="editingOrganisation === row.organisation_code">
                                        <input v-model="overrideForm.national_extension" maxlength="4" :placeholder="ctrans('Digits 7-10')" class="w-20 border rounded px-1 py-0.5 text-xs" />
                                        <input v-model="overrideForm.reason" :placeholder="ctrans('Reason for divergence')" class="w-40 border rounded px-1 py-0.5 text-xs ml-1" />
                                        <button class="ml-1 text-indigo-600" :disabled="!properties?.tariff_code_heading || overrideForm.national_extension.length < 2 || !overrideForm.reason" @click="saveOverride(row)">{{ ctrans("Sign off") }}</button>
                                        <button class="ml-1 text-gray-500" @click="editingOrganisation = null">{{ ctrans("Cancel") }}</button>
                                        <div v-if="overrideError" class="text-red-500">{{ overrideError }}</div>
                                    </template>
                                    <template v-else>
                                        <span class="font-medium" :class="{ 'text-amber-700': row.national_extension }">{{ row.tariff_code || '-' }}</span>
                                        <span v-if="row.national_extension" v-tooltip="row.reason" class="ml-1 text-gray-500">{{ ctrans("override") }}, {{ row.approved_by }}</span>
                                        <template v-if="row.can_edit">
                                            <button class="ml-1 text-gray-500 hover:text-indigo-600" @click="startEditing(row)"><FontAwesomeIcon :icon="faEdit" fixed-width /></button>
                                            <button v-if="row.national_extension" class="ml-1 text-gray-500 hover:text-red-600" @click="removeOverride(row)"><FontAwesomeIcon :icon="falTrash" fixed-width /></button>
                                        </template>
                                    </template>
                                </dd>
                            </div>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-gray-500">{{ ctrans("Duty rate") }}</dt>
                            <dd class="font-medium">
                                {{ properties?.duty_rate || '-' }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt v-tooltip="ctrans('Harmonized Tariff Schedule of the United States Code')"
                                class="text-gray-500">{{
                                ctrans("HTS US") }}
                                <img class="inline-block h-[14px] w-[20px] object-cover rounded-sm"
                                    :src="'/flags/' + 'us' + '.png'" :alt="`Flag ${'us'}`" loading="lazy" />
                            </dt>
                            <dd class="font-medium">
                                {{ properties?.hts_us || '-' }}
                            </dd>
                        </div>


                        <div v-if="!hide?.includes('ufi')" class="flex justify-between flex-wrap gap-1">
                            <dt class="text-gray-500">{{ ctrans("UFI Number") }}</dt>
                            <dd class="font-medium">{{ data?.ufi_number || '-' }}</dd>
                        </div>
                        <div v-if="!hide?.includes('ufi')" class="flex justify-between flex-wrap gap-1">
                            <dt class="text-gray-500">{{ ctrans("SCPN Number") }}</dt>
                            <dd class="font-medium">{{ data?.scpn_number || '-' }}</dd>
                        </div>

                    </div>
                </AccordionContent>
            </AccordionPanel>
            <AccordionPanel v-if="!hide?.includes('health')" value="5">
                <AccordionHeader>
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-semibold text-gray-700">{{ ctrans("Health & Safety") }}</span>
                        <FontAwesomeIcon icon="fal fa-shield-alt" class="text-red-500" fixed-width />
                    </div>
                </AccordionHeader>
                <AccordionContent>
                    <div class="space-y-3 py-2">
                        <div class="flex justify-between">
                            <dt class="text-gray-500">{{ ctrans("UN number") }}</dt>
                            <dd class="font-medium">
                                {{ data?.un_number || '-' }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-gray-500">{{ ctrans("UN class") }}</dt>
                            <dd class="font-medium">
                                {{ data?.un_class || '-' }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-gray-500">{{ ctrans("Packing group") }}</dt>
                            <dd class="font-medium">
                                {{ data?.packing_group || '-' }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-gray-500">{{ ctrans("Proper shipping name") }}</dt>
                            <dd class="font-medium">
                                {{ data?.proper_shipping_name || '-' }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-gray-500">{{ ctrans("Hazard identification number") }}</dt>
                            <dd class="font-medium">
                                {{ data?.hazard_identification_number || '-' }}
                            </dd>
                        </div>
                    </div>
                </AccordionContent>
            </AccordionPanel>
            <AccordionPanel v-if="gpsr" value="6">
                <AccordionHeader>
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-semibold text-gray-700">GPSR</span>
                        <FontAwesomeIcon icon="fal fa-shield-alt" class="text-blue-500" fixed-width />
                    </div>
                </AccordionHeader>
                <AccordionContent>
                    <div class="space-y-4 pt-2">
                        <!-- Basic Information -->
                        <div class="grid grid-cols-1 gap-4">
                            <div class="space-y-3">
                                <div class="flex justify-between items-start">
                                    <dt class="text-gray-500 text-sm">{{ ctrans("Manufacturer") }}</dt>
                                    <dd class="font-medium text-sm text-right flex-1 ml-2">
                                        <span>{{ gpsr.manufacturer || '-' }}</span>
                                    </dd>
                                </div>

                                <div class="flex justify-between items-start">
                                    <dt class="text-gray-500 text-sm">{{ ctrans("EU responsible") }}</dt>
                                    <dd class="font-medium text-sm text-right flex-1 ml-2">
                                        <span>{{ gpsr.eu_responsible || '-' }}</span>
                                    </dd>
                                </div>

                                <div class="flex justify-between items-start">
                                    <dt class="text-gray-500 text-sm">{{ ctrans("Class & category of danger")
                                        }}</dt>
                                    <dd class="font-medium text-sm text-right flex-1 ml-2">
                                        <span>{{ gpsr.gpsr_class_category_danger || '-' }}</span>

                                    </dd>
                                </div>

                                <div class="flex justify-between items-start">
                                    <dt class="text-gray-500 text-sm">{{ ctrans("Product GPSR Languages")
                                        }}</dt>
                                    <dd class="font-medium text-sm text-right flex-1 ml-2">
                                        <span>{{ gpsr.product_languages || '-' }}</span>

                                    </dd>
                                </div>
                            </div>
                        </div>

                        <!-- Hazard Icons Section -->
                        <div class="border-t pt-4">
                            <h5 class="text-sm font-medium text-gray-700 mb-3">{{ ctrans("Hazard Symbols") }}
                            </h5>
                            <div class="flex gap-2 overflow-x-auto pb-2">
                                <div v-for="hazard in getActiveHazards()" :key="hazard.key"
                                    class="flex-shrink-0 w-10 h-10 bg-white rounded border-2 border-red-200 p-1.5 shadow-sm"
                                    v-tooltip="hazard.name">
                                    <img :src="getHazardIconPath(hazard.icon)" :alt="hazard.name"
                                        class="w-full h-full object-contain">
                                </div>
                                <div v-if="getActiveHazards().length === 0"
                                    class="flex items-center text-gray-400 text-sm">
                                    <FontAwesomeIcon icon="fal fa-info-circle" class="mr-2" fixed-width />
                                    {{ ctrans("No hazards identified") }}
                                </div>
                            </div>
                        </div>

                        <!-- Warnings Section -->
                        <div class="border-t pt-4">
                            <h5 class="text-sm font-medium text-gray-700 mb-2">{{ ctrans("Warnings") }}
                            </h5>
                            <div v-if="gpsr?.warnings">
                                <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-3">
                                    <div v-if="!showFullWarnings && gpsr?.warnings.length > 200" class="space-y-2">
                                        <p class="text-sm text-gray-700 leading-relaxed">
                                            {{ gpsr?.warnings.substring(0, 200) }}...
                                        </p>
                                        <button @click="showFullWarnings = true"
                                            class="text-blue-600 hover:text-blue-800 text-sm font-medium flex items-center gap-1">
                                            <FontAwesomeIcon icon="fal fa-chevron-down" fixed-width />
                                            {{ ctrans("Show more") }}
                                        </button>
                                    </div>
                                    <div v-else class="space-y-2">
                                        <p class="text-sm text-gray-700 leading-relaxed whitespace-pre-wrap">
                                            {{ gpsr?.warnings }}</p>
                                        <button v-if="gpsr?.warnings.length > 200" @click="showFullWarnings = false"
                                            class="text-blue-600 hover:text-blue-800 text-sm font-medium flex items-center gap-1">
                                            <FontAwesomeIcon icon="fal fa-chevron-up" fixed-width />
                                            {{ ctrans("Show less") }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div v-else class="flex items-center text-gray-400 text-sm">
                                <FontAwesomeIcon icon="fal fa-info-circle" class="mr-2" fixed-width />
                                {{ ctrans("No warnings specified") }}
                            </div>
                        </div>


                        <!-- How to Use Section -->
                        <div class="border-t pt-4">
                            <h5 class="text-sm font-medium text-gray-700 mb-2">{{ ctrans("How to use") }}
                            </h5>
                            <div v-if="gpsr?.how_to_use">
                                <div class="bg-blue-50 border border-blue-200 rounded-lg p-3">
                                    <div v-if="!showFullInstructions && gpsr?.how_to_use.length > 200"
                                        class="space-y-2">
                                        <p class="text-sm text-gray-700 leading-relaxed">
                                            {{ gpsr?.how_to_use.substring(0, 200) }}...
                                        </p>
                                        <button @click="showFullInstructions = true"
                                            class="text-blue-600 hover:text-blue-800 text-sm font-medium flex items-center gap-1">
                                            <FontAwesomeIcon icon="fal fa-chevron-down" fixed-width />
                                            {{ ctrans("Show more") }}
                                        </button>
                                    </div>
                                    <div v-else class="space-y-2">
                                        <p class="text-sm text-gray-700 leading-relaxed whitespace-pre-wrap">
                                            {{ gpsr?.how_to_use }}</p>
                                        <button v-if="gpsr?.how_to_use.length > 200"
                                            @click="showFullInstructions = false"
                                            class="text-blue-600 hover:text-blue-800 text-sm font-medium flex items-center gap-1">
                                            <FontAwesomeIcon icon="fal fa-chevron-up" fixed-width />
                                            {{ ctrans("Show less") }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div v-else class="flex items-center text-gray-400 text-sm">
                                <FontAwesomeIcon icon="fal fa-info-circle" class="mr-2" fixed-width />
                                {{ ctrans("No instructions specified") }}
                            </div>
                        </div>
                    </div>
                </AccordionContent>
            </AccordionPanel>

            <AccordionPanel v-if="labelInfo" value="9">
                <AccordionHeader>
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-semibold text-gray-700">{{ ctrans("Labeling & Compliance Marks") }}</span>
                        <FontAwesomeIcon :icon="faStamp" class="text-emerald-600" fixed-width />
                    </div>
                </AccordionHeader>
                <AccordionContent>
                    <div class="space-y-3 py-2">
                        <div class="flex justify-between items-center gap-3">
                            <dt class="text-gray-500">{{ ctrans("Regulatory & Label Information tab") }}</dt>
                            <dd v-if="labelInfo.label_info_approved?.show" class="font-medium text-green-600 flex items-center gap-1">
                                <FontAwesomeIcon :icon="faCheckCircle" class="text-xs" fixed-width aria-hidden="true" />
                                {{ ctrans("Published on the website") }}
                            </dd>
                            <dd v-else class="text-gray-400 flex items-center gap-1">
                                <FontAwesomeIcon :icon="faTimesCircle" class="text-xs" fixed-width aria-hidden="true" />
                                {{ ctrans("Hidden on the website") }}
                            </dd>
                        </div>

                        <div v-for="(label, key) in labelInfoLabels" :key="key" class="flex justify-between items-center gap-3">
                            <dt class="text-gray-500">{{ label }}</dt>
                            <dd v-if="labelInfo[key]?.show" class="font-medium text-green-600 flex items-center gap-1">
                                <FontAwesomeIcon :icon="faCheckCircle" class="text-xs" fixed-width aria-hidden="true" />
                                {{ ctrans("Present") }}
                            </dd>
                            <dd v-else class="text-gray-400 flex items-center gap-1">
                                <FontAwesomeIcon :icon="faTimesCircle" class="text-xs" fixed-width aria-hidden="true" />
                                {{ ctrans("Not present") }}
                            </dd>
                        </div>

                        <div v-if="labelInfo.safety_icons?.show" class="flex justify-between items-center gap-3">
                            <dt class="text-gray-500">
                                {{ ctrans("Safety Icons") }}
                                <span class="text-xs font-light text-gray-400">({{ ctrans("Candles") }})</span>
                            </dt>
                            <dd class="font-medium text-green-600 flex items-center gap-1">
                                <FontAwesomeIcon :icon="faCheckCircle" class="text-xs" fixed-width aria-hidden="true" />
                                {{ ctrans("Present") }}
                            </dd>
                        </div>

                        <div class="flex justify-between items-start gap-3">
                            <dt class="text-gray-500 whitespace-nowrap">{{ ctrans("Markets") }}</dt>
                            <dd v-if="labelInfo.markets?.show" class="font-medium flex flex-wrap gap-1 justify-end">
                                <span v-for="market in labelInfo.markets.value" :key="market.value"
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-emerald-50 text-emerald-700 border border-emerald-100">
                                    <FontAwesomeIcon v-if="market.value === 'other'" :icon="faGlobe" class="text-[10px]" fixed-width aria-hidden="true" />
                                    {{ market.label }}
                                </span>
                            </dd>
                            <dd v-else class="opacity-40 font-normal italic text-xs">{{ ctrans("No market") }}</dd>
                        </div>

                        <div class="flex justify-between items-start gap-3">
                            <dt class="text-gray-500 whitespace-nowrap">{{ ctrans("Languages") }}</dt>
                            <dd v-if="labelInfo.languages?.show" class="font-medium flex flex-wrap gap-1 justify-end">
                                <span v-for="language in labelInfo.languages.value" :key="language.code"
                                    class="px-2 py-0.5 rounded-full text-xs"
                                    :style="getChipStyle(language.code.toUpperCase())">
                                    {{ language.name }}
                                </span>
                            </dd>
                            <dd v-else class="opacity-40 font-normal italic text-xs">{{ ctrans("No language") }}</dd>
                        </div>

                        <div class="flex justify-between items-start gap-3">
                            <dt class="text-gray-500 whitespace-nowrap">{{ ctrans("PAO / Expiry Date / Best Before") }}</dt>
                            <dd v-if="labelInfo.best_before?.show" class="font-medium flex flex-wrap gap-1 justify-end">
                                <span class="px-2 py-0.5 rounded-full text-xs"
                                    :style="getChipStyle(labelInfo.best_before.value.label)">
                                    {{ labelInfo.best_before.value.label }}
                                </span>
                            </dd>
                            <dd v-else class="opacity-40 font-normal italic text-xs">{{ ctrans("Not set") }}</dd>
                        </div>

                        <div class="flex justify-between items-start gap-3">
                            <dt class="text-gray-500 whitespace-nowrap">{{ ctrans("Packaging Material Codes") }}</dt>
                            <dd v-if="labelInfo.packaging_material_codes?.show" class="font-medium flex flex-wrap gap-1 justify-end">
                                <span v-for="packagingMaterial in labelInfo.packaging_material_codes.value" :key="packagingMaterial.value"
                                    v-tooltip="packagingMaterial.material"
                                    class="px-2 py-0.5 rounded-full text-xs"
                                    :style="getChipStyle(packagingMaterial.code)">
                                    {{ packagingMaterial.code }}
                                </span>
                            </dd>
                            <dd v-else class="opacity-40 font-normal italic text-xs">{{ ctrans("Not shown") }}</dd>
                        </div>
                    </div>
                </AccordionContent>
            </AccordionPanel>

            <!-- Panel: Attachments (private) -->
            <AccordionPanel value="7">
                <AccordionHeader>
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-semibold text-gray-700">{{ ctrans("Attachments (Private)") }} ({{ props.attachments?.private?.filter(i => i.attachment)?.length ?? 0}})</span>
                        <FontAwesomeIcon icon="fal fa-lock" class="text-red-500" fixed-width />
                    </div>
                </AccordionHeader>
                <AccordionContent>
                    <div class="space-y-4 pt-2">
                        <ul v-if="props.attachments?.private?.filter(i => i.attachment)?.length" class="divide-y divide-gray-100">
                            <li
                            v-for="(item, index) in props.attachments.private.filter(i => i.attachment)"
                            :key="'private-' + index"
                            class="flex items-center justify-between px-4 py-3 text-sm hover:bg-red-50 transition"
                            >
                            <div class="flex items-center gap-2">
                                <!-- Dynamic icon color -->
                                <FontAwesomeIcon
                                :icon="getIcon(item.attachment?.type)"
                                :class="[
                                    item.attachment ? 'text-green-500' : 'text-gray-400',
                                    'transition'
                                ]" fixed-width
                                />
                                <span class="text-gray-700">{{ item.label }}</span>
                            </div>

                            <div class="flex items-center gap-1">
                                <template v-if="item.attachment">
                                <a
                                    :href="route(item?.download_route?.name, item?.download_route?.parameters)"
                                    target="_blank"
                                    class="text-xs text-green-600 flex items-center gap-1 hover:underline"
                                >
                                    <FontAwesomeIcon :icon="faCheckCircle" class="text-green-500 text-xs" fixed-width />
                                    {{ item.attachment.name }}
                                </a>
                                </template>
                                <span v-else class="text-xs italic text-gray-400">{{ ctrans("Not Uploaded") }}</span>
                            </div>
                            </li>
                        </ul>

                        <p v-else class="text-xs text-gray-400 italic px-4 py-3">{{ ctrans("No private attachments available") }}</p>
                    </div>
                </AccordionContent>
            </AccordionPanel>

            <!-- Panel: Attachments (public) -->
            <AccordionPanel value="8">
                <AccordionHeader>
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-semibold text-gray-700">{{ ctrans("Attachments (Public)") }} ({{ props.attachments?.public?.filter(i => i.attachment)?.length ?? 0 }})</span>
                        <FontAwesomeIcon icon="fal fa-lock" class="text-blue-500" fixed-width />
                    </div>
                </AccordionHeader>
                <AccordionContent>
                    <div class="space-y-4 pt-2">
                        <ul v-if="props?.attachments?.public?.filter(i => i.attachment)?.length" class="divide-y divide-gray-100">
                            <li
                            v-for="(item, index) in props.attachments.public.filter(i => i.attachment)"
                            :key="'public-' + index"
                            class="flex items-center justify-between px-4 py-3 text-sm hover:bg-blue-50 transition"
                            >
                            <div class="flex items-center gap-2">
                                <!-- Dynamic icon color -->
                                <FontAwesomeIcon
                                :icon="getIcon(item.attachment?.type)"
                                :class="[
                                    item.attachment ? 'text-green-500' : 'text-gray-400',
                                    'transition'
                                ]" fixed-width
                                />
                                <span class="text-gray-700">{{ item.label }}</span>
                            </div>

                            <div class="flex items-center gap-1">
                                <template v-if="item.attachment">
                                <a
                                    :href="route(item?.download_route?.name, item?.download_route?.parameters)"
                                    target="_blank"
                                    class="text-xs text-green-600 flex items-center gap-1 hover:underline"
                                >
                                    <FontAwesomeIcon :icon="faCheckCircle" class="text-green-500 text-xs" fixed-width />
                                    {{ item.attachment.name }}
                                </a>
                                </template>
                                <span v-else class="text-xs italic text-gray-400">{{ ctrans("Not Uploaded") }}</span>
                            </div>
                            </li>
                        </ul>

                        <p v-else class="text-xs text-gray-400 italic px-4 py-3">{{ ctrans("No public attachments available") }}</p>
                    </div>
                </AccordionContent>
            </AccordionPanel>
        </Accordion>
    </div>
</template>

<style scoped>
/* Add custom styles if needed for better text readability */
.whitespace-pre-wrap {
    white-space: pre-wrap;
    word-wrap: break-word;
}

/* Remove all padding from accordion */
:deep(.app-accordion) {
    padding: 0;
}

:deep(.app-accordionheader) {
    padding: 10px 0;
    background: theme('backgroundColor.slate.50');
    border-radius: 0.5rem;
    border: none;
    background-color: var(--tone-canvas, #ffffff);
}

:deep(.app-accordionheader:hover) {
    background: theme('backgroundColor.slate.200');
}

:deep(.app-accordioncontent-content) {
    padding: 0 !important;
    border: none;
}
</style>