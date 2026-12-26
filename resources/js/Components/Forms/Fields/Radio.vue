<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { RadioGroup, RadioGroupLabel, RadioGroupOption, RadioGroupDescription } from '@headlessui/vue'
import { get } from 'lodash-es'
import { computed } from 'vue'
import { library } from '@fortawesome/fontawesome-svg-core'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faCheckCircle } from '@fas'

library.add(faCheckCircle)

const props = defineProps({
    form: Object,
    fieldName: String,
    fieldData: Object
})

// Reactive grid class based on columns
const gridClass = computed(() => {
    const cols = props.fieldData?.columns ?? 3
    switch (cols) {
        case 1: return 'grid-cols-1'
        case 2: return 'grid-cols-2'
        case 3: return 'grid-cols-3'
        case 4: return 'grid-cols-4'
        case 5: return 'grid-cols-5'
        default: return 'grid-cols-3'
    }
})
</script>

<template>
<div class="w-full">
    <fieldset class="select-none">
        <legend class="sr-only"></legend>
        <div class="flex flex-wrap gap-4">

            <!-- Mode: Compact -->
            <div v-if="fieldData.mode === 'compact'" :class="get(form, ['errors', fieldName]) ? 'errorShake' : ''">
                <RadioGroup v-model="form[fieldName]">
                    <RadioGroupLabel class="sr-only">{{ ctrans("Choose an option") }}</RadioGroupLabel>
                    <div :class="['grid gap-1', gridClass]">
                        <RadioGroupOption as="template" v-for="option in fieldData.options" :key="option.value"
                            :value="fieldData.valueProp === 'object' || !fieldData.valueProp ? option : option[fieldData.valueProp]"
                            v-slot="{ active, checked }">
                            <div :class="[
                                'cursor-pointer flex items-center justify-center rounded-lg py-3 px-4 text-sm font-medium capitalize transition-all',
                                active ? 'ring-2 ring-[var(--app-accent)] ring-offset-2' : '',
                                checked ? 'bg-[var(--app-accent)] text-[var(--app-accent-text)] hover:bg-[var(--app-accent-strong)]' : 'bg-white ring-1 ring-inset ring-gray-300 text-gray-700 hover:bg-gray-50'
                            ]">
                                <RadioGroupLabel as="span">{{ option.value }}</RadioGroupLabel>
                            </div>
                        </RadioGroupOption>
                    </div>
                </RadioGroup>
            </div>

            <!-- Mode: Card -->
            <div v-else-if="fieldData.mode === 'card'">
                <RadioGroup v-model="form[fieldName]" :disabled="fieldData.readonly">
                    <RadioGroupLabel class="sr-only">{{ ctrans("Choose an option") }}</RadioGroupLabel>
                    <div :class="['grid gap-1', gridClass]">
                        <template v-for="option in fieldData.options" :key="option.value">
                        <p v-if="option.heading" class="col-span-full mt-2 text-xs text-gray-500">{{ option.heading }}</p>
                        <RadioGroupOption as="template"
                            :value="fieldData.valueProp ? option[fieldData.valueProp] : option" v-slot="{ active, checked }">
                            <div :class="[
                                'relative flex rounded-lg border p-3 shadow-sm focus:outline-none transition-all',
                                fieldData.readonly ? 'cursor-default' : 'cursor-pointer',
                                checked ? 'border-[var(--app-accent)] bg-[var(--app-accent-soft)] ring-1 ring-[var(--app-accent)]' : 'border-gray-300 hover:bg-gray-50',
                                active && !checked ? 'ring-2 ring-[var(--app-accent-muted)]' : ''
                            ]">
                                <span class="flex flex-1 flex-col">
                                    <RadioGroupLabel as="span" class="block pr-5 text-sm font-medium text-gray-700">
                                        {{ option.title }}
                                    </RadioGroupLabel>
                                    <RadioGroupDescription v-if="option.description" as="span" class="mt-1 text-xs text-gray-500">
                                        {{ option.description }}
                                    </RadioGroupDescription>
                                    <RadioGroupDescription v-if="option.label" as="span" class="mt-1 text-xs font-medium text-gray-600">
                                        {{ option.label }}
                                    </RadioGroupDescription>
                                </span>
                                <FontAwesomeIcon v-if="checked" icon="fas fa-check-circle" class="absolute right-2.5 top-2.5 text-green-500" fixed-width aria-hidden="true" />
                            </div>
                        </RadioGroupOption>
                        </template>
                    </div>
                </RadioGroup>
            </div>

            <!-- Default Mode -->
            <div v-else :class="['grid', gridClass]">
                <div v-for="(option, index) in fieldData.options" :key="option.label + index"
                    class="flex items-center gap-3 p-2 rounded-lg hover:bg-gray-50 transition-all cursor-pointer">
                    <input v-model="form[fieldName]" :id="option.label + index" :name="option.value" type="radio"
                        :value="option.value"
                        class="h-4 w-4 border-gray-300 text-[var(--app-accent)] focus:ring-0 focus:outline-none cursor-pointer" />
                    <label :for="option.label + index" class="flex items-center gap-x-2 cursor-pointer">
                        <p class="text-sm font-medium text-gray-700 capitalize">{{ option.label ?? option.value }}</p>
                    </label>
                </div>
            </div>

        </div>
    </fieldset>

    <p v-if="get(form, ['errors', fieldName])" class="mt-2 text-sm text-red-600" :id="`${fieldName}-error`">
        {{ form.errors[fieldName] }}
    </p>
</div>
</template>
