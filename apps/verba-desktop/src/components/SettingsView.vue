<script setup lang="ts">
import { disable as disableAutostart, enable as enableAutostart, isEnabled as isAutostartEnabled } from "@tauri-apps/plugin-autostart"
import { computed, onMounted, ref, watch } from "vue"
import { localeTag, phrase, t } from "../i18n"
import { firstProblemOf, updateVerbaSettings } from "../api/verba"
import { devicePreferences, playPopupSample, POPUP_SOUNDS } from "../desktop/desktop"
import { applySidebarTheme } from "../theme/themes"
import { ui } from "../state/ui"
import { isStillAhead, myLiveStatus, reloadMyPresence, saveMyPresence, verba } from "../state/verba"
import { faArchive, faBell, faCheck, faChevronDown, faClock, faCommentDots, faDesktop, faInfoCircle, faLanguage, faMoon, faPencilPaintbrush, faPlay, faSun, faTimes } from "../icons"
import { colourChoice, setColourMode } from "../theme/colourMode"
import { canZoomIn, canZoomOut, resetZoom, zoomIn, zoomLevel, zoomOut } from "../desktop/zoom"
import { bubbleSwatchOf, wallpaperStyleFor, wallpaperSwatchOf } from "../theme/wallpaper"
import AppearancePreview from "./AppearancePreview.vue"
import EmojiPicker from "./EmojiPicker.vue"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"
import AboutVerba from "./AboutVerba.vue"
import AudioDevices from "./AudioDevices.vue"
import LanguageSetting from "./LanguageSetting.vue"
import LeaverChatsSetting from "./LeaverChatsSetting.vue"

const THEMES: [string, string, string, string][] = [
    ["classic", phrase("Classic"), "#3f0e40", "#ffffff"], ["light", phrase("Light"), "#ffffff", "#4f46e5"], ["sky", phrase("Sky"), "#eef6fb", "#2563eb"], ["blush", phrase("Blush"), "#fdf2f6", "#db2777"],
    ["sand", phrase("Sand"), "#faf6ee", "#b45309"], ["mint", phrase("Mint"), "#effaf4", "#059669"], ["dracula", "Dracula", "#282a36", "#bd93f9"], ["nord", "Nord", "#2e3440", "#88c0d0"],
    ["gruvbox", "Gruvbox", "#282828", "#d3869b"], ["monokai", "Monokai", "#272822", "#ae81ff"], ["onedark", "One Dark", "#282c34", "#c678dd"], ["solarized", "Solarized", "#002b36", "#6c71c4"], ["midnight", phrase("Midnight"), "#000000", "#4a90e2"],
]
const STATUS_PRESETS = [
    { emoji: "📅", text: phrase("In a meeting"), hours: 1 },
    { emoji: "🍽️", text: phrase("At lunch"), hours: 1 },
    { emoji: "🏠", text: phrase("Working from home"), hours: null },
    { emoji: "🤒", text: phrase("Off sick"), hours: null },
]
const CLEAR_AFTER = [
    { key: "never", label: phrase("Don't clear") },
    { key: "30", label: phrase("30 min") },
    { key: "60", label: phrase("1 hour") },
    { key: "240", label: phrase("4 hours") },
    { key: "today", label: phrase("Today") },
]
const FOCUS = [
    { minutes: 0, label: phrase("Off") },
    { minutes: 30, label: phrase("30 min") },
    { minutes: 60, label: phrase("1 hour") },
    { minutes: 240, label: phrase("4 hours") },
    { minutes: 480, label: phrase("8 hours") },
    { minutes: -1, label: phrase("Until I turn it off") },
]
const PATTERN_NAMES: Record<string, string> = { dots: phrase("Dots"), waves: phrase("Waves"), watercolour: phrase("Watercolour"), snow: phrase("Winter lights") }
const BUBBLE_COLOURS = ["#e0e7ff", "#e0f2fe", "#dcfce7", "#fef3c7", "#fce7f3", "#ede9fe", "#f1f5f9", "#334155"]

const CATEGORIES = [
    { id: "availability", label: phrase("Availability"), icon: faClock },
    { id: "notifications", label: phrase("Notifications"), icon: faBell },
    { id: "messages", label: phrase("Messages"), icon: faCommentDots },
    { id: "appearance", label: phrase("Appearance"), icon: faPencilPaintbrush },
    { id: "computer", label: phrase("This computer"), icon: faDesktop },
    { id: "language", label: phrase("Language"), icon: faLanguage },
    { id: "leavers", label: phrase("People who left"), icon: faArchive, isForAdmins: true },
    { id: "about", label: phrase("About Verba"), icon: faInfoCircle },
] as const

const category = ref<(typeof CATEGORIES)[number]["id"]>("availability")
watch(() => ui.isUpdateCheckWanted, (isWanted) => {
    if (isWanted) {
        category.value = "about"
    }
}, { immediate: true })
const shownCategories = computed(() => CATEGORIES.filter((option) => !("isForAdmins" in option) || verba.settings?.is_verba_admin))
const presence = computed(() => verba.myPresence)
const statusEmoji = ref("")
const statusText = ref("")
const clearAfter = ref("today")
let isDurationPicked = false
const quietFrom = ref("")
const quietTo = ref("")
const isEmojiOpen = ref(false)
const quietTimes = computed(() => [...new Set([...HALF_HOURS, quietFrom.value, quietTo.value].filter(Boolean))].sort())
const emojiButton = ref<HTMLElement | null>(null)
const HALF_HOURS = Array.from({ length: 48 }, (_, index) => `${String(Math.floor(index / 2)).padStart(2, "0")}:${index % 2 ? "30" : "00"}`)
const autostart = ref(false)
const problem = ref<string | null>(null)
const saved = ref<string | null>(null)

const settings = computed(() => verba.settings)
const focusLine = computed(() => {
    const until = presence.value?.focus_until
    if (!until) {
        return ""
    }
    const date = new Date(until)
    if (date.getFullYear() > 2090) {
        return t("Paused until you turn them back on")
    }
    const time = new Intl.DateTimeFormat(localeTag(), { hour: "2-digit", minute: "2-digit" }).format(date)
    return t("Paused until :time", { time: date.toDateString() === new Date().toDateString() ? time : `${date.toLocaleDateString(localeTag(), { weekday: "long" })} ${time}` })
})
const stored = computed(() => verba.settings?.wallpaper.stored)
const isFocusing = computed(() => !!presence.value?.focus_until && new Date(presence.value.focus_until).getTime() > Date.now())

function untilFor(key: string): string | null {
    const keptUntil = presence.value?.staff_status?.until
    if (!isDurationPicked && keptUntil && isStillAhead(keptUntil)) return keptUntil
    const date = new Date()
    if (key === "never") return null
    if (key === "30") date.setMinutes(date.getMinutes() + 30)
    else if (key === "60") date.setHours(date.getHours() + 1)
    else if (key === "240") date.setHours(date.getHours() + 4)
    else date.setHours(23, 59, 0, 0)
    return date.toISOString()
}

async function run(action: () => Promise<unknown>, message = t("Saved.")) {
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
    statusText.value = t(preset.text)
    pickDuration(preset.hours === 1 ? "60" : "today")
}

function pickDuration(key: string) {
    clearAfter.value = key
    isDurationPicked = true
}

function showMyStatus() {
    const status = myLiveStatus()
    statusEmoji.value = status?.emoji ?? ""
    statusText.value = status?.text ?? ""
    clearAfter.value = CLEAR_AFTER.find((option) => option.key === status?.clear_after)?.key ?? (status?.until ? "keep" : "today")
    isDurationPicked = false
}

watch(() => presence.value?.staff_status, (_status, before) => {
    if (!isDurationPicked && statusEmoji.value === (before?.emoji ?? "") && statusText.value === (before?.text ?? "")) {
        showMyStatus()
    }
})

const savePresence = (changes: Parameters<typeof saveMyPresence>[0], message: string) => run(async () => {
    await saveMyPresence(changes)
    if (changes.staff_status !== undefined) {
        showMyStatus()
    }
}, message)

const saveStatus = () => savePresence({ staff_status: statusText.value.trim() || statusEmoji.value ? { emoji: statusEmoji.value || null, text: statusText.value.trim() || null, until: untilFor(clearAfter.value), clear_after: clearAfter.value === "keep" ? presence.value?.staff_status?.clear_after ?? "pick" : clearAfter.value } : null }, t("Status saved."))
const clearStatus = () => {
    statusEmoji.value = ""
    statusText.value = ""
    void savePresence({ staff_status: null }, t("Status cleared."))
}
const saveQuietHours = () => savePresence({ quiet_hours: quietFrom.value && quietTo.value ? { from: quietFrom.value, to: quietTo.value } : null }, t("Quiet hours saved."))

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
        await reloadMyPresence()
        showMyStatus()
        quietFrom.value = presence.value?.quiet_hours?.from ?? ""
        quietTo.value = presence.value?.quiet_hours?.to ?? ""
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
})
</script>

<template>
    <main class="settings">
        <nav class="categories" :aria-label="t('Settings categories')">
            <h1>{{ t("Settings") }}</h1>
            <button v-for="option in shownCategories" :key="option.id" type="button" :class="{ active: category === option.id }" :aria-current="category === option.id ? 'page' : undefined" @click="category = option.id"><Icon :icon="option.icon" /> {{ t(option.label) }}</button>
        </nav>
        <div class="content">
        <div :key="category" class="page-body">

        <section v-if="category === 'availability'">
            <h2>{{ t("Availability") }}</h2>
            <h3>{{ t("Status") }}</h3>
            <p class="hint">{{ t("Shown next to your name, so people know what you are up to.") }}</p>
            <div class="status-field">
                <button ref="emojiButton" type="button" class="emoji-pick" :aria-label="statusEmoji ? t('Emoji :emoji, change', { emoji: statusEmoji }) : t('Choose an emoji')" @click="isEmojiOpen = true">{{ statusEmoji || "🙂" }}</button>
                <input v-model="statusText" maxlength="100" :placeholder="t('What\'s your status?')" :aria-label="t('Status')" @keydown.enter.prevent="saveStatus">
                <button v-if="statusText || statusEmoji" type="button" class="field-clear" :aria-label="t('Clear status')" :title="t('Clear status')" @click="clearStatus"><Icon :icon="faTimes" /></button>
            </div>
            <div class="setting-row">
                <span class="setting-label">{{ t("Clear after") }}</span>
                <div class="chips">
                    <button v-for="option in CLEAR_AFTER" :key="option.key" type="button" :class="{ chosen: clearAfter === option.key }" @click="pickDuration(option.key)">{{ t(option.label) }}</button>
                </div>
            </div>
            <div class="presets">
                <button v-for="preset in STATUS_PRESETS" :key="preset.text" type="button" class="preset" @click="usePreset(preset)">
                    <span class="preset-emoji">{{ preset.emoji }}</span>
                    <span>{{ t(preset.text) }}</span>
                    <span class="preset-when">{{ preset.hours ? t("1 hour") : t("Today") }}</span>
                </button>
            </div>
            <div class="actions">
                <button type="button" class="button primary" :disabled="!statusText.trim() && !statusEmoji" @click="saveStatus">{{ t("Save status") }}</button>
            </div>
            <FloatingLayer v-if="isEmojiOpen" :anchor="emojiButton" @close="isEmojiOpen = false">
                <EmojiPicker @pick="(emoji) => { statusEmoji = emoji; isEmojiOpen = false }" @close="isEmojiOpen = false" />
            </FloatingLayer>

            <h3>{{ t("Do not disturb") }}</h3>
            <p class="state-line" :class="{ on: isFocusing }"><span class="state-dot" />{{ isFocusing ? focusLine : t("Notifications are on") }}</p>
            <div class="chips">
                <button v-for="option in FOCUS" :key="option.minutes" type="button" :class="{ chosen: option.minutes === 0 ? !isFocusing : false }" @click="savePresence({ focus_minutes: option.minutes }, option.minutes ? t('Do not disturb is on.') : t('Do not disturb is off.'))">{{ t(option.label) }}</button>
            </div>

            <h3>{{ t("Quiet hours every day") }}</h3>
            <p class="hint">{{ t("No ringing, pop-ups or phone alerts. Messages still arrive.") }}</p>
            <div class="setting-row">
                <span class="setting-label">{{ t("From") }}</span>
                <div class="select-wrap"><select v-model="quietFrom" :aria-label="t('Quiet hours start')"><option value="">{{ t("Off") }}</option><option v-for="time in quietTimes" :key="time" :value="time">{{ time }}</option></select><Icon :icon="faChevronDown" /></div>
                <span class="setting-label to">{{ t("to") }}</span>
                <div class="select-wrap"><select v-model="quietTo" :aria-label="t('Quiet hours end')"><option value="">{{ t("Off") }}</option><option v-for="time in quietTimes" :key="time" :value="time">{{ time }}</option></select><Icon :icon="faChevronDown" /></div>
                <button type="button" class="button" @click="saveQuietHours">{{ t("Save") }}</button>
            </div>
        </section>

        <section v-if="settings && category === 'appearance'">
            <h2>{{ t("Appearance") }}</h2>
            <AppearancePreview />
            <h3>{{ t("Theme") }}</h3>
            <div class="chips appearance">
                <button type="button" :class="{ chosen: colourChoice === 'system' }" @click="setColourMode('system')">{{ t("Same as my device") }}</button>
                <button type="button" :class="{ chosen: colourChoice === 'light' }" @click="setColourMode('light')"><Icon :icon="faSun" /> {{ t("Light") }}</button>
                <button type="button" :class="{ chosen: colourChoice === 'dark' }" @click="setColourMode('dark')"><Icon :icon="faMoon" /> {{ t("Dark") }}</button>
            </div>
            <h3>{{ t("Text and screen size") }}</h3>
            <div class="zoom-row">
                <button type="button" class="button" :disabled="!canZoomOut()" :aria-label="t('Zoom out')" @click="zoomOut">−</button>
                <strong class="zoom-value">{{ Math.round(zoomLevel * 100) }}%</strong>
                <button type="button" class="button" :disabled="!canZoomIn()" :aria-label="t('Zoom in')" @click="zoomIn">+</button>
                <button v-if="zoomLevel !== 1" type="button" class="button" @click="resetZoom">{{ t("Reset") }}</button>
                <span class="muted-text">{{ t("Also Ctrl+= and Ctrl+-, and Ctrl+0 to reset.") }}</span>
            </div>
            <h3>{{ t("Sidebar colour") }}</h3>
            <div class="themes">
                <button v-for="[key, label, background, accent] in THEMES" :key="key" type="button" class="theme" :class="{ chosen: settings.chat_theme === key }" @click="saveSettings({ chat_theme: key })">
                    <span class="swatch"><span :style="{ background }"><i :style="{ background: accent }" /></span><span /></span>
                    {{ t(label) }}
                </button>
            </div>
            <div class="grid">
                <div>
                    <h3>{{ t("Wallpaper pattern") }}</h3>
                    <div class="chips">
                        <button type="button" :class="{ chosen: (stored?.pattern ?? 'none') === 'none' }" @click="saveLook({ pattern: 'none' })">{{ t("None") }}</button>
                        <button v-for="pattern in settings.wallpaper.patterns ?? []" :key="pattern.key" type="button" :class="{ chosen: stored?.pattern === pattern.key }" @click="saveLook({ pattern: pattern.key })">{{ t(PATTERN_NAMES[pattern.key] ?? pattern.label) }}</button>
                    </div>
                </div>
                <div>
                    <h3>{{ t("Wallpaper colour") }}</h3>
                    <div class="chips">
                        <button type="button" class="dot" :class="{ chosen: (stored?.colour ?? 'none') === 'none' }" :style="wallpaperStyleFor({ colour: 'none' })" :aria-label="t('White')" :title="t('White')" @click="saveLook({ colour: 'none' })" />
                        <button v-for="colour in settings.wallpaper.colours ?? []" :key="colour.key" type="button" class="dot" :class="{ chosen: stored?.colour === colour.key }" :style="{ background: wallpaperSwatchOf(colour.hex) }" :aria-label="colour.key" :title="colour.key" @click="saveLook({ colour: colour.key })" />
                    </div>
                </div>
                <div>
                    <h3>{{ t("Message style") }}</h3>
                    <div class="chips">
                        <button type="button" :class="{ chosen: stored?.style === 'rows' }" @click="saveLook({ style: 'rows' })">{{ t("Rows") }}</button>
                        <button type="button" :class="{ chosen: stored?.style === 'bubbles' }" @click="saveLook({ style: 'bubbles' })">{{ t("Bubbles") }}</button>
                    </div>
                </div>
                <div>
                    <h3>{{ t("My own chat") }}</h3>
                    <div class="chips">
                        <button type="button" :class="{ chosen: stored?.own_side === 'left' }" @click="saveLook({ own_side: 'left' })">{{ t("Left") }}</button>
                        <button type="button" :class="{ chosen: stored?.own_side === 'right' }" @click="saveLook({ own_side: 'right' })">{{ t("Right") }}</button>
                    </div>
                    <p class="muted-text">{{ t("Only with Bubbles.") }}</p>
                </div>
                <div>
                    <h3>{{ t("Bubble colour") }}</h3>
                    <div class="chips">
                        <button type="button" :class="{ chosen: stored?.bubble_colour === 'theme' }" @click="saveLook({ bubble_colour: 'theme' })">{{ t("Follow theme") }}</button>
                        <button v-for="colour in BUBBLE_COLOURS" :key="colour" type="button" class="dot" :class="{ chosen: stored?.bubble_colour === colour }" :style="{ background: bubbleSwatchOf(colour) }" :aria-label="colour" @click="saveLook({ bubble_colour: colour })" />
                    </div>
                </div>
            </div>
        </section>

        <section v-if="settings && category === 'messages'">
            <h2>{{ t("Messages") }}</h2>
            <h3>{{ t("Message box") }}</h3>
            <div class="chips">
                <button type="button" :class="{ chosen: settings.polish_button === 'polish_and_send' }" @click="saveSettings({ verba_polish_button: 'polish_and_send' })">{{ t("Polish & send") }}</button>
                <button type="button" :class="{ chosen: settings.polish_button === 'polish' }" @click="saveSettings({ verba_polish_button: 'polish' })">{{ t("Polish with AI") }}</button>
            </div>
            <label class="toggle"><input type="checkbox" :checked="settings.verba_send_on_drop" @change="saveSettings({ verba_send_on_drop: !settings.verba_send_on_drop })"> {{ t("Send pictures and files on drop") }}</label>
            <label class="toggle"><input type="checkbox" :checked="settings.chat_auto_translate" @change="saveSettings({ chat_auto_translate: !settings.chat_auto_translate })"> {{ t("Translate messages into my language") }}</label>
        </section>

        <section v-if="settings && category === 'notifications'">
            <h2>{{ t("Notifications") }}</h2>
            <h3>{{ t("Notify me about") }}</h3>
            <label v-for="kind in ['direct', 'group', 'mention']" :key="kind" class="toggle">
                <input type="checkbox" :checked="settings.chat_push[kind] !== false" @change="saveSettings({ chat_push: { ...settings.chat_push, [kind]: settings.chat_push[kind] === false } })">
                {{ { direct: t("Verbs"), group: t("Group chats"), mention: t("Mentions") }[kind] }}
            </label>
            <h3>{{ t("Pop-ups on this computer") }}</h3>
            <p class="hint">{{ t("This switch is only for this computer. What you are notified about is the same in every Verba app.") }}</p>
            <label class="toggle"><input v-model="devicePreferences.popups" type="checkbox"> {{ t("Show a pop-up for new messages") }}</label>
            <div class="setting-row">
                <span class="setting-label">{{ t("Sound") }}</span>
                <div class="select-wrap"><select v-model="devicePreferences.popupSound" :aria-label="t('Pop-up sound')" :disabled="!devicePreferences.popups"><option v-for="sound in POPUP_SOUNDS" :key="sound.key" :value="sound.key">{{ t(sound.label) }}</option></select><Icon :icon="faChevronDown" /></div>
                <button type="button" class="button" :disabled="!devicePreferences.popups" @click="playPopupSample"><Icon :icon="faPlay" /> {{ t("Try it") }}</button>
            </div>
            <p class="hint">{{ t("How long a pop-up stays is set by Windows: Settings, Accessibility, Visual effects, Dismiss notifications after.") }}</p>
        </section>

        <section v-if="category === 'computer'">
            <h2>{{ t("This computer") }}</h2>
            <label class="toggle"><input type="checkbox" :checked="autostart" @change="toggleAutostart"> {{ t("Open Verba when I sign in to this computer") }}</label>
            <label class="toggle"><input v-model="devicePreferences.unreadOnIcon" type="checkbox"> {{ t("Show unread count on the app icon") }}</label>
            <label class="toggle"><input v-model="devicePreferences.ringWhenHidden" type="checkbox"> {{ t("Ring for calls even when Verba is hidden") }}</label>
            <p class="muted-text">{{ t("Closing the window keeps Verba in the tray. Quit from the tray menu.") }}</p>
            <AudioDevices />
        </section>
        <AboutVerba v-if="category === 'about'" />
        <LeaverChatsSetting v-if="category === 'leavers' && settings?.is_verba_admin" @saved="run(async () => undefined, $event)" @problem="problem = $event" />
        <LanguageSetting v-if="category === 'language'" @saved="run(async () => undefined, $event)" @problem="problem = $event" />
        <p v-if="!settings && category !== 'availability' && category !== 'computer' && category !== 'about' && category !== 'language' && category !== 'leavers' && !problem" class="muted-text">{{ t("Loading your settings…") }}</p>
        </div>
        <Transition name="toast"><p v-if="saved" class="saved" role="status"><span class="saved-mark"><Icon :icon="faCheck" /></span>{{ saved }}</p></Transition>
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

.categories button .verba-icon {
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

.categories button.active .verba-icon {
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
    display: flex;
    align-items: center;
    gap: 9px;
    margin: 0;
    padding: 8px 16px 8px 9px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 999px;
    background: var(--surface);
    color: var(--chat-text);
    font-size: 13px;
    line-height: 20px;
    box-shadow: var(--shadow-pop);
    pointer-events: none;
    z-index: 20;
}

.saved-mark {
    display: grid;
    place-items: center;
    flex: none;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    background: rgba(43, 172, 118, 0.16);
    color: #2bac76;
}

.saved-mark .verba-icon {
    width: 12px;
    height: 12px;
    stroke-width: 2.5;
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
    color: var(--chat-text);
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

.hint {
    margin: -4px 0 2px;
    font-size: 13px;
    color: var(--chat-muted);
}

.status-field {
    display: flex;
    align-items: center;
    gap: 4px;
    max-width: 520px;
    padding: 4px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 10px;
    background: var(--surface);
    transition: border-color 0.12s, box-shadow 0.12s;
}

.status-field:focus-within {
    border-color: var(--desk-accent);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--desk-accent) 18%, transparent);
}

.status-field input {
    flex: 1;
    min-width: 0;
    border: 0;
    background: transparent;
    padding: 6px 4px;
    outline: none;
    box-shadow: none;
}

.emoji-pick {
    width: 36px;
    height: 36px;
    flex: none;
    border: 0;
    border-radius: 8px;
    background: var(--surface-soft);
    font-size: 18px;
    transition: background 0.12s, transform 0.12s;
}

.emoji-pick:hover {
    background: var(--surface-hover);
    transform: scale(1.05);
}

.field-clear {
    width: 28px;
    height: 28px;
    flex: none;
    display: grid;
    place-items: center;
    border: 0;
    border-radius: 50%;
    background: transparent;
    color: var(--chat-muted);
}

.field-clear:hover {
    background: var(--surface-hover);
    color: var(--chat-text);
}

.setting-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 10px;
}

.setting-label {
    min-width: 80px;
    font-size: 13px;
    font-weight: 700;
    color: var(--chat-muted);
}

.setting-label.to {
    min-width: 0;
}

.presets {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
    gap: 6px;
    max-width: 640px;
}

.preset {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 12px;
    border: 1px solid var(--chat-line);
    border-radius: 10px;
    background: transparent;
    color: var(--chat-text);
    font-size: 14px;
    text-align: left;
    transition: background 0.12s, border-color 0.12s;
}

.preset:hover {
    background: var(--surface-soft);
    border-color: var(--chat-line-strong);
}

.preset-emoji {
    font-size: 18px;
}

.preset-when {
    margin-left: auto;
    font-size: 12px;
    color: var(--chat-faint);
}

.actions {
    display: flex;
    gap: 8px;
}

.state-line {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: -4px 0 2px;
    font-size: 13px;
    color: var(--chat-muted);
}

.state-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #2bac76;
}

.state-line.on {
    color: var(--chat-text);
}

.state-line.on .state-dot {
    background: #d98e04;
}

.select-wrap {
    position: relative;
    display: inline-flex;
    align-items: center;
}

.select-wrap select {
    appearance: none;
    min-width: 100px;
    height: 34px;
    padding: 0 30px 0 12px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    background: var(--surface);
    color: var(--chat-text);
    font-size: 14px;
    cursor: pointer;
}

.select-wrap select:focus {
    outline: none;
    border-color: var(--desk-accent);
}

.select-wrap .verba-icon {
    position: absolute;
    right: 10px;
    font-size: 10px;
    color: var(--chat-muted);
    pointer-events: none;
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
    min-height: 28px;
    font-size: 14px;
    cursor: pointer;
}

.toggle input {
    width: 16px;
    height: 16px;
    margin: 0;
    padding: 0;
    flex: none;
    accent-color: var(--desk-accent);
    cursor: pointer;
}
.zoom-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}

.zoom-row .button {
    min-width: 36px;
    justify-content: center;
}

.zoom-value {
    min-width: 52px;
    text-align: center;
    font-variant-numeric: tabular-nums;
}
</style>
