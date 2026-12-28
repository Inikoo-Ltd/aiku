<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 24 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from "vue"
import { EditorContent, useEditor } from "@tiptap/vue-3"
import { Extension } from "@tiptap/core"
import StarterKit from "@tiptap/starter-kit"
import Link from "@tiptap/extension-link"
import Mention from "@tiptap/extension-mention"
import { Placeholder } from "@tiptap/extensions"
import { PluginKey } from "@tiptap/pm/state"
import Popover from "primevue/popover"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faAt, faBracketsCurly, faCode, faPaperPlane, faPlus, faQuoteRight, faSmile } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ctrans } from "@/Composables/useTrans"
import ChatFormattingToolbar from "@/Components/Chat/ChatFormattingToolbar.vue"
import TicketUserAvatar from "@/Components/Tickets/TicketUserAvatar.vue"
import { DESK_EMOJI_NAMES } from "@/Components/Messaging/deskEmojiNames"
import { boxTextToDoc, deskDocToSlackText, verbaTextToBox } from "@/Components/Messaging/deskMarkup"
import EmojiPicker from "@/Components/Messaging/EmojiPicker.vue"
import { loadCustomEmoji, pickableCustomEmoji } from "@/Composables/useCustomEmoji"
import { useIsVerbaPhone } from "@/Composables/useVerbaPhone"
import VoiceRecorder from "@/Components/Messaging/VoiceRecorder.vue"

library.add(faAt, faBracketsCurly, faCode, faPaperPlane, faPlus, faQuoteRight, faSmile)

export interface DeskPerson {
    id: string
    label: string
    avatar?: { original?: string | null } | null
    outside?: boolean
}

type Suggestion = { kind: "@" | "#"; person: DeskPerson } | { kind: ":"; name: string; unicode: string; url?: string }

const props = withDefaults(defineProps<{
    modelValue?: string
    placeholder?: string
    disabled?: boolean
    sending?: boolean
    people?: DeskPerson[]
    channels?: DeskPerson[]
    mentionTokens?: boolean
    verbaTokens?: boolean
    styledContent?: boolean
    labelledLinks?: boolean
    canSend?: boolean
    canEditLast?: boolean
    attachLabel?: string
    attachDisabled?: boolean
    voice?: boolean
    voiceDisabledReason?: string | null
    /** A Slack conversation: only Slack's own custom emoji, as Slack shows Verba-made ones as text. */
    slackOnly?: boolean
}>(), { modelValue: "", people: () => [], channels: () => [] })

const emit = defineEmits<{
    (e: "update:modelValue", value: string): void
    (e: "submit", text: string): void
    (e: "editLast"): void
    (e: "attach"): void
    (e: "paste", event: ClipboardEvent): void
    (e: "voice", file: File, durationSeconds: number): void
}>()

const isNarrow = typeof window !== "undefined" && window.matchMedia("(max-width: 640px)").matches

const isVerbaPhone = useIsVerbaPhone()
const root = ref<HTMLElement | null>(null)
const isFocused = ref(false)
const isFormatting = ref(false)
const isEmojiOpen = ref(false)
const isCompact = computed(() => isVerbaPhone.value && !isFocused.value && !isFormatting.value && !isEmojiOpen.value && !props.modelValue.trim() && !props.canSend)
const onFocusIn = (event: FocusEvent) => (isFocused.value ||= event.target instanceof HTMLElement && event.target.isContentEditable)
const onFocusOut = (event: FocusEvent) => {
    if (!root.value?.contains(event.relatedTarget as Node | null)) isFocused.value = false
}
const keepKeyboardOpen = (event: MouseEvent) => {
    if (isVerbaPhone.value) event.preventDefault()
}

const suggest = reactive<{ open: boolean; kind: "@" | "#" | ":"; query: string; items: Suggestion[]; index: number; pick: ((item: Suggestion) => void) | null }>({
    open: false,
    kind: "@",
    query: "",
    items: [],
    index: 0,
    pick: null,
})
const listOpen = computed(() => suggest.open && suggest.items.length > 0)

const matching = (list: DeskPerson[], query: string, kind: "@" | "#"): Suggestion[] => {
    const wanted = query.toLowerCase()
    return list
        .filter((person) => !wanted || person.label.toLowerCase().split(kind === "#" ? /[\s_-]+/ : /\s+/).some((word) => word.startsWith(wanted)) || person.label.toLowerCase().startsWith(wanted))
        .slice(0, 8)
        .map((person) => ({ kind, person }))
}

const emojiFor = (query: string): Suggestion[] => {
    const wanted = query.toLowerCase()
    if (wanted.length < 2) return []
    void loadCustomEmoji()
    const seen = new Set<string>()
    const standard = [...DESK_EMOJI_NAMES.filter(([name]) => name.startsWith(wanted)), ...DESK_EMOJI_NAMES.filter(([name]) => !name.startsWith(wanted) && name.includes(wanted))]
        .filter(([, unicode]) => !seen.has(unicode) && !!seen.add(unicode))
        .map(([name, unicode]): Suggestion => ({ kind: ":", name, unicode }))
    const customs = pickableCustomEmoji(props.slackOnly)
    const custom = [...customs.filter((emoji) => emoji.name.startsWith(wanted)), ...customs.filter((emoji) => !emoji.name.startsWith(wanted) && emoji.name.includes(wanted))]
        .map((emoji): Suggestion => ({ kind: ":", name: emoji.name, unicode: `:${emoji.name}:`, url: emoji.url }))
    return [...standard.slice(0, 5), ...custom.slice(0, 8 - Math.min(5, standard.length)), ...standard.slice(5)].slice(0, 8)
}

const renderSuggestions = (kind: "@" | "#" | ":") => () => ({
    onStart: (state: any) => Object.assign(suggest, { open: true, kind, query: state.query, items: state.items, index: 0, pick: state.command }),
    onUpdate: (state: any) => Object.assign(suggest, { query: state.query, items: state.items, index: 0, pick: state.command }),
    onKeyDown: ({ event }: { event: KeyboardEvent }) => {
        if (!listOpen.value) return false
        if (event.key === "ArrowDown" || event.key === "ArrowUp") {
            const step = event.key === "ArrowDown" ? 1 : -1
            suggest.index = (suggest.index + step + suggest.items.length) % suggest.items.length
            return true
        }
        if (event.key === "Enter" || event.key === "Tab") {
            choose(suggest.index)
            return true
        }
        if (event.key === "Escape") {
            event.stopPropagation()
            suggest.open = false
            return true
        }
        return false
    },
    onExit: () => {
        suggest.open = false
    },
})

const choose = (index: number) => {
    const item = suggest.items[index]
    if (item) suggest.pick?.(item)
}

const DeskKeys = Extension.create({
    name: "deskKeys",
    priority: 1000,
    addKeyboardShortcuts() {
        const submit = () => {
            if (listOpen.value) return false
            send()
            return true
        }
        const newLine = () => (this.editor.isActive("codeBlock") || this.editor.isActive("listItem") ? false : this.editor.commands.splitBlock())
        return {
            Enter: () => {
                if (this.editor.isActive("codeBlock") || this.editor.isActive("listItem")) return false
                if (isVerbaPhone.value) return listOpen.value ? false : this.editor.commands.splitBlock()
                return submit()
            },
            "Mod-Enter": newLine,
            "Mod-Shift-x": () => this.editor.commands.toggleStrike(),
            "Mod-Shift-c": () => this.editor.commands.toggleCode(),
            "Mod-Alt-Shift-c": () => this.editor.commands.toggleCodeBlock(),
            "Mod-Shift-9": () => this.editor.commands.toggleBlockquote(),
            "Mod-Shift-u": () => {
                formattingToolbar.value?.openLinkFromKeyboard()
                return true
            },
            "Ctrl-Enter": newLine,
            "Shift-Enter": newLine,
            ArrowUp: () => {
                if (!props.canEditLast || listOpen.value || !this.editor.isEmpty) return false
                emit("editLast")
                return true
            },
        }
    },
})

const formattingToolbar = ref<InstanceType<typeof ChatFormattingToolbar> | null>(null)
const boxText = (value: string) => (props.verbaTokens ? verbaTextToBox(value) : value)

let lastEmitted = props.modelValue

const editor = useEditor({
    editable: !props.disabled,
    content: props.modelValue ? { type: "doc", content: boxTextToDoc(boxText(props.modelValue), props.people, props.channels, props.styledContent, props.labelledLinks) } : undefined,
    extensions: [
        StarterKit.configure({ heading: false, horizontalRule: false, link: false, underline: false, trailingNode: false }),
        Link.configure({ autolink: true, openOnClick: false, HTMLAttributes: { class: "text-[#1264a3] night:text-[#62a9e6] underline", target: null, rel: null } }),
        Placeholder.configure({ placeholder: () => props.placeholder ?? "" }),
        Mention.configure({
            HTMLAttributes: { class: "desk-mention" },
            renderText: ({ node }) => `${node.attrs.mentionSuggestionChar ?? "@"}${node.attrs.label ?? node.attrs.id}`,
            renderHTML: ({ options, node }) => {
                const isOutside = node.attrs.mentionSuggestionChar !== "#" && props.people.some((person) => person.outside && person.id === node.attrs.id)
                return ["span", { ...options.HTMLAttributes, "data-type": "mention", ...(isOutside ? { class: "desk-mention is-outside", title: ctrans("Not a member of this channel: won't be notified.") } : {}) }, `${node.attrs.mentionSuggestionChar ?? "@"}${node.attrs.label ?? node.attrs.id}`]
            },
            suggestions: [
                {
                    char: "@",
                    pluginKey: new PluginKey("deskPeople"),
                    items: ({ query }: { query: string }) => matching(props.people, query, "@"),
                    command: ({ editor: current, range, props: item }: any) => {
                        current.chain().focus().insertContentAt(range, [
                            { type: "mention", attrs: { id: item.person.id, label: item.person.label, mentionSuggestionChar: "@" } },
                            { type: "text", text: " " },
                        ]).run()
                    },
                    render: renderSuggestions("@"),
                },
                {
                    char: "#",
                    pluginKey: new PluginKey("deskChannels"),
                    allow: () => props.channels.length > 0,
                    items: ({ query }: { query: string }) => matching(props.channels, query, "#"),
                    command: ({ editor: current, range, props: item }: any) => {
                        current.chain().focus().insertContentAt(range, [
                            { type: "mention", attrs: { id: item.person.id, label: item.person.label, mentionSuggestionChar: "#" } },
                            { type: "text", text: " " },
                        ]).run()
                    },
                    render: renderSuggestions("#"),
                },
                {
                    char: ":",
                    pluginKey: new PluginKey("deskEmoji"),
                    items: ({ query }: { query: string }) => emojiFor(query),
                    command: ({ editor: current, range, props: item }: any) => {
                        current.chain().focus().insertContentAt(range, item.unicode).run()
                    },
                    render: renderSuggestions(":"),
                },
            ],
        }),
        DeskKeys,
    ],
    editorProps: {
        transformPastedHTML: (html) => {
            const pasted = new DOMParser().parseFromString(html, "text/html").body
            const walker = document.createTreeWalker(pasted, NodeFilter.SHOW_TEXT)
            const keptLines: Text[] = []
            while (walker.nextNode()) {
                const text = walker.currentNode as Text
                const style = text.parentElement?.closest("[style*='white-space']")?.getAttribute("style") ?? ""
                if (text.data.includes("\n") && /white-space(-collapse)?\s*:\s*(pre|break-spaces|preserve)/i.test(style) && !text.parentElement?.closest("pre, code")) {
                    keptLines.push(text)
                }
            }
            for (const text of keptLines) {
                text.replaceWith(...text.data.split("\n").flatMap((part, index) => (index ? [document.createElement("br"), document.createTextNode(part)] : [document.createTextNode(part)])))
            }
            return pasted.innerHTML
        },
        handlePaste: (_view, event) => {
            emit("paste", event)
            return event.defaultPrevented
        },
    },
    onUpdate: ({ editor: current }) => {
        lastEmitted = deskDocToSlackText(current.getJSON() as any, props.verbaTokens ? "verba" : props.mentionTokens, props.labelledLinks)
        emit("update:modelValue", lastEmitted)
    },
})

watch(() => props.modelValue, (value) => {
    if (!editor.value || value === lastEmitted) return
    lastEmitted = value
    editor.value.commands.setContent(value ? boxTextToDoc(boxText(value), props.people, props.channels, props.styledContent, props.labelledLinks) : "", { emitUpdate: false })
})

watch(() => props.disabled, (disabled) => editor.value?.setEditable(!disabled))

onBeforeUnmount(() => editor.value?.destroy())

const hasText = computed(() => !!props.modelValue.trim())

const send = () => {
    if (props.sending || props.disabled || (!hasText.value && !props.canSend)) return
    emit("submit", lastEmitted)
}

const toggle = (name: "code" | "codeBlock" | "blockquote") => {
    const chain = editor.value?.chain().focus()
    if (!chain) return
    ;({ code: () => chain.toggleCode(), codeBlock: () => chain.toggleCodeBlock(), blockquote: () => chain.toggleBlockquote() })[name]().run()
}

const extraButtons = [
    { name: "blockquote" as const, icon: "fal fa-quote-right", label: ctrans("Quote") },
    { name: "code" as const, icon: "fal fa-code", label: ctrans("Code") },
    { name: "codeBlock" as const, icon: "fal fa-brackets-curly", label: ctrans("Code block") },
]

const emojiPopover = ref()
const realignEmojiPopoverOnceRendered = () => nextTick(() => emojiPopover.value?.alignOverlay())
const insertEmoji = (emoji: string) => {
    emojiPopover.value?.hide()
    editor.value?.chain().focus().insertContent(emoji).run()
}

const startMention = () => {
    const current = editor.value
    if (!current) return
    const before = current.state.doc.textBetween(Math.max(0, current.state.selection.from - 1), current.state.selection.from)
    current.chain().focus().insertContent(before && !/\s/.test(before) ? " @" : "@").run()
}

defineExpose({
    focus: () => nextTick(() => editor.value?.commands.focus("end")),
    insertText: (text: string) => editor.value?.chain().focus().insertContent(text).run(),
})
</script>

<template>
    <div ref="root" class="relative" @focusin="onFocusIn" @focusout="onFocusOut">
        <div v-if="listOpen" class="absolute bottom-full left-0 right-0 z-30 mb-1 overflow-hidden rounded-lg border border-gray-200 bg-white py-1.5 shadow-lg" role="listbox" :aria-label="suggest.kind === '@' ? ctrans('People') : suggest.kind === '#' ? ctrans('Channels') : ctrans('Emoji')">
            <p v-if="suggest.kind === ':'" class="px-4 pb-1 text-xs text-gray-500">{{ ctrans("Emoji matching :query", { query: ":" + suggest.query }) }}</p>
            <button
                v-for="(item, index) in suggest.items"
                :key="item.kind === ':' ? item.name : item.person.id"
                type="button"
                role="option"
                :aria-selected="index === suggest.index"
                class="flex w-full items-center gap-x-2 px-4 py-1 text-left text-[15px]"
                :class="index === suggest.index ? 'bg-[#1264a3] night:bg-[#2f7fc1] text-white' : 'text-gray-900'"
                @mouseenter="suggest.index = index"
                @mousedown.prevent="choose(index)">
                <template v-if="item.kind === '@' && item.person.outside">
                    <TicketUserAvatar :name="item.person.label" :avatar="item.person.avatar ?? null" size="xs" square class="opacity-50" />
                    <span class="min-w-0" :class="index === suggest.index ? 'text-white/80' : 'text-gray-400'">
                        <span class="block truncate">{{ item.person.label }}</span>
                        <span class="block truncate text-xs leading-tight">{{ ctrans("Not a member of this channel: won't be notified.") }}</span>
                    </span>
                </template>
                <template v-else-if="item.kind === '@'">
                    <TicketUserAvatar :name="item.person.label" :avatar="item.person.avatar ?? null" size="xs" square />
                    <span class="truncate font-bold">{{ item.person.label }}</span>
                </template>
                <template v-else-if="item.kind === '#'">
                    <span class="w-5 text-center text-gray-500" aria-hidden="true">#</span>
                    <span class="truncate">{{ item.person.label }}</span>
                </template>
                <template v-else>
                    <img v-if="item.url" :src="item.url" alt="" class="h-5 w-5 object-contain">
                    <span v-else class="w-5 text-center text-lg leading-none">{{ item.unicode }}</span>
                    <span class="truncate">:{{ item.name }}:</span>
                </template>
            </button>
        </div>

        <div class="desk-box rounded-lg border border-[color:var(--vx-heat-1,#d1d5db)] bg-white transition-shadow focus-within:border-[color:var(--vx-heat-3,#9ca3af)] focus-within:shadow-[0_1px_4px_rgba(0,0,0,0.12)]" :class="[disabled ? 'opacity-60' : '', isCompact && 'is-compact', hasText && 'has-text']">
            <div v-show="!isVerbaPhone || isFormatting" class="desk-formatting desk-toolbar flex items-center gap-x-0.5 rounded-t-lg bg-[var(--vx-heat-panel,#f9fafb)] px-1.5 py-1">
                <ChatFormattingToolbar ref="formattingToolbar" :editor="editor" allow-link />
                <span class="mx-1 h-5 w-px bg-[var(--vx-heat-1,#e5e7eb)]" aria-hidden="true" />
                <button
                    v-for="button in extraButtons"
                    :key="button.name"
                    type="button"
                    class="flex h-7 w-7 items-center justify-center rounded-lg hover:bg-gray-100"
                    :class="editor?.isActive(button.name) ? 'bg-gray-200 text-gray-900' : 'text-gray-500'"
                    v-tooltip="button.label"
                    :aria-label="button.label"
                    @mousedown.prevent
                    @click="toggle(button.name)">
                    <FontAwesomeIcon :icon="button.icon" class="text-xs" fixed-width aria-hidden="true" />
                </button>
            </div>

            <EditorContent
                :editor="editor"
                class="desk-editor max-h-60 overflow-y-auto px-3 py-2 text-[15px] leading-[22px] text-gray-900 [&_.ProseMirror]:outline-none [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:list-decimal [&_ol]:pl-6 [&_blockquote]:border-l-4 [&_blockquote]:border-gray-300 [&_blockquote]:pl-3 [&_code]:rounded [&_code]:border [&_code]:border-gray-200 [&_code]:bg-gray-100 [&_code]:px-1 [&_code]:font-mono [&_code]:text-[13px] [&_code]:text-[#c01343] [&_pre]:my-1 [&_pre]:rounded [&_pre]:border [&_pre]:border-gray-200 [&_pre]:bg-gray-50 [&_pre]:p-2 [&_pre_code]:border-0 [&_pre_code]:bg-transparent [&_pre_code]:p-0 [&_pre_code]:text-gray-800" />

            <div class="desk-actions flex items-center gap-x-1 px-1.5 pb-1.5" @mousedown="keepKeyboardOpen">
                <button
                    type="button"
                    class="desk-attach flex h-7 w-7 items-center justify-center rounded-full bg-[var(--vx-heat-0,#f3f4f6)] text-[color:var(--vx-head-text,#4b5563)] hover:bg-[var(--vx-heat-1,#e5e7eb)] disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="attachDisabled"
                    v-tooltip="attachLabel ?? ctrans('Attach')"
                    :aria-label="attachLabel ?? ctrans('Attach')"
                    @click="emit('attach')">
                    <FontAwesomeIcon icon="fal fa-plus" fixed-width aria-hidden="true" />
                </button>
                <button v-if="isVerbaPhone" type="button" class="flex h-7 w-7 items-center justify-center rounded text-[15px] text-[color:var(--vx-head-muted,#6b7280)]" :class="isFormatting && 'bg-[var(--vx-heat-1,#e5e7eb)]'" :aria-label="ctrans('Text formatting')" :aria-pressed="isFormatting" @click="isFormatting = !isFormatting">Aa</button>
                <slot name="actions" />
                <button type="button" class="flex h-7 w-7 items-center justify-center rounded text-[color:var(--vx-head-muted,#6b7280)] hover:bg-[var(--vx-heat-0,#f3f4f6)]" v-tooltip="ctrans('Emoji')" :aria-label="ctrans('Emoji')" @mousedown.prevent @click="emojiPopover?.toggle($event)">
                    <FontAwesomeIcon icon="fal fa-smile" fixed-width aria-hidden="true" />
                </button>
                <button v-if="people.length" type="button" class="flex h-7 w-7 items-center justify-center rounded text-[color:var(--vx-head-muted,#6b7280)] hover:bg-[var(--vx-heat-0,#f3f4f6)]" v-tooltip="ctrans('Mention someone')" :aria-label="ctrans('Mention someone')" @mousedown.prevent @click="startMention">
                    <FontAwesomeIcon icon="fal fa-at" fixed-width aria-hidden="true" />
                </button>
                <span class="flex-1" />
                <VoiceRecorder
                    v-if="voice && !hasText"
                    class="desk-voice"
                    :disabled="disabled || sending || Boolean(voiceDisabledReason)"
                    :disabled-reason="voiceDisabledReason"
                    :big="isNarrow"
                    @recorded="(file, seconds) => emit('voice', file, seconds)" />
                <span class="flex items-center">
                    <button
                        type="button"
                        class="desk-send flex h-7 items-center justify-center px-2.5 transition-colors"
                        :class="[(hasText || canSend) && !sending ? 'bg-[var(--vx-head-accent,#007a5a)] text-white hover:brightness-90' : 'text-[color:var(--vx-heat-2,#9ca3af)]', $slots['send-options'] ? 'rounded-l' : 'rounded']"
                        :disabled="sending || disabled || (!hasText && !canSend)"
                        v-tooltip="ctrans('Send now')"
                        :aria-label="ctrans('Send now')"
                        @click="send">
                        <FontAwesomeIcon icon="fal fa-paper-plane" fixed-width aria-hidden="true" />
                    </button>
                    <slot name="send-options" />
                </span>
            </div>
        </div>

        <Popover ref="emojiPopover" @show="isEmojiOpen = true; realignEmojiPopoverOnceRendered()" @hide="isEmojiOpen = false">
            <EmojiPicker with-custom :slack-only="slackOnly" @pick="insertEmoji" />
        </Popover>
    </div>
</template>

<style scoped>
.desk-toolbar :deep(button.text-gray-500),
.desk-actions :deep(button.text-gray-500) {
    color: var(--vx-head-muted, rgb(107 114 128));
}
.desk-toolbar :deep(button.text-gray-500:hover),
.desk-actions :deep(button.text-gray-500:hover) {
    background-color: var(--vx-heat-0, rgb(243 244 246));
}
.desk-toolbar :deep(button.bg-gray-200) {
    background-color: var(--vx-heat-1, rgb(229 231 235));
    color: var(--vx-head-text, rgb(17 24 39));
}
.desk-editor :deep(p.is-editor-empty:first-child::before) {
    content: attr(data-placeholder);
    float: left;
    height: 0;
    pointer-events: none;
    color: var(--vx-head-muted, #868686);
}
.desk-editor :deep(.desk-mention) {
    border-radius: 3px;
    background: rgba(29, 155, 209, 0.1);
    color: #1264a3;
    padding: 0 2px;
}
.desk-editor :deep(.desk-mention.is-outside) {
    background: var(--tone-fill, #f3f4f6);
    color: var(--tone-ink-faint, #9ca3af);
}
</style>
