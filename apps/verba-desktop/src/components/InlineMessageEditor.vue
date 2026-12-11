<script setup lang="ts">
import { nextTick, onMounted, ref } from "vue"
import { t } from "../i18n"
import { faBold, faBracketsCurly, faCode, faItalic, faListOl, faListUl, faQuoteRight, faStrikethrough } from "../icons"
import Icon from "./Icon.vue"

const props = defineProps<{ text: string, isSaving?: boolean, problem?: string | null }>()
const emit = defineEmits<{ save: [text: string], cancel: [] }>()

const draft = ref(props.text)
const field = ref<HTMLTextAreaElement | null>(null)

function fit() {
    const element = field.value
    if (element) {
        element.style.height = "auto"
        element.style.height = `${Math.min(element.scrollHeight, 360)}px`
    }
}

onMounted(async () => {
    await nextTick()
    fit()
    field.value?.focus()
    field.value?.setSelectionRange(draft.value.length, draft.value.length)
})

function keepCaret(start: number, end: number) {
    void nextTick(() => {
        fit()
        field.value?.focus()
        field.value?.setSelectionRange(start, end)
    })
}

function wrap(before: string, after = before) {
    const element = field.value
    const start = element?.selectionStart ?? draft.value.length
    const end = element?.selectionEnd ?? draft.value.length
    const selected = draft.value.slice(start, end)
    draft.value = draft.value.slice(0, start) + before + selected + after + draft.value.slice(end)
    keepCaret(start + before.length, start + before.length + selected.length)
}

function list(isNumbered: boolean) {
    const element = field.value
    const selectionStart = element?.selectionStart ?? draft.value.length
    const selectionEnd = element?.selectionEnd ?? draft.value.length
    const start = draft.value.lastIndexOf("\n", selectionStart - 1) + 1
    const nextBreak = draft.value.indexOf("\n", selectionEnd)
    const end = nextBreak === -1 ? draft.value.length : nextBreak
    const lines = draft.value.slice(start, end).split("\n").map((line, index) => `${isNumbered ? `${index + 1}.` : "•"} ${line.replace(/^(\d+\.|•|-)\s+/, "")}`).join("\n")
    draft.value = draft.value.slice(0, start) + lines + draft.value.slice(end)
    keepCaret(start + lines.length, start + lines.length)
}

function quote() {
    const start = draft.value.lastIndexOf("\n", (field.value?.selectionStart ?? 0) - 1) + 1
    draft.value = `${draft.value.slice(0, start)}> ${draft.value.slice(start)}`
    keepCaret(start + 2, start + 2)
}

function save() {
    if (!props.isSaving && draft.value.trim()) {
        emit("save", draft.value.trim())
    }
}

function onKey(event: KeyboardEvent) {
    if (event.key === "Escape") {
        event.preventDefault()
        emit("cancel")
    } else if (event.key === "Enter" && !event.shiftKey && !event.ctrlKey && !event.isComposing) {
        event.preventDefault()
        save()
    } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "b") {
        event.preventDefault()
        wrap("*")
    } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "i") {
        event.preventDefault()
        wrap("_")
    }
}
</script>

<template>
    <div class="inline-editor" @click.stop>
        <div class="box">
            <div class="format-bar" role="toolbar" :aria-label="t('Formatting')">
                <button type="button" class="tool" :title="t('Bold (Ctrl+B)')" :aria-label="t('Bold')" @mousedown.prevent @click="wrap('*')"><Icon :icon="faBold" /></button>
                <button type="button" class="tool" :title="t('Italic (Ctrl+I)')" :aria-label="t('Italic')" @mousedown.prevent @click="wrap('_')"><Icon :icon="faItalic" /></button>
                <button type="button" class="tool" :title="t('Strikethrough (Ctrl+Shift+X)')" :aria-label="t('Strikethrough')" @mousedown.prevent @click="wrap('~')"><Icon :icon="faStrikethrough" /></button>
                <span class="divider" aria-hidden="true" />
                <button type="button" class="tool" :title="t('Numbered list')" :aria-label="t('Numbered list')" @mousedown.prevent @click="list(true)"><Icon :icon="faListOl" /></button>
                <button type="button" class="tool" :title="t('Bulleted list')" :aria-label="t('Bulleted list')" @mousedown.prevent @click="list(false)"><Icon :icon="faListUl" /></button>
                <span class="divider" aria-hidden="true" />
                <button type="button" class="tool" :title="t('Quote')" :aria-label="t('Quote')" @mousedown.prevent @click="quote"><Icon :icon="faQuoteRight" /></button>
                <button type="button" class="tool" :title="t('Code')" :aria-label="t('Code')" @mousedown.prevent @click="wrap('`')"><Icon :icon="faCode" /></button>
                <button type="button" class="tool" :title="t('Code block')" :aria-label="t('Code block')" @mousedown.prevent @click="wrap('```\n', '\n```')"><Icon :icon="faBracketsCurly" /></button>
            </div>
            <textarea ref="field" v-model="draft" rows="1" maxlength="5000" :aria-label="t('Edit message')" @input="fit" @keydown="onKey" />
            <div class="footer">
                <span class="hint">{{ t("Enter saves, Shift+Enter adds a new line, Esc cancels") }}</span>
                <button type="button" class="button" :disabled="isSaving" @click="emit('cancel')">{{ t("Cancel") }}</button>
                <button type="button" class="button primary" :disabled="isSaving || !draft.trim()" @click="save">{{ t("Save") }}</button>
            </div>
        </div>
        <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
    </div>
</template>

<style scoped>
.inline-editor {
    margin: 4px 0 2px;
    width: 100%;
}

.box {
    background: var(--surface);
    border: 1px solid var(--chat-line-strong);
    border-radius: 12px;
    box-shadow: 0 1px 2px rgba(17, 12, 34, 0.04);
}

.box:focus-within {
    border-color: var(--chat-faint);
    box-shadow: 0 1px 2px rgba(17, 12, 34, 0.04), 0 0 0 3px color-mix(in srgb, var(--chat-faint) 14%, transparent);
}

.format-bar {
    display: flex;
    align-items: center;
    gap: 2px;
    padding: 6px 8px 0;
}

.tool {
    width: 28px;
    height: 28px;
    display: inline-grid;
    place-items: center;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--chat-muted);
    cursor: pointer;
}

.tool:hover {
    background: var(--surface-hover);
    color: var(--chat-text);
}

.divider {
    width: 1px;
    height: 16px;
    margin: 0 4px;
    background: var(--chat-line-strong);
}

textarea {
    display: block;
    width: 100%;
    box-sizing: border-box;
    border: 0;
    outline: none;
    resize: none;
    background: transparent;
    padding: 8px 14px 4px;
    min-height: 40px;
    color: var(--chat-text);
    font: inherit;
    font-size: 15px;
    line-height: 1.45;
}

.footer {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 6px 10px 10px 14px;
}

.hint {
    flex: 1;
    min-width: 0;
    font-size: 11px;
    color: var(--chat-faint);
}

.problem {
    margin: 4px 0 0;
    font-size: 12px;
    color: #c0392b;
}
</style>
