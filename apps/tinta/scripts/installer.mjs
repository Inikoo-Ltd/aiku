import { execSync } from "node:child_process"
import { copyFileSync, mkdirSync, readdirSync, rmSync } from "node:fs"
import { dirname, join, resolve } from "node:path"
import { fileURLToPath } from "node:url"

const app = resolve(dirname(fileURLToPath(import.meta.url)), "..")
const aiku = resolve(process.env.AIKU_DIR ?? join(app, "../.."))
const system = {
    win32: { bundle: "nsis", ending: "-setup.exe" },
    darwin: { bundle: "dmg", ending: ".dmg" },
    linux: { bundle: "appimage", ending: ".AppImage" }
}[process.platform]

const built = join(app, "src-tauri/target/release/bundle", system.bundle)
rmSync(built, { recursive: true, force: true })
execSync(`npx tauri build --bundles ${system.bundle}`, { cwd: app, stdio: "inherit" })

const offered = join(aiku, "storage/app/tinta")
mkdirSync(offered, { recursive: true })
for (const name of readdirSync(built).filter((file) => file.endsWith(system.ending))) {
    copyFileSync(join(built, name), join(offered, name))
    console.log(`Offered in Personal settings > Printers: ${join(offered, name)}`)
}
