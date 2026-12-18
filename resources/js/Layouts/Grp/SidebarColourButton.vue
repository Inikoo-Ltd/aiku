<!--
  - Author: Vika Aqordi
  - Created on 18-12-2026
  - Github: https://github.com/aqordeon
  - Copyright: 2026
  -->

<script setup lang="ts">
import { ref } from "vue"
import Popover from "primevue/popover"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faPalette } from "@fal"
import ChatTheme from "@/Components/Forms/Fields/ChatTheme.vue"
import { useSidebarColour } from "@/Composables/useSidebarColour"
import { ctrans } from "@/Composables/useTrans"

const { sidebar, sidebarError, saveSidebar } = useSidebarColour()
const popover = ref()
const isOpen = ref(false)

const onHide = () => {
    isOpen.value = false
    sidebarError.value = null
}
</script>

<template>
    <div class="max-w-full">
        <button
            type="button"
            data-rail="sidebar_colour"
            :class="isOpen ? 'bg-[var(--chat-line)] text-[var(--chat-text)]' : 'text-[var(--chat-muted)] hover:text-[var(--chat-text)]'"
            v-tooltip="{ content: ctrans('Sidebar colour'), placement: 'left' }"
            :aria-label="ctrans('Sidebar colour')"
            aria-haspopup="dialog"
            :aria-expanded="isOpen"
            class="flex h-7 w-7 max-w-full items-center justify-center rounded-md outline-none transition-colors hover:bg-[var(--chat-line)] focus-visible:bg-[var(--chat-line)]"
            @click="popover.toggle($event)">
            <FontAwesomeIcon :icon="faPalette" class="text-xs" fixed-width aria-hidden="true" />
        </button>

        <Popover ref="popover" @show="isOpen = true" @hide="onHide">
            <div class="w-80 max-w-[80vw]">
                <p class="mb-2 text-xs font-semibold text-gray-500">{{ ctrans("Sidebar colour") }}</p>
                <ChatTheme :form="sidebar" field-name="chat_theme" :field-data="{ noSaveButton: true }" :submit="saveSidebar" compact />
                <p v-if="sidebarError" class="mt-2 text-xs text-red-600">{{ sidebarError }}</p>
            </div>
        </Popover>
    </div>
</template>
