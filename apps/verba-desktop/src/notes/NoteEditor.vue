<script setup lang="ts">
import { nextTick, onMounted, ref } from "vue"
import Icon from "../components/Icon.vue"
import { faCopy, faLock, faLockOpen, faTrashAlt } from "../icons"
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

const props = defineProps<{ note: Note, isHidden: boolean, isNew: boolean }>()
const emit = defineEmits<{ edited: [], move: [], remove: [] }>()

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
const isCopied = ref(false)
const body = ref<HTMLElement | null>(null)
const title = ref<HTMLInputElement | null>(null)

function fit() {
    body.value?.querySelectorAll("textarea").forEach((area) => {
        area.style.height = "auto"
        area.style.height = `${area.scrollHeight}px`
    })
}

onMounted(() => {
    fit()
    if (props.isNew) {
        props.note.text ? void focus(blocks.value[0]) : title.value?.focus()
    }
})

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
</script>

<template>
    <div class="editor">
        <input ref="title" v-model="note.title" class="title" :placeholder="t('Title')" :aria-label="t('Title')" autocomplete="off" :spellcheck="!isHidden" @input="emit('edited')">
        <div class="tools">
            <button v-if="isHidden" type="button" class="button" @click="copy"><Icon :icon="faCopy" /> {{ isCopied ? t("Copied") : t("Copy") }}</button>
            <button v-if="!isNew" type="button" class="button" @click="emit('move')"><Icon :icon="isHidden ? faLockOpen : faLock" /> {{ isHidden ? t("Unhide") : t("Hide") }}</button>
            <button type="button" class="button danger remove" @click="emit('remove')"><Icon :icon="faTrashAlt" /> {{ t("Delete") }}</button>
        </div>
        <div ref="body" class="body">
            <template v-for="block in blocks" :key="block.key">
                <div v-if="block.isCheck" class="check" :class="{ done: block.isDone }">
                    <input v-model="block.isDone" type="checkbox" @change="changed">
                    <input v-model="block.text" :data-block="block.key" class="line" autocomplete="off" :spellcheck="!isHidden" @input="changed" @keydown.enter="enter(block, $event)" @keydown.backspace="backspace(block, $event)">
                </div>
                <textarea v-else v-model="block.text" :data-block="block.key" rows="1" :spellcheck="!isHidden" :aria-label="t('Note')" @input="typedText(block)" />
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
