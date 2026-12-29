import { readFileSync } from "node:fs"
import { sentryVitePlugin } from "@sentry/vite-plugin"
import { defineConfig } from "vite"
import vue from "@vitejs/plugin-vue"

const { version } = JSON.parse(readFileSync(new URL("./src-tauri/tauri.conf.json", import.meta.url), "utf8"))
const release = `verba-desktop@${version}`
const sentryToken = process.env.SENTRY_AUTH_TOKEN

export default defineConfig({
    define: { __VERBA_RELEASE__: JSON.stringify(release) },
    plugins: [
        vue(),
        {
            name: "notes-csp-for-the-dev-server",
            apply: "serve",
            transformIndexHtml: (html, context) => (context.path === "/notes.html" ? html.replace("connect-src ipc: http://ipc.localhost", "connect-src ipc: http://ipc.localhost 'self' ws://localhost:1420") : html),
        },
        ...(sentryToken
            ? [
                  sentryVitePlugin({
                      org: "inikoo-ltd",
                      project: "verba-desktop",
                      authToken: sentryToken,
                      telemetry: false,
                      release: { name: release },
                      sourcemaps: { filesToDeleteAfterUpload: ["dist/**/*.map"] },
                      errorHandler: (error) => console.warn(`::warning::Source maps did not reach Sentry: ${error.message}`),
                  }),
              ]
            : []),
    ],
    clearScreen: false,
    css: { postcss: { plugins: [] } },
    server: {
        port: 1420,
        strictPort: true,
        watch: { ignored: ["**/src-tauri/**"] },
    },
    build: {
        target: "es2022",
        sourcemap: sentryToken ? "hidden" : false,
        modulePreload: { polyfill: false },
        rollupOptions: { input: ["index.html", "notes.html"] },
    },
})
