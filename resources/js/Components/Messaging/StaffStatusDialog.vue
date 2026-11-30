<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, defineAsyncComponent, ref, watch } from "vue"
import Dialog from "primevue/dialog"
import InputText from "primevue/inputtext"
import Select from "primevue/select"
import DatePicker from "primevue/datepicker"
import ToggleSwitch from "primevue/toggleswitch"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCheck, faTimes, faTrashAlt } from "@fal"
import { isStatusDialogOpen } from "@/Composables/useStaffStatus"
import { isFocusOn, myStatus, quietHours, saveMyPresence } from "@/Composables/useFocusMode"
import { useUserTimezone } from "@/Components/Messaging/scheduledMessages"

library.add(faCheck, faTimes, faTrashAlt)

const EmojiPicker = defineAsyncComponent(() => import("@/Components/Messaging/EmojiPicker.vue"))

const timezone = useUserTimezone()

const emoji = ref("")
const text = ref("")
const clearAfter = ref<string | number>("never")
const until = ref<Date | null>(null)
const isQuiet = ref(false)
const quietFrom = ref<Date>(new Date())
const quietTo = ref<Date>(new Date())
const isPickingEmoji = ref(false)
const isSaving = ref(false)
const error = ref<string | null>(null)

const clearOptions = computed(() => [
    { value: "never", label: ctrans("Do not clear") },
    { value: 30, label: ctrans("30 minutes") },
    { value: 60, label: ctrans("1 hour") },
    { value: 240, label: ctrans("4 hours") },
    { value: "today", label: ctrans("Today") },
    { value: "pick", label: ctrans("Choose a time") },
])

const presets = computed(() => [
    { emoji: "📅", text: ctrans("In a meeting"), clear: 60 },
    { emoji: "🍽️", text: ctrans("At lunch"), clear: 60 },
    { emoji: "🏠", text: ctrans("Working from home"), clear: "today" },
    { emoji: "🤒", text: ctrans("Off sick"), clear: "today" },
])

const clockDate = (time: string) => {
    const [hours, minutes] = time.split(":").map(Number)
    return new Date(2026, 0, 1, hours, minutes)
}
const clockText = (date: Date) => `${String(date.getHours()).padStart(2, "0")}:${String(date.getMinutes()).padStart(2, "0")}`

watch(isStatusDialogOpen, (open) => {
    if (!open) return
    isFocusOn()
    const saved = myStatus.value
    const isLive = saved && (!saved.until || Date.parse(saved.until) > Date.now())
    emoji.value = isLive ? saved.emoji ?? "" : ""
    text.value = isLive ? saved.text ?? "" : ""
    until.value = isLive && saved.until ? new Date(saved.until) : null
    clearAfter.value = until.value ? "pick" : "never"
    isQuiet.value = !!quietHours.value?.from
    quietFrom.value = clockDate(quietHours.value?.from ?? "19:00")
    quietTo.value = clockDate(quietHours.value?.to ?? "08:00")
    isPickingEmoji.value = false
    error.value = null
    openedWith = { status: statusFields(), quiet: quietFields() }
})

let openedWith = { status: "", quiet: "" }
const statusFields = () => JSON.stringify([emoji.value, text.value.trim(), clearAfter.value, until.value])
const quietFields = () => JSON.stringify(isQuiet.value ? [clockText(quietFrom.value), clockText(quietTo.value)] : null)

const usePreset = (preset: { emoji: string; text: string; clear: string | number }) => {
    emoji.value = preset.emoji
    text.value = preset.text
    clearAfter.value = preset.clear
}

const pickEmoji = (picked: string) => {
    emoji.value = picked
    isPickingEmoji.value = false
}

const untilIso = (): string | null => {
    if (clearAfter.value === "never") return null
    if (clearAfter.value === "pick") return until.value?.toISOString() ?? null
    if (clearAfter.value === "today") return new Date(new Date().setHours(23, 59, 59, 0)).toISOString()
    return new Date(Date.now() + Number(clearAfter.value) * 60_000).toISOString()
}

const save = async (clear = false) => {
    isSaving.value = true
    error.value = null
    try {
        const changes: Parameters<typeof saveMyPresence>[0] = {}
        if (clear || statusFields() !== openedWith.status) {
            changes.staff_status = clear || (!emoji.value && !text.value.trim()) ? null : { emoji: emoji.value || null, text: text.value.trim() || null, until: untilIso() }
        }
        if (quietFields() !== openedWith.quiet) {
            changes.quiet_hours = isQuiet.value ? { from: clockText(quietFrom.value), to: clockText(quietTo.value) } : null
        }
        if (Object.keys(changes).length) await saveMyPresence(changes)
        isStatusDialogOpen.value = false
    } catch (failure: any) {
        error.value = failure?.response?.data?.message ?? ctrans("Your status could not be saved")
    } finally {
        isSaving.value = false
    }
}
</script>

<template>
    <Dialog v-model:visible="isStatusDialogOpen" modal :header="ctrans('Set a status')" :style="{ width: '24rem' }" :breakpoints="{ '640px': '92vw' }">
        <div class="space-y-3 text-sm">
            <div class="relative flex gap-2">
                <button type="button" class="h-10 w-10 shrink-0 rounded-md border border-gray-300 text-xl hover:bg-gray-50" :aria-label="ctrans('Choose an emoji')" @click="isPickingEmoji = !isPickingEmoji">{{ emoji || "🙂" }}</button>
                <InputText v-model="text" class="min-w-0 flex-1" maxlength="100" :placeholder="ctrans('What is your status?')" @keydown.enter="save()" />
                <EmojiPicker v-if="isPickingEmoji" class="absolute left-0 top-full z-10 mt-1" @pick="pickEmoji" />
            </div>
            <div class="flex flex-wrap gap-1.5">
                <button v-for="preset in presets" :key="preset.emoji" type="button" class="rounded-full border border-gray-200 px-2.5 py-1 text-xs text-gray-700 hover:bg-gray-50" @click="usePreset(preset)">{{ preset.emoji }} {{ preset.text }}</button>
            </div>
            <label class="block text-xs text-gray-600">{{ ctrans("Clear after") }}
                <Select v-model="clearAfter" :options="clearOptions" option-label="label" option-value="value" class="mt-0.5 w-full" />
            </label>
            <DatePicker v-if="clearAfter === 'pick'" v-model="until" show-time hour-format="24" :min-date="new Date()" class="w-full" :aria-label="ctrans('Clear after')" />

            <div class="border-t border-gray-200 pt-3">
                <label class="flex items-center justify-between gap-3">
                    <span>
                        <span class="block font-medium text-gray-800">{{ ctrans("Quiet hours every day") }}</span>
                        <span class="block text-xs text-gray-500">{{ ctrans("No ringing, pop-ups or phone alerts. Messages still arrive.") }}</span>
                    </span>
                    <ToggleSwitch v-model="isQuiet" />
                </label>
                <div v-if="isQuiet" class="mt-2 flex items-center gap-2">
                    <DatePicker v-model="quietFrom" time-only hour-format="24" class="w-24" :aria-label="ctrans('From')" />
                    <span class="text-gray-500">{{ ctrans("to") }}</span>
                    <DatePicker v-model="quietTo" time-only hour-format="24" class="w-24" :aria-label="ctrans('To')" />
                    <span class="truncate text-xs text-gray-500">{{ timezone }}</span>
                </div>
            </div>
            <p v-if="error" class="text-xs text-red-600" role="alert">{{ error }}</p>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isStatusDialogOpen = false">
                    <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button v-if="emoji || text" type="tertiary" class="shrink-0" :label="ctrans('Clear')" :disabled="isSaving" @click="save(true)">
                    <template #icon><FontAwesomeIcon icon="fal fa-trash-alt" class="text-amber-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="primary" full :label="ctrans('Save')" :disabled="isSaving || (clearAfter === 'pick' && !until)" @click="save()">
                    <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
