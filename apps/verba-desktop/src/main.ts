import { createApp } from "vue"
import App from "./App.vue"
import { applyRememberedSidebarTheme } from "./theme/themes"
import "./styles.css"

applyRememberedSidebarTheme()
createApp(App).mount("#app")
