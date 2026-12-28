<script setup lang="ts">
const value = defineModel<string>({ required: true })

defineProps<{
    label: string
    autocomplete?: "off" | "new-password"
    plain?: boolean
}>()
</script>

<template>
    <label class="flex flex-col gap-y-1 text-sm">
        <span>{{ label }} <span class="text-red-500">*</span></span>
        <input
            v-model="value"
            :type="plain ? 'text' : 'password'"
            :autocomplete="autocomplete ?? 'off'"
            spellcheck="false"
            autocorrect="off"
            autocapitalize="off"
            class="notes-input" />
    </label>
</template>
