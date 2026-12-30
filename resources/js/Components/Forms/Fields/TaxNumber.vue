<script setup lang="ts">
import PureInput from "@/Components/Pure/PureInput.vue"
import Multiselect from '@vueform/multiselect'
import "@vueform/multiselect/themes/default.css"
import { set, get, debounce } from 'lodash-es'
import { checkVAT, countries } from "jsvat-next"
import { ref, computed, watch, inject, type Ref } from "vue"
import { faExclamationCircle, faCheckCircle, faExclamationTriangle } from '@fas'
import { faCopy, faCheck } from '@fal'
import { faSpinnerThird } from '@fad'
import { library } from "@fortawesome/fontawesome-svg-core"
import { ctrans } from '@/Composables/useTrans'
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome";
import { useFormatTime } from '@/Composables/useFormatTime'
import { useCountriesAddressData } from '@/Composables/useCountriesAddressData'
import { taxNumberStatus, taxNumberCheckResult, taxNumberCheckDisplay } from '@/Composables/useTaxNumberValidation'
import { Tooltip } from 'floating-vue'
import Modal from "@/Components/Utils/Modal.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { router } from "@inertiajs/vue3"
import ModalConfirmation from "@/Components/Utils/ModalConfirmation.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import axios from "axios"

library.add(faExclamationCircle, faCheckCircle, faSpinnerThird, faCopy)
defineOptions({ inheritAttrs: false })

const props = defineProps<{
    form: any
    fieldName?: string
    options?: any
    refForms?: any
    fieldData?: any
    country_code?: string // in ISO246 format, e.g. 'DE', 'FR'
}>()


const emits = defineEmits()

const injectedRegistrationWarning = inject<Ref<Record<string, any>> | null>('registrationWarning', null)
const registrationWarning = injectedRegistrationWarning ?? ref<Record<string, any>>({})
const isWarningRenderedByHost = injectedRegistrationWarning !== null

const setFormValue = (data: Object, fieldName: string) => {
    if (Array.isArray(fieldName)) {
        return getNestedValue(data, fieldName)
    } else {
        return data[fieldName] ? data[fieldName] : { value: '' }
    }
}

const getNestedValue = (obj: Object, keys: Array<string>) => {
    return keys.reduce((acc, key) => {
        if (acc && typeof acc === "object" && key in acc) return acc[key]
        return null
    }, obj)
}

// Helper function to get the actual value with conditional access
const getActualValue = (valueObj: any): string => {
    if (!valueObj) return ''

    // Priority 1: Check form data structure first (maintain backward compatibility)

    // Case 1: value.value.number exists (nested object structure)
    if (valueObj.value && typeof valueObj.value === 'object' && valueObj.value.number !== undefined) {
        return valueObj.value.number
    }

    // Case 2: value.value is a string
    if (valueObj.value && typeof valueObj.value === 'string') {
        return valueObj.value
    }

    // Case 3: direct string value
    if (typeof valueObj === 'string') {
        return valueObj
    }

    // Priority 2: Fallback to fieldData if form data is empty/invalid
    if (props.fieldData?.value?.number && (!valueObj || !valueObj.value)) {
        return props.fieldData.value.number
    }

    // Default fallback
    return valueObj.value || ''
}

const value = ref(setFormValue(props.form, props.fieldName))
const vatValidationResult = ref<string | null>(null)
const isFormDirty = ref(false)

// Popover refs
const statusPopover = ref()
const countryPopover = ref()
const datePopover = ref()
const isModalOpen = ref(false)

// Computed properties for validation status display
const validationStatus = computed(() => {
    if (!props.fieldData?.value || isFormDirty.value) return null

    const { status, valid, invalid_checked_at, checked_at, country, type } = props.fieldData.value

    return {
        status,
        valid,
        invalid_checked_at,
        checked_at,
        country,
        type,
        vatNumber: props.fieldData.value.number
    }
})

const formatDate = (dateString: string | null) => {
    if (!dateString) return null

    try {
        // Using the composable with 'hm' format (Nov 2, 2023, 3:03 PM)
        return useFormatTime(dateString, {
            formatTime: 'dd MMM yyyy',
            // localeCode: 'id' // Indonesian locale
        })
    } catch (error) {
        console.error('Error formatting date:', error)
        return dateString
    }
}

const getStatusIcon = (status: string, valid: boolean, type?: string) => taxNumberCheckDisplay[taxNumberCheckResult(status, valid, type)].icon

const getStatusColor = (status: string, valid: boolean, type?: string) => taxNumberCheckDisplay[taxNumberCheckResult(status, valid, type)].colorClass

const getStatusText = (status: string, valid: boolean, type?: string) => ctrans(taxNumberCheckDisplay[taxNumberCheckResult(status, valid, type)].label)

const providedCountriesAddressData = props.options?.countriesAddressData ?? props.fieldData?.options?.countriesAddressData
const fetchedCountriesAddressData = providedCountriesAddressData ? null : useCountriesAddressData()

const countryOptions = computed(() => {
    const countriesAddressData = providedCountriesAddressData ?? fetchedCountriesAddressData?.value ?? {}

    return Object.values(countriesAddressData).map((country: any) => ({
        value: country.code,
        label: country.label
    }))
})

const number = ref(getActualValue(value.value))
const countryCode = ref(
    props.fieldData?.value?.country?.data?.code
    || props.fieldData?.country
    || props.country_code
    || ''
)
const isCountryPickedByUser = ref(false)

const isValidVatNumber = (prefixedNumber: string) => checkVAT(prefixedNumber, countries).isValid

const currentTaxNumberStatus = computed(() => taxNumberStatus(number.value, countryCode.value, isValidVatNumber))

const isCountryMissing = computed(() => currentTaxNumberStatus.value === 'country_missing')

const vatPrefixLabel = computed(() => {
    const vatPrefix = /^gr$/i.test(countryCode.value) ? 'EL' : countryCode.value.toUpperCase()
    const typedNumber = String(number.value ?? '').trim().toUpperCase()
    const isPrefixTyped = [countryCode.value.toUpperCase(), vatPrefix].some((prefix) => prefix && typedNumber.startsWith(prefix))

    return isPrefixTyped ? '' : vatPrefix
})

const countryNameWithoutCode = (label: string) => label.replace(/\s*\([A-Z]{2}\)$/, '')

const confirmedAdoszam = ref<string | null>(null)

const updateFormValue = () => {
    const payload = {
        number: number.value,
        value: number.value,
        country_code: countryCode.value,
        ...(confirmedAdoszam.value ? { adoszam: confirmedAdoszam.value } : {})
    }

    if (Array.isArray(props.fieldName)) {
        set(props.form, props.fieldName, payload)
    } else {
        props.form[props.fieldName] = payload
    }

    value.value = payload
    emits("update:form", props.form)
}

const taxNumberErrorKey = computed(() => `${props.fieldName}`)

const setTaxNumberWarning = (message: string | null) => {
    set(registrationWarning.value, ['tax_number'], message)
}

const clearTaxNumberError = () => {
    props.form.clearErrors?.(taxNumberErrorKey.value)
}

const hungarianAdoszam = computed(() => {
    const parts = /^hu$/i.test(countryCode.value) ? String(number.value ?? '').trim().match(/^(?:HU)?\s*(\d{8})-?(\d)-?(\d{2})$/i) : null

    return parts ? `${parts[1]}-${parts[2]}-${parts[3]}` : null
})

const euVatOffer = ref<{ adoszam: string, vatNumber: string, name: string | null } | null>(null)
const askedAdoszams = new Set<string>()

const offerEuVatNumber = async (adoszam: string) => {
    if (askedAdoszams.has(adoszam) || !route().has('iris.json.eu_vat_number_from_adoszam')) {
        return
    }
    askedAdoszams.add(adoszam)

    try {
        const { data } = await axios.get(route('iris.json.eu_vat_number_from_adoszam'), { params: { adoszam } })
        if (data?.vat_number && hungarianAdoszam.value === adoszam) {
            euVatOffer.value = { adoszam, vatNumber: data.vat_number, name: data.name || null }
        }
    } catch {
        askedAdoszams.delete(adoszam)
    }
}

const useEuVatNumber = () => {
    const offer = euVatOffer.value
    euVatOffer.value = null
    if (!offer) {
        return
    }

    isFormDirty.value = true
    number.value = offer.vatNumber
    confirmedAdoszam.value = offer.adoszam
    updateFormValue()
    validateTaxNumber()
}

const validateTaxNumber = () => {
    const status = currentTaxNumberStatus.value

    if (hungarianAdoszam.value) {
        vatValidationResult.value = null
        setTaxNumberWarning(ctrans('This is a Hungarian tax number (adószám): it prints on invoices, and invoices include VAT.'))
        offerEuVatNumber(hungarianAdoszam.value)

        return
    }

    if (status === 'empty' || status === 'country_missing') {
        vatValidationResult.value = null
        setTaxNumberWarning(null)

        return
    }

    vatValidationResult.value = status === 'valid' ? ctrans("Valid tax number") : ctrans("Invalid tax number")

    setTaxNumberWarning(
        status === 'valid' ? null : '🤔 ' + ctrans('Tax number looks invalid. Are you sure you want to save it?')
    )
}

const debouncedValidation = debounce(() => validateTaxNumber(), 500)

const updateVat = (newInputValue: string) => {
    isFormDirty.value = true
    number.value = newInputValue
    confirmedAdoszam.value = null
    clearTaxNumberError()
    updateFormValue()
    debouncedValidation()
}

const updateCountry = (newCountryCode: string) => {
    isCountryPickedByUser.value = true
    countryCode.value = newCountryCode ?? ''
    confirmedAdoszam.value = null
    clearTaxNumberError()
    updateFormValue()
    validateTaxNumber()
}

watch(() => props.country_code, (newCountryCode) => {
    if (!newCountryCode || isCountryPickedByUser.value) {
        return
    }

    countryCode.value = newCountryCode

    if (number.value) {
        updateFormValue()
        validateTaxNumber()
    }
}, { immediate: true })

// Watch for changes in fieldData to reset the dirty state and show validation status
watch(
    () => props.fieldData,
    (newFieldData, oldFieldData) => {
        // Reset dirty state when fieldData is updated from server
        if (newFieldData && newFieldData !== oldFieldData) {
            // Check if the validation status has changed (indicating a server update)
            const hasValidationData = newFieldData?.value?.status || newFieldData?.value?.checked_at
            if (hasValidationData) {
                isFormDirty.value = false
            }
        }
    },
    { deep: true }
)

const isLoadingMarkValid = ref(false);
const markAsValidError = ref<string | null>(null)
const markAsValid = () => {
    markAsValidError.value = null
    router.patch(route('grp.models.customer.update', {
            customer: props.fieldData.mark_as_valid_button.cus_id
        }), {
            mark_tax_number_valid: true,
            update_current_orders: props.form.update_current_orders ?? true
        }, 
        {
            onStart: () => (
                isLoadingMarkValid.value = true
            ),
            onFinish: () => {
                isLoadingMarkValid.value = false
            },
            onError: (errors: any) => {
                markAsValidError.value = errors?.message || ctrans("Unknown error occurred")
            },
        }
    )
}

</script>

<template>
    <div class="relative">
        <div class="relative z-10 [container-type:inline-size]">
            <div class="flex flex-col gap-2 [@container(min-width:20rem)]:flex-row">
                <Multiselect
                    class="[@container(min-width:20rem)]:!w-44 [@container(min-width:20rem)]:shrink-0"
                    searchable
                    :options="countryOptions"
                    :model-value="countryCode"
                    @update:model-value="updateCountry"
                    :placeholder="ctrans('Country')"
                    :canDeselect="false"
                    :canClear="false"
                    name="tax_number_country_code"
                >
                    <template #singlelabel="{ value: selectedCountry }">
                        <div class="multiselect-single-label">
                            <span class="multiselect-single-label-text">{{ countryNameWithoutCode(selectedCountry.label) }}</span>
                        </div>
                    </template>
                </Multiselect>
                <PureInput
                    :model-value="number"
                    @update:model-value="updateVat"
                    :prefix="vatPrefixLabel ? { label: vatPrefixLabel } : undefined"
                />
            </div>
            <p v-if="isCountryMissing" class="mt-1 text-sm text-red-600">
                {{ ctrans('Tax number needs its country') }}
            </p>
            <label v-if="'update_current_orders' in form" class="mt-2 flex items-center gap-x-2 text-sm text-gray-600 cursor-pointer">
                <Checkbox v-model="form.update_current_orders" binary inputId="update_current_orders" />
                {{ ctrans('Update current orders') }}
                <FontAwesomeIcon v-tooltip="ctrans('Orders not invoiced yet get the new tax. Untick to apply it only to new orders. Invoices already issued never change.')" icon="fal fa-info-circle" class="opacity-60 hover:opacity-100" fixed-width aria-hidden="true" />
            </label>
            <span class="italic text-xs" v-if="fieldData?.europeanUnion">
                <span style="color: red">*</span> {{ ctrans("This will affect your VAT Rate") }}
                <FontAwesomeIcon v-on:click="isModalOpen = true" v-tooltip="ctrans('Click to view detailed explanation')" icon='fal fa-info-circle' class="opacity-60 hover:opacity-100 cursor-pointer" fixed-width aria-hidden='true' />
            </span>
        </div>

        <!-- Validation Status Display -->
        <div v-if="validationStatus" class="mt-3 p-3 bg-gray-50 rounded-lg border">
            <div class="flex items-start justify-between">
                <div class="flex items-center space-x-2">
                    <FontAwesomeIcon 
                        :icon="getStatusIcon(validationStatus.status, validationStatus.valid, validationStatus.type)"
                        :class="getStatusColor(validationStatus.status, validationStatus.valid, validationStatus.type)" 
                        class="text-sm" fixed-width />

                    <div class="space-y-2">
                        <p class="text-sm">
                            <span class="font-medium "
                                :class="getStatusColor(validationStatus.status, validationStatus.valid, validationStatus.type)">
                                {{ getStatusText(validationStatus.status, validationStatus.valid, validationStatus.type) }}
                            </span>

                            <!-- Country -->
                            <Tooltip class="inline ml-1">
                                <div class="inline hover:underline cursor-default">({{ validationStatus.country?.data?.name }})</div>

                                <template #popper>
                                    <div class="p-1 max-w-xs">
                                        <div class="space-y-2">
                                            <div class="text-sm space-y-1">
                                                <p><span class="font-medium">{{ ctrans('Country') }}:</span> {{ validationStatus.country?.data?.name }}</p>
                                                <p><span class="font-medium">{{ ctrans('Country Code') }}:</span> {{ validationStatus.country?.data?.code }}</p>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </Tooltip>

                            <!-- Last checked date -->
                            <span
                                v-tooltip="ctrans('Last checked :date', { date: formatDate(validationStatus?.checked_at) || '-' })"
                                class="ml-1 cursor-default hover:underline">
                                {{ formatDate(validationStatus.checked_at) }}
                            </span>
                        </p>
                        <p v-if="taxNumberCheckResult(validationStatus.status, validationStatus.valid, validationStatus.type) === 'pending'" class="text-xs text-gray-500">
                            {{ ctrans('VIES could not be reached, we will re-check automatically') }}
                        </p>
                        <p v-else-if="taxNumberCheckResult(validationStatus.status, validationStatus.valid, validationStatus.type) === 'not_checked' && validationStatus.type !== 'gb-vat'" class="text-xs text-gray-500">
                            {{ ctrans('Only EU VAT numbers are validated') }}
                        </p>
                    </div>
                </div>
            </div>
            <div v-if="validationStatus.status !== 'valid' && fieldData.mark_as_valid_button?.show" class="flex items-start pt-2">
                <ModalConfirmation
                    :title="ctrans('Are you sure you want to proceed?')"
                    :description="ctrans(`Please make sure you've checked the VAT Details with upmost detail first before proceeding`)"
                    hideCancel
                >
                    <template #default="{ isOpenModal, changeModel }">
                        <Button :style="'secondary'" :icon="faCheck" :loading="isLoadingMarkValid" :label="ctrans('Mark as Valid')" @click="() => changeModel()" />
                    </template>
                    <template #btn-yes="{ closeModal }">
                        <Button
                            :label="ctrans('Confirm')"
                            @click="
                                () => {
                                    markAsValid()
                                    closeModal()
                                }
                            "
                            type="negative"
                            :icon="faExclamationTriangle" />
                    </template>
                </ModalConfirmation>
            </div>
            <p v-if="markAsValidError" class="pt-1 text-xs text-red-600">{{ markAsValidError }}</p>
        </div>
    </div>

    <Modal :isOpen="!!euVatOffer" @onClose="euVatOffer = null" width="w-[460px]">
        <div v-if="euVatOffer" class="space-y-3">
            <div class="font-bold">{{ ctrans('Use the EU VAT number?') }}</div>
            <p class="text-sm">
                {{ ctrans('This company has the EU VAT number :number.', { number: euVatOffer.vatNumber }) }}
                <span v-if="euVatOffer.name" class="block font-medium">{{ euVatOffer.name }}</span>
            </p>
            <p class="text-sm">
                {{ ctrans('With it, invoices are issued without VAT (reverse charge) and the VAT is accounted for in Hungary. The adószám is kept and printed on invoices too.') }}
            </p>
            <div class="flex justify-end gap-2 pt-1">
                <Button type="tertiary" :label="ctrans('No, keep the adószám')" @click="euVatOffer = null" />
                <Button type="tertiary" :label="ctrans('Yes, use :number', { number: euVatOffer.vatNumber })" @click="useEuVatNumber" />
            </div>
        </div>
    </Modal>

    <Modal :isOpen="isModalOpen" @onClose="isModalOpen = false" width="w-[500px]">
        <slot name="modal" :closeModal="() => isModalOpen = false" >
            <div class="font-bold">
                <FontAwesomeIcon icon='fal fa-info-circle' class="opacity-100 text-red-500" fixed-width aria-hidden='true'/> {{ ctrans("VAT Information") }}
            </div>
            <div class="text-sm mt-3">
                {{ ctrans('In order to benefit from VAT-Free purchases, you are required to enter a VALID Tax Number, using certain country code (Matching with the Country that issued your Tax Number) as prefix.') }}
                <br>
                <br>
                {{ ctrans('Example') }}:
                <br>- BG12345678 <FontAwesomeIcon icon='fas fa-check-circle' v-tooltip="ctrans('Benefit from VAT-Free purchase')" class="opacity-100 text-green-500" fixed-width aria-hidden='true'/>
                <br>- UK12345678 <FontAwesomeIcon icon='fas fa-times-circle' v-tooltip="ctrans('Did not benefit from VAT-Free purchase')" class="opacity-100 text-red-500" fixed-width aria-hidden='true'/>
                <br>
                <br>
                    {{ ctrans('List of Valid Country Codes') }}:
                <br>
                <span class="font-semibold">
                    {{fieldData?.europeanUnion}}
                </span>
            </div>
        </slot>
    </Modal>

    <p v-if="!isWarningRenderedByHost && registrationWarning.tax_number" class="mt-2 text-sm text-amber-600">
        {{ registrationWarning.tax_number }}
    </p>

    <p v-if="get(form, ['errors', `${fieldName}`])" class="mt-2 text-sm text-red-600" :id="`${fieldName}-error`">
        {{ form.errors[fieldName] }}
    </p>
</template>