<!--
  - Author Louis Perez
  - Created on 11-12-2026-15h-30m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { computed, nextTick, ref, watch } from "vue"
import FloatingMenu from "@/Components/Utils/FloatingMenu.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faArrowDown, faArrowUp, faCaretDown, faEllipsisH, faPencil, faTimes, faTrashAlt } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { withinCategoryLimit, CHAT_DRAG_TYPE } from "@/Composables/useChatCategories"

library.add(faArrowDown, faArrowUp, faCaretDown, faEllipsisH, faPencil, faTimes, faTrashAlt)

const props = defineProps<{
    name: string
    count: number
    unread: number
    isCollapsed: boolean
    isFirst: boolean
    isLast: boolean
}>()

const emit = defineEmits<{
    toggle: []
    rename: [name: string]
    move: [step: 1 | -1]
    delete: []
    dropChat: [key: string]
}>()

const menu = ref()
const isRenaming = ref(false)
const draftName = ref("")
watch(draftName, (typed) => (draftName.value = withinCategoryLimit(typed ?? "")))
const renameInput = ref<{ $el: HTMLInputElement } | null>(null)
const isDeleteOpen = ref(false)
const isDragOver = ref(false)
const unreadText = computed(() => (props.unread > 99 ? "99+" : String(props.unread)))

const startRename = async () => {
    draftName.value = props.name
    isRenaming.value = true
    await nextTick()
    renameInput.value?.$el.focus()
    renameInput.value?.$el.select()
}

const saveRename = () => {
    if (!isRenaming.value) return
    isRenaming.value = false
    if (draftName.value.trim()) emit("rename", draftName.value)
}

const cancelRename = () => {
    isRenaming.value = false
}

const confirmDelete = () => {
    isDeleteOpen.value = false
    emit("delete")
}

const model = computed(() => [
    { key: "rename", label: ctrans("Rename"), icon: "fal fa-pencil", command: () => setTimeout(startRename) },
    { key: "up", label: ctrans("Move up"), icon: "fal fa-arrow-up", disabled: props.isFirst, command: () => emit("move", -1) },
    { key: "down", label: ctrans("Move down"), icon: "fal fa-arrow-down", disabled: props.isLast, command: () => emit("move", 1) },
    { key: "delete", label: ctrans("Delete category"), icon: "fal fa-trash-alt", command: () => (isDeleteOpen.value = true) },
])

const isChatDrag = (event: DragEvent) => !!event.dataTransfer?.types.includes(CHAT_DRAG_TYPE)

const onDragOver = (event: DragEvent) => {
    if (!isChatDrag(event)) return
    event.preventDefault()
    if (event.dataTransfer) event.dataTransfer.dropEffect = "move"
    isDragOver.value = true
}

const onDrop = (event: DragEvent) => {
    isDragOver.value = false
    const key = event.dataTransfer?.getData(CHAT_DRAG_TYPE)
    if (!key) return
    event.preventDefault()
    emit("dropChat", key)
}
</script>

<template>
    <div
        class="group/heading flex h-7 items-center gap-x-0.5 rounded pr-2"
        :class="isDragOver && 'bg-[var(--desk-hover)] ring-1 ring-inset ring-[var(--desk-text)]'"
        @dragover="onDragOver"
        @dragleave="isDragOver = false"
        @drop="onDrop">
        <div v-if="isRenaming" class="flex flex-1 items-center gap-x-1 px-2">
            <FontAwesomeIcon icon="fal fa-caret-down" class="text-xs" fixed-width aria-hidden="true" />
            <InputText
                ref="renameInput"
                v-model="draftName"
                unstyled
                class="h-6 min-w-0 flex-1 rounded border border-[var(--desk-border)] bg-[var(--desk-chip)] px-1.5 text-[var(--desk-strong)] outline-none focus:ring-1 focus:ring-[var(--app-accent)]"
                :aria-label="ctrans('Category name')"
                @keydown.enter.prevent="saveRename"
                @keydown.esc.stop.prevent="cancelRename"
                @blur="saveRename" />
        </div>
        <button v-else type="button" class="flex min-w-0 flex-1 items-center gap-x-1 rounded px-2 py-0.5 text-left hover:bg-[var(--desk-hover)]" :aria-expanded="!isCollapsed" @click="emit('toggle')" @dblclick="startRename">
            <FontAwesomeIcon icon="fal fa-caret-down" class="text-xs transition-transform" :class="isCollapsed && '-rotate-90'" fixed-width aria-hidden="true" />
            <span class="truncate">{{ name }}</span>
            <span
                v-if="isCollapsed && unread > 0"
                class="ml-auto shrink-0 rounded-full bg-[var(--desk-badge)] px-1.5 text-[11px] font-bold leading-[18px] text-white tabular-nums"
                :aria-label="ctrans(':count unread', { count: unreadText })">{{ unreadText }}</span>
        </button>
        <button
            v-if="!isRenaming"
            type="button"
            class="flex h-5 w-6 shrink-0 items-center justify-center rounded opacity-0 hover:bg-[var(--desk-chip-strong)] focus:opacity-100 group-hover/heading:opacity-100"
            :aria-label="ctrans('Category options')"
            v-tooltip="ctrans('Category options')"
            aria-haspopup="menu"
            @click="(event) => menu.toggle(event)">
            <FontAwesomeIcon icon="fal fa-ellipsis-h" class="text-xs" fixed-width aria-hidden="true" />
        </button>
        <FloatingMenu ref="menu" :model="model">
            <template #item="{ item, props: itemProps }">
                <a v-bind="itemProps.action" class="flex items-center gap-x-2 text-sm" :class="item.key === 'delete' && 'text-red-600'">
                    <FontAwesomeIcon :icon="(item.icon as string)" :class="item.key === 'delete' ? 'text-red-500' : 'text-gray-500'" fixed-width aria-hidden="true" />
                    <span class="flex-1">{{ item.label }}</span>
                </a>
            </template>
        </FloatingMenu>

        <Dialog v-model:visible="isDeleteOpen" modal dismissable-mask :header="ctrans('Delete “:name”?', { name })" :style="{ width: '28rem' }" :breakpoints="{ '640px': '92vw' }">
            <p class="text-sm text-gray-700">{{ ctrans("Its :count chats go back to their usual place. No chat or message is deleted.", { count: String(count) }) }}</p>
            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isDeleteOpen = false">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <Button type="tertiary" full :label="ctrans('Delete category')" @click="confirmDelete">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-trash-alt" class="text-red-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </div>
            </template>
        </Dialog>
    </div>
</template>
