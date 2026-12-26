<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 10 May 2023 09:18:00 Malaysia Time, Pantai Lembeng, Bali, Id
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import Multiselect from "@vueform/multiselect"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faExclamationCircle, faCheckCircle } from '@fas'
import { library } from "@fortawesome/fontawesome-svg-core"
import { onMounted, ref, computed } from "vue"
import Tag from '@/Components/Tag.vue'
import { toSelectOptions } from "@/Composables/useSelectOptions"
library.add(faExclamationCircle, faCheckCircle)

const props = defineProps<{
    form: any
    fieldName: any
    options: string[] | {label?: string, value: string}[] | Record<string, any>
    fieldData: {
        placeholder?: string
        required?: boolean
        noAutoSelect?: boolean
        mode?: "multiple" | "single" | "tags"
		searchable?: boolean
        readonly?: boolean
		labelProp?: string
		valueProp?: string
    }
}>()

const normalizeStr = (str: string): string =>
    str.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()

const searchQuery = ref('')

const selectOptions = computed(() => toSelectOptions(props.options, props.fieldData.valueProp || 'value', props.fieldData.labelProp || 'label') as typeof props.options)

const filteredOptions = computed(() => {
    if (!searchQuery.value || !props.fieldData.searchable) return selectOptions.value

    const optionsArray = Array.isArray(selectOptions.value)
        ? selectOptions.value
        : Object.values(selectOptions.value as Record<string, any>)

    const labelKey = props.fieldData.labelProp || 'label'

    // Return it in the same format as the original input
    if (Array.isArray(selectOptions.value)) {
        return optionsArray.filter((option: any) => {
            const label = typeof option === 'string' ? option : (option[labelKey] ?? '')
            return normalizeStr(String(label)).includes(normalizeStr(searchQuery.value))
        })
    } else {
        // If the origin is an object, return it as an object too
        const result: Record<string, any> = {}
        Object.entries(selectOptions.value as Record<string, any>).forEach(([key, option]) => {
            const label = typeof option === 'string' ? option : (option[labelKey] ?? '')
            if (normalizeStr(String(label)).includes(normalizeStr(searchQuery.value))) {
                result[key] = option
            }
        })
        return result
    }
})

// Auto assign to first option if 'required' and value is null
onMounted(() => {
    if(props.fieldData?.required && !props.fieldData?.noAutoSelect && !props.form[props.fieldName]) {
        props.form[props.fieldName] = selectOptions.value?.[0]?.[props.fieldData.valueProp || 'value']
    }
})
</script>

<template>
	<div class="">
		<div class="relative"
            :class="form.errors[fieldName] ? 'errorShake' : ''"
        >
			<Multiselect
				v-model="form[fieldName]"
                @update:modelValue="() => form.errors[fieldName] = null"
				@search-change="(val) => searchQuery = val"
				:class="{ 'pr-8': form.errors[fieldName] || form.recentlySuccessful }"
				:options="filteredOptions"
				:placeholder="props.fieldData.placeholder ?? ctrans('Select your option')"
				:canClear="!props.fieldData.required"
				:mode="props.fieldData.mode ? props.fieldData.mode : 'single'"
				:closeOnSelect="props.fieldData.mode == 'multiple' ? false : true"
				:canDeselect="!props.fieldData.required"
				:hideSelected="false"
                :disabled="fieldData.readonly"
                :caret="!fieldData.readonly"
				:searchable="!!props.fieldData.searchable" 
				:label="fieldData.labelProp || 'label'"
				:filter-results="false"
				:valueProp="fieldData.valueProp || 'value'"
				>
				<template #option="{ option }: { option: Record<string, any> }">
					<div class="flex flex-col">
						<span>{{ option[fieldData.labelProp || 'label'] }}</span>
						<span v-if="option.description" class="text-xs opacity-70">
							{{ option.description }}
						</span>
					</div>
				</template>

				<template
					#tag="{ option, handleTagRemove, disabled }: { option: tag, handleTagRemove: Function, disabled: boolean }">
					<div class="px-0.5 py-[3px]">
						<Tag :theme="option.id" :label="option[fieldData.labelProp][fieldData.labelProp]" :closeButton="true"
							:stringToColor="true" size="sm"
							@onClose="(event) => handleTagRemove(option, event)" />
					</div>
				</template>
			</Multiselect>
			<div
				v-if="form.errors[fieldName] || form.recentlySuccessful"
				class="absolute inset-y-2/4 right-0 pr-3 flex items-center pointer-events-none bg-red-500">
				<FontAwesomeIcon
					icon="fas fa-exclamation-circle"
					v-if="form.errors[fieldName]"
					class="h-5 w-5 text-red-500"
					fixed-width aria-hidden="true" />
				<FontAwesomeIcon
					icon="fas fa-check-circle"
					v-if="form.recentlySuccessful"
					class="mt-1.5 h-5 w-5 text-green-500"
					fixed-width aria-hidden="true" />
			</div>
		</div>
        
		<p v-if="form.errors[fieldName]" class="mt-2 text-sm text-red-600" id="email-error">
			{{ form.errors[fieldName] }}
		</p>
	</div>
</template>

<style src="@vueform/multiselect/themes/default.css"></style>

<style scoped>
/* Style for multiselect globally */
:deep(.multiselect-option.is-selected),
:deep(.multiselect-option.is-selected.is-pointed) {
	background: var(--ms-option-bg-selected, #6366f1) !important;
	color: var(--ms-option-color-selected, #fff) !important;
}

:deep(.multiselect-option.is-selected.is-disabled) {
	background: var(--ms-option-bg-selected-disabled, #c7d2fe);
	color: var(--ms-option-color-selected-disabled, #818cf8);
}

:deep(.multiselect.is-active) {
	border: var(--ms-border-width-active, var(--ms-border-width, 1px)) solid
		var(--ms-border-color-active, var(--ms-border-color, #d1d5db));
	box-shadow: 0 0 0 var(--ms-ring-width, 3px) var(--ms-ring-color, rgba(99, 102, 241, 0.188));
}
</style>
