<script setup lang='ts'>
import { ref } from 'vue'
import Button from '@/Components/Elements/Buttons/Button.vue'
import { VueDatePicker as DatePicker } from '@vuepic/vue-datepicker'
import '@vuepic/vue-datepicker/dist/main.css'

const props = defineProps<{
    modelValue: Date | string
    format?: string  // 'dd MMMM yyyy'
    timePicker?: boolean
}>()

const emits = defineEmits<{
    (e: 'update:modelValue', value: Date): void
}>()

const _dp = ref()  // Element of DatePicker

defineOptions({
    inheritAttrs: false
})
</script>

<template>
    <div class="relative">
        <DatePicker
            v-bind="$attrs"
            ref="_dp"
            :modelValue="modelValue"
            :time-config="{ enableTimePicker: timePicker }"
            week-start="1"
            :formats="{ input: format }"
            auto-apply
            :input-attrs="{ clearable: !$attrs.required, required: $attrs.required !== undefined && $attrs.required !== false }"
            @menu-mounted="(menu: HTMLElement) => menu.focus({ preventScroll: true })"
            @update:modelValue="(newVal: Date) => emits('update:modelValue', newVal)"
        >
            <!-- Button: 'Today' -->
            <template #action-extra="{ selectCurrentDate }">
                <div class="mb-2">
                    <Button @click="selectCurrentDate()" size="xs" label="Today" :style="'tertiary'" />
                </div>
            </template>

            <!-- Button: Select -->
        </DatePicker>
    </div>
</template>