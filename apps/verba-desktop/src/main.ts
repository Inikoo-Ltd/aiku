import { invoke } from "@tauri-apps/api/core"
import { createApp } from "vue"
import { windowRole } from "./desktop/callWindows"
import { closeDialogsWithEscape } from "./desktop/escapeCloses"
import { reportCrash, startCrashReporting } from "./desktop/crashReporting"
import { hideBrowserMenuOutsideText } from "./desktop/contextMenu"
import { keepRoomForMacButtons } from "./desktop/platform"
import { startZoom } from "./desktop/zoom"
import { applyRememberedSidebarTheme } from "./theme/themes"
import { applyRememberedColourMode } from "./theme/colourMode"
import { startLanguage } from "./i18n"
import "./i18n/account"
import "@fontsource/lato/400.css"
import "@fontsource/lato/400-italic.css"
import "@fontsource/lato/700.css"
import "@fontsource/lato/900.css"
import "@fontsource/lobster/400.css"
import "./styles.css"
import { useFlagEmojiFont } from "./desktop/flagEmoji"

startCrashReporting()
useFlagEmojiFont()

const reportProblem = (message: string) => void invoke("report_problem", { message: message.slice(0, 4000) }).catch(() => undefined)

window.addEventListener("error", (event) => reportProblem(`${event.message} at ${event.filename}:${event.lineno}:${event.colno}\n${(event.error as Error | undefined)?.stack ?? ""}`))
window.addEventListener("unhandledrejection", (event) => reportProblem(`Unhandled: ${(event.reason as Error)?.stack ?? String(event.reason)}`))

closeDialogsWithEscape()
hideBrowserMenuOutsideText()
startZoom()
keepRoomForMacButtons()
applyRememberedSidebarTheme()
applyRememberedColourMode()
await startLanguage()
const root = windowRole === "call" ? (await import("./CallApp.vue")).default : windowRole === "ring" ? (await import("./RingApp.vue")).default : windowRole === "video" ? (await import("./VideoApp.vue")).default : (await import("./App.vue")).default
const app = createApp(root)
app.config.errorHandler = (error, _instance, info) => {
    reportProblem(`Vue (${info}): ${(error as Error)?.stack ?? String(error)}`)
    reportCrash(error)
}
app.config.warnHandler = (message, _instance, trace) => reportProblem(`Vue warning: ${message}\n${trace}`)
app.mount("#app")
