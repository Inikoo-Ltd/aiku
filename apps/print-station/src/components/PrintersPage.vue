<script setup lang="ts">
import { ref } from "vue"
import { t } from "../i18n"
import type { IconName } from "../icons"
import { printCountOf, printTestLabel, station, testedPrinters, untestedPrinters } from "../station/station"
import type { Printer } from "../station/types"
import type { Tone } from "../station/wording"
import AppIcon from "./AppIcon.vue"

const explainedPrinter = ref<string | null>(null)

const canTest = (printer: Printer) => isOurs(printer) || printer.state === "notSetUp"

function testTextOf(printer: Printer) {
    if (testedPrinters.has(printer.name)) {
        return t("Test label sent")
    }
    return untestedPrinters.has(printer.name) ? t("Could not send it, try again") : t("Print a test label")
}

const isOurs = (printer: Printer) => printer.state === "working" || printer.state === "notPrinting"

function lookOf(printer: Printer): { icon: IconName, tone: Tone, text: string } {
    if (printer.state === "throughPrintNode") {
        return { icon: "detour", tone: "muted", text: t("Its prints are not listed here") }
    }
    if (printer.state === "notSetUp") {
        return { icon: "setup", tone: "muted", text: t("Not switched in aiku yet") }
    }
    if (printer.state === "oneUserOnly") {
        return { icon: "warning", tone: "amber", text: t("Installed for one Windows user only") }
    }
    if (!station.value?.isOnline) {
        return { icon: "waiting", tone: "muted", text: t("Waiting for the internet") }
    }
    return printer.state === "working" ? { icon: "sent", tone: "good", text: t("No problems reported") } : { icon: "failed", tone: "bad", text: t("Not printing") }
}

function routeOf(printer: Printer) {
    if (isOurs(printer)) {
        return t("Print station")
    }
    return printer.state === "throughPrintNode" ? "PrintNode" : t("Not set up")
}
</script>

<template>
    <div class="page">
        <h1>{{ t("Printers") }}</h1>
        <div v-if="!station?.printers.length">{{ t("No printer found on this computer. Install one, and it shows here by itself.") }}</div>
        <section v-for="printer in station?.printers" :key="printer.name" class="printer" :aria-label="printer.name">
            <span class="tile"><AppIcon name="printer" /></span>
            <div class="name">
                <h2>{{ printer.name }}</h2>
                <div class="state" :class="`tone-${lookOf(printer).tone}`"><AppIcon :name="lookOf(printer).icon" />{{ lookOf(printer).text }}</div>
            </div>
            <div class="fact"><span class="muted">{{ t("Prints through") }}</span><strong>{{ routeOf(printer) }}</strong></div>
            <div v-if="printer.paper" class="fact"><span class="muted">{{ t("Paper") }}</span><strong>{{ printer.paper }}</strong></div>
            <div v-if="isOurs(printer)" class="fact"><span class="muted">{{ t("Today") }}</span><strong>{{ printCountOf(printer.name) === 1 ? t("1 print") : t(":count prints", { count: printCountOf(printer.name) }) }}</strong></div>
            <button v-if="canTest(printer)" type="button" class="button" :disabled="testedPrinters.has(printer.name)" @click="printTestLabel(printer.name)"><AppIcon name="testLabel" />{{ testTextOf(printer) }}</button>
            <button v-else-if="printer.state === 'oneUserOnly'" type="button" class="button" :aria-expanded="explainedPrinter === printer.name" @click="explainedPrinter = explainedPrinter === printer.name ? null : printer.name">{{ t("How to fix it") }}</button>
            <p v-if="explainedPrinter === printer.name">{{ t("“:printer” is installed for one Windows user only. Install it for the whole computer to print to it from aiku.", { printer: printer.name }) }}</p>
        </section>
        <div class="muted">{{ t("Paper, and PrintNode or print station, are set in aiku.") }}</div>
    </div>
</template>

<style scoped>
.printer {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 14px 22px;
    padding: 18px;
    border: 1px solid var(--line);
    border-radius: 12px;
}

.tile {
    width: 56px;
    height: 56px;
    border-radius: 12px;
    font-size: 32px;
}

.name {
    flex: 1 1 210px;
}

.state {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 3px;
}

.state .icon {
    font-size: 19px;
}

.fact {
    flex: 0 0 112px;
    display: flex;
    flex-direction: column;
}

p {
    flex: 1 0 100%;
    margin: 0;
    padding: 12px 14px;
    border-radius: 8px;
    background: var(--amber-bg);
}
</style>
