<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 14 Mar 2023 03:12:13 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">

import { Link, router, useForm } from '@inertiajs/vue3'
import { routeType } from '@/types/route'
import { ref, computed, watch } from 'vue'
import axios from 'axios'
import { cloneDeep, isPlainObject } from 'lodash-es'
import { getComponent } from '@/Composables/Listing/FieldFormList'  // Field form list
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faSave as fadSave, } from '@fad'
import { faSave as falSave, faInfoCircle, faRobot, faQuestionCircle } from '@fal'
import { faAsterisk, faQuestion } from '@fas'
import { library } from '@fortawesome/fontawesome-svg-core'
import Modal from '../Utils/Modal.vue'
import { ctrans } from '@/Composables/useTrans'
import Button from '../Elements/Buttons/Button.vue'
import Dialog from '@/Components/Utils/Dialog.vue'
library.add(fadSave, faQuestion, falSave, faInfoCircle, faAsterisk, faRobot, faQuestionCircle)

const props = defineProps<{
    field: string
    refForms : any
    fieldData: {
        type: string
        label: string
        icon?: string
        verification?: {
            route: routeType
            state: string
        }
        value: any
        mode?: string
        required?: boolean
        options?: {}[]
        full: boolean
        noTitle?: boolean
        compact?: boolean       // Tight table-like row, for read-only-until-edited fields
        noSaveButton?: boolean  // Button: save
        readonly?: boolean      // Shows the value with every control disabled and no save
        savableWhenUnchanged?: boolean  // Save stays enabled for a value that asks for confirmation, so it can be re-run as it is
        updateRoute?: routeType
        isWithRefreshFieldForm?: boolean
        revisit_after_save?: boolean
        information?: string  // Tooltip on an info icon beside the label
        help?: { title: string, items: string[], note?: string }  // (?) beside the label opening a dialog
        notes_title?: string
        notes?: string[]
        warning?: string      // Amber box under the label, for caveats the label cannot carry
        link?: { label: string, route: routeType }  // Link under the field, to where its value is changed
        information_warning?: { description: string }[]
        saveConfirmation?: {   // On click save will show modal confirmation
            title?: string
            description?: string
            yesLabel?: string
            whenValueIs?: any  // Confirm only for this value, leave out to confirm every save
            reasonField?: string  // Asks for a reason in the dialog and sends it under this name
            reasonLabel?: string
            choiceField?: string  // Asks to pick one of the choices in the dialog and sends it under this name
            choices?: { value: string, label: string, description?: string }[]
        }
    }
    args: {
        updateRoute: routeType
    }
}>()

const updateRoute = props.fieldData.updateRoute || props.args['updateRoute']


let formFields = {
    [props.field]: props.fieldData.value,
}

if (props['fieldData']['hasOther']) {
    const otherFields = Array.isArray(props['fieldData']['hasOther']) ? props['fieldData']['hasOther'] : [props['fieldData']['hasOther']]
    otherFields.forEach((other) => {
        formFields[other['name']] = other['value']
    })
}
const reasonField = props.fieldData.saveConfirmation?.reasonField
if (reasonField) {
    formFields[reasonField] = ''
}
const choiceField = props.fieldData.saveConfirmation?.choiceField
if (choiceField) {
    formFields[choiceField] = null
}

formFields['_method'] = 'patch'
const form = useForm(formFields)
form['fieldType'] = 'edit'

watch(() => props.fieldData.value, (serverValue) => {
    if (!form.isDirty) {
        const freshValue = cloneDeep(serverValue)
        if (isPlainObject(form[props.field]) && isPlainObject(freshValue)) {
            Object.keys(form[props.field]).forEach((key) => delete form[props.field][key])
            Object.assign(form[props.field], freshValue)
        } else {
            form[props.field] = freshValue
        }
        form.defaults(props.field, cloneDeep(serverValue))
    }
})

const isSaved = ref(false)
watch(() => form.isDirty, (isDirty) => {
    if (isDirty) {
        isSaved.value = false
    }
})

// Gated here, not on the save button, so fields with their own save (trade units) cannot bypass it
const submit = () => {
    if (props.fieldData.readonly) {
        return
    }
    if (needsSaveConfirmation.value) {
        isModalConfirmation.value = true
        return
    }
    save()
}

const save = () => {
    form.post(
        route(updateRoute.name, updateRoute.parameters),
        {
            preserveScroll: true,
            onSuccess: () => {
                isSaved.value = true
                if (props.fieldData.revisit_after_save) {
                    router.reload()
                }
                if (choiceField) {
                    form[choiceField] = null
                    form.defaults(choiceField, null)
                }
                isModalConfirmation.value = false
            },
            onError: (errors) => {
                const hiddenError = Object.entries(errors).find(([key]) => !(key in formFields) && !key.includes('.') && key !== 'error_in_models')
                if (hiddenError && !errors[props.field]) {
                    form.setError(props.field, hiddenError[1])
                }
                const modelError = errors.error_in_models
                if (modelError && !errors[props.field]) {
                    form.setError(props.field, modelError.startsWith('500')
                        ? ctrans('Not saved, something went wrong. The team has been notified.')
                        : modelError)
                }
            },
        }
    )
}



const isHelpOpen = ref(false)

const classVerification = ref('')
const isVerificationLoading = ref(false)
const labelVerification = ref('')
const verificationState = ref(props.fieldData?.verification?.state ?? '')
const stampDirtyValue = ref(props.fieldData.value ?? '')
const isVerificationDirty = computed(() => {
    return (stampDirtyValue.value !== form[props.field]) || verificationState.value === 'pending';
})

const checkVerification = async () => {
    isVerificationLoading.value = true
    try {
        const response = await axios.post(
            route(
                props.fieldData.verification?.route?.name,
                props.fieldData.verification?.route?.parameters
            ),
            { [props.field]: form[props.field] },
        )
        labelVerification.value = response.data?.message
        verificationState.value = response.data?.state
        classVerification.value = 'text-lime-500'

    }
    catch (error: any) {
        labelVerification.value = error.response?.data?.message
        classVerification.value = 'text-red-500'
    }
    isVerificationLoading.value = false

    stampDirtyValue.value = form[props.field]
}

// Section: refresh value when successfully saved (case: add Tags)
watch(() => props?.fieldData?.value, (newValue) => {
    if (props.fieldData?.isWithRefreshFieldForm) {
        form.defaults({
            [props.field]: newValue
        })
        form.reset()
    }
})

defineExpose({
    form
})

const isModalConfirmation = ref(false)

/*
 * A confirmation can be limited to one value so that ordinary edits are not interrupted:
 * pricing a product at zero gives it away and is worth stopping for, changing 12.50 to 11.00
 * is not, and a dialog on every price save would be dismissed without being read.
 */
const canSave = computed(() => form.isDirty || (!!props.fieldData.savableWhenUnchanged && needsSaveConfirmation.value))

const needsSaveConfirmation = computed(() => {
    const confirmation = props.fieldData.saveConfirmation
    if (!confirmation) {
        return false
    }
    if (confirmation.whenValueIs === undefined) {
        return true
    }
    if (Array.isArray(confirmation.whenValueIs)) {
        return confirmation.whenValueIs.includes(form[props.field])
    }
    return Number(form[props.field]) === Number(confirmation.whenValueIs)
})
</script>

<template>
    <form @submit.prevent="submit" class="divide-y divide-gray-200 w-full" :class="props.fieldData.full ? '' : 'max-w-2xl'">
        <!-- compact packs read-only rows as tight table lines instead of roomy form rows -->
        <dl :class="fieldData.boxed ? 'flex items-center justify-between gap-6 py-2.5' : ['sm:grid sm:grid-cols-3 sm:gap-4', fieldData.compact ? 'py-1.5 items-center' : 'pb-4 sm:pb-5']">
            <!-- Title -->
            <dt v-if="!fieldData.noTitle && fieldData.label" :class="fieldData.boxed ? 'flex-1 text-sm text-gray-700' : 'font-medium text-gray-400'">
                <div class="inline-flex" :class="fieldData.boxed ? 'items-center gap-x-1.5 leading-snug' : 'items-start leading-none'">
                    <FontAwesomeIcon v-if="fieldData.icon" :icon="fieldData.icon" class="mr-1" fixed-width aria-hidden="true" />
                    {{ fieldData.label }}
                    <FontAwesomeIcon v-if="fieldData.required" icon="fas fa-asterisk" class="font-light text-[12px] text-red-400 mr-1" fixed-width/>
                    <div v-if="fieldData.information" v-tooltip="fieldData.information" class="opacity-50 hover:opacity-100 cursor-pointer ml-1">
                        <FontAwesomeIcon icon="fal fa-info-circle" class="text-gray-500" fixed-width aria-hidden="true" />
                    </div>
                    <button v-if="fieldData.help" v-tooltip="ctrans('Click to open the details')" type="button" @click="isHelpOpen = true" :aria-label="ctrans('What it can do')" class="ml-0.5 text-gray-400 hover:text-gray-700">
                        <FontAwesomeIcon icon="fal fa-question-circle" fixed-width aria-hidden="true" />
                    </button>
                </div>
                
                <!-- Section: Warning -->
                <div v-if="fieldData.warning" v-tooltip="fieldData.warning" class="my-2 text-xs border border-amber-500 rounded-sm bg-amber-100 py-1 px-2 text-balance text-amber-600">
                    <FontAwesomeIcon icon="fas fa-exclamation-triangle" class="text-amber-500" fixed-width aria-hidden="true" />
                    {{ fieldData.warning }}
                </div>
            </dt>

            <dd :class="fieldData.boxed ? 'shrink-0' : props.fieldData.full ? 'sm:col-span-3' : fieldData.noTitle ? 'sm:col-span-3' : 'sm:col-span-2'" class="flex items-start text-sm text-gray-700 sm:mt-0">
                <component :is="fieldData.readonly ? 'fieldset' : 'div'" :disabled="fieldData.readonly || undefined" class="relative" :class="[fieldData.boxed ? '' : 'w-full', fieldData.readonly ? 'min-w-0' : '']">
                    <component :is="getComponent(fieldData.type)"
                        :key="field + fieldData.type"
                        :form="form"
                        :fieldName="field"
                        :options="fieldData.options"
                        :fieldData="fieldData"
                        :updateRoute
                        :refForms="refForms"
                        :submit="submit"
                        @submit="submit"
                    >
                    </component>

                    <Link v-if="fieldData.link" :href="route(fieldData.link.route.name, fieldData.link.route.parameters)" class="mt-1 inline-block text-xs text-gray-500 underline hover:text-gray-700">
                        {{ fieldData.link.label }}
                    </Link>

                    <div v-if="fieldData.notes?.length" class="mt-2 text-xs text-gray-500">
                        <div v-if="fieldData.notes_title" class="font-medium text-gray-600">{{ fieldData.notes_title }}</div>
                        <ul class="mt-0.5 space-y-0.5">
                            <li v-for="(note, index) in fieldData.notes" :key="index">{{ note }}</li>
                        </ul>
                    </div>

                    <!-- Information Warning -->
                    <div v-if="fieldData.information_warning?.length" class="mt-4 flex flex-col gap-1">
                        <div
                            v-for="(warning, index) in fieldData.information_warning"
                            :key="index"
                            class="text-xs border border-amber-400 rounded-sm bg-amber-50 py-1 px-2 text-amber-700"
                        >
                            <FontAwesomeIcon icon="fas fa-exclamation-triangle" class="text-amber-500 mr-1" fixed-width aria-hidden="true" />
                            {{ warning.description }}
                        </div>
                    </div>

                    <!-- Verification: Label -->
                    <div v-if="labelVerification" class="mt-1" :class="classVerification">
                        <FontAwesomeIcon icon='fal fa-info-circle' class='opacity-80' fixed-width aria-hidden='true' />
                        <span class="ml-1 font-medium">{{ labelVerification }}</span>
                    </div>
                </component>

                <!-- Button: Save -->
                <template v-if="fieldData.noSaveButton || fieldData.readonly" />
                <span v-else-if="fieldData.save" class="ml-2 flex-shrink-0">

                </span>
                <span v-else class="ml-2 flex flex-shrink-0 items-center">
                    <button v-if="!fieldData.verification" class="h-9 align-bottom text-center" :disabled="form.processing || !canSave" type="submit">
                        <template v-if="canSave">
                            <FontAwesomeIcon v-if="form.processing" icon='fad fa-spinner-third' class='text-2xl animate-spin' fixed-width aria-hidden='true' />
                            <FontAwesomeIcon v-else icon="fad fa-save" class="h-8" :style="{ '--fa-secondary-color': 'rgb(0, 255, 4)' }" fixed-width aria-hidden="true" />
                        </template>
                        <FontAwesomeIcon v-else icon="fal fa-save" class="h-8 text-gray-300" fixed-width aria-hidden="true" />
                    </button>
                    <span v-if="isSaved && !fieldData.verification" class="ml-1 text-xs font-medium text-green-600" role="status">
                        {{ ctrans('Saved') }}
                    </span>

                    <!-- Verification: Button -->
                    <span v-if="fieldData.verification">
                        <FontAwesomeIcon v-if="isVerificationLoading" icon='fad fa-spinner-third' class='animate-spin h-8 text-gray-500 hover:text-gray-600 cursor-pointer' fixed-width aria-hidden='true' />
                        <FontAwesomeIcon v-else @click="isVerificationDirty ? checkVerification() : ''"
                            icon='fas fa-question'
                            class='h-8'
                            :class="isVerificationDirty ? 'text-gray-500 hover:text-gray-600 cursor-pointer' : 'text-gray-300'"
                            fixed-width aria-hidden='true' />
                    </span>
                </span>
            </dd>
        </dl>

        <!-- Modal: Save confirmation -->
        <Modal v-if="needsSaveConfirmation" :isOpen="isModalConfirmation" @onClose="() => isModalConfirmation = false" width="w-full max-w-lg">
            <div class="relative text-left sm:w-full sm:max-w-lg py-2 flex">

                <div
                    class="mx-auto flex size-12 shrink-0 items-center justify-center rounded-full bg-amber-100 sm:mx-0 sm:size-10">
                    <FontAwesomeIcon
                        icon="fal fa-exclamation-triangle"
                        class="text-amber-600"
                        fixed-width
                        aria-hidden="true" />
                </div>

                <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left">
                    <div class="text-base font-semibold">
                        {{ fieldData.saveConfirmation?.title ?? ctrans("Are you sure ?") }}
                    </div>
                    <div class="mt-2">
                        <p class="text-sm text-gray-500">
                            {{ fieldData.saveConfirmation?.description ?? ctrans("I understand what I did.") }}
                        </p>
                    </div>

                    <div v-if="reasonField" class="mt-4">
                        <label :for="`${field}-reason`" class="text-sm text-gray-500">
                            {{ fieldData.saveConfirmation?.reasonLabel ?? ctrans("Reason") }} <span class="text-red-500">*</span>
                        </label>
                        <textarea
                            :id="`${field}-reason`"
                            v-model="form[reasonField]"
                            rows="3"
                            class="mt-1 w-full rounded-md border-gray-300 text-sm focus:border-[var(--app-accent)] focus:ring-[var(--app-accent)]" />
                        <p v-if="form.errors[reasonField]" class="mt-1 text-sm text-red-600">{{ form.errors[reasonField] }}</p>
                    </div>

                    <fieldset v-if="choiceField" class="mt-4 space-y-2">
                        <label
                            v-for="choice in fieldData.saveConfirmation?.choices"
                            :key="choice.value"
                            class="flex cursor-pointer gap-3 rounded-md border p-3 text-sm"
                            :class="form[choiceField] === choice.value ? 'border-[var(--app-accent)] bg-[var(--app-accent-soft)]' : 'border-gray-200'">
                            <input v-model="form[choiceField]" type="radio" :name="`${field}-${choiceField}`" :value="choice.value" class="mt-0.5 text-[var(--app-accent)] focus:ring-[var(--app-accent)]" />
                            <span>
                                <span class="block font-medium text-gray-900">{{ choice.label }}</span>
                                <span v-if="choice.description" class="block text-gray-500">{{ choice.description }}</span>
                            </span>
                        </label>
                        <p v-if="form.errors[choiceField]" class="text-sm text-red-600">{{ form.errors[choiceField] }}</p>
                    </fieldset>

                    <div class="mt-5 flex xflex-row-reverse gap-2">
                        <Button
                            type="tertiary"
                            icon="far fa-arrow-left"
                            :disabled="form.processing"
                            :label="ctrans('Cancel')"
                            full
                            @click=" () => (isModalConfirmation = false)"
                        />
                        <div class="xw-full sm:w-fit">
                            <Button
                                @click="() => save()"
                                type="secondary"
                                key="3"
                                :loading="form.processing"
                                :disabled="(!!reasonField && !form[reasonField]?.trim()) || (!!choiceField && !form[choiceField])"
                                full
                            >
                                <template #label>
                                    <div class="whitespace-nowrap">
                                        {{ fieldData.saveConfirmation?.yesLabel ?? ctrans("Yes, update it") }}
                                    </div>
                                </template>
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </Modal>

        <Dialog v-if="fieldData.help" v-model:visible="isHelpOpen" :header="fieldData.help.title" modal dismissableMask :style="{ width: '32rem' }" :breakpoints="{ '575px': '92vw' }">
            <ul class="list-disc space-y-1.5 pl-5 text-sm text-gray-700">
                <li v-for="(item, index) in fieldData.help.items" :key="index">{{ item }}</li>
            </ul>
            <p v-if="fieldData.help.note" class="mt-3 text-sm text-gray-500">{{ fieldData.help.note }}</p>
        </Dialog>
    </form>
</template>