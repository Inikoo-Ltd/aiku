<script setup lang="ts">
import ConfirmDialog from "@/Components/Utils/ConfirmDialog.vue"
import Select from "@/Components/Pure/Select.vue"
import { ctrans } from "@/Composables/useTrans"
import { SEO_WEBMASTER_CONFIRM_GROUP } from "@/Composables/useSeoWebmasterConfirm"

defineProps<{
    options: { value: number, label: string }[]
    disabled?: boolean
    invalid?: boolean
}>()

const webmasterId = defineModel<number | null>({ default: null })
</script>

<template>
    <div class="flex items-center">
        <label class="flex items-center gap-2 text-sm text-gray-600">
            {{ ctrans("Assign to") }}
            <Select v-model="webmasterId" :options="options" optionLabel="label" optionValue="value" showClear filter
                :placeholder="ctrans('Choose a webmaster')" :disabled="disabled" :invalid="invalid" class="w-56" />
        </label>
        <ConfirmDialog :group="SEO_WEBMASTER_CONFIRM_GROUP" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" />
    </div>
</template>
