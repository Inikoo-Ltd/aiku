import { createApp } from "vue"
import App from "./App.vue"
import { startDesktop } from "./desktop/desktop"
import { startNotifications } from "./desktop/notifications"
import { startTray } from "./desktop/tray"
import { startStation } from "./station/station"
import { applyRememberedColourMode } from "./theme/colourMode"
import "@fontsource/jetbrains-mono/700.css"
import "@fontsource/lato/400.css"
import "@fontsource/lato/700.css"
import "@fontsource/lato/900.css"
import "./styles.css"

applyRememberedColourMode()
await startStation()
createApp(App).mount("#app")
startTray()
startNotifications()
await startDesktop()
