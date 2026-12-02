<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faSignOutAlt } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { Popover, PopoverButton, PopoverPanel } from "@headlessui/vue"
import { inject, ref } from "vue"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { useLogoutAuth } from "@/Composables/useAppMethod"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"

library.add(faSignOutAlt)

const layout = inject("layout", layoutStructure)
const isLoggingOut = ref(false)

const logout = () => {
    useLogoutAuth(layout.user, {
        onStart: () => (isLoggingOut.value = true),
        onError: () => (isLoggingOut.value = false),
    })
}
</script>

<template>
    <Popover v-slot="{ open }">
        <PopoverButton as="template">
            <button
                type="button"
                :class="[open ? 'text-[var(--chat-text)]' : 'text-[var(--chat-muted)] hover:text-[var(--chat-text)]', layout.messagingSidebar.show ? 'justify-end pr-4' : 'justify-center']"
                v-tooltip="{ content: layout.messagingSidebar.show ? '' : ctrans('Log out'), placement: 'left' }"
                :aria-label="ctrans('Log out')"
                class="flex h-9 w-full items-center gap-x-2 outline-none transition-colors hover:bg-[var(--chat-line)] focus-visible:bg-[var(--chat-line)]">
                <FontAwesomeIcon icon="fal fa-sign-out-alt" class="text-xs" fixed-width aria-hidden="true" />
                <span v-if="layout.messagingSidebar.show" class="whitespace-nowrap text-xs">{{ ctrans("Log out") }}</span>
            </button>
        </PopoverButton>

        <Teleport to="body">
        <PopoverPanel class="fixed bottom-11 right-2 z-[45] rounded-md border border-gray-200 bg-white px-4 py-3 shadow">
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
