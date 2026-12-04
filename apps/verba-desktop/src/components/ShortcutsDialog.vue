<script setup lang="ts">
import { faTimes } from "../icons"
import Icon from "./Icon.vue"

const emit = defineEmits<{ close: [] }>()

const shortcuts: [string, string][] = [
    ["Jump to a channel or person", "Ctrl+J"],
    ["Search in this chat", "Ctrl+F"],
    ["Previous or next chat", "Alt+↑ / Alt+↓"],
    ["Mark this chat read", "Esc"],
    ["Mark all as read", "Shift+Esc"],
    ["Polish & send", "Ctrl+Enter"],
    ["New line in a message", "Shift+Enter"],
    ["Show Verba from anywhere", "Ctrl+Shift+V"],
    ["Keyboard shortcuts", "Ctrl+/"],
]
</script>

<template>
    <div class="backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog" role="dialog" aria-label="Keyboard shortcuts" tabindex="-1">
            <header>
                <h2>Keyboard shortcuts</h2>
                <button type="button" class="close" aria-label="Close" @click="emit('close')"><Icon :icon="faTimes" /></button>
            </header>
            <dl>
                <template v-for="[what, keys] in shortcuts" :key="what">
                    <dt>{{ what }}</dt>
                    <dd><kbd>{{ keys }}</kbd></dd>
                </template>
            </dl>
        </section>
    </div>
</template>

<style scoped>
.backdrop {
    position: fixed;
    inset: 0;
    background: rgba(20, 10, 30, 0.35);
    display: grid;
    place-items: center;
    z-index: 50;
}

.dialog {
    width: min(440px, 90vw);
    background: var(--surface);
    border-radius: 12px;
    padding: 18px 20px;
    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.25);
}

header {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

h2 {
    margin: 0;
    font-size: 17px;
    font-weight: 900;
}

.close {
    border: 0;
    background: transparent;
    color: var(--chat-muted);
    width: 28px;
    height: 28px;
    border-radius: 6px;
}

dl {
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 8px 16px;
    margin: 14px 0 0;
    font-size: 14px;
}

dt,
dd {
    margin: 0;
}

kbd {
    border: 1px solid var(--chat-line-strong);
    border-bottom-width: 2px;
    border-radius: 5px;
    padding: 0 7px;
    font-family: inherit;
    font-size: 13px;
}
</style>
