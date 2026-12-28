<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 14 Mar 2023 23:44:10 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { RadioGroup, RadioGroupLabel, RadioGroupOption, RadioGroupDescription } from '@headlessui/vue'
import { faExclamationCircle, faCheckCircle } from '@fas'
import { faCopy } from '@fal'
import { faSpinnerThird } from '@fad'
import { library } from "@fortawesome/fontawesome-svg-core"
import { get } from 'lodash-es'
import PureDatePicker from '@/Components/Pure/PureDatePicker.vue'
import { ctrans } from '@/Composables/useTrans'
import { dateToIso } from '@/Composables/datePickerValue'
import { computed, watch } from 'vue'
library.add(faExclamationCircle, faCheckCircle, faSpinnerThird, faCopy)

const props = defineProps<{
    form: Record<string, any>
    fieldName: string
    options?: any
    fieldData: {
        options: {
            value: string
            title: string
            description: string
        }[]
    }
}>()

const selectedState = computed(() => props.form?.[props.fieldName]?.state)
const showEmploymentStartAt = computed(() => ['hired', 'working', 'leaving', 'left'].includes(selectedState.value))
const showEmploymentEndAt = computed(() => ['leaving', 'left'].includes(selectedState.value))

watch(selectedState, (state) => {
    if (!['leaving', 'left'].includes(state) && props.form?.[props.fieldName]) {
        props.form[props.fieldName].employment_end_at = null
    }
}, { immediate: true })

</script>

<template>
    <div class="relative space-y-4">
        <RadioGroup v-model="form[fieldName].state">
            <RadioGroupLabel class="text-base font-semibold leading-6 sr-only">{{ ctrans("Select the employee state") }}</RadioGroupLabel>
            <div class="grid grid-cols-2 gap-x-3 gap-y-4 justify-around flex-wrap">
                <RadioGroupOption as="template" v-for="option in fieldData.options" :key="option.value" :value="option.value" v-slot="{ checked }">
                    <div :class="[
                        'relative flex cursor-pointer rounded-lg py-2 px-3 shadow-sm focus:outline-none',
                        checked ? 'bg-gray-100 ring-2 ring-indigo-600' : 'ring-1 ring-gray-300'
                    ]">
                        <div class="flex flex-col gap-y-1">
                            <RadioGroupLabel as="span" class="select-none font-medium">{{ option.title }}</RadioGroupLabel>
                            <RadioGroupDescription as="span" class="select-none text-xs text-gray-400">{{ option.description }}</RadioGroupDescription>
                        </div>
                    </div>
                </RadioGroupOption>
            </div>
        </RadioGroup>

        <div v-if="showEmploymentStartAt" class="space-y-1">
            <div class="text-gray-500">{{ ctrans('Employee start date:')}}</div>
            <PureDatePicker :modelValue="form[fieldName].employment_start_at" @update:modelValue="(value) => (form[fieldName].employment_start_at = dateToIso(value as Date | null))" :placeholder="ctrans('Enter employee start date')" dateFormat="d M yy" showIcon iconDisplay="input" fluid />
        </div>

        <div v-if="showEmploymentEndAt" class="space-y-1">
            <div class="text-gray-500">{{ ctrans('Employee end date:')}}</div>
            <PureDatePicker :modelValue="form[fieldName].employment_end_at" @update:modelValue="(value) => (form[fieldName].employment_end_at = dateToIso(value as Date | null))" :placeholder="ctrans('Enter employee end date')" dateFormat="d M yy" showIcon iconDisplay="input" fluid />
        </div>
    </div>

    <p v-if="get(form, ['errors', `${fieldName}`])" class="mt-2 text-sm text-red-500" :id="`${fieldName}-error`">
        {{ form.errors[fieldName] }}
    </p>
</template>
