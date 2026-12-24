<script setup lang="ts">
import { EditorContent, useEditor } from "@tiptap/vue-3"
import { Extension } from "@tiptap/core"
import StarterKit from "@tiptap/starter-kit"
import Link from "@tiptap/extension-link"
import Mention from "@tiptap/extension-mention"
import { Placeholder } from "@tiptap/extensions"
import { onBeforeUnmount, watch } from "vue"
import { withLineBreaks } from "../state/messageText"
import { boxTextToDoc, deskDocToSlackText, verbaTextToBox, type MentionMode } from "../state/verbaMarkup"

export type BoxFormat = "bold" | "italic" | "strike" | "code" | "codeBlock" | "blockquote" | "bulletList" | "orderedList"

const props = defineProps<{
    modelValue: string
    placeholder: string
    mode: "verba" | "slack"
    labelOf: (id: string) => string
    onKey: (event: KeyboardEvent) => boolean
}>()
const emit = defineEmits<{ "update:modelValue": [value: string], input: [], paste: [event: ClipboardEvent] }>()

const CHIP = /\uE000([@#!][^\uE000]*)\uE000/g
const isVerba = () => props.mode === "verba"
const mentionMode = (): MentionMode => (isVerba() ? "verba" : true)

function docOf(text: string) {
    const box = isVerba() ? verbaTextToBox(text) : text
    const tokens = [...box.matchAll(CHIP)].map((match) => match[1])
    const people = tokens
        .filter((token) => !token.startsWith("#"))
        .map((token) => {
            const id = token.startsWith("!") ? token : token.slice(1)
            return { id, label: props.labelOf(id) }
        })
    const channels = tokens.filter((token) => token.startsWith("#")).map((token) => ({ id: token.slice(1), label: props.labelOf(token) }))
    return { type: "doc", content: boxTextToDoc(box, people, channels, true, isVerba()) }
}

const BoxKeys = Extension.create({
    name: "boxKeys",
    priority: 1000,
    addKeyboardShortcuts() {
        const newLine = () => (this.editor.isActive("codeBlock") || this.editor.isActive("listItem") ? false : this.editor.commands.splitBlock())
        return {
            "Mod-Enter": newLine,
            "Shift-Enter": newLine,
            "Mod-Shift-x": () => this.editor.commands.toggleStrike(),
            "Mod-Shift-c": () => this.editor.commands.toggleCode(),
            "Mod-Alt-Shift-c": () => this.editor.commands.toggleCodeBlock(),
            "Mod-Shift-9": () => this.editor.commands.toggleBlockquote(),
        }
    },
})

let lastEmitted = props.modelValue

const editor = useEditor({
    content: props.modelValue ? docOf(props.modelValue) : undefined,
    extensions: [
        StarterKit.configure({ heading: false, horizontalRule: false, link: false, underline: false, trailingNode: false }),
        Link.configure({ autolink: true, openOnClick: false, HTMLAttributes: { class: "box-link", target: null, rel: null } }),
        Placeholder.configure({ placeholder: () => props.placeholder }),
        Mention.configure({
            HTMLAttributes: { class: "box-mention" },
            renderText: ({ node }) => `${node.attrs.mentionSuggestionChar === "#" ? "#" : "@"}${node.attrs.label ?? node.attrs.id}`,
            renderHTML: ({ options, node }) => ["span", { ...options.HTMLAttributes, "data-type": "mention" }, `${node.attrs.mentionSuggestionChar === "#" ? "#" : "@"}${node.attrs.label ?? node.attrs.id}`],
            suggestion: { char: "\uE001" },
        }),
        BoxKeys,
    ],
    editorProps: {
        attributes: { "aria-label": props.placeholder, "aria-multiline": "true", role: "textbox" },
        handleKeyDown: (_view, event) => props.onKey(event),
        transformPastedHTML: (html) => {
            const pasted = new DOMParser().parseFromString(html, "text/html").body
            withLineBreaks(pasted, (text) => /white-space(-collapse)?\s*:\s*(pre|break-spaces|preserve)/i.test(text.parentElement?.closest("[style*='white-space']")?.getAttribute("style") ?? ""))
            return pasted.innerHTML
        },
        handlePaste: (_view, event) => {
            if (!event.clipboardData?.files.length) {
                return false
            }
            emit("paste", event)
            return true
        },
    },
    onUpdate: ({ editor: current }) => {
        lastEmitted = deskDocToSlackText(current.getJSON() as never, mentionMode(), isVerba())
        emit("update:modelValue", lastEmitted)
        emit("input")
    },
    onSelectionUpdate: () => emit("input"),
})

watch(() => props.modelValue, (value) => {
    if (!editor.value || value === lastEmitted) {
        return
    }
    lastEmitted = value
    editor.value.commands.setContent(value ? docOf(value) : "", { emitUpdate: false })
})

onBeforeUnmount(() => editor.value?.destroy())

function textBeforeCaret(): string {
    const selection = editor.value?.state.selection
    if (!selection) {
        return ""
    }
    return selection.$from.parent.textBetween(0, selection.$from.parentOffset, undefined, "\uFFFC")
}

function replaceBeforeCaret(length: number, text: string) {
    const current = editor.value
    if (!current) {
        return
    }
    const from = current.state.selection.from
    current.chain().focus().deleteRange({ from: Math.max(0, from - length), to: from }).insertContent(text).run()
}

function replaceBeforeCaretWithMention(length: number, id: string, label: string, char: "@" | "#" = "@") {
    const current = editor.value
    if (!current) {
        return
    }
    const from = current.state.selection.from
    current.chain().focus().deleteRange({ from: Math.max(0, from - length), to: from }).insertContent([
        { type: "mention", attrs: { id, label, mentionSuggestionChar: char } },
        { type: "text", text: " " },
    ]).run()
}

function insertText(text: string) {
    editor.value?.chain().focus().insertContent(text).run()
}

function toggle(format: BoxFormat) {
    const current = editor.value
    if (!current) {
        return
    }
    const chain = current.chain().focus()
    const commands: Record<BoxFormat, () => typeof chain> = {
        bold: () => chain.toggleBold(),
        italic: () => chain.toggleItalic(),
        strike: () => chain.toggleStrike(),
        code: () => chain.toggleCode(),
        codeBlock: () => chain.toggleCodeBlock(),
        blockquote: () => chain.toggleBlockquote(),
        bulletList: () => chain.toggleBulletList(),
        orderedList: () => chain.toggleOrderedList(),
    }
    commands[format]().run()
}

function selection(): { from: number, to: number, text: string } {
    const current = editor.value
    if (!current) {
        return { from: 0, to: 0, text: "" }
    }
    const { from, to } = current.state.selection
    return { from, to, text: current.state.doc.textBetween(from, to, " ") }
}

function linkRange(from: number, to: number, label: string, href: string) {
    editor.value?.chain().focus().insertContentAt({ from, to }, { type: "text", text: label, marks: [{ type: "link", attrs: { href } }] }).insertContent(" ").run()
}

const isInStructure = () => !!editor.value && (editor.value.isActive("codeBlock") || editor.value.isActive("listItem"))
const isActive = (format: BoxFormat) => !!editor.value?.isActive(format)

function focus() {
    editor.value?.view.focus()
    editor.value?.commands.focus()
}

defineExpose({ focus, selection, linkRange, textBeforeCaret, replaceBeforeCaret, replaceBeforeCaretWithMention, insertText, toggle, isInStructure, isActive })
</script>

<template>
    <EditorContent :editor="editor" class="rich-box" />
</template>

<style scoped>
.rich-box :deep(.ProseMirror) {
    min-height: 40px;
    max-height: 40vh;
    overflow-y: auto;
    padding: 10px 12px;
    outline: none;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    font: inherit;
    color: var(--chat-text);
}

.rich-box :deep(.ProseMirror p) {
    margin: 0;
}

.rich-box :deep(.ProseMirror p.is-editor-empty:first-child::before) {
    content: attr(data-placeholder);
    float: left;
    height: 0;
    color: var(--chat-muted);
    pointer-events: none;
}

.rich-box :deep(.ProseMirror ul),
.rich-box :deep(.ProseMirror ol) {
    margin: 2px 0;
    padding-left: 22px;
}

.rich-box :deep(.ProseMirror blockquote) {
    margin: 2px 0;
    padding-left: 10px;
    border-left: 3px solid var(--chat-line-strong);
    color: var(--chat-muted);
}

.rich-box :deep(.ProseMirror code) {
    padding: 0 4px;
    border-radius: 4px;
    background: var(--surface-soft);
    font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
    font-size: 0.9em;
}

.rich-box :deep(.ProseMirror pre) {
    margin: 4px 0;
    padding: 8px 10px;
    border-radius: 6px;
    background: var(--surface-soft);
    white-space: pre-wrap;
}

.rich-box :deep(.ProseMirror pre code) {
    padding: 0;
    background: none;
}

.rich-box :deep(.box-mention) {
    padding: 0 3px;
    border-radius: 4px;
    background: color-mix(in srgb, var(--desk-accent) 14%, transparent);
    color: var(--desk-accent);
    font-weight: 600;
}

.rich-box :deep(.box-link) {
    color: var(--desk-accent);
    text-decoration: underline;
}
</style>
