<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faRunning } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { Popover, PopoverButton, PopoverPanel } from "@headlessui/vue"
import { inject, ref } from "vue"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { useLogoutAuth } from "@/Composables/useAppMethod"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"

library.add(faRunning)

const layout = inject("layout", layoutStructure)
const isLoggingOut = ref(false)

const redTone = (isOpen: boolean) => isOpen ? "text-[var(--chat-red)]" : "text-[var(--chat-muted)] group-hover/logout:text-[var(--chat-red)] group-focus-visible/logout:text-[var(--chat-red)]"
const greenTone = (isOpen: boolean) => isOpen ? "text-[var(--chat-green)]" : "text-[var(--chat-muted)] group-hover/logout:text-[var(--chat-green)] group-focus-visible/logout:text-[var(--chat-green)]"

const logout = () => {
    useLogoutAuth(layout.user, {
        onStart: () => (isLoggingOut.value = true),
        onError: () => (isLoggingOut.value = false),
    })
}
</script>

<template>
    <Popover v-slot="{ open }">
        <div :class="layout.messagingSidebar.show ? 'p-2' : ''">
            <PopoverButton as="template">
                <button
                    type="button"
                    :class="layout.messagingSidebar.show
                        ? ['h-8 rounded-md border text-[var(--chat-text)] hover:border-[var(--chat-red)] focus-visible:border-[var(--chat-red)]', open ? 'border-[var(--chat-red)] bg-[var(--chat-line)]' : 'border-[var(--chat-line)]']
                        : ['h-11 flex-col gap-y-1', open && 'bg-[var(--chat-line)]']"
                    :aria-label="ctrans('Log out')"
                    class="group/logout flex w-full items-center justify-center gap-x-2 outline-none transition-colors hover:bg-[var(--chat-line)] focus-visible:bg-[var(--chat-line)]">
                    <FontAwesomeIcon
                        icon="fal fa-running"
                        class="text-xs transition-colors"
                        :class="layout.messagingSidebar.show ? redTone(open) : greenTone(open)"
                        fixed-width
                        aria-hidden="true" />
                    <span v-if="layout.messagingSidebar.show" class="whitespace-nowrap text-xs font-medium">{{ ctrans("Log out") }}</span>
                    <span
                        v-else
                        class="w-full truncate px-0.5 text-center text-[9px] leading-none transition-colors"
                        :class="greenTone(open)">{{ ctrans("Exit") }}</span>
                </button>
            </PopoverButton>
        </div>

        <Teleport to="body">
        <PopoverPanel :class="layout.messagingSidebar.show ? 'bottom-14' : 'bottom-11'" class="fixed right-2 z-[45] rounded-md border border-gray-200 bg-white px-4 py-3 shadow">
            <div class="flex min-w-32 flex-col justify-center gap-y-2">
                <div class="whitespace-nowrap text-xs text-gray-500">
                    {{ ctrans("Are you sure want to logout?") }}
                </div>
                <div class="mx-auto">
                    <Button @click="logout" :loading="isLoggingOut" :label="ctrans('Yes, Logout')" type="red" />
                </div>
            </div>
        </PopoverPanel>
        </Teleport>
    </Popover>
</template>
