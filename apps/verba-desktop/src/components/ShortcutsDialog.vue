<script setup lang="ts">
import { faTimes } from "../icons"
import Icon from "./Icon.vue"

const emit = defineEmits<{ close: [] }>()

interface Shortcut {
    what: string
    keys: string[][]
}

const GROUPS: { title: string, shortcuts: Shortcut[] }[] = [
    {
        title: "Find and move around",
        shortcuts: [
            { what: "Search Verba", keys: [["Ctrl", "J"]] },
            { what: "Search in this chat", keys: [["Ctrl", "F"]] },
            { what: "Previous or next chat", keys: [["Alt", "↑"], ["Alt", "↓"]] },
            { what: "Back or forward", keys: [["Alt", "←"], ["Alt", "→"]] },
        ],
    },
    {
        title: "Messages",
        shortcuts: [
            { what: "Send", keys: [["Enter"]] },
            { what: "New line in a message", keys: [["Shift", "Enter"]] },
            { what: "Polish and send", keys: [["Ctrl", "Enter"]] },
            { what: "Mark this chat read", keys: [["Esc"]] },
            { what: "Mark everything read", keys: [["Shift", "Esc"]] },
        ],
    },
    {
        title: "Verba",
        shortcuts: [
            { what: "Show Verba from anywhere", keys: [["Ctrl", "Shift", "V"]] },
            { what: "Keyboard shortcuts", keys: [["Ctrl", "/"]] },
        ],
    },
]
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog shortcuts" role="dialog" aria-label="Keyboard shortcuts" tabindex="-1">
            <header class="head">
                <div>
                    <h2>Keyboard shortcuts</h2>
                    <p class="hint">Get around Verba without the mouse.</p>
                </div>
                <button type="button" class="icon-button" aria-label="Close" @click="emit('close')"><Icon :icon="faTimes" /></button>
            </header>

            <section v-for="group in GROUPS" :key="group.title" class="group">
                <h3>{{ group.title }}</h3>
                <ul>
                    <li v-for="shortcut in group.shortcuts" :key="shortcut.what">
                        <span class="what">{{ shortcut.what }}</span>
                        <span class="keys">
                            <template v-for="(combo, comboIndex) in shortcut.keys" :key="comboIndex">
                                <span v-if="comboIndex > 0" class="or">or</span>
                                <span class="combo">
                                    <template v-for="(key, keyIndex) in combo" :key="key">
                                        <span v-if="keyIndex > 0" class="plus">+</span>
                                        <kbd>{{ key }}</kbd>
                                    </template>
                                </span>
                            </template>
                        </span>
                    </li>
                </ul>
            </section>
        </section>
    </div>
</template>

<style scoped>
.shortcuts {
    width: min(540px, 92vw);
    padding: 24px 26px 22px;
    gap: 20px;
}

.head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
}

.hint {
    margin: 4px 0 0;
    font-size: 13px;
    color: var(--chat-muted);
}

.group h3 {
    margin: 0 0 6px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--chat-muted);
}

.group ul {
    list-style: none;
    margin: 0;
    padding: 0;
    border: 1px solid var(--chat-line);
    border-radius: 10px;
    overflow: hidden;
}

.group li {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    min-height: 42px;
    padding: 6px 14px;
    font-size: 14px;
    transition: background 0.12s;
}

.group li + li {
    border-top: 1px solid var(--chat-line-soft);
}

.group li:hover {
    background: var(--chat-hover);
}

.keys {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    flex: none;
}

.combo {
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.plus,
.or {
    font-size: 11px;
    color: var(--chat-faint);
}

kbd {
    min-width: 24px;
    height: 24px;
    display: inline-grid;
    place-items: center;
    padding: 0 7px;
    border: 1px solid var(--chat-line-strong);
    border-bottom-width: 2px;
    border-radius: 6px;
    background: var(--surface-soft);
    color: var(--chat-text);
    font-family: inherit;
    font-size: 12px;
    font-weight: 700;
    line-height: 1;
}
</style>
