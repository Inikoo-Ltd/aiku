<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from "vue"
import { callWindow, focusCallWindow } from "../desktop/callWindows"
import { t, tp } from "../i18n"
import { faPhone } from "../icons"
import Icon from "./Icon.vue"

const now = ref(Date.now())
let clock: ReturnType<typeof setInterval> | undefined

const elapsed = (since: number) => {
    const seconds = Math.max(0, Math.floor((now.value - since) / 1000))
    const minutes = Math.floor(seconds / 60)
    return `${minutes}:${String(seconds % 60).padStart(2, "0")}`
}

onMounted(() => (clock = setInterval(() => (now.value = Date.now()), 1000)))
onBeforeUnmount(() => clearInterval(clock))
</script>

<template>
    <Transition name="call-bar">
        <button v-if="callWindow.isOpen && callWindow.summary" type="button" class="call-bar" :title="t('Back to the call')" @click="focusCallWindow">
            <span class="live"><Icon :icon="faPhone" /></span>
            <strong>{{ callWindow.summary.title }}</strong>
            <span class="detail">{{ tp("1 person", ":count people", callWindow.summary.people) }} · {{ elapsed(callWindow.summary.since) }}</span>
            <span class="back">{{ t("Back to the call") }}</span>
        </button>
    </Transition>
</template>

<style scoped>
.call-bar {
    position: fixed;
    left: 50%;
    top: 46px;
    z-index: 70;
    transform: translateX(-50%);
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 6px 8px 6px 6px;
    border: 0;
    border-radius: 999px;
    background: #1d6b4a;
    color: #ffffff;
    font: inherit;
    font-size: 13px;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.25);
    cursor: pointer;
}

.call-bar:hover {
    background: #20784f;
}

.call-bar-enter-active,
.call-bar-leave-active {
    transition: opacity 0.18s var(--ease-out), transform 0.18s var(--ease-out);
}

.call-bar-enter-from,
.call-bar-leave-to {
    opacity: 0;
    transform: translate(-50%, -6px);
}

.live {
    width: 24px;
    height: 24px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.18);
    display: grid;
    place-items: center;
    font-size: 11px;
    animation: pulse 1.8s ease-out infinite;
}

@keyframes pulse {
    0% { box-shadow: 0 0 0 0 rgba(255, 255, 255, 0.45); }
    100% { box-shadow: 0 0 0 10px rgba(255, 255, 255, 0); }
}

.detail {
    opacity: 0.85;
    font-variant-numeric: tabular-nums;
}

.back {
    padding: 3px 10px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.16);
    font-weight: 600;
}
</style>
