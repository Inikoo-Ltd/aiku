<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 28 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref } from "vue"
import FloatingMenu from "@/Components/Utils/FloatingMenu.vue"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faChevronDown, faClock } from "@fal"
import ScheduleTimeDialog from "@/Components/Messaging/ScheduleTimeDialog.vue"
import { inAnHour, nextMondayAtNine, toPicker, tomorrowAtNine, useUserTimezone, wallClockLabel } from "@/Components/Messaging/scheduledMessages"
import { dateLocale } from "@/Composables/dateLocale"

library.add(faChevronDown, faClock)

defineProps<{ iconOnly?: boolean; split?: boolean; disabled?: boolean; disabledReason?: string | null; error?: string | null; busy?: boolean }>()
const emit = defineEmits<{ (e: "pick", local: string): void }>()

const timezone = useUserTimezone()
const menu = ref()
const model = ref<{ label: string; items: ({ label: string; command: () => void } | { separator: true })[] }[]>([])
const choosing = ref(false)

const items = () => {
    const hour = inAnHour(timezone.value)
    const tomorrow = tomorrowAtNine(timezone.value)
    const monday = nextMondayAtNine(timezone.value)
    const mondayDate = toPicker(monday).toLocaleDateString(dateLocale(), { day: "numeric", month: "short" })
    return [
        {
            label: ctrans("Send later"),
            items: [
                { label: ctrans("In an hour (:time)", { time: hour.slice(11) }), command: () => emit("pick", hour) },
                { label: ctrans("Tomorrow at 9:00 (:day)", { day: wallClockLabel(tomorrow).split(",")[0] }), command: () => emit("pick", tomorrow) },
                ...(monday === tomorrow ? [] : [{ label: ctrans("Next Monday at 9:00 (:day)", { day: mondayDate }), command: () => emit("pick", monday) }]),
                { separator: true as const },
                { label: ctrans("Choose a time…"), command: () => (choosing.value = true) },
            ],
        },
    ]
}

const pick = (local: string) => emit("pick", local)

const open = (event: Event) => {
    model.value = items()
    menu.value?.toggle(event)
}

defineExpose({ close: () => (choosing.value = false) })
</script>

<template>
    <span class="inline-flex">
        <button
            v-if="split"
            type="button"
            class="flex h-7 items-center justify-center rounded-r border-l px-1.5 transition-colors disabled:cursor-not-allowed"
            :class="disabled || busy ? 'border-[var(--vx-heat-1,#e5e7eb)] text-[color:var(--vx-heat-2,#9ca3af)]' : 'border-white/40 bg-[var(--vx-head-accent,#007a5a)] text-white hover:brightness-90'"
            :disabled="disabled || busy"
            v-tooltip="disabledReason ?? ctrans('Send this message later')"
            :aria-label="ctrans('Send later')"
            aria-haspopup="true"
            data-track="button:verba-send-later"
            @click="open">
            <FontAwesomeIcon icon="fal fa-chevron-down" class="text-xs" fixed-width aria-hidden="true" />
        </button>
        <button
            v-else
            type="button"
            class="inline-flex items-center gap-x-1 whitespace-nowrap rounded px-1.5 py-0.5 text-xs text-[color:color-mix(in_srgb,var(--vx-head-muted,#4b5563)_55%,var(--vx-head-text,#4b5563))] hover:bg-[var(--vx-heat-0,#f3f4f6)] hover:text-[color:var(--vx-head-text,#111827)] disabled:cursor-not-allowed disabled:opacity-40"
            :disabled="disabled || busy"
            :title="disabledReason ?? ctrans('Send this message later')"
            aria-haspopup="true"
            @click="open">
            <FontAwesomeIcon icon="fal fa-clock" fixed-width aria-hidden="true" />
            <span :class="iconOnly && 'sr-only'">{{ ctrans("Send later") }}</span>
        </button>
        <FloatingMenu ref="menu" :model="model" />
        <ScheduleTimeDialog v-model:visible="choosing" :header="ctrans('Send later')" :confirm-label="ctrans('Schedule message')" :error="error" :busy="busy" @pick="pick" />
    </span>
</template>
