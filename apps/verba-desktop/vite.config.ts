import { fileURLToPath } from "node:url"
import { defineConfig } from "vite"
import vue from "@vitejs/plugin-vue"

const fontAwesomePro = process.env.AIKU_FONT_AWESOME_PRO ?? fileURLToPath(new URL("../../private/fa", import.meta.url))

export default defineConfig({
    plugins: [vue()],
    resolve: {
        alias: {
            "@fal": `${fontAwesomePro}/pro-light-svg-icons`,
            "@fas": `${fontAwesomePro}/pro-solid-svg-icons`,
        },
    },
    clearScreen: false,
    css: { postcss: { plugins: [] } },
    server: {
        port: 1420,
        strictPort: true,
        watch: { ignored: ["**/src-tauri/**"] },
    },
    build: {
        target: "es2022",
    },
})
