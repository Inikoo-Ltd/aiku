<script setup lang="ts">
import { disable as disableAutostart, enable as enableAutostart, isEnabled as isAutostartEnabled } from "@tauri-apps/plugin-autostart"
import { computed, onMounted, ref } from "vue"
import { firstProblemOf, loadMyPresence, updatePresence, updateVerbaSettings, type MyPresence } from "../api/verba"
import { devicePreferences } from "../desktop/desktop"
import { applySidebarTheme } from "../theme/themes"
import { verba } from "../state/verba"
import { faBell, faClock, faCommentDots, faDesktop, faMoon, faPencilPaintbrush, faSun } from "../icons"
import { colourMode, setColourMode } from "../theme/colourMode"
import { bubbleSwatchOf, wallpaperSwatchOf } from "../theme/wallpaper"
import AppearancePreview from "./AppearancePreview.vue"
import Icon from "./Icon.vue"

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

const CATEGORIES = [
    { id: "availability", label: "Availability", icon: faClock },
    { id: "notifications", label: "Notifications", icon: faBell },
    { id: "messages", label: "Messages", icon: faCommentDots },
    { id: "appearance", label: "Appearance", icon: faPencilPaintbrush },
    { id: "computer", label: "This computer", icon: faDesktop },
] as const

const category = ref<(typeof CATEGORIES)[number]["id"]>("availability")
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

const LOCAL_FIELDS: Record<string, string> = { verba_polish_button: "polish_button" }

let latestSave = 0

function showLocally(changes: Record<string, unknown>) {
    const current = verba.settings
    if (!current) {
        return
    }
    const local = { ...current, wallpaper: { ...current.wallpaper } } as Record<string, unknown> & typeof current
    for (const [key, value] of Object.entries(changes)) {
        if (key === "chat_wallpaper") {
            local.wallpaper.stored = value as typeof current.wallpaper.stored
        } else {
            local[LOCAL_FIELDS[key] ?? key] = value
        }
    }
    verba.settings = local
    applySidebarTheme(local.chat_theme)
}

async function saveSettings(changes: Record<string, unknown>) {
    const before = verba.settings
    const thisSave = ++latestSave
    showLocally(changes)
    await run(async () => {
        try {
            const confirmed = await updateVerbaSettings(changes)
            if (thisSave === latestSave) {
                verba.settings = confirmed
                applySidebarTheme(confirmed.chat_theme)
            }
        } catch (error) {
            if (thisSave === latestSave && before) {
                verba.settings = before
                applySidebarTheme(before.chat_theme)
            }
            throw error
        }
    })
}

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
        <nav class="categories" aria-label="Settings categories">
            <h1>Settings</h1>
            <button v-for="option in CATEGORIES" :key="option.id" type="button" :class="{ active: category === option.id }" :aria-current="category === option.id ? 'page' : undefined" @click="category = option.id"><Icon :icon="option.icon" /> {{ option.label }}</button>
        </nav>
        <div class="content">
        <div :key="category" class="page-body">

        <section v-if="category === 'availability'">
            <h2>Availability</h2>
            <h3>Status</h3>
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

        <section v-if="settings && category === 'appearance'">
            <h2>Appearance</h2>
            <AppearancePreview />
            <h3>Theme</h3>
            <div class="chips appearance">
                <button type="button" :class="{ chosen: colourMode === 'light' }" @click="setColourMode('light')"><Icon :icon="faSun" /> Light</button>
                <button type="button" :class="{ chosen: colourMode === 'dark' }" @click="setColourMode('dark')"><Icon :icon="faMoon" /> Dark</button>
            </div>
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
                        <button v-for="colour in settings.wallpaper.colours ?? []" :key="colour.key" type="button" class="dot" :class="{ chosen: stored?.colour === colour.key }" :style="{ background: wallpaperSwatchOf(colour.hex) }" :aria-label="colour.key" :title="colour.key" @click="saveLook({ colour: colour.key })" />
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
                        <button v-for="colour in BUBBLE_COLOURS" :key="colour" type="button" class="dot" :class="{ chosen: stored?.bubble_colour === colour }" :style="{ background: bubbleSwatchOf(colour) }" :aria-label="colour" @click="saveLook({ bubble_colour: colour })" />
                    </div>
                </div>
            </div>
        </section>

        <section v-if="settings && category === 'messages'">
            <h2>Messages</h2>
            <h3>Message box</h3>
            <div class="chips">
                <button type="button" :class="{ chosen: settings.polish_button === 'polish_and_send' }" @click="saveSettings({ verba_polish_button: 'polish_and_send' })">Polish &amp; send</button>
                <button type="button" :class="{ chosen: settings.polish_button === 'polish' }" @click="saveSettings({ verba_polish_button: 'polish' })">Polish with AI</button>
            </div>
            <label class="toggle"><input type="checkbox" :checked="settings.verba_send_on_drop" @change="saveSettings({ verba_send_on_drop: !settings.verba_send_on_drop })"> Send pictures and files on drop</label>
            <label class="toggle"><input type="checkbox" :checked="settings.chat_auto_translate" @change="saveSettings({ chat_auto_translate: !settings.chat_auto_translate })"> Translate messages into my language</label>
        </section>

        <section v-if="settings && category === 'notifications'">
            <h2>Notifications</h2>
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

        <section v-if="category === 'computer'">
            <h2>This computer</h2>
            <label class="toggle"><input type="checkbox" :checked="autostart" @change="toggleAutostart"> Open Verba when I sign in to this computer</label>
            <label class="toggle"><input v-model="devicePreferences.popups" type="checkbox"> Pop-ups for new messages</label>
            <label class="toggle"><input v-model="devicePreferences.unreadOnIcon" type="checkbox"> Show unread count on the app icon</label>
            <label class="toggle"><input v-model="devicePreferences.ringWhenHidden" type="checkbox"> Ring for calls even when Verba is hidden</label>
            <p class="muted-text">Closing the window keeps Verba in the tray. Quit from the tray menu. Ctrl+Shift+V shows Verba from anywhere.</p>
        </section>
        <p v-if="!settings && category !== 'availability' && category !== 'computer' && !problem" class="muted-text">Loading your settings…</p>
        </div>
        <Transition name="toast"><p v-if="saved" class="saved" role="status">{{ saved }}</p></Transition>
        <p v-if="problem" class="problem save-problem" role="alert">{{ problem }}</p>
        </div>
    </main>
</template>

<style scoped>
.settings {
    flex: 1;
    min-width: 0;
    display: flex;
    background: var(--surface);
}

.categories {
    width: 230px;
    flex: none;
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 24px 12px;
    border-right: 1px solid var(--chat-line);
    overflow: auto;
}

h1 {
    margin: 0 10px 14px;
    font-size: 22px;
    font-weight: 900;
    letter-spacing: -0.015em;
}

.categories button {
    display: flex;
    align-items: center;
    gap: 10px;
    height: 34px;
    padding: 0 10px;
    border: 0;
    border-radius: var(--radius);
    background: transparent;
    color: var(--chat-text);
    font-size: 14px;
    text-align: left;
    transition: background 0.12s, color 0.12s;
}

.categories button .svg-inline--fa {
    width: 16px;
    color: var(--chat-muted);
    transition: color 0.12s;
}

.categories button:hover {
    background: var(--surface-hover);
}

.categories button.active {
    background: var(--desk-accent);
    color: var(--desk-accent-text);
    font-weight: 700;
}

.categories button.active .svg-inline--fa {
    color: var(--desk-accent-text);
}

.content {
    position: relative;
    flex: 1;
    min-width: 0;
    overflow: auto;
}

.page-body {
    max-width: 720px;
    padding: 24px 32px 48px;
    animation: fade-up 0.2s var(--ease-out);
}

.saved {
    position: fixed;
    right: 24px;
    bottom: 24px;
    margin: 0;
    padding: 8px 14px;
    border-radius: var(--radius);
    background: #007a5a;
    color: #ffffff;
    font-size: 13px;
    font-weight: 700;
    box-shadow: var(--shadow-pop);
    z-index: 20;
}

.save-problem {
    position: fixed;
    right: 24px;
    bottom: 24px;
    padding: 8px 14px;
    border-radius: var(--radius);
    background: var(--surface);
    box-shadow: var(--shadow-pop);
    z-index: 20;
}

.toast-enter-active,
.toast-leave-active {
    transition: opacity 0.18s var(--ease-out), transform 0.18s var(--ease-out);
}

.toast-enter-from,
.toast-leave-to {
    opacity: 0;
    transform: translateY(6px);
}

section {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

h2 {
    margin: 0 0 6px;
    font-size: 20px;
    font-weight: 900;
    letter-spacing: -0.01em;
}

h3 {
    margin: 14px 0 0;
    padding-top: 18px;
    border-top: 1px solid var(--chat-line);
    font-size: 15px;
    font-weight: 900;
}

h2 + h3,
h2 + .preview + h3,
.grid h3 {
    margin-top: 0;
    padding-top: 0;
    border-top: 0;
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
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    padding: 6px 10px;
    font-size: 14px;
    background: var(--surface);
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
    border: 1px solid var(--chat-line-strong);
    background: var(--surface);
    border-radius: 8px;
    padding: 5px 12px;
    font-size: 13px;
}

.appearance button {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.chips button {
    transition: background 0.12s, border-color 0.12s, box-shadow 0.12s;
}

.chips button:not(.dot):hover {
    background: var(--surface-soft);
}

.chips button.chosen:not(.dot) {
    border-color: var(--desk-accent);
    background: color-mix(in srgb, var(--desk-accent) 16%, var(--surface));
    color: var(--chat-text);
    font-weight: 700;
    box-shadow: inset 0 0 0 1px var(--desk-accent);
}

.chips .dot.chosen {
    box-shadow: 0 0 0 2px var(--surface), 0 0 0 4px var(--desk-accent);
}

.chips .dot {
    width: 28px;
    height: 28px;
    padding: 0;
    border-radius: 50%;
    border: 1px solid var(--chat-line-strong);
    transition: box-shadow 0.15s var(--ease-out), transform 0.15s var(--ease-out);
}

.chips .dot:hover {
    transform: scale(1.08);
}

.badge-on {
    background: color-mix(in srgb, #f2a705 12%, var(--surface));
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
    position: relative;
    border: 1px solid var(--chat-line-strong);
    border-radius: 10px;
    background: var(--surface);
    color: var(--chat-text);
    transition: border-color 0.12s, box-shadow 0.12s, background 0.12s;
    font-size: 13px;
    font-weight: 700;
    text-align: left;
}

.theme:hover {
    border-color: var(--chat-faint);
}

.theme.chosen {
    border-color: var(--desk-accent);
    background: color-mix(in srgb, var(--desk-accent) 12%, var(--surface));
    box-shadow: inset 0 0 0 1px var(--desk-accent), 0 0 0 3px color-mix(in srgb, var(--desk-accent) 22%, transparent);
}

.theme.chosen::after {
    content: "✓";
    position: absolute;
    top: 6px;
    right: 8px;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: var(--desk-accent);
    color: var(--desk-accent-text);
    font-size: 11px;
    font-weight: 900;
    animation: pop-in 0.15s var(--ease-out);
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
    background: var(--surface);
}

.grid {
    display: flex;
    flex-direction: column;
    margin-top: 14px;
    border-top: 1px solid var(--chat-line);
}

.grid > div {
    display: grid;
    grid-template-columns: 150px minmax(0, 1fr);
    column-gap: 20px;
    align-items: center;
    padding: 14px 0;
    border-bottom: 1px solid var(--chat-line-soft);
}

.grid > div > h3 {
    grid-column: 1;
    font-size: 14px;
}

.grid > div > .chips {
    grid-column: 2;
    grid-row: 1 / span 2;
    align-items: center;
}

.grid > div > p {
    grid-column: 1;
    margin: 2px 0 0;
    font-size: 12px;
}

.grid .chips button:not(.dot) {
    min-height: 30px;
}

.toggle {
    display: flex;
    gap: 10px;
    align-items: center;
    font-size: 14px;
}
</style>
