<script setup lang="ts">
import { ref } from "vue"
import { inputDateTime, inAnHour } from "../state/localTime"
import { t } from "../i18n"

const props = defineProps<{ title: string, actionLabel: string, initial?: Date }>()
const emit = defineEmits<{ choose: [date: Date], close: [] }>()

const value = ref(inputDateTime(props.initial ?? inAnHour()))
const minimum = inputDateTime(new Date())
const problem = ref<string | null>(null)

function choose() {
    const date = new Date(value.value)
    if (Number.isNaN(date.getTime()) || date.getTime() <= Date.now()) {
        problem.value = t("Pick a time in the future.")
        return
    }
    emit("choose", date)
}
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog" role="dialog" :aria-label="title">
            <h2>{{ title }}</h2>
            <label>{{ t("Date and time") }} <input v-model="value" type="datetime-local" :min="minimum" autofocus></label>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions">
                <button type="button" class="button" @click="emit('close')">{{ t("Cancel") }}</button>
                <button type="button" class="button primary" @click="choose">{{ actionLabel }}</button>
            </div>
        </section>
    </div>
</template>
