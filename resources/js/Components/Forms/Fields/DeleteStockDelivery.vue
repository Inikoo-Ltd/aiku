<script setup lang="ts">
import { ref } from "vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import ModalAcceptResponsibility from "@/Components/Procurement/ModalAcceptResponsibility.vue"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faTrashAlt } from "@fal"

library.add(faTrashAlt)

const props = defineProps<{
    form: any
    fieldName: string
    fieldData: {
        action: {
            label: string
            tooltip: string
            route: routeType
            disabled_reason?: string | null
            responsibility?: { phrase: string | null; min_reason_length: number; warnings: string[] }
        }
    }
}>()

const isOpen = ref(false)
const warnings = props.fieldData.action.responsibility?.warnings ?? [ctrans("This deletes the delivery with all its items. Its purchase orders go back to how they were before this delivery.")]
</script>

<template>
    <div class="max-w-2xl space-y-3">
        <p v-for="warning in warnings" :key="warning" class="text-sm text-gray-600">{{ warning }}</p>
        <p v-if="fieldData.action.disabled_reason" class="text-sm text-red-600">{{ fieldData.action.disabled_reason }}</p>
        <Button
            type="delete"
            icon="fal fa-trash-alt"
            :label="fieldData.action.tooltip"
            :disabled="!!fieldData.action.disabled_reason"
            @click="isOpen = true"
        />
        <ModalAcceptResponsibility
            v-model:visible="isOpen"
            :header="fieldData.action.tooltip"
            :route="fieldData.action.route"
            :phrase="fieldData.action.responsibility?.phrase"
            :minReasonLength="fieldData.action.responsibility?.min_reason_length"
            :warnings="warnings"
            :submitLabel="ctrans('Yes, delete it')"
        />
    </div>
</template>
