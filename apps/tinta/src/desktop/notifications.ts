import { isPermissionGranted, requestPermission, sendNotification } from "@tauri-apps/plugin-notification"
import { watch } from "vue"
import { t } from "../i18n"
import { brokenPrinter, station } from "../station/station"
import { isDesktop } from "./desktop"

const OFFLINE_NOTICE_MS = 120000

async function notify(title: string, body: string) {
    const isAllowed = (await isPermissionGranted()) || (await requestPermission()) === "granted"
    if (isAllowed) {
        sendNotification({ title, body })
    }
}

export function startNotifications() {
    if (!isDesktop) {
        return
    }
    watch(() => brokenPrinter.value?.name, (broken, recovered) => {
        if (broken) {
            void notify(t(":printer is not printing", { printer: broken }), t("Check that it is switched on, has labels, and its lid is closed."))
        } else if (recovered && station.value) {
            void notify(t("Printing again"), t(":printer is back.", { printer: recovered }))
        }
    })

    let offlineTimer: number | undefined
    watch(() => station.value?.isOnline, (isOnline) => {
        clearTimeout(offlineTimer)
        if (isOnline === false) {
            offlineTimer = window.setTimeout(() => void notify(t("No internet for 2 minutes"), t("Check the network cable or the Wi-Fi.")), OFFLINE_NOTICE_MS)
        }
    }, { immediate: true })
}
