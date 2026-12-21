<script setup lang="ts">
import { t } from "../i18n"

const emit = defineEmits<{ confirm: [], close: [] }>()
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog" role="dialog" :aria-label="t('Notify everyone?')">
            <h2>{{ t("Notify everyone?") }}</h2>
            <p class="muted-text">{{ t("This will notify everyone in this chat.") }}</p>
            <div class="dialog-actions">
                <button type="button" class="button" @click="emit('close')">{{ t("Cancel") }}</button>
                <button type="button" class="button primary" autofocus @click="emit('confirm')">{{ t("Notify and send") }}</button>
            </div>
        </section>
    </div>
</template>
