<script setup lang="ts">
import { computed, ref } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faArrowLeft, faChevronRight, faEllipsisH, faListUl, faLock, faPlus } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { flushAll, goTo, lock, newNote, page, select, state, type Flow, type Item } from "@/VerbaNotes/notesStore"

const search = defineModel<string>("search", { required: true })
const menu = ref<HTMLDetailsElement>()

const linesOf = (item: Item) => item.note!.text.split("\n").map((line) => line.replace(/^- \[[ x]\] /, "").trim()).filter(Boolean)

const hasNotes = computed(() => state.items.some((item) => item.isHidden === state.isInHidden))

const rows = computed(() => {
    const wanted = search.value.trim().toLocaleLowerCase()

    return state.items
        .filter((item) => item.isHidden === state.isInHidden)
        .filter((item) => !wanted || (item.note && `${item.note.title}\n${item.note.text}`.toLocaleLowerCase().includes(wanted)))
        .sort((a, b) => Date.parse(b.updatedAt) - Date.parse(a.updatedAt))
        .map((item) => {
            if (!item.note) {
                return { id: item.id, title: ctrans("This note cannot be opened"), preview: "", date: dateOf(item.updatedAt) }
            }
            const lines = item.isHidden ? [] : linesOf(item)
            const title = item.note.title.trim() || lines.shift() || ctrans("New note")

            return { id: item.id, title, preview: lines[0] ?? "", date: dateOf(item.updatedAt) }
        })
})

function dateOf(iso: string) {
    const date = new Date(iso)
    if (Number.isNaN(date.getTime())) {
        return ""
    }
    const isToday = date.toDateString() === new Date().toDateString()

    return new Intl.DateTimeFormat(document.documentElement.lang, isToday ? { timeStyle: "short" } : { dateStyle: "medium" }).format(date)
}

const open = (flow: Flow) => {
    menu.value?.removeAttribute("open")
    flushAll()
    state.flow = flow
}

const lockNow = () => {
    menu.value?.removeAttribute("open")
    lock()
}

const leave = async () => {
    await flushAll()
    window.location.assign(page.back_url)
}

const actions: { flow: Flow; label: () => string }[] = [
    { flow: "change", label: () => ctrans("Change passphrase") },
    { flow: "reset", label: () => ctrans("Reset my notes key") },
    { flow: "startover", label: () => ctrans("Start over") },
]
</script>

<template>
    <aside class="min-h-0 flex-col bg-[var(--desk-sidebar)] text-[var(--desk-text)]">
        <div class="shrink-0 space-y-2 border-b border-[var(--desk-border)] p-2">
            <button v-if="state.isInHidden" type="button" class="inline-flex items-center gap-x-2 rounded-md px-2 py-1 text-sm hover:bg-[var(--desk-hover)]" @click="goTo(false)">
                <FontAwesomeIcon :icon="faArrowLeft" fixed-width aria-hidden="true" />{{ ctrans("My notes") }}
            </button>
            <a v-else :href="page.back_url" class="inline-flex items-center gap-x-2 rounded-md px-2 py-1 text-sm hover:bg-[var(--desk-hover)]" @click.prevent="leave">
                <FontAwesomeIcon :icon="faArrowLeft" fixed-width aria-hidden="true" />{{ ctrans("Back to Verba") }}
            </a>
            <div class="flex items-center justify-between px-2">
                <h1 class="text-lg font-bold text-[var(--desk-strong)]">{{ state.isInHidden ? ctrans("Hidden") : ctrans("My notes") }}</h1>
                <details v-if="state.isInHidden" ref="menu" class="relative">
                    <summary class="flex h-8 w-8 cursor-pointer list-none items-center justify-center rounded-md hover:bg-[var(--desk-hover)] [&::-webkit-details-marker]:hidden" :aria-label="ctrans('Menu')">
                        <FontAwesomeIcon :icon="faEllipsisH" fixed-width aria-hidden="true" />
                    </summary>
                    <div class="absolute right-0 z-10 mt-1 w-56 rounded-md border border-[var(--desk-border)] bg-[var(--desk-sidebar)] py-1 text-sm shadow-lg">
                        <button type="button" class="block w-full px-3 py-2 text-left hover:bg-[var(--desk-hover)]" @click="lockNow">{{ ctrans("Lock now") }}</button>
                        <button v-for="action in actions" :key="action.flow" type="button" class="block w-full px-3 py-2 text-left hover:bg-[var(--desk-hover)]" @click="open(action.flow)">{{ action.label() }}</button>
                    </div>
                </details>
            </div>
            <input
                v-model="search"
                type="search"
                autocomplete="off"
                spellcheck="false"
                autocorrect="off"
                autocapitalize="off"
                class="w-full rounded-md border-0 bg-[var(--desk-chip)] px-3 py-1.5 text-base text-[var(--desk-strong)] placeholder:text-[var(--desk-text)] focus:ring-1 focus:ring-[var(--desk-text)]"
                :placeholder="ctrans('Search')"
                :aria-label="ctrans('Search')" />
            <div class="flex gap-2 text-sm">
                <button type="button" class="flex flex-1 items-center justify-center gap-x-2 rounded-md bg-[var(--desk-chip)] px-2 py-1.5 text-[var(--desk-strong)] hover:bg-[var(--desk-chip-strong)]" @click="newNote('')">
                    <FontAwesomeIcon :icon="faPlus" fixed-width aria-hidden="true" />{{ ctrans("New note") }}
                </button>
                <button type="button" class="flex flex-1 items-center justify-center gap-x-2 rounded-md bg-[var(--desk-chip)] px-2 py-1.5 text-[var(--desk-strong)] hover:bg-[var(--desk-chip-strong)]" @click="newNote('- [ ] ')">
                    <FontAwesomeIcon :icon="faListUl" fixed-width aria-hidden="true" />{{ ctrans("New checklist") }}
                </button>
            </div>
        </div>
        <p v-if="state.moveError" class="px-4 pt-3 text-xs text-red-500" role="alert">{{ state.moveError }}</p>
        <p v-if="!rows.length" class="flex-1 p-4 text-center text-sm">{{ hasNotes ? ctrans("No notes found.") : ctrans("Nothing here yet.") }}</p>
        <ul v-else class="min-h-0 flex-1 overflow-y-auto py-1">
            <li v-for="row in rows" :key="row.id">
                <button
                    type="button"
                    class="mx-2 my-0.5 block w-[calc(100%-1rem)] rounded-md px-3 py-2 text-left"
                    :class="row.id === state.selectedId ? 'bg-[var(--desk-active)] text-[var(--desk-active-text)]' : 'hover:bg-[var(--desk-hover)]'"
                    @click="select(row.id)">
                    <span class="flex items-center gap-x-2 font-semibold">
                        <span class="truncate">{{ row.title }}</span>
                    </span>
                    <span class="flex gap-x-2 text-xs opacity-80">
                        <span class="shrink-0 whitespace-nowrap">{{ row.date }}</span>
                        <span class="truncate">{{ row.preview }}</span>
                    </span>
                </button>
            </li>
        </ul>
        <button v-if="!state.isInHidden" type="button" class="flex shrink-0 items-center gap-x-2 border-t border-[var(--desk-border)] px-5 py-3 text-left text-sm font-semibold hover:bg-[var(--desk-hover)]" @click="goTo(true)">
            <FontAwesomeIcon :icon="faLock" fixed-width aria-hidden="true" />
            <span class="mr-auto">{{ ctrans("Hidden") }}</span>
            <FontAwesomeIcon :icon="faChevronRight" class="text-xs" fixed-width aria-hidden="true" />
        </button>
    </aside>
</template>
