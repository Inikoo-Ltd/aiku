<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 06 Dec 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import axios from "axios"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faUserCheck } from "@fal"
import type { StaffAlert } from "@/Stores/staff-messaging"

const props = defineProps<{ alert: StaffAlert; noteHtml?: string; flat?: boolean }>()

const current = ref<StaffAlert>(props.alert)
watch(() => props.alert, (alert) => (current.value = alert))

const isBusy = ref(false)
const failed = ref(false)

const timeOf = (iso: string | null) => (iso ? useFormatTime(iso, { formatTime: "hm" }) : "")

const stateText = computed(() => {
    const alert = current.value
    if (alert.status === "resolved") return ctrans("Resolved by :name, :time", { name: alert.resolved_by ?? "", time: timeOf(alert.resolved_at) })
    if (alert.status === "acknowledged") return ctrans(":name is on it, since :time", { name: alert.acknowledged_by ?? "", time: timeOf(alert.acknowledged_at) })
    return ctrans("Open, nobody is on it yet")
})

const dotClass = computed(() => ({ open: "bg-red-500", acknowledged: "bg-amber-500", resolved: "bg-green-500" })[current.value.status])

const act = async (action: "acknowledge" | "resolve") => {
    isBusy.value = true
    failed.value = false
    try {
        const { data } = await axios.post(route(`grp.chat.staff.alerts.${action}`, current.value.id))
        current.value = data
    } catch {
        failed.value = true
    } finally {
        isBusy.value = false
    }
}
</script>

<template>
    <div class="text-xs text-gray-700" :class="flat ? 'mt-1.5 border-l-2 border-gray-200 pl-2' : '-mx-3 -mb-2 mt-2 rounded-b-lg border-t border-black/10 bg-white/60 px-3 py-2'" aria-live="polite">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <span class="h-2 w-2 shrink-0 rounded-full" :class="dotClass" aria-hidden="true" />
            <span class="font-medium">{{ stateText }}</span>
            <span v-if="current.occurrences > 1" class="text-gray-500">{{ ctrans("Seen :count times, last :time", { count: String(current.occurrences), time: timeOf(current.last_seen_at) }) }}</span>
        </div>
        <div v-if="current.status === 'resolved' && noteHtml" class="mt-1 whitespace-pre-wrap break-words text-sm text-gray-800 authored" v-html="noteHtml" />
        <div v-if="current.status !== 'resolved'" class="mt-2 flex items-center gap-x-2">
            <Button v-if="current.status === 'open'" type="tertiary" size="xs" :label="ctrans('I\'m on it')" :disabled="isBusy" data-track="action:alert-acknowledge" @click.stop="act('acknowledge')">
                <template #icon>
                    <FontAwesomeIcon :icon="faUserCheck" fixed-width aria-hidden="true" />
                </template>
            </Button>
            <Button type="tertiary" size="xs" :label="ctrans('Resolve')" :disabled="isBusy" data-track="action:alert-resolve" @click.stop="act('resolve')">
                <template #icon>
                    <FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
                </template>
            </Button>
            <LoadingIcon v-if="isBusy" />
        </div>
        <p v-if="failed" class="mt-1 text-red-600" role="alert">{{ ctrans("That did not work. Try again.") }}</p>
    </div>
</template>
