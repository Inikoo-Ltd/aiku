<script setup lang="ts">
import { computed, ref } from "vue"
import { LANGUAGES, locale, localeTag, t, type LanguageCode } from "../i18n"
import { chooseLanguage } from "../i18n/account"
import { refreshReaderLanguage } from "../state/verba"
import SelectMenu, { type SelectOption } from "./SelectMenu.vue"

const emit = defineEmits<{ saved: [message: string], problem: [message: string] }>()
const isSaving = ref(false)

const options = computed<SelectOption[]>(() => {
    const names = new Intl.DisplayNames([localeTag()], { type: "language" })
    return LANGUAGES.map((language) => {
        const local = names.of(language.code)
        return { value: language.code, label: local && local.toLowerCase() !== language.name.toLowerCase() ? `${language.name} · ${local}` : language.name }
    })
})

async function change(code: string) {
    if (code === locale.value || isSaving.value) {
        return
    }
    isSaving.value = true
    try {
        await chooseLanguage(code as LanguageCode)
        void refreshReaderLanguage().catch(() => undefined)
        emit("saved", t("Language changed."))
    } catch {
        emit("problem", t("Verba changed language on this computer, but could not save it to your account. It will try again next time."))
    } finally {
        isSaving.value = false
    }
}
</script>

<template>
    <section class="language">
        <h2>{{ t("Language") }}</h2>
        <p class="hint">{{ t("Verba, and the messages aiku sends you, use this language. It is saved on this computer and on your account.") }}</p>
        <SelectMenu :model-value="locale" :label="t('Language')" :options="options" searchable @update:model-value="change" />
    </section>
</template>

<style scoped>
.language {
    display: flex;
    flex-direction: column;
    gap: 10px;
    max-width: 520px;
}

h2 {
    margin: 0 0 6px;
    font-size: 20px;
    font-weight: 900;
    letter-spacing: -0.01em;
}

.hint {
    margin: -4px 0 2px;
    font-size: 13px;
    color: var(--chat-muted);
}
</style>
