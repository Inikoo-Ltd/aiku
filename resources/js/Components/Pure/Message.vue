<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:35
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { ref } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTimes } from "@fal"
import { ctrans } from "@/Composables/useTrans"

defineOptions({ inheritAttrs: false })

withDefaults(defineProps<{
    severity?: "info" | "success" | "warn" | "error" | "secondary"
    size?: "small" | "large" | null
    variant?: "simple" | null
    closable?: boolean
}>(), {
    severity: "info",
})
const emit = defineEmits(["close"])

const isVisible = ref(true)

const close = () => {
    isVisible.value = false
    emit("close")
}
</script>

<template>
    <Transition name="app-message" appear>
        <div
            v-if="isVisible"
            role="alert"
            class="app-message"
            :class="[`app-message-${severity}`, { 'app-message-small': size === 'small', 'app-message-large': size === 'large', 'app-message-simple': variant === 'simple' }]"
            v-bind="$attrs"
        >
            <div class="app-message-content">
                <slot name="icon" />
                <div v-if="$slots.default" class="app-message-text">
                    <slot />
                </div>
                <button v-if="closable" type="button" class="app-message-close" :aria-label="ctrans('Close')" @click="close">
                    <FontAwesomeIcon :icon="faTimes" fixed-width aria-hidden="true" />
                </button>
            </div>
        </div>
    </Transition>
</template>

<style src="../../../css/message.css"></style>
