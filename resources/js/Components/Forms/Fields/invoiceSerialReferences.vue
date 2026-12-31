<script setup lang="ts">

import { ctrans } from "@/Composables/useTrans"
import Toggle from "@/Components/Pure/Toggle.vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import InputText from "@/Components/Pure/InputText.vue"
import { get } from "lodash-es"
import { computed } from "vue"

const props = defineProps<{
  form: Record<string, any>
  fieldName: string
  fieldData?: {
    options?: {
      type: { label: string; key_value: string }
      format: { label: string; key_value: string }
      sequence: { label: string; key_value: string }
    }[]
  }
}>()

const references = computed(() => props.form[props.fieldName])
</script>

<template>
  <div>
    <div v-for="(option, index) in fieldData?.options" :key="index" class="rounded-2xl border shadow-sm mb-4 bg-white"
      :class="references[option.type.key_value] ? 'p-4' : 'p-4'">
      <!-- Header -->
      <div class="flex items-center justify-between"
        :class="references[option.type.key_value] ? 'border-b pb-2 mb-3' : ''">
        <span class="font-medium text-gray-800">
          {{ option.type.label }}
        </span>
        <Toggle v-model="references[option.type.key_value]"
          :classes="references[option.type.key_value] ? '' : '!bg-red-500'"
          :aria-label="ctrans('Toggle Option')" />
      </div>

      <!-- Body Grid, show only if toggle is true -->
      <div v-if="references[option.type.key_value]" class="grid grid-cols-1 sm:grid-cols-2 gap-6">
        <!-- Format -->
        <div class="flex flex-col max-w-sm">
          <label class="block text-sm font-medium text-gray-600 mb-1" :for="`${fieldName}-format-${index}`">
            {{ option.format.label }}
          </label>
          <InputText v-model="references[option.format.key_value]" :id="`${fieldName}-format-${index}`"
            input-class="w-full" :placeholder="ctrans('Enter format')" />
        </div>

        <!-- Sequence -->
        <div class="flex flex-col max-w-sm">
          <label class="block text-sm font-medium text-gray-600 mb-1" :for="`${fieldName}-sequence-${index}`">
            {{ option.sequence.label }}
          </label>
          <InputNumber v-model="references[option.sequence.key_value]" :id="`${fieldName}-sequence-${index}`"
            input-class="w-full" :min="0" :placeholder="ctrans('Enter sequence')" showButtons />
        </div>
      </div>
    </div>

    <!-- Error -->
    <p v-if="get(form, ['errors', fieldName])" class="mt-2 text-sm text-red-600" :id="`${fieldName}-error`">
      {{ form.errors[fieldName] }}
    </p>
  </div>
</template>
