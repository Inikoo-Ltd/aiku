<script setup lang="ts">
import { computed, ref } from "vue"
import { t } from "../i18n"
import { connect } from "../station/station"
import type { ConnectResult } from "../station/types"
import AppIcon from "./AppIcon.vue"

const CODE_LENGTH = 8
const HALF = CODE_LENGTH / 2

const code = ref("")
const problem = ref<Exclude<ConnectResult, "connected"> | null>(null)
const isConnecting = ref(false)

const shownCode = computed(() => (code.value.length > HALF ? `${code.value.slice(0, HALF)}-${code.value.slice(HALF)}` : code.value))
const isComplete = computed(() => code.value.length === CODE_LENGTH)

const problemText = {
    wrongCode: () => t("This code is wrong, already used or expired. Check it, or make a new one in aiku."),
    noInternet: () => t("No answer from aiku. Check the network cable or the Wi-Fi, then try again."),
    tooManyTries: () => t("Too many tries. Wait a minute, then try again."),
    notAvailable: () => t("This aiku has no print stations yet."),
    aikuProblem: () => t("aiku has a problem right now. Try again in a minute."),
    notKept: () => t("This computer could not keep the connection safe, so it was not connected. Restart the computer, then use a new code."),
}

function readCode(event: Event) {
    const input = event.target as HTMLInputElement
    code.value = input.value.toUpperCase().replace(/[^A-Z0-9]/g, "").slice(0, CODE_LENGTH)
    input.value = shownCode.value
    problem.value = null
}

async function submit() {
    if (!isComplete.value || isConnecting.value) {
        return
    }
    isConnecting.value = true
    const result = await connect(code.value).catch((): ConnectResult => "noInternet")
    isConnecting.value = false
    problem.value = result === "connected" ? null : result
}
</script>

<template>
    <form class="connect" @submit.prevent="submit">
        <span class="tile"><AppIcon name="computer" /></span>
        <div>
            <h1>{{ t("Connect this computer") }}</h1>
            <p>{{ t("Type the code from aiku.") }}<br>{{ t("Warehouse: Goods out, Print stations.") }}<br>{{ t("Office: Personal settings, Printers.") }}</p>
        </div>
        <label>
            {{ t("Code") }}
            <input :value="shownCode" :class="{ wrong: problem }" :aria-invalid="problem !== null" placeholder="XXXX-XXXX" autocomplete="off" spellcheck="false" autofocus @input="readCode">
        </label>
        <div v-if="problem" class="problem" role="alert"><AppIcon name="warning" /><span>{{ problemText[problem]() }}</span></div>
        <button type="submit" class="button" :class="{ go: isComplete }" :disabled="!isComplete || isConnecting">{{ isConnecting ? t("Connecting…") : t("Connect") }}</button>
        <div class="note">{{ t("A code works once, for 15 minutes") }}</div>
    </form>
</template>

<style scoped>
.connect {
    margin: auto;
    width: 440px;
    max-width: 100%;
    padding: 24px;
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.tile {
    width: 72px;
    height: 72px;
    border-radius: 18px;
    background: var(--selected);
    color: var(--accent-text);
    font-size: 40px;
}

h1 {
    font-size: 28px;
    line-height: 34px;
}

p {
    margin: 6px 0 0;
    font-size: 16px;
    line-height: 24px;
    color: var(--text-soft);
}

label {
    display: flex;
    flex-direction: column;
    gap: 8px;
    font-weight: 700;
}

input {
    width: 100%;
    height: 64px;
    padding: 0 16px;
    border: 2px solid var(--accent);
    border-radius: 8px;
    background: var(--bg);
    font-family: "JetBrains Mono", Consolas, monospace;
    font-size: 30px;
    font-weight: 700;
    letter-spacing: 0.08em;
}

input.wrong {
    border-color: var(--bad);
}

.problem {
    display: flex;
    gap: 10px;
    padding: 12px 14px;
    border-radius: 8px;
    background: var(--bad-bg);
    color: var(--bad);
}

.problem .icon {
    font-size: 21px;
}

.button {
    min-height: 48px;
    font-size: 16px;
}

.note {
    font-size: 14px;
    color: var(--muted);
}
</style>
