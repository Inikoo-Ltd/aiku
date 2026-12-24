<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faArrowLeft, faStickyNote } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import NotesGate from "@/VerbaNotes/NotesGate.vue"
import NotesFlow from "@/VerbaNotes/NotesFlow.vue"
import NotesList from "@/VerbaNotes/NotesList.vue"
import NoteEditor from "@/VerbaNotes/NoteEditor.vue"
import NotesPassword from "@/VerbaNotes/NotesPassword.vue"
import { goTo, load, page, selectedItem, state } from "@/VerbaNotes/notesStore"

const selected = computed(selectedItem)
const search = ref("")
const isListOpen = computed(() => state.screen === "open" && !state.flow && (!state.isInHidden || state.hidden === "open"))

watch(() => state.isInHidden, () => (search.value = ""))
</script>

<template>
    <div class="desk-palette flex h-dvh flex-col">
        <div v-if="isListOpen" class="flex min-h-0 flex-1">
            <NotesList v-model:search="search" class="w-full md:w-80 md:shrink-0" :class="selected ? 'hidden md:flex' : 'flex'" />
            <main class="verba-pane notes-pane min-w-0 flex-1 overflow-y-auto" :class="selected ? 'block' : 'hidden md:block'">
                <NoteEditor v-if="selected" :key="selected.id" :item="selected" />
                <div v-else class="flex h-full items-center justify-center text-4xl opacity-30">
                    <FontAwesomeIcon :icon="faStickyNote" aria-hidden="true" />
                </div>
            </main>
        </div>
        <main v-else class="verba-pane notes-pane min-h-0 flex-1 overflow-y-auto">
            <div class="p-3">
                <button v-if="state.isInHidden && state.screen === 'open'" type="button" class="inline-flex items-center gap-x-2 rounded-md px-2 py-1 text-sm hover:bg-[var(--desk-chip)]" @click="goTo(false)">
                    <FontAwesomeIcon :icon="faArrowLeft" fixed-width aria-hidden="true" />{{ ctrans("My notes") }}
                </button>
                <a v-else :href="page?.back_url" class="inline-flex items-center gap-x-2 rounded-md px-2 py-1 text-sm hover:bg-[var(--desk-chip)]">
                    <FontAwesomeIcon :icon="faArrowLeft" fixed-width aria-hidden="true" />{{ ctrans("Back to Verba") }}
                </a>
            </div>
            <div class="mx-auto flex w-full max-w-md flex-col gap-y-4 px-4 pb-10 pt-6">
                <NotesFlow v-if="state.flow" :key="state.flow" />
                <div v-else-if="state.screen === 'loading' || (state.screen === 'open' && state.hidden === 'loading')" class="text-center text-2xl"><LoadingIcon /></div>
                <template v-else-if="state.screen === 'unreachable' || (state.screen === 'open' && state.hidden === 'unreachable')">
                    <p role="alert">{{ ctrans("Could not reach aiku. Try again.") }}</p>
                    <Button type="tertiary" :label="ctrans('Try again')" @click="state.isInHidden ? goTo(true) : load()" />
                </template>
                <template v-else-if="state.screen === 'signedOut'">
                    <p role="alert">{{ ctrans("Sign in again to open your notes.") }}</p>
                    <a :href="page.back_url" class="text-[var(--app-accent)] underline">{{ ctrans("Back to Verba") }}</a>
                </template>
                <NotesGate v-else />
            </div>
        </main>
        <NotesPassword v-if="state.askPassword" />
    </div>
</template>

<style scoped src="@/Components/Messaging/deskPalette.css"></style>

<style>
.notes-input {
    width: 100%;
    border-radius: 0.375rem;
    border: 1px solid var(--desk-border);
    background: transparent;
    color: var(--desk-strong);
}

.notes-input:focus {
    border-color: var(--app-accent);
    --tw-ring-color: var(--app-accent);
}

.notes-check {
    border-radius: 0.25rem;
    border-color: var(--desk-border);
    background-color: transparent;
    color: var(--app-accent);
}

.notes-check:focus {
    --tw-ring-color: var(--app-accent);
}

html .desk-palette .verba-pane.notes-pane {
    background: var(--desk-sidebar);
    color: var(--desk-text);
}

@media (prefers-color-scheme: dark) {
    :root {
        color-scheme: dark;
    }

    html .desk-palette .verba-pane.notes-pane {
        --desk-sidebar: #16171d;
        --desk-hover: #22242c;
        --desk-active: color-mix(in srgb, var(--app-accent) 30%, #16171d);
        --desk-active-text: #ffffff;
        --desk-border: #363944;
        --desk-text: #b4b8c5;
        --desk-strong: #f3f4f6;
        --desk-chip: #22242c;
        --desk-chip-strong: #2d303a;
    }

    html .notes-pane .text-gray-700 {
        color: var(--desk-strong);
    }

    html .notes-pane .text-gray-700:hover {
        background-color: var(--desk-chip-strong);
    }
}
</style>
