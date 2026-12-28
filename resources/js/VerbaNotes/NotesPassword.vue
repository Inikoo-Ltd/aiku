<script setup lang="ts">
import { onMounted, ref } from "vue"
import { faCheck, faTimes } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { cancelPassword, errorText, givePassword, page } from "@/VerbaNotes/notesStore"

const password = ref("")
const error = ref("")
const busy = ref(false)
const field = ref<HTMLInputElement>()

onMounted(() => field.value?.focus())

const confirm = async () => {
    if (!password.value) {
        return
    }
    busy.value = true
    error.value = ""
    try {
        await givePassword(password.value)
    } catch (caught) {
        error.value = errorText(caught)
    }
    busy.value = false
}
</script>

<template>
    <div class="fixed inset-0 z-20 flex items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" @keydown.esc="cancelPassword">
        <div class="verba-pane notes-pane w-full max-w-sm rounded-lg shadow-xl">
            <form class="flex flex-col gap-y-3 p-5" @submit.prevent="confirm">
                <h2 class="text-sm font-semibold text-[var(--desk-strong)]">{{ ctrans("Confirm it is you") }}</h2>
                <input type="text" autocomplete="username" :value="page.username" class="hidden" readonly />
                <label class="flex flex-col gap-y-1 text-sm">
                    <span>{{ ctrans("Your aiku password") }} <span class="text-red-500">*</span></span>
                    <input ref="field" v-model="password" type="password" autocomplete="current-password" class="notes-input" />
                </label>
                <p v-if="error" class="text-xs text-red-500" role="alert">{{ error }}</p>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :icon="faTimes" :label="ctrans('Cancel')" @click="cancelPassword" />
                    <Button type="primary" full native-type="submit" :icon="faCheck" :label="ctrans('Continue')" :loading="busy" />
                </div>
            </form>
        </div>
    </div>
</template>
