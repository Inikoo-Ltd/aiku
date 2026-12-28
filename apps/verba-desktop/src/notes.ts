import { createApp } from "vue"
import { hideBrowserMenuOutsideText } from "./desktop/contextMenu"
import { applyRememberedSidebarTheme } from "./theme/themes"
import { applyRememberedColourMode } from "./theme/colourMode"
import { startLanguage } from "./i18n"
import "@fontsource/lato/400.css"
import "@fontsource/lato/700.css"
import "@fontsource/lato/900.css"
import "./styles.css"
import NotesApp from "./NotesApp.vue"

hideBrowserMenuOutsideText()
applyRememberedSidebarTheme()
applyRememberedColourMode()
await startLanguage()
const app = createApp(NotesApp)
app.config.errorHandler = () => undefined
app.config.warnHandler = () => undefined
app.mount("#app")
