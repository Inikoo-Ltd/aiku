<script setup lang="ts">
import { onMounted, ref } from "vue"
import { t } from "../i18n"
import { faBold, faBracketsCurly, faCode, faItalic, faListOl, faListUl, faQuoteRight, faStrikethrough } from "../icons"
import Icon from "./Icon.vue"
import RichMessageBox, { type BoxFormat } from "./RichMessageBox.vue"
import { activeConversation, allDesks, personName, verba } from "../state/verba"

const props = withDefaults(defineProps<{ text: string, mode?: "verba" | "slack", people?: { id: string, label: string, user_id?: number | null }[], isSaving?: boolean, problem?: string | null }>(), { mode: "verba" })
const emit = defineEmits<{ save: [text: string], cancel: [] }>()

const draft = ref(props.text)
const box = ref<InstanceType<typeof RichMessageBox> | null>(null)

onMounted(() => box.value?.focus())

function format(kind: BoxFormat) {
    box.value?.toggle(kind)
}

function labelOf(id: string): string {
    if (id.startsWith("!")) {
        return id.slice(1)
    }
    if (id.startsWith("#")) {
        return allDesks.value.find((desk) => desk.slack_id === id.slice(1))?.name ?? id.slice(1)
    }
    if (props.mode !== "verba") {
        const mentioned = props.people?.find((candidate) => candidate.id === id)
        return mentioned ? personName(mentioned.user_id, mentioned.label) : id
    }
    const userId = Number(id)
    const person = activeConversation.value?.participants.find((participant) => participant.id === userId) ?? verba.coworkers.find((coworker) => coworker.id === userId)
    return person?.handle ?? person?.name ?? id
}

function save() {
    if (!props.isSaving && draft.value.trim()) {
        emit("save", draft.value.trim())
    }
}

function onKey(event: KeyboardEvent): boolean {
    if (event.isComposing) {
        return false
    }
    if (event.key === "Escape") {
        emit("cancel")
        return true
    }
    if (event.key === "Enter" && !event.shiftKey && !event.ctrlKey && !event.metaKey && !box.value?.isInStructure()) {
        save()
        return true
    }
    return false
}
</script>

<template>
    <div class="inline-editor" @click.stop>
        <div class="box">
            <div class="format-bar" role="toolbar" :aria-label="t('Formatting')">
                <button type="button" class="tool" :title="t('Bold (Ctrl+B)')" :aria-label="t('Bold')" @mousedown.prevent @click="format('bold')"><Icon :icon="faBold" /></button>
                <button type="button" class="tool" :title="t('Italic (Ctrl+I)')" :aria-label="t('Italic')" @mousedown.prevent @click="format('italic')"><Icon :icon="faItalic" /></button>
                <button type="button" class="tool" :title="t('Strikethrough (Ctrl+Shift+X)')" :aria-label="t('Strikethrough')" @mousedown.prevent @click="format('strike')"><Icon :icon="faStrikethrough" /></button>
                <span class="divider" aria-hidden="true" />
                <button type="button" class="tool" :title="t('Numbered list')" :aria-label="t('Numbered list')" @mousedown.prevent @click="format('orderedList')"><Icon :icon="faListOl" /></button>
                <button type="button" class="tool" :title="t('Bulleted list')" :aria-label="t('Bulleted list')" @mousedown.prevent @click="format('bulletList')"><Icon :icon="faListUl" /></button>
                <span class="divider" aria-hidden="true" />
                <button type="button" class="tool" :title="t('Quote')" :aria-label="t('Quote')" @mousedown.prevent @click="format('blockquote')"><Icon :icon="faQuoteRight" /></button>
                <button type="button" class="tool" :title="t('Code')" :aria-label="t('Code')" @mousedown.prevent @click="format('code')"><Icon :icon="faCode" /></button>
                <button type="button" class="tool" :title="t('Code block')" :aria-label="t('Code block')" @mousedown.prevent @click="format('codeBlock')"><Icon :icon="faBracketsCurly" /></button>
            </div>
            <RichMessageBox ref="box" v-model="draft" :placeholder="t('Edit message')" :mode="mode" :label-of="labelOf" :on-key="onKey" />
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

.rich-box {
    display: block;
    width: 100%;
    font-size: 15px;
    line-height: 1.45;
}

.rich-box :deep(.ProseMirror) {
    padding: 8px 14px 4px;
    min-height: 40px;
    max-height: 360px;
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
