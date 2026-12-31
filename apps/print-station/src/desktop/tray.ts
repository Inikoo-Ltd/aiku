import { invoke } from "@tauri-apps/api/core"
import { listen } from "@tauri-apps/api/event"
import { watchEffect } from "vue"
import { t } from "../i18n"
import { condition, failedCount, isPaused, printTestLabel, queueCount, station, stationPrinters, togglePause, type Condition } from "../station/station"
import { conditionText } from "../station/wording"
import { isDesktop } from "./desktop"
import { copySupportDetails } from "./support"

const trayState: Record<Condition, string> = {
    notConnected: "not-connected",
    noInternet: "no-internet",
    paused: "paused",
    printerProblem: "printer-problem",
    ready: "ready",
}

const trayActions: Record<string, () => unknown> = {
    test: () => printTestLabel(stationPrinters.value[0]?.name),
    pause: togglePause,
    copy: copySupportDetails,
}

export function startTray() {
    if (!isDesktop) {
        return
    }
    void listen<string>("tray-action", ({ payload }) => trayActions[payload]?.())
    watchEffect(() => {
        const content = {
            state: trayState[condition.value],
            status: conditionText[condition.value](),
            counts: station.value ? t(":queue in the queue, :failed failed", { queue: queueCount.value, failed: failedCount.value }) : " ",
            open: t("Open Tinta"),
            test: t("Print a test label"),
            pause: isPaused.value ? t("Resume") : t("Pause for 15 minutes"),
            copy: t("Copy details for support"),
            isConnected: station.value !== null,
        }
        void invoke("set_tray", { content }).catch(() => undefined)
    })
}
