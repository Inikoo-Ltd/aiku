<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from "vue"
import { t } from "../i18n"
import type { IconName } from "../icons"
import { colourChoice, setColourMode, type ColourChoice } from "../theme/colourMode"
import AppIcon from "./AppIcon.vue"

const choices: Array<{ value: ColourChoice, icon: IconName, name: () => string }> = [
    { value: "system", icon: "device", name: () => t("Same as my device") },
    { value: "light", icon: "sun", name: () => t("Light") },
    { value: "dark", icon: "moon", name: () => t("Dark") },
]

const isOpen = ref(false)
const root = ref<HTMLElement>()
const toggle = ref<HTMLButtonElement>()
const current = computed(() => choices.find((choice) => choice.value === colourChoice.value) ?? choices[0])

function choose(value: ColourChoice) {
    setColourMode(value)
    isOpen.value = false
    toggle.value?.focus()
}

function closeFromOutside(event: PointerEvent) {
    if (!root.value?.contains(event.target as Node)) {
        isOpen.value = false
    }
}

function closeWithEscape() {
    if (isOpen.value) {
        isOpen.value = false
        toggle.value?.focus()
    }
}

onMounted(() => document.addEventListener("pointerdown", closeFromOutside))
onBeforeUnmount(() => document.removeEventListener("pointerdown", closeFromOutside))
</script>

<template>
    <div ref="root" class="theme" @keydown.esc="closeWithEscape">
        <div v-if="isOpen" class="menu" role="menu" :aria-label="t('Theme')">
            <button v-for="choice in choices" :key="choice.value" type="button" role="menuitemradio" :aria-checked="choice.value === colourChoice" @click="choose(choice.value)">
                <AppIcon :name="choice.icon" />
                <span class="label">{{ choice.name() }}</span>
                <AppIcon v-if="choice.value === colourChoice" name="tick" class="tick" />
            </button>
        </div>
        <button ref="toggle" type="button" class="nav-item" aria-haspopup="menu" :aria-expanded="isOpen" :aria-label="`${t('Theme')}: ${current.name()}`" :title="`${t('Theme')}: ${current.name()}`" @click="isOpen = !isOpen">
            <AppIcon :name="current.icon" />
            <span class="nav-label">{{ t("Theme") }}</span>
            <AppIcon name="chevronUp" class="nav-extra chevron" />
        </button>
    </div>
</template>

<style scoped>
.theme {
    position: relative;
}

.chevron {
    font-size: 16px;
}

.menu {
    position: absolute;
    left: 0;
    bottom: calc(100% + 6px);
    z-index: 10;
    width: max-content;
    min-width: 200px;
    padding: 6px;
    border: 1px solid var(--line-strong);
    border-radius: 10px;
    background: var(--bg);
    color: var(--text);
    box-shadow: var(--shadow-pop);
}

.menu button {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    min-height: 40px;
    padding: 8px 10px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    text-align: left;
}

.menu button:hover {
    background: var(--soft);
}

.menu button[aria-checked="true"] {
    font-weight: 700;
    color: var(--accent-text);
}

.menu .icon {
    font-size: 20px;
}

.menu .tick {
    font-size: 17px;
}

.label {
    flex: 1;
}
</style>
