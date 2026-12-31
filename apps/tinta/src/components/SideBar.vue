<script setup lang="ts">
import { t } from "../i18n"
import type { IconName } from "../icons"
import { condition, failedCount, isPaused, station, togglePause } from "../station/station"
import { conditionText } from "../station/wording"
import AppIcon from "./AppIcon.vue"
import ThemeMenu from "./ThemeMenu.vue"

export type PageName = "prints" | "printers" | "setup"

const page = defineModel<PageName>({ required: true })

const pages: Array<{ value: PageName, icon: IconName, name: () => string }> = [
    { value: "prints", icon: "prints", name: () => t("Prints") },
    { value: "printers", icon: "printer", name: () => t("Printers") },
    { value: "setup", icon: "setup", name: () => t("Setup and help") },
]
</script>

<template>
    <nav class="side-bar" :aria-label="t('Tinta')">
        <div class="computer" :title="`${station?.name}: ${conditionText[condition]()}`">
            <div class="computer-name">{{ station?.name }}</div>
            <div class="status"><span class="dot" :class="condition" /><span class="status-text">{{ conditionText[condition]() }}</span></div>
        </div>
        <button v-for="item in pages" :key="item.value" type="button" class="nav-item" :class="{ current: page === item.value }" :aria-current="page === item.value ? 'page' : undefined" :title="item.name()" @click="page = item.value">
            <AppIcon :name="item.icon" />
            <span class="nav-label">{{ item.name() }}</span>
            <span v-if="item.value === 'prints' && failedCount > 0" class="nav-extra badge" :title="t(':count failed', { count: failedCount })">{{ failedCount }}</span>
        </button>
        <div class="room" />
        <p v-if="isPaused" class="pause-note">{{ t("PrintNode prints until you resume.") }}</p>
        <div class="foot">
            <button type="button" class="nav-item" :title="isPaused ? t('Resume') : t('Pause for 15 minutes')" @click="togglePause">
                <AppIcon :name="isPaused ? 'resume' : 'pause'" />
                <span class="nav-label">{{ isPaused ? t("Resume") : t("Pause for 15 minutes") }}</span>
            </button>
            <ThemeMenu />
        </div>
    </nav>
</template>

<style>
.side-bar {
    flex: none;
    display: flex;
    flex-direction: column;
    gap: 4px;
    width: 224px;
    padding: 18px 12px 12px;
    background: var(--sidebar);
    color: #ffffff;
}

.side-bar .nav-item {
    display: flex;
    align-items: center;
    gap: 11px;
    width: 100%;
    min-height: 42px;
    padding: 8px 12px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    text-align: left;
    font-size: 16px;
    font-weight: 700;
}

.side-bar .nav-item > .icon:first-child {
    font-size: 21px;
}

.side-bar .nav-item:hover {
    background: rgba(255, 255, 255, 0.1);
}

.side-bar .nav-item.current {
    background: rgba(255, 255, 255, 0.92);
    color: #39063a;
}

.side-bar .nav-item:focus-visible {
    outline-color: #ffffff;
}

.side-bar .nav-label {
    flex: 1;
}

.side-bar .foot {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding-top: 8px;
    border-top: 1px solid rgba(255, 255, 255, 0.16);
}

.side-bar .foot .nav-item {
    font-size: 15px;
}

.side-bar .computer {
    padding: 0 12px 16px;
}

.side-bar .computer-name {
    overflow-wrap: anywhere;
    font-size: 18px;
    line-height: 24px;
    font-weight: 900;
}

.side-bar .status {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #eadcea;
}

.side-bar .dot {
    flex: none;
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: #ffffff;
}

.side-bar .dot.ready {
    background: #5fd3a2;
}

.side-bar .dot.printerProblem {
    background: #ffd257;
}

.side-bar .badge {
    min-width: 22px;
    padding: 0 6px;
    border-radius: 99px;
    background: #cd2553;
    color: #ffffff;
    font-size: 14px;
    line-height: 22px;
    text-align: center;
}

.side-bar .room {
    flex: 1;
}

.side-bar .pause-note {
    margin: 0;
    padding: 0 12px 8px;
    font-size: 14px;
    line-height: 19px;
    color: #eadcea;
}

@media (max-width: 1040px) {
    .side-bar {
        width: 66px;
        padding: 18px 10px 12px;
    }

    .side-bar :is(.nav-label, .computer-name, .status-text, .pause-note, .chevron) {
        display: none;
    }

    .side-bar .computer {
        padding: 4px 0 14px;
    }

    .side-bar .status {
        justify-content: center;
    }

    .side-bar .nav-item {
        position: relative;
        justify-content: center;
        padding: 8px 0;
    }

    .side-bar .badge {
        position: absolute;
        top: 0;
        right: 0;
        min-width: 18px;
        padding: 0 4px;
        font-size: 12px;
        line-height: 18px;
    }
}
</style>
