<script setup lang="ts">
import { ctrans } from '@/Composables/useTrans'
import { computed, inject, ref, watch } from 'vue'

import Address from "@/Components/Forms/Fields/Address.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import Select from "@/Components/Pure/Select.vue"

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBuilding, faGlobe, faPhone, faUser } from "@fal"
import { faExclamationCircle } from "@fas"
import IconField from '@/Components/Pure/IconField.vue'
import InputIcon from '@/Components/Pure/InputIcon.vue'
import InputText from '@/Components/Pure/InputText.vue'
import { library } from "@fortawesome/fontawesome-svg-core"
import CustomerDataForm from '@/Components/CustomerDataForm.vue'
import { retinaLayoutStructure } from '@/Composables/useRetinaLayoutStructure'
import TaxNumber from "@/Components/Forms/Fields/TaxNumber.vue"
import Phone from '@/Components/Forms/Fields/Phone.vue'
library.add(faExclamationCircle)

const props = defineProps<{
    countriesAddressData: {}
    defaultCountryId?: number | null
    polls: []
    form: {}
    requiresPhoneNumber: boolean,
    registration_settings : {
        company_name_label: string,
        company_name_placeholder: string,
        tax_number_is_required: boolean
        asks_for_dic?: boolean
    },
    shopType?: string
}>()

const layout = inject('layout', retinaLayoutStructure)

const isFulfilment = computed(() => (props.shopType ?? layout?.retina?.type) === 'fulfilment')

const addressFieldData = {
    type: "address",
    label: ctrans("Address"),
    value: {
        address_line_1: null,
        address_line_2: null,
        sorting_code: null,
        postal_code: null,
        locality: null,
        dependent_locality: null,
        administrative_area: null,
        country_code: null,
        country_id: props.defaultCountryId ?? null,
    },
    options: props.countriesAddressData,
    isWithRequiredField: true,
}


const simplePolls = computed(() =>
    props.polls.map(({ name, label, options }) => ({ name, label, options }))
)

const initialPolls: Record<string, string | null> = {}
simplePolls.value.forEach((poll) => {
    initialPolls[poll.name] = poll.options.length > 1 ? null : ""
})

const interestsList = ref([
    { label: ctrans("Pallets Storage"), value: 'pallets_storage' },
    { label: ctrans("Dropshipping"), value: 'dropshipping' },
    { label: ctrans("Space (Parking)"), value: 'rental_space' },
]);

const toggleInterest = (interestValue: string) => {
    const index = props.form.interest.indexOf(interestValue);
    if (index > -1) {
        props.form.interest.splice(index, 1);
    } else {
        props.form.interest.push(interestValue);
    }
    props.form.clearErrors('interest');
};

if (!props.form.contact_address?.country_id) {
    props.form.contact_address = { ...addressFieldData.value, ...(props.form.contact_address ?? {}) }
}

const selectedCountryCode = computed(
    () => props.countriesAddressData?.[props.form.contact_address?.country_id]?.code ?? ''
)

const showsDic = computed(() => !!props.registration_settings?.asks_for_dic && selectedCountryCode.value === 'SK')

watch(
    () => props.form.tax_number?.value,
    (taxNumber) => {
        const dicFromVat = String(taxNumber ?? '').toUpperCase().replace(/[^A-Z0-9]/g, '').match(/^SK(\d{10})$/)?.[1]
        if (showsDic.value && dicFromVat && !props.form.dic) {
            props.form.dic = dicFromVat
            props.form.clearErrors('dic')
        }
    }
)
</script>

<template>
    
    <!-- First Name -->
    <div class="sm:col-span-3">
        <label
            for="name"
            class="capitalize block text-sm font-medium text-gray-700"
        >
            <FontAwesomeIcon icon="fas fa-asterisk" class="text-red-500 text-xxs" fixed-width aria-hidden="true" />
            {{ ctrans("Name") }}
        </label>

        <div class="mt-2">
            <IconField :class="form.errors.contact_name ? 'errorShake' : ''">
                <InputIcon>
                    <FontAwesomeIcon :icon="faUser" fixed-width />
                </InputIcon>
                <InputText
                    v-model="form.contact_name"
                    id="contact_name"
                    name="contact_name"
                    class="w-full"
                    required />
            </IconField>
            <p
                v-if="form.errors.contact_name"
                class="text-sm text-red-600 mt-1">
                {{ form.errors.contact_name }}
            </p>
        </div>
    </div>

    <!-- Field: Phone Number -->
    <div class="sm:col-span-3">
        <label
            for="phone-number"
            class="capitalize block text-sm font-medium text-gray-700"
        >
            <FontAwesomeIcon v-if="props.requiresPhoneNumber" icon="fas fa-asterisk" class="text-red-500 text-xxs" fixed-width aria-hidden="true" />
            {{ ctrans("Phone Number") }}
        </label>
        <div class="mt-2">
            <Phone
                :form="form"
                fieldName="phone"
                :options="{ defaultCountry: selectedCountryCode || 'GB' }"
                :fieldData="{ placeholder: ctrans('Enter phone number') }"
            />
        </div>
    </div>

    <!-- Field: Business Name -->
    <div class="sm:col-span-6">
        <label
            for="business-name"
            class="capitalize block text-sm font-medium text-gray-700"
        >
            {{  registration_settings.company_name_label ??  ctrans("Business Name") }}
        </label>
        <div class="mt-2">
            <IconField class="w-full" :class="form.errors.company_name ? 'errorShake' : ''">
                <InputIcon>
                    <FontAwesomeIcon :icon="faBuilding" fixed-width />
                </InputIcon>
                <InputText
                    v-model="form.company_name"
                    @update:model-value="(e) => form.clearErrors('company_name')"
                    type="text"
                    id="business-name"
                    name="company_name"
                    class="w-full"
                    :placeholder="registration_settings.company_name_placeholder" />
            </IconField>
            <p
                v-if="form.errors.company_name"
                class="text-sm text-red-600 mt-1">
                {{ form.errors.company_name }}
            </p>
        </div>
    </div>

    <!-- Field: Website -->
    <div class="sm:col-span-6">
        <label
            for="website"
            class="capitalize block text-sm font-medium text-gray-700"
            >{{ ctrans("Website") }}</label
        >
        <div class="mt-2">
            <IconField class="w-full" :class="form.errors.contact_website ? 'errorShake' : ''">
                <InputIcon>
                    <FontAwesomeIcon :icon="faGlobe" fixed-width />
                </InputIcon>
                <InputText v-model="form.contact_website" @update:model-value="form.clearErrors('contact_website')" class="w-full" />
            </IconField>
            <p v-if="form.errors.contact_website" class="text-sm text-red-600 mt-1">
                {{ form.errors.contact_website }}
            </p>
        </div>
    </div>

    <div class="sm:col-span-6">
        <hr />
    </div>

    <!-- Field: Country -->
    <div class="sm:col-span-6">
        <label for="address" class="block text-sm font-medium text-gray-700 mb-2" >
            <FontAwesomeIcon icon="fas fa-asterisk" class="text-red-500 text-xxs" fixed-width aria-hidden="true" />
            {{ ctrans("Country") }}
        </label >
        <Address
            v-model="form.contact_address"
            fieldName="contact_address"
            :form="form"
            :options="{ countriesAddressData: countriesAddressData }"
            :fieldData="addressFieldData"
        />
    </div>


    <!-- Field: IČO -->
    <div v-if="showsDic" class="sm:col-span-6">
        <label for="identity_document_number" class="mb-2 block text-sm font-medium text-gray-700">IČO</label>
        <InputText
            v-model="form.identity_document_number"
            @update:model-value="form.clearErrors('identity_document_number')"
            id="identity_document_number"
            name="identity_document_number"
            inputmode="numeric"
            maxlength="8"
            placeholder="12345678"
            class="w-full"
            :class="form.errors.identity_document_number ? 'errorShake' : ''" />
        <p v-if="form.errors.identity_document_number" class="text-sm text-red-600 mt-1">{{ form.errors.identity_document_number }}</p>
    </div>

    <!-- Field: DIČ -->
    <div v-if="showsDic" class="sm:col-span-6">
        <label for="dic" class="mb-2 block text-sm font-medium text-gray-700">
            <FontAwesomeIcon v-if="form.company_name" icon="fas fa-asterisk" class="text-red-500 text-xxs" fixed-width aria-hidden="true" />
            {{ ctrans("DIČ") }}
        </label>
        <InputText
            v-model="form.dic"
            @update:model-value="form.clearErrors('dic')"
            id="dic"
            name="dic"
            inputmode="numeric"
            maxlength="10"
            placeholder="2120123456"
            class="w-full"
            :class="form.errors.dic ? 'errorShake' : ''" />
        <p class="mt-1 text-xs text-gray-500">{{ ctrans("10 digits, without SK. We send your invoices to it as e-invoices.") }}</p>
        <p v-if="form.errors.dic" class="text-sm text-red-600 mt-1">{{ form.errors.dic }}</p>
    </div>

    <!-- Field: Tax Number -->
    <div class="sm:col-span-6">
        <label for="tax_number" class="mb-2 block text-sm font-medium text-gray-700" >
            <FontAwesomeIcon v-if="registration_settings.tax_number_is_required" icon="fas fa-asterisk" class="text-red-500 text-xxs" fixed-width aria-hidden="true" />
            {{ showsDic ? "IČ DPH" : ctrans("Tax number") }}
        </label >
        <TaxNumber
            :form="form"
            fieldName="tax_number"
            :country_code="selectedCountryCode"
            :options="{ countriesAddressData: countriesAddressData }"
        >
        </TaxNumber>
    </div>

    <div v-if="form.poll_replies?.length" class="sm:col-span-6">
        <hr />
    </div>

    <!-- Field: Polls -->
    <div
        v-for="(pollReply, idx) in form.poll_replies"
        :key="pollReply.id"
        class="sm:col-span-6">
        <div class="block text-sm font-medium text-gray-700">
            <FontAwesomeIcon v-if="pollReply.in_registration_required" icon="fas fa-asterisk" class="text-red-500 text-xxs" fixed-width aria-hidden="true" />
            {{ pollReply.label }}
        </div>
        
        <div class="mt-2" :class="form.errors?.[`poll_replies.${idx}`] ? 'errorShake' : ''">
            <Select
                v-if="pollReply.type_value === 'option' || pollReply.type === 'Multiple Choice' "
                v-model="form.poll_replies[idx].answer"
                @update:model-value="(e) => form.clearErrors(`poll_replies.${idx}`)"
                :options="props.polls[idx].options"
                optionLabel="label"
                optionValue="id"
                :placeholder="ctrans('Please choose one')"
                class="w-full" />
            <Textarea
                v-else
                v-model="form.poll_replies[idx].answer"
                @update:model-value="(e) => form.clearErrors(`poll_replies.${idx}`)"
                rows="5"
                cols="30"
                :placeholder="ctrans('Your answer…')"
                class="w-full border rounded-md p-2" />
        </div>
        <p v-if="form.errors[`poll_replies.${idx}`]" class="mt-1 text-sm text-red-600">
            *{{ form.errors[`poll_replies.${idx}`] }}
        </p>
    </div>

    <template v-if="isFulfilment">
        <div class="sm:col-span-6 flex flex-col">
            <CustomerDataForm :form="form" />
        </div>
        
        <div class="sm:col-span-6 flex flex-col">
            <label class="capitalize block text-sm font-medium text-gray-700">
                <FontAwesomeIcon icon="fas fa-asterisk" class="text-red-500 text-xxs" fixed-width aria-hidden="true" />
                {{ ctrans("User Interests") }}
            </label>
            <div class="mt-2 gap-x-6 gap-y-4 grid grid-cols-2" :class="form.errors.interest ? 'errorShake' : ''">
                <!-- Loop through the interests -->
                <div
                    v-for="interest in interestsList"
                    :key="interest.value"
                    class="flex items-center space-x-3 border-2 py-3 px-6 rounded-lg transition-all duration-200 ease-in-out hover:bg-indigo-50 hover:shadow-lg cursor-pointer"
                    :class="{ 'bg-indigo-50 shadow-lg': form.interest.includes(interest.value) }"
                    @click="toggleInterest(interest.value)"
                >
                    <!-- Checkbox -->
                    <input
                        v-model="form.interest"
                        type="checkbox"
                        :id="interest.value"
                        :value="interest.value"
                        class="h-5 w-5 text-indigo-600 border-gray-300 rounded-sm focus:ring-2 focus:ring-indigo-500 cursor-pointer"
                        @click.stop
                    />
                    <label xfor="interest.value" class="select-none text-sm font-medium text-gray-900 cursor-pointer">
                        {{ interest.label }}
                    </label>
                </div>
            </div>
            <p v-if="form.errors.interest" class="text-sm text-red-600 mt-1">{{ form.errors.interest }}</p>
        </div>
    </template>
</template>