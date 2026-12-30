<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, defineAsyncComponent, ref, watch } from "vue"
import { usePage } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import DatePicker from "@/Components/Pure/PureDatePicker.vue"
import ToggleSwitch from "primevue/toggleswitch"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCheck, faTimes, faTrashAlt, faBellSlash, faSmile, faClock } from "@fal"
import { isStatusDialogOpen } from "@/Composables/useStaffStatus"
import { isFocusOn, myStatus, quietHours, saveMyPresence } from "@/Composables/useFocusMode"
import { useUserTimezone } from "@/Components/Messaging/scheduledMessages"

library.add(faCheck, faTimes, faTrashAlt, faBellSlash, faSmile, faClock)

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
const savingAction = ref<"save" | "clear" | null>(null)
const error = ref<string | null>(null)

const clearOptions = computed(() => [
    { value: "never", label: ctrans("Do not clear") },
    { value: 30, label: ctrans("30 minutes") },
    { value: 60, label: ctrans("1 hour") },
    { value: 240, label: ctrans("4 hours") },
    { value: "today", label: ctrans("Today") },
    { value: "pick", label: ctrans("Choose a time") },
])

const myName = computed(() => {
    const user = (usePage().props as any)?.auth?.user
    return user?.nickname || user?.contact_name || user?.username || ""
})
const clearHint = (clear: string | number) => clearOptions.value.find((option) => option.value === clear)?.label ?? ""
const isPresetChosen = (preset: { emoji: string; text: string }) => emoji.value === preset.emoji && text.value === preset.text
const shortClearOptions = computed(() => [
    { value: "never", label: ctrans("Don't clear") },
    { value: 30, label: ctrans("30 min") },
    { value: 60, label: ctrans("1 hour") },
    { value: 240, label: ctrans("4 hours") },
    { value: "today", label: ctrans("Today") },
    { value: "pick", label: ctrans("Pick a time") },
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

const fillWhenOpened = (open: boolean) => {
    if (!open) return
    isFocusOn()
    const saved = myStatus.value
    const isLive = saved && (!saved.until || Date.parse(saved.until) > Date.now())
    emoji.value = isLive ? saved.emoji ?? "" : ""
    text.value = isLive ? saved.text ?? "" : ""
    until.value = isLive && saved.until ? new Date(saved.until) : null
    clearAfter.value = restoredClearAfter(saved?.clear_after, !!until.value)
    isDurationPicked.value = false
    isQuiet.value = !!quietHours.value?.from
    quietFrom.value = clockDate(quietHours.value?.from ?? "19:00")
    quietTo.value = clockDate(quietHours.value?.to ?? "08:00")
    isPickingEmoji.value = false
    error.value = null
    openedWith = { status: statusFields(), quiet: quietFields() }
}
watch(isStatusDialogOpen, fillWhenOpened)

const restoredClearAfter = (saved: string | null | undefined, hasEnd: boolean): string | number => {
    if (saved && /^\d+$/.test(saved) && clearOptions.value.some((option) => option.value === Number(saved))) return Number(saved)
    if (saved === "today" || saved === "never") return saved
    return hasEnd ? "pick" : "never"
}

let openedWith = { status: "", quiet: "" }
const isDurationPicked = ref(false)
const statusFields = () => JSON.stringify([emoji.value, text.value.trim(), clearAfter.value, until.value, isDurationPicked.value])
const quietFields = () => JSON.stringify(isQuiet.value ? [clockText(quietFrom.value), clockText(quietTo.value)] : null)

const usePreset = (preset: { emoji: string; text: string; clear: string | number }) => {
    emoji.value = preset.emoji
    text.value = preset.text
    pickDuration(preset.clear)
}

const pickDuration = (duration: string | number) => {
    clearAfter.value = duration
    isDurationPicked.value = true
}

const pickEmoji = (picked: string) => {
    emoji.value = picked
    isPickingEmoji.value = false
}

const untilIso = (): string | null => {
    if (clearAfter.value === "never") return null
    if (!isDurationPicked.value && until.value && until.value.getTime() > Date.now()) return until.value.toISOString()
    if (clearAfter.value === "pick") return until.value?.toISOString() ?? null
    if (clearAfter.value === "today") return new Date(new Date().setHours(23, 59, 59, 0)).toISOString()
    return new Date(Date.now() + Number(clearAfter.value) * 60_000).toISOString()
}

const save = async (clear = false) => {
    savingAction.value = clear ? "clear" : "save"
    error.value = null
    try {
        const changes: Parameters<typeof saveMyPresence>[0] = {}
        if (clear || statusFields() !== openedWith.status) {
            changes.staff_status = clear || (!emoji.value && !text.value.trim()) ? null : { emoji: emoji.value || null, text: text.value.trim() || null, until: untilIso(), clear_after: String(clearAfter.value) }
        }
        if (quietFields() !== openedWith.quiet) {
            changes.quiet_hours = isQuiet.value ? { from: clockText(quietFrom.value), to: clockText(quietTo.value) } : null
        }
        if (Object.keys(changes).length) await saveMyPresence(changes)
        isStatusDialogOpen.value = false
    } catch (failure: any) {
        error.value = failure?.response?.data?.message ?? ctrans("Your status could not be saved")
    } finally {
        savingAction.value = null
    }
}

fillWhenOpened(isStatusDialogOpen.value)
</script>

<template>
    <Dialog v-model:visible="isStatusDialogOpen" modal :header="ctrans('Set a status')" :style="{ width: '26rem' }" :breakpoints="{ '640px': '94vw' }">
        <div class="space-y-4 text-sm">
            <div>
                <div class="status-field relative flex items-center gap-2 rounded-xl border border-gray-200 bg-gray-50 p-1.5 transition-colors focus-within:border-[var(--app-accent)] focus-within:bg-white">
                    <button type="button" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-white text-xl shadow-sm ring-1 ring-gray-200 transition hover:scale-105 hover:ring-[var(--app-accent-muted)]" :aria-label="ctrans('Choose an emoji')" v-tooltip="ctrans('Choose an emoji')" @click="isPickingEmoji = !isPickingEmoji">
                        <template v-if="emoji">{{ emoji }}</template>
                        <FontAwesomeIcon v-else icon="fal fa-smile" class="text-gray-400" fixed-width aria-hidden="true" />
                    </button>
                    <InputText v-model="text" unstyled class="min-w-0 flex-1 border-0 bg-transparent px-1 text-[15px] text-gray-900 shadow-none outline-none ring-0 placeholder:text-gray-400 focus:border-0 focus:shadow-none focus:outline-none focus:ring-0" maxlength="100" :placeholder="ctrans('What is your status?')" @keydown.enter="save()" />
                    <button v-if="emoji || text" type="button" class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-gray-400 hover:bg-gray-200 hover:text-gray-700" :aria-label="ctrans('Clear the text')" @click="emoji = ''; text = ''">
                        <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                    </button>
                    <EmojiPicker v-if="isPickingEmoji" class="absolute left-0 top-full z-10 mt-1" @pick="pickEmoji" />
                </div>
                <p v-if="emoji || text.trim()" class="mt-1.5 flex min-w-0 items-center gap-1.5 px-1 text-xs text-gray-500">
                    <span class="shrink-0">{{ ctrans("Others see") }}</span>
                    <span class="inline-flex min-w-0 items-center gap-1 text-[13px]">
                        <span class="shrink-0 font-bold text-gray-900">{{ myName }}</span>
                        <span v-if="emoji" class="shrink-0" aria-hidden="true">{{ emoji }}</span>
                        <span v-if="text.trim()" class="truncate text-gray-500">· {{ text.trim() }}</span>
                    </span>
                </p>
            </div>

            <div class="grid grid-cols-2 gap-2">
                <button
                    v-for="preset in presets"
                    :key="preset.emoji"
                    type="button"
                    class="flex items-center gap-2.5 rounded-xl border px-3 py-2 text-left transition"
                    :class="isPresetChosen(preset) ? 'border-[var(--app-accent-muted)] bg-[var(--app-accent-soft)]' : 'border-gray-200 hover:border-gray-300 hover:bg-gray-50'"
                    :aria-pressed="isPresetChosen(preset)"
                    @click="usePreset(preset)">
                    <span class="text-xl leading-none" aria-hidden="true">{{ preset.emoji }}</span>
                    <span class="min-w-0">
                        <span class="block truncate text-[13px] font-medium text-gray-800">{{ preset.text }}</span>
                        <span class="block truncate text-[11px] text-gray-500">{{ clearHint(preset.clear) }}</span>
                    </span>
                </button>
            </div>

            <div>
                <div class="mb-1.5 flex items-center gap-1.5 text-xs font-medium text-gray-500">
                    <FontAwesomeIcon icon="fal fa-clock" fixed-width aria-hidden="true" />{{ ctrans("Clear after") }}
                </div>
                <div class="flex flex-wrap gap-1.5" role="radiogroup" :aria-label="ctrans('Clear after')">
                    <button
                        v-for="option in shortClearOptions"
                        :key="String(option.value)"
                        type="button"
                        role="radio"
                        class="rounded-full border px-2.5 py-1 text-xs transition"
                        :class="clearAfter === option.value ? 'border-[var(--app-accent)] bg-[var(--app-accent)] font-medium text-[var(--app-accent-text)]' : 'border-gray-200 text-gray-700 hover:border-gray-300 hover:bg-gray-50'"
                        :aria-checked="clearAfter === option.value"
                        @click="pickDuration(option.value)">
                        {{ option.label }}
                    </button>
                </div>
                <DatePicker v-if="clearAfter === 'pick'" v-model="until" show-time hour-format="24" :min-date="new Date()" class="mt-2 w-full" :aria-label="ctrans('Clear after')" />
            </div>

            <div class="rounded-xl border border-gray-200 bg-gray-50 p-3">
                <label class="flex cursor-pointer items-center justify-between gap-3">
                    <span class="flex items-start gap-2.5">
                        <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-white text-[var(--app-accent)] shadow-sm ring-1 ring-gray-200">
                            <FontAwesomeIcon icon="fal fa-bell-slash" fixed-width aria-hidden="true" />
                        </span>
                        <span>
                            <span class="block font-medium text-gray-800">{{ ctrans("Quiet hours every day") }}</span>
                            <span class="block text-xs text-gray-500">{{ ctrans("No ringing, pop-ups or phone alerts. Messages still arrive.") }}</span>
                        </span>
                    </span>
                    <ToggleSwitch v-model="isQuiet" />
                </label>
                <div v-if="isQuiet" class="mt-3 flex flex-wrap items-center gap-2 pl-[2.375rem]">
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
                <Button v-if="emoji || text" type="tertiary" class="shrink-0" :label="ctrans('Clear')" :loading="savingAction === 'clear'" :disabled="!!savingAction" @click="save(true)">
                    <template #icon><FontAwesomeIcon icon="fal fa-trash-alt" class="text-amber-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="primary" full :label="ctrans('Save')" :loading="savingAction === 'save'" :disabled="!!savingAction || (clearAfter === 'pick' && !until)" @click="save()">
                    <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>

<style scoped>
.status-field :deep(input:focus) {
    box-shadow: none;
    outline: none;
}
</style>
