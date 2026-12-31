<script setup lang="ts">
import { ref, watch } from 'vue'
import { ctrans } from '@/Composables/useTrans'
import SelectButton from '@/Components/Pure/SelectButton.vue'

const model = defineModel()

// Options for the SelectButton
const options = ref([
    { label: 'Hidden', value: null },
    { label: 'Always', value: 'all' },
    { label: 'On logged in', value: 'login' },
    { label: 'On logged out', value: 'logout' },
]);



</script>



<template>
    <div class="">
        <SelectButton
            v-model="model"
            :options="options"
            optionLabel="label"
            optionValue="value"
            :allowEmpty="false"
        >
            <template #option="slotProps">
                <span class="text-xs">{{ slotProps.option.label }}</span>
            </template>
        </SelectButton>
    </div>
</template>




<style lang="scss" scoped></style>