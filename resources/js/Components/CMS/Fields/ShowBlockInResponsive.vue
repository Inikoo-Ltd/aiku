<script setup lang="ts">
import SelectButton from '@/Components/Pure/SelectButton.vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faEye, faEyeSlash } from '@fal'

const model = defineModel<string>({ default: 'visible' })

const options = [
  { icon: faEye, value: 'visible', label: 'Show' },
  { icon: faEyeSlash, value: 'hidden', label: 'Hide' }
]
</script>

<template>
  <div class="space-y-3">
    <SelectButton
      v-model="model"
      :options="options"
      optionLabel="label"
      optionValue="value"
      dataKey="value"
      class="w-full flex"
    >
      <template #option="slotProps">
        <div class="flex items-center gap-2">
          <FontAwesomeIcon :icon="slotProps.option.icon" class="text-base" fixed-width />
          <span>{{ slotProps.option.label }}</span>
        </div>
      </template>
    </SelectButton>
  </div>
</template>

<style scoped>
:deep(.app-segment-checked .app-segment-content) {
  background-color: var(--theme-color-4);
  color: aliceblue;
}
</style>
