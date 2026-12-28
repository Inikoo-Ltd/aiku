<script setup lang="ts">
import { computed, defineAsyncComponent, ref } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faAdjust, faMoon, faSun } from "@fal"
import Modal from "@/Components/Utils/Modal.vue"
import { appearance } from "@/Composables/useAppearance"
import { ctrans } from "@/Composables/useTrans"

const AppearanceSettings = defineAsyncComponent(() => import("@/Components/Profile/AppearanceSettings.vue"))

const isOpen = ref(false)

const icon = computed(() => ({ system: faAdjust, light: faSun, dark: faMoon })[appearance.value])

const label = computed(() => {
    const choice = { system: ctrans("Same as my device"), light: ctrans("Light"), dark: ctrans("Dark") }[appearance.value]
    return `${ctrans("Appearance")}: ${choice}`
})
</script>

<template>
    <button type="button" class="flex h-5 items-center leading-none text-slate-200 hover:text-white"
        v-tooltip="label" :aria-label="label" data-track="footer:appearance" @click="isOpen = true">
        <FontAwesomeIcon :icon="icon" fixed-width aria-hidden="true" />
    </button>
    <Modal :isOpen="isOpen" width="w-full max-w-xl" closeButton @onClose="isOpen = false">
        <h2 class="mb-3 text-sm font-semibold text-gray-600">{{ ctrans("Appearance") }}</h2>
        <div class="-m-1 max-h-[70vh] min-h-40 overflow-y-auto p-1">
            <AppearanceSettings />
        </div>
    </Modal>
</template>
