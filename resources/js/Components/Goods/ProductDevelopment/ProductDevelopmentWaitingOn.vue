<!--
  - Author Louis Perez
  - Created on 16-10-2026-00h-30m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { router } from "@inertiajs/vue3"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { routeType } from "@/types/route"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBell, faCheckCircle, faChevronDown } from "@fal"
library.add(faBell, faCheckCircle, faChevronDown)
import { useFormatTime } from "@/Composables/useFormatTime"
import ProductDevelopmentSidePanel from "@/Components/Goods/ProductDevelopment/ProductDevelopmentSidePanel.vue"
import ProductDevelopmentWaitingOnRow, { type WaitingOnRow } from "@/Components/Goods/ProductDevelopment/ProductDevelopmentWaitingOnRow.vue"
import ScrollFadeArrow from "@/Components/Utils/ScrollFadeArrow.vue"
import { useScrollArrows } from "@/Composables/useScrollArrows"

const props = defineProps<{
    reminders?: { route: routeType, last_sent: { at: string, by: string, roles: string[] } | null } | null
    rows: WaitingOnRow[]
}>()

const emit = defineEmits<{
    jump: [target: { tab: string, target: string }]
}>()

const mine = computed(() => props.rows.filter((row) => row.is_mine))
const others = computed(() => props.rows.filter((row) => !row.is_mine))
const lateOthers = computed(() => others.value.filter((row) => row.is_late).length)
const showOthers = ref(false)

const sending = ref(false)
const sendError = ref<string | null>(null)

const listScroller = ref<HTMLElement | null>(null)
const { canScrollUp, canScrollDown, scrollVerticallyBy } = useScrollArrows(listScroller)

function sendReminders() {
    if (!props.reminders) {
        return
    }
    router.post(route(props.reminders.route.name, props.reminders.route.parameters), {}, {
        preserveScroll: true,
        onStart: () => { sending.value = true; sendError.value = null },
        onFinish: () => sending.value = false,
        onError: (errors) => sendError.value = Object.values(errors).join(" "),
    })
}
</script>

<template>
    <ProductDevelopmentSidePanel :title="ctrans('Waiting on you')">
        <template v-if="mine.length" #meta>
            <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium tabular-nums text-amber-800">{{ mine.length }}</span>
        </template>
        <div class="relative isolate">
            <ScrollFadeArrow direction="up" :visible="canScrollUp" @click="scrollVerticallyBy(-1)" />
            <ScrollFadeArrow direction="down" :visible="canScrollDown" @click="scrollVerticallyBy(1)" />
            <div ref="listScroller" class="max-h-[17.75rem] overflow-y-auto overscroll-contain [scrollbar-width:thin]">
                <ul v-if="mine.length" class="divide-y divide-gray-100">
                    <li v-for="(row, index) in mine" :key="index">
                        <ProductDevelopmentWaitingOnRow :row="row" :remindedAt="reminders?.last_sent?.at" @jump="(target) => emit('jump', target)" />
                    </li>
                </ul>
                <p v-else class="flex items-center gap-2 px-4 py-3 text-sm text-gray-500">
                    <FontAwesomeIcon icon="fal fa-check-circle" class="text-green-600" fixed-width aria-hidden="true" />
                    {{ ctrans("Nothing is waiting on you") }}
                </p>
            </div>
        </div>
        <div v-if="others.length" class="border-t border-gray-100">
            <button type="button" class="flex w-full items-center gap-2 px-4 py-2.5 text-left text-xs text-gray-600 hover:bg-gray-50" :aria-expanded="showOthers" @click="showOthers = !showOthers">
                <FontAwesomeIcon icon="fal fa-chevron-down" class="text-gray-400 transition-transform" :class="showOthers ? '' : '-rotate-90'" fixed-width aria-hidden="true" />
                <span class="font-medium">{{ ctrans("Waiting on others") }}</span>
                <span class="tabular-nums text-gray-500">{{ others.length }}</span>
                <span v-if="lateOthers" class="ml-auto tabular-nums text-red-600">{{ ctrans(":count late", { count: String(lateOthers) }) }}</span>
            </button>
            <ul v-if="showOthers" class="max-h-[17.75rem] divide-y divide-gray-100 overflow-y-auto overscroll-contain border-t border-gray-100 [scrollbar-width:thin]">
                <li v-for="(row, index) in others" :key="index">
                    <ProductDevelopmentWaitingOnRow :row="row" :remindedAt="reminders?.last_sent?.at" @jump="(target) => emit('jump', target)" />
                </li>
            </ul>
        </div>
        <div v-if="reminders && rows.length" class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 px-4 py-3">
            <Button type="tertiary" size="xs" :label="ctrans('Send reminders')" :tooltip="ctrans('Notifies the roles of the current stage, and anyone with an open design review or sign-off, of what is waiting on them (not you)')" :loading="sending" @click="sendReminders">
                <template #icon><FontAwesomeIcon icon="fal fa-bell" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
            </Button>
            <span v-if="reminders.last_sent" class="text-xs text-gray-500">{{ ctrans("Last sent :date by :user", { date: useFormatTime(reminders.last_sent.at, { formatTime: "d MMM, HH:mm" }), user: reminders.last_sent.by }) }}</span>
            <p v-if="sendError" class="w-full text-xs text-red-600">{{ sendError }}</p>
        </div>
    </ProductDevelopmentSidePanel>
</template>
