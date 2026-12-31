<!--
  - Author: aqordeon <dev@aw-advantage.com>
  - Created: Fri, 02 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Inikoo Ltd
  -->

<script setup lang="ts">
import { ref, watch } from "vue"
import axios from "axios"
import { format, parseISO } from "date-fns"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faTimes, faCheck } from "@fal"
import DatePicker from "@/Components/Pure/PureDatePicker.vue"
import { notify } from "@kyvg/vue3-notification"
import { ctrans } from "@/Composables/useTrans"

library.add(faTimes, faCheck)

const props = defineProps<{
    task: { reference: string; due_at: string | null; requester: { name: string } | null }
}>()

const visible = defineModel<boolean>("visible", { default: false })

const emit = defineEmits<{
    suggested: [task: any]
}>()

const today = new Date(new Date().setHours(0, 0, 0, 0))
const etaDate = ref<Date | null>(null)
const etaReason = ref("")
const isSaving = ref(false)

watch(visible, (isVisible) => {
    if (!isVisible) return
    const currentDue = props.task.due_at ? parseISO(props.task.due_at) : null
    etaDate.value = currentDue && currentDue >= today ? currentDue : null
    etaReason.value = ""
})

const requesterName = () => props.task.requester?.name ?? ctrans("the requester")

const suggest = async () => {
    if (!etaDate.value || !etaReason.value.trim() || isSaving.value) return
    isSaving.value = true
    try {
        const { data } = await axios.post(route("grp.tasks.eta_proposal.store", props.task.reference), {
            due_at: format(etaDate.value, "yyyy-MM-dd"),
            reason: etaReason.value.trim(),
        })
        visible.value = false
        emit("suggested", data.data)
        notify({ title: ctrans("New ETA suggested"), text: ctrans(":name will be asked to agree", { name: requesterName() }), type: "success" })
    } catch (error: any) {
        notify({ title: ctrans("Could not suggest a new ETA"), text: error.response?.data?.message, type: "error" })
    } finally {
        isSaving.value = false
    }
}
</script>

<template>
    <Dialog
        v-model:visible="visible"
        modal
        dismissableMask
        :header="ctrans('Suggest a new ETA for :reference', { reference: task.reference })"
        :style="{ width: '28rem' }"
        :breakpoints="{ '640px': '95vw' }">
        <form class="space-y-3" @submit.prevent="suggest">
            <div>
                <label :for="`staff-task-eta-date-${task.reference}`" class="mb-1 block text-sm font-semibold text-gray-700">{{ ctrans("New ETA") }} <span class="text-red-500">*</span></label>
                <DatePicker v-model="etaDate" :input-id="`staff-task-eta-date-${task.reference}`" :minDate="today" dateFormat="dd/mm/yy" showIcon iconDisplay="input" fluid placeholder="dd/mm/yyyy" />
            </div>
            <div>
                <label :for="`staff-task-eta-reason-${task.reference}`" class="mb-1 block text-sm font-semibold text-gray-700">{{ ctrans("Why") }} <span class="text-red-500">*</span></label>
                <Textarea :id="`staff-task-eta-reason-${task.reference}`" v-model="etaReason" rows="3" maxlength="500" autoResize fluid :placeholder="ctrans('What changed, so :name can agree', { name: requesterName() })" />
            </div>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Back')" @click="visible = false">
                    <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button nativeType="submit" type="primary" full :label="ctrans('Suggest')" :loading="isSaving" :disabled="!etaDate || !etaReason.trim()">
                    <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </form>
    </Dialog>
</template>
