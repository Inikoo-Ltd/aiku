<script setup lang="ts">
import { nextTick, onMounted, ref } from "vue"
import type { Message } from "../api/types"
import { deleteStaffMessage, editStaffMessage, firstProblemOf } from "../api/verba"
import { t } from "../i18n"
import { removeMessage, replaceMessage } from "../state/verba"

const props = defineProps<{ mode: "edit" | "remove", message: Message }>()
const emit = defineEmits<{ close: [] }>()

const text = ref(props.message.body ?? "")
const field = ref<HTMLTextAreaElement | null>(null)
const isBusy = ref(false)
const problem = ref<string | null>(null)

onMounted(async () => {
    await nextTick()
    field.value?.focus()
    field.value?.setSelectionRange(text.value.length, text.value.length)
})

async function save() {
    if (isBusy.value || (props.mode === "edit" && !text.value.trim())) {
        return
    }
    if (props.mode === "edit" && text.value.trim() === (props.message.body ?? "").trim()) {
        emit("close")
        return
    }
    isBusy.value = true
    problem.value = null
    try {
        if (props.mode === "edit") {
            replaceMessage(await editStaffMessage(props.message.id, text.value.trim()))
        } else {
            await deleteStaffMessage(props.message.id)
            removeMessage({ conversation_ulid: props.message.conversation_ulid, id: props.message.id })
        }
        emit("close")
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isBusy.value = false
    }
}

function onFieldKey(event: KeyboardEvent) {
    if (event.key === "Enter" && !event.shiftKey && !event.ctrlKey && !event.isComposing) {
        event.preventDefault()
        void save()
    }
}
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog" role="dialog" :aria-label="mode === 'edit' ? t('Edit message') : t('Delete this message?')">
            <template v-if="mode === 'edit'">
                <h2>{{ t("Edit message") }}</h2>
                <textarea ref="field" v-model="text" rows="5" maxlength="5000" :aria-label="t('Message')" @keydown="onFieldKey" />
                <p class="muted-text">{{ t("Enter saves, Shift+Enter adds a new line. Everyone in the chat sees it marked as edited.") }}</p>
            </template>
            <template v-else>
                <h2>{{ t("Delete this message?") }}</h2>
                <p class="muted-text">{{ t("It is deleted for everyone in this chat.") }}</p>
            </template>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions">
                <button type="button" class="button" @click="emit('close')">{{ t("Cancel") }}</button>
                <button v-if="mode === 'edit'" type="button" class="button primary" :disabled="!text.trim() || isBusy" @click="save">{{ t("Save") }}</button>
                <button v-else type="button" class="button danger" :disabled="isBusy" @click="save">{{ t("Delete") }}</button>
            </div>
        </section>
    </div>
</template>
