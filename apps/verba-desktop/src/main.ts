import { invoke } from "@tauri-apps/api/core"
import { createApp } from "vue"
import App from "./App.vue"
import CallApp from "./CallApp.vue"
import RingApp from "./RingApp.vue"
import { windowRole } from "./desktop/callWindows"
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

const reportProblem = (message: string) => void invoke("report_problem", { message: message.slice(0, 4000) }).catch(() => undefined)

window.addEventListener("error", (event) => reportProblem(`${event.message} at ${event.filename}:${event.lineno}:${event.colno}\n${(event.error as Error | undefined)?.stack ?? ""}`))
window.addEventListener("unhandledrejection", (event) => reportProblem(`Unhandled: ${(event.reason as Error)?.stack ?? String(event.reason)}`))

applyRememberedSidebarTheme()
applyRememberedColourMode()
await startLanguage()
const app = createApp(windowRole === "call" ? CallApp : windowRole === "ring" ? RingApp : App)
app.config.errorHandler = (error, _instance, info) => reportProblem(`Vue (${info}): ${(error as Error)?.stack ?? String(error)}`)
app.config.warnHandler = (message, _instance, trace) => reportProblem(`Vue warning: ${message}\n${trace}`)
app.mount("#app")
