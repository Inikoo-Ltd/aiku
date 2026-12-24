<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from "vue"
import Icon from "../components/Icon.vue"
import { faCopy, faEye, faTrashAlt } from "../icons"
import { t } from "../i18n"
import { copyPrivately } from "./copy"
import type { Note } from "./store"

interface Block {
    key: number
    isCheck: boolean
    isDone: boolean
    text: string
}

const CHECK_LINE = /^- \[( |x)\] /

const props = defineProps<{ note: Note }>()
const emit = defineEmits<{ edited: [], remove: [] }>()

let nextKey = 0

function blocksOf(text: string) {
    const blocks: Block[] = []
    for (const line of text.split("\n")) {
        const check = CHECK_LINE.exec(line)
        const last = blocks[blocks.length - 1]
        if (check) {
            blocks.push({ key: nextKey++, isCheck: true, isDone: check[1] === "x", text: line.slice(check[0].length) })
        } else if (last && !last.isCheck) {
            last.text += `\n${line}`
        } else {
            blocks.push({ key: nextKey++, isCheck: false, isDone: false, text: line })
        }
    }
    return blocks
}

const blocks = ref(blocksOf(props.note.text))
const isShown = ref(!props.note.secret || (!props.note.title && !props.note.text))
const isCopied = ref(false)
const body = ref<HTMLElement | null>(null)
const isSecret = computed(() => props.note.secret)

function fit() {
    body.value?.querySelectorAll("textarea").forEach((area) => {
        area.style.height = "auto"
        area.style.height = `${area.scrollHeight}px`
    })
}

watch(isShown, () => void nextTick(fit))
onMounted(fit)

function changed() {
    props.note.text = blocks.value.map((block) => (block.isCheck ? `- [${block.isDone ? "x" : " "}] ${block.text}` : block.text)).join("\n")
    emit("edited")
    void nextTick(fit)
}

async function focus(block: Block, at: "start" | "end" = "end") {
    await nextTick()
    const field = body.value?.querySelector<HTMLInputElement | HTMLTextAreaElement>(`[data-block="${block.key}"]`)
    field?.focus()
    const position = at === "start" ? 0 : field?.value.length ?? 0
    field?.setSelectionRange(position, position)
}

function typedText(block: Block) {
    if (block.text.split("\n").some((line) => CHECK_LINE.test(line))) {
        const index = blocks.value.indexOf(block)
        const parts = blocksOf(block.text)
        blocks.value.splice(index, 1, ...parts)
        const last = parts.filter((part) => part.isCheck).pop()
        if (last) {
            void focus(last)
        }
    }
    changed()
}

function enter(block: Block, event: KeyboardEvent) {
    if (event.isComposing) {
        return
    }
    event.preventDefault()
    if (!block.text) {
        block.isCheck = false
        changed()
        void focus(block)
        return
    }
    const caret = (event.target as HTMLInputElement).selectionStart ?? block.text.length
    const next: Block = { key: nextKey++, isCheck: true, isDone: false, text: block.text.slice(caret) }
    block.text = block.text.slice(0, caret)
    blocks.value.splice(blocks.value.indexOf(block) + 1, 0, next)
    changed()
    void focus(next, "start")
}

function backspace(block: Block, event: KeyboardEvent) {
    if (block.text) {
        return
    }
    event.preventDefault()
    const index = blocks.value.indexOf(block)
    if (blocks.value.length === 1) {
        block.isCheck = false
        changed()
        void focus(block)
        return
    }
    blocks.value.splice(index, 1)
    changed()
    void focus(blocks.value[Math.max(0, index - 1)])
}

async function copy() {
    await copyPrivately(props.note.text)
    isCopied.value = true
    setTimeout(() => (isCopied.value = false), 2000)
}

function toggledSecret() {
    isShown.value = true
    emit("edited")
}
</script>

<template>
    <div class="editor">
        <input v-model="note.title" class="title" :placeholder="t('Title')" :aria-label="t('Title')" autocomplete="off" @input="emit('edited')">
        <div class="tools">
            <label class="secret">
                <input v-model="note.secret" type="checkbox" role="switch" @change="toggledSecret">
                <span>{{ t("Secret") }}</span>
            </label>
            <button v-if="isSecret && !isShown" type="button" class="button" @click="isShown = true"><Icon :icon="faEye" /> {{ t("Show") }}</button>
            <button v-if="isSecret" type="button" class="button" @click="copy"><Icon :icon="faCopy" /> {{ isCopied ? t("Copied") : t("Copy") }}</button>
            <button type="button" class="button danger remove" @click="emit('remove')"><Icon :icon="faTrashAlt" /> {{ t("Delete") }}</button>
        </div>
        <div v-if="!isSecret || isShown" ref="body" class="body">
            <template v-for="block in blocks" :key="block.key">
                <div v-if="block.isCheck" class="check" :class="{ done: block.isDone }">
                    <input v-model="block.isDone" type="checkbox" @change="changed">
                    <input v-model="block.text" :data-block="block.key" class="line" autocomplete="off" :spellcheck="!isSecret" @input="changed" @keydown.enter="enter(block, $event)" @keydown.backspace="backspace(block, $event)">
                </div>
                <textarea v-else v-model="block.text" :data-block="block.key" rows="1" :spellcheck="!isSecret" :aria-label="t('Note')" @input="typedText(block)" />
            </template>
        </div>
    </div>
</template>

<style scoped>
.editor {
    display: flex;
    flex-direction: column;
    gap: 10px;
    min-height: 0;
    flex: 1;
}

.editor input:not([type="checkbox"]),
.editor textarea {
    border: 0;
    outline: none;
    background: transparent;
    color: var(--chat-text);
    font: inherit;
    padding: 0;
    user-select: text;
}

.editor input.title {
    font-size: 20px;
    font-weight: 900;
}

.tools {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}

.secret {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}

.remove {
    margin-left: auto;
}

.body {
    flex: 1;
    min-height: 0;
    overflow: auto;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.body textarea {
    flex: none;
    resize: none;
    overflow: hidden;
    line-height: 1.46;
}

.body textarea:last-child {
    flex: 1 0 auto;
}

.check {
    display: flex;
    align-items: center;
    gap: 8px;
}

.check .line {
    flex: 1;
    min-width: 0;
}

.check.done .line {
    text-decoration: line-through;
    color: var(--chat-muted);
}
</style>
