<script setup lang="ts">
import { computed, ref } from "vue"
import { version } from "../desktop/desktop"
import { copySupportDetails } from "../desktop/support"
import { t, timeOf } from "../i18n"
import type { IconName } from "../icons"
import { disconnect, printTestLabel, station, testablePrinter, testedPrinters, untestedPrinters } from "../station/station"
import type { Tone } from "../station/wording"
import AppIcon from "./AppIcon.vue"

const COPIED_MS = 3000

const copyResult = ref<"copied" | "failed" | null>(null)

const isNotDisconnected = ref(false)
const isDisconnecting = ref(false)
const isWindows = navigator.userAgent.includes("Windows")

const testPrinter = computed(() => testablePrinter.value?.name)

const testText = computed(() => {
    if (testPrinter.value && testedPrinters.has(testPrinter.value)) {
        return t("Test label sent")
    }
    return testPrinter.value && untestedPrinters.has(testPrinter.value) ? t("Could not send it, try again") : t("Print a test label")
})

async function disconnectThisComputer() {
    isDisconnecting.value = true
    isNotDisconnected.value = !(await disconnect().catch(() => false))
    isDisconnecting.value = false
}

const checks = computed(() => {
    const current = station.value
    if (!current) {
        return []
    }
    const good = (name: string, text: string) => ({ name, text, icon: "sent" as IconName, tone: "good" as Tone })
    const warning = (name: string, text: string) => ({ name, text, icon: "warning" as IconName, tone: "amber" as Tone })
    const wholeComputer = current.printers.filter((printer) => printer.state !== "oneUserOnly").length
    const allPrinters = current.printers.length
    const printersText = t(":count of :total", { count: wholeComputer, total: allPrinters })
    return [
        current.isOnline || current.isAikuInTrouble ? good(t("Internet"), t("Connected")) : { name: t("Internet"), text: t("Not connected"), icon: "offline" as IconName, tone: "bad" as Tone },
        current.isOnline ? good("aiku", t("Connected")) : { name: "aiku", text: t("Last seen :time", { time: timeOf(current.lastSeenAt) }), icon: "waiting" as IconName, tone: "muted" as Tone },
        allPrinters === 0 ? warning(t("Printers for the whole computer"), t("None found")) : wholeComputer === allPrinters ? good(t("Printers for the whole computer"), printersText) : warning(t("Printers for the whole computer"), printersText),
        current.startsWithComputer ? good(t("Starts with the computer"), t("Yes")) : warning(t("Starts with the computer"), t("No")),
        ...(current.isSleepOff === null ? [] : [current.isSleepOff ? good(t("Sleep"), t("Switched off")) : warning(t("Sleep"), t("Switched on"))]),
    ]
})

async function copyDetails() {
    copyResult.value = (await copySupportDetails()) ? "copied" : "failed"
    window.setTimeout(() => (copyResult.value = null), COPIED_MS)
}
</script>

<template>
    <div class="page">
        <h1>{{ t("Setup and help") }}</h1>
        <div class="columns">
            <section>
                <h2>{{ t("Checks") }}</h2>
                <div v-for="check in checks" :key="check.name" class="check"><span>{{ check.name }}</span><span class="value" :class="`tone-${check.tone}`"><AppIcon :name="check.icon" />{{ check.text }}</span></div>
            </section>
            <section>
                <h2>{{ t("This computer") }}</h2>
                <div class="check"><span>{{ t("Name") }}</span><span class="muted">{{ station?.computerName }}</span></div>
                <div class="check"><span>{{ t("In aiku") }}</span><span class="muted">{{ station?.name }}</span></div>
                <div v-if="version" class="check"><span>{{ t("Version") }}</span><span class="muted">{{ version }}</span></div>
            </section>
        </div>
        <div class="actions">
            <button type="button" class="button" :disabled="!testPrinter || testedPrinters.has(testPrinter)" @click="printTestLabel(testPrinter)"><AppIcon name="testLabel" />{{ testText }}</button>
            <button type="button" class="button" @click="copyDetails"><AppIcon name="copy" />{{ copyResult === "copied" ? t("Copied") : copyResult === "failed" ? t("Could not copy, try again") : t("Copy details for support") }}</button>
        </div>
        <div class="disconnect">
            <div><strong>{{ t("Disconnect this computer") }}</strong><div class="muted">{{ isWindows ? t("Its printers go back to PrintNode. Needs a Windows administrator.") : t("Its printers go back to PrintNode.") }}</div><div v-if="isNotDisconnected" class="tone-bad" role="alert">{{ t("Not disconnected. It needs an administrator and an answer from aiku.") }}</div></div>
            <button type="button" class="button danger" :disabled="isDisconnecting" @click="disconnectThisComputer">{{ t("Disconnect") }}</button>
        </div>
    </div>
</template>

<style scoped>
.columns {
    display: flex;
    flex-wrap: wrap;
    gap: 24px 44px;
}

section {
    flex: 1 1 320px;
}

.check {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    min-height: 46px;
    border-bottom: 1px solid var(--line);
}

.value {
    display: flex;
    align-items: center;
    gap: 8px;
}

.value .icon {
    font-size: 19px;
}

.actions {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}

.disconnect {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    margin-top: 12px;
    padding-top: 20px;
    border-top: 1px solid var(--line);
}
</style>
