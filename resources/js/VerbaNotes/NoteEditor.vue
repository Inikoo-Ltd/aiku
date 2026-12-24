<script setup lang="ts">
import { computed, nextTick, onMounted, ref, type Directive } from "vue"
import { faArrowLeft, faCopy, faLock, faLockOpen, faTimes, faTrashAlt } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { changed, copyText, deleteNote, errorText, hideNote, loadNewer, select, state, unhideNote, type Item } from "@/VerbaNotes/notesStore"

const props = defineProps<{ item: Item }>()

const CHECK = /^- \[([ x])\] (.*)$/

const root = ref<HTMLElement>()
const isMoving = ref(false)
const isDeleting = ref(false)
const isCopied = ref(false)
const error = ref("")
const busy = ref(false)

const note = computed(() => props.item.note)
const lines = computed(() => (note.value?.text ?? "").split("\n"))
const inputAttributes = computed(() => (props.item.isHidden ? { autocomplete: "off", spellcheck: "false" as const, autocorrect: "off", autocapitalize: "off" } : { autocomplete: "off" }))

type Block = { from: number; check: { done: boolean; label: string } } | { from: number; count: number; text: string }

const blocks = computed(() => {
    const found: Block[] = []
    lines.value.forEach((line, from) => {
        const check = line.match(CHECK)
        const last = found.at(-1)
        if (check) {
            found.push({ from, check: { done: check[1] === "x", label: check[2] } })
        } else if (last && "count" in last) {
            last.count++
            last.text += `\n${line}`
        } else {
            found.push({ from, count: 1, text: line })
        }
    })

    return found
})

const stateLine = computed(() => ({
    "": "",
    "saving": ctrans("Saving…"),
    "saved": ctrans("Saved"),
    "retrying": ctrans("Not saved. Trying again."),
    "failed": state.conflicts[props.item.id] ? "" : ctrans("Not saved."),
})[state.status[props.item.id] ?? ""])

const fit = (element: HTMLTextAreaElement) => {
    element.style.height = "auto"
    element.style.height = `${element.scrollHeight}px`
}
const vFit: Directive<HTMLTextAreaElement> = { mounted: fit, updated: fit }

const write = (next: string[]) => {
    props.item.note!.text = next.join("\n")
    changed(props.item.id)
}

const focusLine = async (line: number) => {
    await nextTick()
    const fields = [...(root.value?.querySelectorAll<HTMLInputElement | HTMLTextAreaElement>("[data-line]") ?? [])]
    const field = fields.filter((element) => Number(element.dataset.line) <= line).at(-1) ?? fields[0]
    if (!field) {
        return
    }
    field.focus()
    const inside = line - Number(field.dataset.line)
    const end = field.value.split("\n").slice(0, inside + 1).join("\n").length
    field.setSelectionRange(end, end)
}

onMounted(() => {
    if (props.item.version === 0) {
        note.value?.text ? focusLine(0) : root.value?.querySelector<HTMLInputElement>("input[type=text]")?.focus()
    }
})

const setCheck = (index: number, done: boolean, label: string) => {
    const next = [...lines.value]
    next[index] = `- [${done ? "x" : " "}] ${label}`
    write(next)
}

const nextRow = (index: number, label: string, event: KeyboardEvent) => {
    if (event.isComposing) {
        return
    }
    const next = [...lines.value]
    if (label === "") {
        next[index] = ""
        write(next)
        focusLine(index)
        return
    }
    next.splice(index + 1, 0, "- [ ] ")
    write(next)
    focusLine(index + 1)
}

const removeRow = (index: number, label: string, event: KeyboardEvent) => {
    if (label !== "") {
        return
    }
    event.preventDefault()
    const next = [...lines.value]
    next.splice(index, 1)
    write(next)
    focusLine(Math.max(index - 1, 0))
}

const setText = (from: number, count: number, event: Event) => {
    const typed = (event.target as HTMLTextAreaElement).value.split("\n")
    const next = [...lines.value]
    next.splice(from, count, ...typed)
    write(next)
    const row = typed.findIndex((line) => CHECK.test(line))
    if (row >= 0) {
        focusLine(from + row)
    }
}

const attempt = async (task: () => Promise<unknown>) => {
    busy.value = true
    error.value = ""
    try {
        await task()
    } catch (caught) {
        error.value = errorText(caught)
    }
    busy.value = false
}

const copySecret = () => attempt(async () => {
    await copyText(note.value!.text, true)
    isCopied.value = true
})

const takeNewer = () => attempt(async () => {
    const mine = note.value!
    await copyText([mine.title, mine.text].filter(Boolean).join("\n"), props.item.isHidden)
    await loadNewer(props.item.id)
})

const move = () => attempt(() => (props.item.isHidden ? unhideNote : hideNote)(props.item.id))

const remove = () => attempt(async () => {
    await deleteNote(props.item.id)
    isDeleting.value = false
})
</script>

<template>
    <div ref="root" class="mx-auto flex w-full max-w-3xl flex-col gap-y-3 p-4">
        <div class="flex min-h-8 flex-wrap items-center gap-2">
            <Button type="tertiary" size="sm" class="md:hidden" :icon="faArrowLeft" :label="ctrans('Back')" @click="select(null)" />
            <span class="mr-auto text-xs" role="status">{{ stateLine }}</span>
            <div class="flex w-full flex-wrap justify-end gap-2 md:w-auto">
                <template v-if="note && (item.version > 0 || state.status[item.id])">
                    <Button v-if="item.isHidden" type="tertiary" size="sm" :icon="faCopy" :label="isCopied ? ctrans('Copied') : ctrans('Copy')" @click="copySecret" />
                    <Button type="tertiary" size="sm" :icon="item.isHidden ? faLockOpen : faLock" :label="item.isHidden ? ctrans('Unhide') : ctrans('Hide')" @click="isMoving = true, isDeleting = false" />
                </template>
                <Button type="tertiary" size="sm" :label="ctrans('Delete')" :icon="faTrashAlt" @click="isDeleting = true, isMoving = false" />
            </div>
        </div>

        <div v-if="isMoving" class="flex flex-col gap-y-2 rounded-md border border-amber-500 p-3 text-sm" role="alertdialog">
            <p>{{ item.isHidden ? ctrans("This note will open without your passphrase, and aiku will be able to read it.") : ctrans("Until now aiku could read this note. If it holds a password, change that password after hiding the note.") }}</p>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :icon="faTimes" :label="ctrans('Cancel')" @click="isMoving = false" />
                <Button type="tertiary" full :icon="item.isHidden ? faLockOpen : faLock" :label="item.isHidden ? ctrans('Unhide') : ctrans('Hide')" :loading="busy" @click="move" />
            </div>
        </div>
        <div v-if="isDeleting" class="flex flex-col gap-y-2 rounded-md border border-amber-500 p-3 text-sm" role="alertdialog">
            <p>{{ ctrans("Delete this note? It cannot be brought back.") }}</p>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :icon="faTimes" :label="ctrans('Cancel')" @click="isDeleting = false" />
                <Button type="tertiary" full :icon="faTrashAlt" :label="ctrans('Delete')" :loading="busy" @click="remove" />
            </div>
        </div>
        <p v-if="error" class="text-xs text-red-500" role="alert">{{ error }}</p>

        <p v-if="!note" role="alert">{{ ctrans("This note cannot be opened") }}</p>

        <template v-else>
            <div v-if="state.conflicts[item.id]" class="flex flex-col items-start gap-y-2 rounded-md border border-amber-500 p-3 text-sm" role="alert">
                <p>{{ ctrans("This note changed on another device.") }}</p>
                <Button type="tertiary" size="sm" :icon="faCopy" :label="ctrans('Copy mine and load the newer one')" :loading="busy" @click="takeNewer" />
            </div>
            <p v-if="state.saveError[item.id]" class="text-xs text-red-500" role="alert">{{ state.saveError[item.id] }}</p>

            <input
                v-model="note.title"
                type="text"
                v-bind="inputAttributes"
                class="w-full border-0 bg-transparent p-0 text-2xl font-bold text-[var(--desk-strong)] placeholder:opacity-40 focus:ring-0"
                :placeholder="ctrans('Title')"
                :aria-label="ctrans('Title')"
                @input="changed(item.id)" />

            <template v-for="block in blocks" :key="('check' in block ? 'c' : 't') + block.from">
                <div v-if="'check' in block" class="flex items-center gap-x-2">
                    <input type="checkbox" class="notes-check h-5 w-5" :checked="block.check.done" :aria-label="block.check.label || ctrans('Tick')" @change="setCheck(block.from, !block.check.done, block.check.label)" />
                    <input
                        type="text"
                        v-bind="inputAttributes"
                        :data-line="block.from"
                        class="min-w-0 flex-1 border-0 bg-transparent p-0 text-[var(--desk-strong)] focus:ring-0"
                        :class="block.check.done && 'line-through opacity-60'"
                        :value="block.check.label"
                        :aria-label="ctrans('Checklist item')"
                        @input="setCheck(block.from, block.check.done, ($event.target as HTMLInputElement).value)"
                        @keydown.enter.prevent="nextRow(block.from, block.check.label, $event)"
                        @keydown.delete="removeRow(block.from, block.check.label, $event)" />
                </div>
                <textarea
                    v-else
                    v-fit
                    v-bind="inputAttributes"
                    :data-line="block.from"
                    rows="1"
                    class="w-full resize-none overflow-hidden border-0 bg-transparent p-0 text-[var(--desk-strong)] placeholder:opacity-40 focus:ring-0"
                    :class="blocks.length === 1 && 'min-h-[50vh]'"
                    :value="block.text"
                    :placeholder="blocks.length === 1 ? ctrans('Note') : undefined"
                    :aria-label="ctrans('Note')"
                    @input="setText(block.from, block.count, $event)" />
            </template>
        </template>
    </div>
</template>
