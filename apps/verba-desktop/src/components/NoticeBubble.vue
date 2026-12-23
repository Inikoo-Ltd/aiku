<!--
  Author: Louis Perez
  GitHub: https://github.com/louis-perez
-->
<script setup lang="ts">
import { faCheck, faExclamationCircle } from "../icons"
import { notice } from "../state/notice"
import Icon from "./Icon.vue"
</script>

<template>
    <Teleport to="body">
        <Transition name="notice">
            <div v-if="notice" class="notice" :class="{ problem: notice.isProblem }" role="status"><Icon :icon="notice.isProblem ? faExclamationCircle : faCheck" /> {{ notice.text }}</div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.notice {
    position: fixed;
    bottom: 32px;
    left: 50%;
    z-index: 1000;
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 9px 14px;
    transform: translateX(-50%);
    border: 1px solid var(--chat-line-strong);
    border-radius: 999px;
    background: var(--surface);
    color: var(--chat-text);
    box-shadow: var(--shadow-pop);
    font-size: 13px;
    font-weight: 600;
    pointer-events: none;
}

.notice.problem {
    color: #dc2626;
}

.notice-enter-active,
.notice-leave-active {
    transition: opacity 0.18s var(--ease-out), transform 0.18s var(--ease-out);
}

.notice-enter-from,
.notice-leave-to {
    opacity: 0;
    transform: translate(-50%, 6px);
}
</style>
