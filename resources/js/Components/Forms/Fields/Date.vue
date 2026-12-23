<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 05 Apr 2023 11:18:06 Malaysia Time, Sanur, Bali, Indonesia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { VueDatePicker as DatePicker } from '@vuepic/vue-datepicker'
import '@vuepic/vue-datepicker/dist/main.css'

import { faExclamationCircle, faCheckCircle } from '@fas'
import { library } from '@fortawesome/fontawesome-svg-core'
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ref } from 'vue'
import Button from '@/Components/Elements/Buttons/Button.vue'
library.add(faExclamationCircle, faCheckCircle)


defineOptions({ inheritAttrs: false })
const props = defineProps<{
    form: any
    fieldName: string
    options: any  // to avoid warning
    fieldData: {
        required?: boolean
        readonly?: boolean
        extraInformation?: string
        minDate?: Date
        enableTime?: boolean
        modelType?: string
    }
}>()

const _datePicker: any = ref(null)



</script>


<template>
    <DatePicker v-model="form[fieldName]"
        ref="_datePicker"
        :time-config="{
            enableTimePicker: !!fieldData.enableTime,
            is24: true,
            startTime: fieldData.enableTime ? { hours: 23, minutes: 59 } : undefined,
            minutesIncrement: 15,
            minutesGridIncrement: 15
        }"
        week-start="1"
        :model-type="fieldData.modelType"
        :close-on-auto-apply="!fieldData.enableTime"
        :formats="{ input: fieldData.enableTime ? 'dd MMMM yyyy HH:mm' : 'dd MMMM yyyy' }" auto-apply
        :input-attrs="{ clearable: !fieldData.required || true }"
        :readonly="fieldData.readonly"
        :ui="{
            input: fieldData.readonly ? '!text-gray-500' : ''
        }"
        :minDate="fieldData.minDate"
        teleport
        keepActionRow
        @menu-mounted="(menu: HTMLElement) => menu.focus({ preventScroll: true })"
        @update:modelValue="() => form.clearErrors()"
    >
        <template #action-row="{ internalModelValue, selectDate }">
            <div class="flex justify-end w-full">
                <Button @click="() => _datePicker?.closeMenu()" label="cancel" size="xs" type="tertiary" />
            </div>
        </template>
    </DatePicker>

    <div v-if="fieldData.extraInformation" class="italic text-gray-500 text-xs mt-1">
        <span class="text-red-500">*</span> {{ fieldData.extraInformation }}
    </div>

    <div v-if="form.errors[fieldName] || form.recentlySuccessful"
        class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
        <FontAwesomeIcon icon="fas fa-exclamation-circle" v-if="form.errors[fieldName]" class="h-5 w-5 text-red-500"
            fixed-width aria-hidden="true" />
        <FontAwesomeIcon icon="fas fa-check-circle" v-if="form.recentlySuccessful"
            class="mt-1.5  h-5 w-5 text-green-500" fixed-width aria-hidden="true" />
    </div>

    <p v-if="form.errors[fieldName]" class="mt-2 text-sm text-red-600" id="email-error">{{ form.errors[fieldName] }}</p>
</template>
