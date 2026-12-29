<script setup lang="ts">
import { onMounted, reactive, ref, useTemplateRef } from "vue"
import { t } from "../i18n"

interface PromptField {
    key: string
    label: string
    value?: string
    placeholder?: string
    required?: boolean
}

const props = defineProps<{ title: string, actionLabel: string, fields: PromptField[], note?: string, danger?: boolean }>()
const emit = defineEmits<{ close: [], submit: [values: Record<string, string>] }>()

const values = reactive<Record<string, string>>(Object.fromEntries(props.fields.map((field) => [field.key, field.value ?? ""])))
const problem = ref<string | null>(null)
const inputs = useTemplateRef<HTMLInputElement[]>("inputs")

onMounted(() => inputs.value?.[0]?.focus())

function submit() {
    const missing = props.fields.find((field) => field.required && !values[field.key].trim())
    if (missing) {
        problem.value = t(":label is needed.", { label: missing.label })
        return
    }
    emit("submit", { ...values })
}
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <form class="dialog" role="dialog" :aria-label="title" @submit.prevent="submit">
            <h2>{{ title }}</h2>
            <p v-if="note" class="muted-text">{{ note }}</p>
            <label v-for="field in fields" :key="field.key">
                <span>{{ field.label }} <span v-if="field.required" class="required">*</span></span>
                <input v-model="values[field.key]" ref="inputs" :placeholder="field.placeholder">
            </label>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions">
                <button type="button" class="button" @click="emit('close')">{{ t("Cancel") }}</button>
                <button type="submit" class="button" :class="danger ? 'danger' : 'primary'">{{ actionLabel }}</button>
            </div>
        </form>
    </div>
</template>
