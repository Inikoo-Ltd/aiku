<script setup lang="ts">
import { onMounted, ref } from "vue"
import { t } from "../i18n"
import { linkMarkupOf, webAddressOf } from "../state/linkMarkup"

const props = defineProps<{ text: string, address: string }>()
const emit = defineEmits<{ close: [], insert: [markup: string] }>()

const text = ref(props.text)
const address = ref(props.address)
const problem = ref<string | null>(null)
const textInput = ref<HTMLInputElement | null>(null)
const addressInput = ref<HTMLInputElement | null>(null)

onMounted(() => (props.text && !props.address ? addressInput : textInput).value?.focus())

function addLink() {
    const webAddress = webAddressOf(address.value)
    if (!webAddress) {
        problem.value = t("Enter a web address, such as https://www.example.com")
        addressInput.value?.focus()
        return
    }
    emit("insert", linkMarkupOf(text.value, webAddress))
}
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc.stop="emit('close')" @keydown.enter.stop.prevent="addLink">
        <section class="dialog" role="dialog" :aria-label="t('Add a link')">
            <h2>{{ t("Add a link") }}</h2>
            <label>
                <span>{{ t("Text to show") }}</span>
                <input ref="textInput" v-model="text">
            </label>
            <label>
                <span>{{ t("Web address") }} <span class="required">*</span></span>
                <input ref="addressInput" v-model="address" placeholder="https://" inputmode="url" spellcheck="false" @input="problem = null">
            </label>
            <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
            <div class="dialog-actions">
                <button type="button" class="button" @keydown.enter.stop @click="emit('close')">{{ t("Cancel") }}</button>
                <button type="button" class="button primary" @click="addLink">{{ t("Add link") }}</button>
            </div>
        </section>
    </div>
</template>
