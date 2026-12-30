<script setup lang="ts">
import { computed, nextTick, ref, watch } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faArrowDown, faArrowLeft, faArrowUp, faCaretDown, faCheck, faChevronRight, faEllipsisH, faFolder, faFolderMinus, faFolderPlus, faListUl, faLock, faPencil, faPlus, faTrashAlt } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import NoteDialog from "@/VerbaNotes/NoteDialog.vue"
import { canAddCategory, categories, categoryOf, createCategory, deleteCategory, groupedByCategory, isClosed, moveCategory, moveNoteToCategory, withinLimit, renameCategory, toggleClosed, type NoteCategory } from "@/VerbaNotes/noteCategories"
import { flushAll, goTo, lock, newNote, page, select, state, type Flow, type Item } from "@/VerbaNotes/notesStore"

const search = defineModel<string>("search", { required: true })
const menu = ref<HTMLDetailsElement>()

const canMove = (item: Item) => !item.isHidden && item.version > 0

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
                return { id: item.id, canMove: canMove(item), title: ctrans("This note cannot be opened"), preview: "", date: dateOf(item.updatedAt) }
            }
            const lines = item.isHidden ? [] : linesOf(item)
            const title = item.note.title.trim() || lines.shift() || ctrans("New note")

            return { id: item.id, canMove: canMove(item), title, preview: lines[0] ?? "", date: dateOf(item.updatedAt) }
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

const NOTE_DRAG_TYPE = "application/x-verba-note"
const MENU_WIDTH = 240
const MENU_HEIGHT = 320

const hasCategories = computed(() => !state.isInHidden && categories.isLoaded)
const isSearching = computed(() => !!search.value.trim())
const groups = computed(() => groupedByCategory(rows.value, hasCategories.value, isSearching.value))
const isFolded = (id: string) => !isSearching.value && groups.value.some((group) => group.category) && isClosed(id)

const place = ref<{ left: string; top: string } | null>(null)
const menuNoteId = ref<string | null>(null)
const menuCategory = ref<NoteCategory | null>(null)
const placeMenu = (left: number, top: number) => {
    place.value = { left: `${Math.max(8, Math.min(left, window.innerWidth - MENU_WIDTH - 8))}px`, top: `${Math.max(8, Math.min(top, window.innerHeight - MENU_HEIGHT - 8))}px` }
}
const closeMenu = () => {
    place.value = null
    menuNoteId.value = null
    menuCategory.value = null
}
const openNoteMenu = (id: string, event: MouseEvent) => {
    menuCategory.value = null
    menuNoteId.value = id
    placeMenu(event.clientX, event.clientY)
}
const openCategoryMenu = (category: NoteCategory, event: MouseEvent) => {
    menuNoteId.value = null
    menuCategory.value = category
    const button = (event.currentTarget as HTMLElement).getBoundingClientRect()
    placeMenu(button.right - MENU_WIDTH, button.bottom + 4)
}

const creatingFor = ref<{ noteId: string | null } | null>(null)
const deleting = ref<NoteCategory | null>(null)
const askNew = (noteId: string | null) => {
    closeMenu()
    creatingFor.value = { noteId }
}
const create = (name: string) => {
    createCategory(name, creatingFor.value?.noteId)
    creatingFor.value = null
}
const choose = (categoryId: string | null) => {
    if (menuNoteId.value) {
        moveNoteToCategory(menuNoteId.value, categoryId)
    }
    closeMenu()
}
const shift = (step: 1 | -1) => {
    if (menuCategory.value) {
        moveCategory(menuCategory.value.id, step)
    }
    closeMenu()
}
const askDelete = () => {
    deleting.value = menuCategory.value
    closeMenu()
}
const confirmDelete = () => {
    if (deleting.value) {
        deleteCategory(deleting.value.id)
    }
    deleting.value = null
}

const renamingId = ref<string | null>(null)
const renameText = ref("")
watch(renameText, (typed) => (renameText.value = withinLimit(typed)))
const vSelect = { mounted: (field: HTMLInputElement) => field.select() }
const startRename = async (category: NoteCategory | null) => {
    closeMenu()
    await nextTick()
    renameText.value = category?.name ?? ""
    renamingId.value = category?.id ?? null
}
const finishRename = (isSaving: boolean) => {
    const id = renamingId.value
    renamingId.value = null
    if (isSaving && id) {
        renameCategory(id, renameText.value)
    }
}

const dropId = ref<string | null>(null)
const startDrag = (id: string, event: DragEvent) => {
    event.dataTransfer?.setData(NOTE_DRAG_TYPE, id)
    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = "move"
    }
}
const dragOver = (groupId: string, event: DragEvent) => {
    if (hasCategories.value && event.dataTransfer?.types.includes(NOTE_DRAG_TYPE)) {
        event.preventDefault()
        dropId.value = groupId
    }
}
const dragLeave = (event: DragEvent) => {
    if (!(event.currentTarget as HTMLElement).contains(event.relatedTarget as Node | null)) {
        dropId.value = null
    }
}
const drop = (categoryId: string | null, event: DragEvent) => {
    dropId.value = null
    const id = event.dataTransfer?.getData(NOTE_DRAG_TYPE)
    if (id && hasCategories.value) {
        event.preventDefault()
        moveNoteToCategory(id, categoryId)
    }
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
                <button v-if="hasCategories" type="button" class="flex h-8 w-8 items-center justify-center rounded-md hover:bg-[var(--desk-hover)] disabled:opacity-40" :disabled="!canAddCategory()" :title="ctrans('New category')" :aria-label="ctrans('New category')" @click="askNew(null)">
                    <FontAwesomeIcon :icon="faFolderPlus" fixed-width aria-hidden="true" />
                </button>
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
        <p v-if="categories.hasProblem && !state.isInHidden" class="px-4 pt-3 text-xs text-red-500" role="alert">{{ ctrans("Your categories could not be saved. Try again.") }}</p>
        <p v-if="!rows.length && (isSearching || groups.length < 2)" class="flex-1 p-4 text-center text-sm">{{ hasNotes ? ctrans("No notes found.") : ctrans("Nothing here yet.") }}</p>
        <div v-else class="min-h-0 flex-1 overflow-y-auto py-1">
            <section
                v-for="group in groups"
                :key="group.id"
                class="rounded-md"
                :class="dropId === group.id && 'bg-[var(--desk-hover)] ring-1 ring-inset ring-[var(--app-accent)]'"
                @dragover="dragOver(group.id, $event)"
                @dragleave="dragLeave"
                @drop="drop(group.category?.id ?? null, $event)">
                <div v-if="groups.length > 1 || group.category" class="group/heading mx-2 mt-2 flex h-7 items-center gap-x-0.5 text-[13px] font-semibold">
                    <input
                        v-if="group.category && renamingId === group.id"
                        v-model="renameText"
                        v-select
                        type="text"
                        autocomplete="off"
                        :aria-label="ctrans('Category name')"
                        class="notes-input h-7 px-2 py-0 text-[13px]"
                        @keydown.enter.prevent="finishRename(true)"
                        @keydown.esc.stop.prevent="finishRename(false)"
                        @blur="finishRename(true)" />
                    <template v-else>
                        <button type="button" class="flex min-w-0 flex-1 items-center gap-x-1 rounded px-1 py-0.5 text-left hover:bg-[var(--desk-hover)]" :aria-expanded="!isFolded(group.id)" @click="toggleClosed(group.id)">
                            <FontAwesomeIcon :icon="faCaretDown" class="text-xs transition-transform" :class="isFolded(group.id) && '-rotate-90'" fixed-width aria-hidden="true" />
                            <span class="truncate">{{ group.category?.name ?? ctrans("Other notes") }}</span>
                        </button>
                        <button v-if="group.category" type="button" class="flex h-6 w-7 shrink-0 items-center justify-center rounded opacity-60 hover:bg-[var(--desk-chip-strong)] hover:opacity-100 focus:opacity-100" :title="ctrans('Category options')" :aria-label="ctrans('Category options')" aria-haspopup="menu" @click="openCategoryMenu(group.category, $event)">
                            <FontAwesomeIcon :icon="faEllipsisH" class="text-xs" fixed-width aria-hidden="true" />
                        </button>
                    </template>
                </div>
                <p v-if="group.category && !group.rows.length && !isFolded(group.id)" class="px-8 pb-1 text-xs opacity-60">{{ ctrans("Drag notes here, or right-click a note to move it.") }}</p>
                <ul v-if="!isFolded(group.id)">
                    <li v-for="row in group.rows" :key="row.id">
                        <button
                            type="button"
                            class="mx-2 my-0.5 block w-[calc(100%-1rem)] rounded-md px-3 py-2 text-left"
                            :class="row.id === state.selectedId ? 'bg-[var(--desk-active)] text-[var(--desk-active-text)]' : 'hover:bg-[var(--desk-hover)]'"
                            :draggable="hasCategories && row.canMove"
                            @dragstart="startDrag(row.id, $event)"
                            @dragend="dropId = null"
                            @contextmenu="(event) => { if (hasCategories && row.canMove) { event.preventDefault(); openNoteMenu(row.id, event) } }"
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
            </section>
        </div>
        <button v-if="!state.isInHidden" type="button" class="flex shrink-0 items-center gap-x-2 border-t border-[var(--desk-border)] px-5 py-3 text-left text-sm font-semibold hover:bg-[var(--desk-hover)]" @click="goTo(true)">
            <FontAwesomeIcon :icon="faLock" fixed-width aria-hidden="true" />
            <span class="mr-auto">{{ ctrans("Hidden") }}</span>
            <FontAwesomeIcon :icon="faChevronRight" class="text-xs" fixed-width aria-hidden="true" />
        </button>
        <template v-if="place">
            <div class="fixed inset-0 z-10" @click="closeMenu" @contextmenu.prevent="closeMenu" />
            <div class="fixed z-20 max-h-80 w-60 overflow-y-auto rounded-md border border-[var(--desk-border)] bg-[var(--desk-sidebar)] py-1 text-sm shadow-lg" :style="place" role="menu" @keydown.esc="closeMenu">
                <template v-if="menuNoteId">
                    <p class="px-3 py-1 text-xs font-semibold opacity-70">{{ ctrans("Move to category") }}</p>
                    <button v-for="category in categories.list" :key="category.id" type="button" role="menuitem" class="flex w-full items-center gap-x-2 px-3 py-2 text-left hover:bg-[var(--desk-hover)] disabled:opacity-40" @click="choose(category.id)">
                        <FontAwesomeIcon :icon="faFolder" fixed-width aria-hidden="true" />
                        <span class="min-w-0 flex-1 truncate">{{ category.name }}</span>
                        <FontAwesomeIcon v-if="categoryOf(menuNoteId)?.id === category.id" :icon="faCheck" fixed-width aria-hidden="true" />
                    </button>
                    <button v-if="canAddCategory()" type="button" role="menuitem" class="flex w-full items-center gap-x-2 px-3 py-2 text-left hover:bg-[var(--desk-hover)] disabled:opacity-40" @click="askNew(menuNoteId)"><FontAwesomeIcon :icon="faFolderPlus" fixed-width aria-hidden="true" />{{ ctrans("New category…") }}</button>
                    <button v-if="categoryOf(menuNoteId)" type="button" role="menuitem" class="flex w-full items-center gap-x-2 px-3 py-2 text-left hover:bg-[var(--desk-hover)] disabled:opacity-40" @click="choose(null)"><FontAwesomeIcon :icon="faFolderMinus" fixed-width aria-hidden="true" />{{ ctrans("Remove from category") }}</button>
                </template>
                <template v-else-if="menuCategory">
                    <button type="button" role="menuitem" class="flex w-full items-center gap-x-2 px-3 py-2 text-left hover:bg-[var(--desk-hover)] disabled:opacity-40" @click="startRename(menuCategory)"><FontAwesomeIcon :icon="faPencil" fixed-width aria-hidden="true" />{{ ctrans("Rename") }}</button>
                    <button type="button" role="menuitem" class="flex w-full items-center gap-x-2 px-3 py-2 text-left hover:bg-[var(--desk-hover)] disabled:opacity-40" :disabled="categories.list[0]?.id === menuCategory.id" @click="shift(-1)"><FontAwesomeIcon :icon="faArrowUp" fixed-width aria-hidden="true" />{{ ctrans("Move up") }}</button>
                    <button type="button" role="menuitem" class="flex w-full items-center gap-x-2 px-3 py-2 text-left hover:bg-[var(--desk-hover)] disabled:opacity-40" :disabled="categories.list.at(-1)?.id === menuCategory.id" @click="shift(1)"><FontAwesomeIcon :icon="faArrowDown" fixed-width aria-hidden="true" />{{ ctrans("Move down") }}</button>
                    <button type="button" role="menuitem" class="flex w-full items-center gap-x-2 px-3 py-2 text-left hover:bg-[var(--desk-hover)] disabled:opacity-40" @click="askDelete"><FontAwesomeIcon :icon="faTrashAlt" class="text-red-500" fixed-width aria-hidden="true" />{{ ctrans("Delete category") }}</button>
                </template>
            </div>
        </template>
        <NoteDialog v-if="creatingFor" :title="ctrans('New category')" :note="ctrans('Only you see your categories, on every device you use Verba on.')" :action-label="ctrans('Create')" @close="creatingFor = null" @submit="create" />
        <NoteDialog v-if="deleting" is-delete :title="ctrans('Delete “:name”?', { name: deleting.name })" :note="ctrans('Its notes go back to the list. They are not deleted.')" :action-label="ctrans('Delete category')" @close="deleting = null" @submit="confirmDelete" />
    </aside>
</template>
