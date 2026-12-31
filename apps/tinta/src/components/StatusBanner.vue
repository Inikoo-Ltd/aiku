<script setup lang="ts">
import { t } from "../i18n"
import { brokenPrinter, printTestLabel, station } from "../station/station"
import AppIcon from "./AppIcon.vue"
</script>

<template>
    <div v-if="station && !station.isOnline" class="banner offline" role="status">
        <AppIcon name="offline" />
        <div class="text">
            <strong>{{ station.isAikuInTrouble ? t("aiku is not answering") : t("No internet") }}</strong>
            <div>{{ station.isAikuInTrouble ? t("Printing starts again by itself when aiku is back.") : t("Check the network cable or the Wi-Fi. Printing starts again by itself.") }}</div>
        </div>
    </div>
    <div v-else-if="brokenPrinter" class="banner problem" role="alert">
        <AppIcon name="warning" />
        <div class="text">
            <strong>{{ t(":printer is not printing", { printer: brokenPrinter.name }) }}</strong>
            <div>{{ t("Check that it is switched on, has labels, and its lid is closed.") }}</div>
        </div>
        <button type="button" class="button go" @click="printTestLabel(brokenPrinter.name)"><AppIcon name="testLabel" />{{ t("Print a test label") }}</button>
    </div>
</template>

<style scoped>
.banner {
    flex: none;
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 14px 24px;
}

.banner > .icon {
    font-size: 30px;
}

.offline {
    background: var(--offline-bg);
    color: var(--text-soft);
}

.problem {
    background: var(--bad-bg);
    color: var(--bad);
}

.text {
    flex: 1;
}

.text div {
    color: var(--text);
}

strong {
    font-size: 17px;
    line-height: 23px;
}
</style>
