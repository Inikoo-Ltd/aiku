import { defineConfig } from "vite"
import vue from "@vitejs/plugin-vue"

export default defineConfig({
    plugins: [vue()],
    clearScreen: false,
    css: { postcss: { plugins: [] } },
    server: {
        port: 1430,
        strictPort: true,
        watch: { ignored: ["**/src-tauri/**"] },
    },
    build: {
        target: "es2022",
        modulePreload: { polyfill: false },
    },
})
