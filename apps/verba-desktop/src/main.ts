import { invoke } from "@tauri-apps/api/core"
import { createApp } from "vue"
import App from "./App.vue"
import { applyRememberedSidebarTheme } from "./theme/themes"
import "./styles.css"

const reportProblem = (message: string) => void invoke("report_problem", { message: message.slice(0, 4000) }).catch(() => undefined)

window.addEventListener("error", (event) => reportProblem(`${event.message} at ${event.filename}:${event.lineno}:${event.colno}\n${(event.error as Error | undefined)?.stack ?? ""}`))
window.addEventListener("unhandledrejection", (event) => reportProblem(`Unhandled: ${(event.reason as Error)?.stack ?? String(event.reason)}`))

applyRememberedSidebarTheme()
const app = createApp(App)
app.config.errorHandler = (error, _instance, info) => reportProblem(`Vue (${info}): ${(error as Error)?.stack ?? String(error)}`)
app.config.warnHandler = (message, _instance, trace) => reportProblem(`Vue warning: ${message}\n${trace}`)
app.mount("#app")
