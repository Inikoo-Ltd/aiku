<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-28 16:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { computed } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faExclamationTriangle, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import type { ConfirmationOptions } from "@/Composables/useConfirm"

const props = defineProps<{
    options: ConfirmationOptions
    size?: string
}>()

const emit = defineEmits<{
    accept: []
    reject: []
}>()

const isDestructive = computed(() => props.options.acceptProps?.severity === "danger")
const focusClass = "focus-visible:ring-2 focus-visible:ring-offset-1 focus-visible:ring-[var(--app-accent,var(--theme-color-4,#4b5563))]"
</script>

<template>
    <div class="flex w-full justify-end gap-2">
        <Button type="tertiary" :size="size" :autofocus="isDestructive || undefined" :class="focusClass"
            :label="options.rejectLabel || options.rejectProps?.label || ctrans('No')" @click="emit('reject')">
            <template #icon>
                <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
            </template>
        </Button>
        <Button type="tertiary" :size="size" :autofocus="!isDestructive || undefined" :class="focusClass"
            :label="options.acceptLabel || options.acceptProps?.label || ctrans('Yes')" @click="emit('accept')">
            <template #icon>
                <FontAwesomeIcon :icon="isDestructive ? faExclamationTriangle : faCheck" :class="isDestructive ? 'text-amber-500' : 'text-green-600'"
                    fixed-width aria-hidden="true" />
            </template>
        </Button>
    </div>
</template>
