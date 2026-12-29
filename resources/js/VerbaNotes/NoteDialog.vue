<!--
  - Author Louis Perez
  - Created on 29-12-2026-14h-40m
  - Github: https://github.com/louis-perez
  - Copyright: 2026
  -->

<script setup lang="ts">
import { onMounted, ref, watch } from "vue"
import { faCheck, faTimes, faTrashAlt } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { withinLimit } from "@/VerbaNotes/noteCategories"

const props = defineProps<{ title: string; note: string; actionLabel: string; isDelete?: boolean }>()
const emit = defineEmits<{ close: []; submit: [name: string] }>()

const name = ref("")
watch(name, (typed) => (name.value = withinLimit(typed)))
const form = ref<HTMLFormElement>()

onMounted(() => form.value?.querySelector<HTMLElement>("input, button")?.focus())

const submit = () => {
    if (props.isDelete || name.value.trim()) {
        emit("submit", name.value)
    }
}
</script>

<template>
    <div class="fixed inset-0 z-20 flex items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" :aria-label="title" @click.self="emit('close')" @keydown.esc="emit('close')">
        <div class="verba-pane notes-pane w-full max-w-sm rounded-lg shadow-xl">
            <form ref="form" class="flex flex-col gap-y-3 p-5" @submit.prevent="submit">
                <h2 class="break-words text-sm font-semibold text-[var(--desk-strong)]">{{ title }}</h2>
                <label v-if="!isDelete" class="flex flex-col gap-y-1 text-sm">
                    <span>{{ ctrans("Name") }} <span class="text-red-500">*</span></span>
                    <input v-model="name" type="text" autocomplete="off" class="notes-input" />
                </label>
                <p class="text-xs">{{ note }}</p>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :icon="faTimes" :label="ctrans('Cancel')" @click="emit('close')" />
                    <Button :type="isDelete ? 'delete' : 'primary'" full native-type="submit" :icon="isDelete ? faTrashAlt : faCheck" :label="actionLabel" :disabled="!isDelete && !name.trim()" />
                </div>
            </form>
        </div>
    </div>
</template>
