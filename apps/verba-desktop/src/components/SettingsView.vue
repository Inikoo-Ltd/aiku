<script setup lang="ts">
import { disable as disableAutostart, enable as enableAutostart, isEnabled as isAutostartEnabled } from "@tauri-apps/plugin-autostart"
import { computed, onMounted, ref } from "vue"
import { firstProblemOf, loadMyPresence, updatePresence, updateVerbaSettings, type MyPresence } from "../api/verba"
import { devicePreferences } from "../desktop/desktop"
import { applySidebarTheme } from "../theme/themes"
import { verba } from "../state/verba"

const THEMES: [string, string, string, string][] = [
    ["classic", "Classic", "#3f0e40", "#ffffff"], ["light", "Light", "#ffffff", "#4f46e5"], ["sky", "Sky", "#eef6fb", "#2563eb"], ["blush", "Blush", "#fdf2f6", "#db2777"],
    ["sand", "Sand", "#faf6ee", "#b45309"], ["mint", "Mint", "#effaf4", "#059669"], ["dracula", "Dracula", "#282a36", "#bd93f9"], ["nord", "Nord", "#2e3440", "#88c0d0"],
    ["gruvbox", "Gruvbox", "#282828", "#d3869b"], ["monokai", "Monokai", "#272822", "#ae81ff"], ["onedark", "One Dark", "#282c34", "#c678dd"], ["solarized", "Solarized", "#002b36", "#6c71c4"], ["midnight", "Midnight", "#000000", "#4a90e2"],
]
const STATUS_PRESETS = [
    { emoji: "📅", text: "In a meeting", hours: 1 },
    { emoji: "🍽️", text: "At lunch", hours: 1 },
    { emoji: "🏠", text: "Working from home", hours: null },
    { emoji: "🤒", text: "Off sick", hours: null },
]
const CLEAR_AFTER = [
    { key: "never", label: "Don't clear" },
    { key: "30m", label: "30 min" },
    { key: "1h", label: "1 hour" },
    { key: "4h", label: "4 hours" },
    { key: "today", label: "Today" },
]
const FOCUS = [
    { minutes: 0, label: "Off" },
    { minutes: 30, label: "30 min" },
    { minutes: 60, label: "1 hour" },
    { minutes: 240, label: "4 hours" },
    { minutes: 480, label: "8 hours" },
    { minutes: -1, label: "Until I turn it off" },
]
const BUBBLE_COLOURS = ["#e0e7ff", "#e0f2fe", "#dcfce7", "#fef3c7", "#fce7f3", "#ede9fe", "#f1f5f9", "#334155"]

const presence = ref<MyPresence | null>(null)
const statusEmoji = ref("")
const statusText = ref("")
const clearAfter = ref("today")
const quietFrom = ref("")
const quietTo = ref("")
const autostart = ref(false)
const problem = ref<string | null>(null)
const saved = ref<string | null>(null)

const settings = computed(() => verba.settings)
const stored = computed(() => verba.settings?.wallpaper.stored)
const isFocusing = computed(() => !!presence.value?.focus_until && new Date(presence.value.focus_until).getTime() > Date.now())

function untilFor(key: string): string | null {
    const date = new Date()
    if (key === "never") return null
    if (key === "30m") date.setMinutes(date.getMinutes() + 30)
    else if (key === "1h") date.setHours(date.getHours() + 1)
    else if (key === "4h") date.setHours(date.getHours() + 4)
    else date.setHours(23, 59, 0, 0)
    return date.toISOString()
}

async function run(action: () => Promise<unknown>, message = "Saved.") {
    problem.value = null
    try {
        await action()
        saved.value = message
        setTimeout(() => (saved.value = null), 2500)
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

const saveSettings = (changes: Record<string, unknown>) => run(async () => {
    verba.settings = await updateVerbaSettings(changes)
    applySidebarTheme(verba.settings.chat_theme)
})

const saveLook = (changes: Partial<{ pattern: string, colour: string, style: string, own_side: string, bubble_colour: string }>) =>
    saveSettings({ chat_wallpaper: { ...stored.value, ...changes } })

function usePreset(preset: (typeof STATUS_PRESETS)[number]) {
    statusEmoji.value = preset.emoji
    statusText.value = preset.text
    clearAfter.value = preset.hours === 1 ? "1h" : "today"
}

const savePresence = (changes: Parameters<typeof updatePresence>[0], message: string) => run(async () => {
    presence.value = await updatePresence(changes)
    verba.myStatusEmoji = presence.value.staff_status?.emoji ?? null
}, message)

const saveStatus = () => savePresence({ staff_status: statusText.value.trim() || statusEmoji.value ? { emoji: statusEmoji.value || null, text: statusText.value.trim() || null, until: untilFor(clearAfter.value) } : null }, "Status saved.")
const clearStatus = () => {
    statusEmoji.value = ""
    statusText.value = ""
    void savePresence({ staff_status: null }, "Status cleared.")
}
const saveQuietHours = () => savePresence({ quiet_hours: quietFrom.value && quietTo.value ? { from: quietFrom.value, to: quietTo.value } : null }, "Quiet hours saved.")

async function toggleAutostart() {
    await run(async () => {
        if (autostart.value) {
            await disableAutostart()
        } else {
            await enableAutostart()
        }
        autostart.value = await isAutostartEnabled()
    })
}

onMounted(async () => {
    autostart.value = await isAutostartEnabled().catch(() => false)
    try {
        presence.value = await loadMyPresence()
        statusEmoji.value = presence.value.staff_status?.emoji ?? ""
        statusText.value = presence.value.staff_status?.text ?? ""
        quietFrom.value = presence.value.quiet_hours?.from ?? ""
        quietTo.value = presence.value.quiet_hours?.to ?? ""
        verba.myStatusEmoji = presence.value.staff_status?.emoji ?? null
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
})
</script>

<template>
    <main class="settings">
        <header>
            <h1>Settings</h1>
            <span v-if="saved" class="saved">{{ saved }}</span>
            <span v-if="problem" class="problem">{{ problem }}</span>
        </header>

        <section>
            <h2>Status</h2>
            <div class="row">
                <input v-model="statusEmoji" class="emoji-field" maxlength="16" aria-label="Status emoji" placeholder="🙂">
                <input v-model="statusText" class="grow" maxlength="100" placeholder="What's your status?" aria-label="Status">
                <select v-model="clearAfter" aria-label="Clear after">
                    <option v-for="option in CLEAR_AFTER" :key="option.key" :value="option.key">Clear after: {{ option.label }}</option>
                </select>
                <button type="button" class="button primary" @click="saveStatus">Save status</button>
                <button type="button" class="button" @click="clearStatus">Clear</button>
            </div>
            <div class="chips">
                <button v-for="preset in STATUS_PRESETS" :key="preset.text" type="button" @click="usePreset(preset)">{{ preset.emoji }} {{ preset.text }} <span class="muted-text">{{ preset.hours ? "1 hour" : "today" }}</span></button>
            </div>
            <h3>Do not disturb <span v-if="isFocusing" class="badge-on">On</span></h3>
            <div class="chips">
                <button v-for="option in FOCUS" :key="option.minutes" type="button" @click="savePresence({ focus_minutes: option.minutes }, option.minutes ? 'Do not disturb is on.' : 'Do not disturb is off.')">{{ option.label }}</button>
            </div>
            <h3>Quiet hours every day</h3>
            <p class="muted-text">No ringing, pop-ups or phone alerts. Messages still arrive.</p>
            <div class="row">
                <label>From <input v-model="quietFrom" type="time"></label>
                <label>To <input v-model="quietTo" type="time"></label>
                <button type="button" class="button" @click="saveQuietHours">Save quiet hours</button>
            </div>
        </section>

        <section v-if="settings">
            <h2>Verba look and feel</h2>
            <h3>Sidebar colour</h3>
            <div class="themes">
                <button v-for="[key, label, background, accent] in THEMES" :key="key" type="button" class="theme" :class="{ chosen: settings.chat_theme === key }" @click="saveSettings({ chat_theme: key })">
                    <span class="swatch"><span :style="{ background }"><i :style="{ background: accent }" /></span><span /></span>
                    {{ label }}
                </button>
            </div>
            <div class="grid">
                <div>
                    <h3>Wallpaper pattern</h3>
                    <div class="chips">
                        <button v-for="pattern in settings.wallpaper.patterns ?? []" :key="pattern.key" type="button" :class="{ chosen: stored?.pattern === pattern.key }" @click="saveLook({ pattern: pattern.key })">{{ pattern.label }}</button>
                    </div>
                </div>
                <div>
                    <h3>Wallpaper colour</h3>
                    <div class="chips">
                        <button v-for="colour in settings.wallpaper.colours ?? []" :key="colour.key" type="button" class="dot" :class="{ chosen: stored?.colour === colour.key }" :style="{ background: colour.hex }" :aria-label="colour.key" :title="colour.key" @click="saveLook({ colour: colour.key })" />
                    </div>
                </div>
                <div>
                    <h3>Message style</h3>
                    <div class="chips">
                        <button type="button" :class="{ chosen: stored?.style === 'rows' }" @click="saveLook({ style: 'rows' })">Rows</button>
                        <button type="button" :class="{ chosen: stored?.style === 'bubbles' }" @click="saveLook({ style: 'bubbles' })">Bubbles</button>
                    </div>
                </div>
                <div>
                    <h3>My own chat</h3>
                    <div class="chips">
                        <button type="button" :class="{ chosen: stored?.own_side === 'left' }" @click="saveLook({ own_side: 'left' })">Left</button>
                        <button type="button" :class="{ chosen: stored?.own_side === 'right' }" @click="saveLook({ own_side: 'right' })">Right</button>
                    </div>
                    <p class="muted-text">Only with Bubbles.</p>
                </div>
                <div>
                    <h3>Bubble colour</h3>
                    <div class="chips">
                        <button type="button" :class="{ chosen: stored?.bubble_colour === 'theme' }" @click="saveLook({ bubble_colour: 'theme' })">Follow theme</button>
                        <button v-for="colour in BUBBLE_COLOURS" :key="colour" type="button" class="dot" :class="{ chosen: stored?.bubble_colour === colour }" :style="{ background: colour }" :aria-label="colour" @click="saveLook({ bubble_colour: colour })" />
                    </div>
                </div>
            </div>
        </section>

        <section v-if="settings">
            <h2>Message box</h2>
            <div class="chips">
                <button type="button" :class="{ chosen: settings.polish_button === 'polish_and_send' }" @click="saveSettings({ verba_polish_button: 'polish_and_send' })">Polish &amp; send</button>
                <button type="button" :class="{ chosen: settings.polish_button === 'polish' }" @click="saveSettings({ verba_polish_button: 'polish' })">Polish with AI</button>
            </div>
            <label class="toggle"><input type="checkbox" :checked="settings.verba_send_on_drop" @change="saveSettings({ verba_send_on_drop: !settings.verba_send_on_drop })"> Send pictures and files on drop</label>
            <label class="toggle"><input type="checkbox" :checked="settings.chat_auto_translate" @change="saveSettings({ chat_auto_translate: !settings.chat_auto_translate })"> Translate messages into my language</label>
        </section>

        <section v-if="settings">
            <h2>Alerts</h2>
            <h3>Phone and web push for</h3>
            <label v-for="kind in ['dm', 'group', 'mention']" :key="kind" class="toggle">
                <input type="checkbox" :checked="settings.chat_push[kind] !== false" @change="saveSettings({ chat_push: { ...settings.chat_push, [kind]: settings.chat_push[kind] === false } })">
                {{ { dm: "Direct messages", group: "Group chats", mention: "Mentions" }[kind] }}
            </label>
            <div class="row">
                <label>Verba message sound on the web
                    <select :value="settings.colleague_alert_sound" @change="saveSettings({ colleague_alert_sound: ($event.target as HTMLSelectElement).value })">
                        <option v-for="sound in settings.alert_sounds ?? []" :key="sound.key" :value="sound.key">{{ sound.label }}</option>
                    </select>
                </label>
                <label>Pop-up time on the web
                    <select :value="settings.alert_preview_seconds" @change="saveSettings({ alert_preview_seconds: Number(($event.target as HTMLSelectElement).value) })">
                        <option v-for="seconds in [3, 4, 6, 8, 10, 15, 20]" :key="seconds" :value="seconds">{{ seconds }} s</option>
                    </select>
                </label>
            </div>
        </section>

        <section>
            <h2>This computer</h2>
            <label class="toggle"><input type="checkbox" :checked="autostart" @change="toggleAutostart"> Open Verba when I sign in to this computer</label>
            <label class="toggle"><input v-model="devicePreferences.popups" type="checkbox"> Pop-ups for new messages</label>
            <label class="toggle"><input v-model="devicePreferences.unreadOnIcon" type="checkbox"> Show unread count on the app icon</label>
            <label class="toggle"><input v-model="devicePreferences.ringWhenHidden" type="checkbox"> Ring for calls even when Verba is hidden</label>
            <p class="muted-text">Closing the window keeps Verba in the tray. Quit from the tray menu. Ctrl+Shift+V shows Verba from anywhere.</p>
        </section>
    </main>
</template>

<style scoped>
.settings {
    flex: 1;
    min-width: 0;
    overflow: auto;
    padding: 24px 32px 40px;
    display: flex;
    flex-direction: column;
    gap: 18px;
    background: #fbfafc;
}

header {
    display: flex;
    align-items: center;
    gap: 16px;
}

h1 {
    margin: 0;
    font-size: 24px;
    font-weight: 900;
}

.saved {
    color: #007a5a;
    font-size: 13px;
    font-weight: 700;
}

section {
    background: #ffffff;
    border: 1px solid #e6e3ec;
    border-radius: 12px;
    padding: 18px 20px;
    display: flex;
    flex-direction: column;
    gap: 10px;
    max-width: 960px;
}

h2 {
    margin: 0;
    font-size: 18px;
    font-weight: 900;
}

h3 {
    margin: 8px 0 0;
    font-size: 14px;
}

.row {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: flex-end;
}

.row label {
    display: flex;
    flex-direction: column;
    gap: 4px;
    font-size: 13px;
    font-weight: 700;
}

input,
select {
    border: 1px solid #d0cfd6;
    border-radius: 8px;
    padding: 6px 10px;
    font-size: 14px;
    background: #ffffff;
}

.emoji-field {
    width: 60px;
    text-align: center;
}

.grow {
    flex: 1 1 220px;
}

.chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.chips button {
    border: 1px solid #d0cfd6;
    background: #ffffff;
    border-radius: 8px;
    padding: 5px 12px;
    font-size: 13px;
}

.chips button.chosen {
    border: 2px solid #3f0e40;
    font-weight: 700;
}

.chips .dot {
    width: 28px;
    height: 28px;
    padding: 0;
    border-radius: 50%;
}

.badge-on {
    background: #fff5e5;
    color: #7c2d12;
    border-radius: 999px;
    padding: 1px 8px;
    font-size: 12px;
}

.themes {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(96px, 1fr));
    gap: 8px;
}

.theme {
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 6px;
    border: 1px solid #e0dee6;
    border-radius: 10px;
    background: #ffffff;
    font-size: 13px;
    font-weight: 700;
    text-align: left;
}

.theme.chosen {
    border: 2px solid #3f0e40;
    box-shadow: 0 0 0 3px rgba(63, 14, 64, 0.15);
}

.swatch {
    display: flex;
    height: 36px;
    border-radius: 6px;
    overflow: hidden;
    border: 1px solid rgba(0, 0, 0, 0.08);
}

.swatch > span:first-child {
    width: 40%;
    padding: 6px 5px;
}

.swatch i {
    display: block;
    height: 5px;
    border-radius: 2px;
}

.swatch > span:last-child {
    flex: 1;
    background: #ffffff;
}

.grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 10px 20px;
}

.toggle {
    display: flex;
    gap: 10px;
    align-items: center;
    font-size: 14px;
}
</style>
