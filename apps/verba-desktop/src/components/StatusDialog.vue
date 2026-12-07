<script setup lang="ts">
import { ref } from "vue"
import { firstProblemOf } from "../api/verba"
import { faSmile, faTimes } from "../icons"
import { saveMyPresence, verba } from "../state/verba"
import EmojiPicker from "./EmojiPicker.vue"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"

const emit = defineEmits<{ close: [] }>()

const PRESETS = [
    { emoji: "📅", text: "In a meeting", clear: "60" },
    { emoji: "🚗", text: "Commuting", clear: "30" },
    { emoji: "🍽️", text: "At lunch", clear: "60" },
    { emoji: "🏠", text: "Working from home", clear: "today" },
    { emoji: "🤒", text: "Off sick", clear: "today" },
    { emoji: "🌴", text: "On holiday", clear: "never" },
]
const CLEAR_AFTER = [
    { key: "never", label: "Don't clear" },
    { key: "30", label: "30 minutes" },
    { key: "60", label: "1 hour" },
    { key: "240", label: "4 hours" },
    { key: "today", label: "Today" },
    { key: "week", label: "This week" },
]

const current = verba.myPresence?.staff_status
const emoji = ref(current?.emoji ?? "")
const text = ref(current?.text ?? "")
const clearAfter = ref(restoredClearAfter())
const isPickerOpen = ref(false)
const pickerButton = ref<HTMLElement | null>(null)
const isSaving = ref(false)
const problem = ref<string | null>(null)

function restoredClearAfter(): string {
    const saved = current?.clear_after
    if (saved && saved !== "pick" && CLEAR_AFTER.some((option) => option.key === saved)) {
        return saved
    }
    return current?.until ? "keep" : "today"
}

const openedWith = clearAfter.value

function untilFor(key: string): string | null {
    if (key === "keep" || (key === openedWith && current?.until)) return current?.until ?? null
    if (key === "never") return null
    const date = new Date()
    if (key === "30") date.setMinutes(date.getMinutes() + 30)
    else if (key === "60") date.setHours(date.getHours() + 1)
    else if (key === "240") date.setHours(date.getHours() + 4)
    else if (key === "week") {
        date.setDate(date.getDate() + ((7 - date.getDay()) % 7))
        date.setHours(23, 59, 0, 0)
    } else date.setHours(23, 59, 0, 0)
    return date.toISOString()
}

function usePreset(preset: (typeof PRESETS)[number]) {
    emoji.value = preset.emoji
    text.value = preset.text
    clearAfter.value = preset.clear
}

async function save(clear = false) {
    isSaving.value = true
    problem.value = null
    try {
        const hasStatus = !clear && (!!emoji.value || !!text.value.trim())
        await saveMyPresence({ staff_status: hasStatus ? { emoji: emoji.value || null, text: text.value.trim() || null, until: untilFor(clearAfter.value), clear_after: clearAfter.value === "keep" ? current?.clear_after ?? "pick" : clearAfter.value } : null })
        emit("close")
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isSaving.value = false
    }
}
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <form class="dialog status-dialog" role="dialog" aria-label="Set a status" @submit.prevent="save()">
            <h2>Set a status</h2>
            <div class="status-field">
                <button ref="pickerButton" type="button" class="emoji-button" :aria-label="emoji ? `Emoji ${emoji}, change it` : 'Choose an emoji'" @click="isPickerOpen = true">
                    <span v-if="emoji">{{ emoji }}</span>
                    <Icon v-else :icon="faSmile" />
                </button>
                <input v-model="text" maxlength="100" placeholder="What's your status?" aria-label="Status" autofocus>
                <button v-if="emoji || text" type="button" class="clear-field" aria-label="Clear" @click="emoji = ''; text = ''"><Icon :icon="faTimes" /></button>
            </div>

            <div v-if="!emoji && !text" class="presets">
                <button v-for="preset in PRESETS" :key="preset.text" type="button" @click="usePreset(preset)">
                    <span class="preset-emoji">{{ preset.emoji }}</span>
                    <span>{{ preset.text }}</span>
                    <span class="muted-text">{{ CLEAR_AFTER.find((option) => option.key === preset.clear)?.label }}</span>
                </button>
            </div>

            <label>Clear after
                <select v-model="clearAfter">
                    <option v-if="current?.until" value="keep">Keep the current time</option>
                    <option v-for="option in CLEAR_AFTER" :key="option.key" :value="option.key">{{ option.label }}</option>
                </select>
            </label>

            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions">
                <button v-if="current" type="button" class="button danger" :disabled="isSaving" @click="save(true)">Clear status</button>
                <span class="spacer" />
                <button type="button" class="button" @click="emit('close')">Cancel</button>
                <button type="submit" class="button primary" :disabled="isSaving || (!emoji && !text.trim())">Save</button>
            </div>
        </form>
        <FloatingLayer v-if="isPickerOpen" :anchor="pickerButton" @close="isPickerOpen = false">
            <EmojiPicker @pick="(picked) => { emoji = picked; isPickerOpen = false }" @close="isPickerOpen = false" />
        </FloatingLayer>
    </div>
</template>

<style scoped>
.status-dialog {
    width: min(460px, 92vw);
}

.status-field {
    display: flex;
    align-items: center;
    gap: 6px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 10px;
    padding: 4px 6px;
}

.status-field:focus-within {
    border-color: var(--desk-accent);
}

.status-field input {
    flex: 1;
    border: 0 !important;
    outline: none;
    padding: 8px 4px !important;
    font-size: 15px !important;
}

.emoji-button,
.clear-field {
    width: 34px;
    height: 34px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    font-size: 20px;
    color: var(--chat-muted);
    display: grid;
    place-items: center;
}

.emoji-button:hover,
.clear-field:hover {
    background: var(--surface-soft);
}

.clear-field {
    font-size: 14px;
}

.presets {
    display: flex;
    flex-direction: column;
}

.presets button {
    display: flex;
    gap: 10px;
    align-items: center;
    border: 0;
    background: transparent;
    border-radius: 8px;
    padding: 8px 10px;
    text-align: left;
    font-size: 14px;
}

.presets button:hover {
    background: var(--surface-soft);
}

.presets .muted-text {
    margin-left: auto;
}

.preset-emoji {
    font-size: 18px;
}

.spacer {
    flex: 1;
}
</style>
