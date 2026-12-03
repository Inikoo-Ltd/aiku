import assert from "node:assert/strict"
import test from "node:test"
import fs from "node:fs"
import os from "node:os"
import path from "node:path"
import { mediapipeVisionWasm } from "../../vite.app-plugins.mjs"

const moduleUrl = new URL("../../resources/js/Components/Messaging/Call/staffCallBackground.ts", import.meta.url).href
let freshImports = 0

const withStorage = (saved: Record<string, string>) => {
    const storage = new Map(Object.entries(saved))
    ;(globalThis as Record<string, unknown>).window = {
        localStorage: {
            getItem: (key: string) => storage.get(key) ?? null,
            setItem: (key: string, value: string) => storage.set(key, value),
        },
    }
    return storage
}

const loadBackground = async (saved: Record<string, string> = {}) => {
    const storage = withStorage(saved)
    const background = await import(`${moduleUrl}?fresh=${++freshImports}`)
    return { background, storage }
}

const fakeTrack = (processor: { name: string } | undefined) => {
    const calls: string[] = []
    return {
        calls,
        track: {
            getProcessor: () => processor,
            stopProcessor: async () => calls.push("stopProcessor"),
            setProcessor: async () => calls.push("setProcessor"),
        },
    }
}

test("starts without a background when nothing was chosen before", async () => {
    const { background } = await loadBackground()
    assert.deepEqual(background.callBackground.choice, { mode: "none" })
})

test("remembers blur, a preset or the uploaded picture for the next call", async () => {
    for (const choice of [{ mode: "blur" }, { mode: "preset", preset: "ocean" }, { mode: "upload" }]) {
        const { background } = await loadBackground({ "aiku.staff-call.background": JSON.stringify(choice) })
        assert.deepEqual(background.callBackground.choice, choice)
    }
})

test("ignores a saved choice it does not know", async () => {
    for (const saved of ["{\"mode\":\"preset\",\"preset\":\"gone\"}", "{\"mode\":\"video\"}", "not json"]) {
        const { background } = await loadBackground({ "aiku.staff-call.background": saved })
        assert.deepEqual(background.callBackground.choice, { mode: "none" })
    }
})

test("saves the choice the person makes", async () => {
    const { background, storage } = await loadBackground()
    background.chooseCallBackground({ mode: "preset", preset: "forest" })
    assert.deepEqual(JSON.parse(storage.get("aiku.staff-call.background")!), { mode: "preset", preset: "forest" })
    assert.deepEqual(background.callBackground.choice, { mode: "preset", preset: "forest" })
})

test("no background takes the effect off the camera", async () => {
    const { background } = await loadBackground()
    const { track, calls } = fakeTrack({ name: "aiku-call-background" })
    await background.applyCallBackground(track)
    assert.deepEqual(calls, ["stopProcessor"])
    assert.equal(background.callBackground.isApplying, false)
})

test("a chosen picture that cannot be read fails rather than showing the room", async () => {
    const { background } = await loadBackground({ "aiku.staff-call.background": "{\"mode\":\"upload\"}" })
    const { track, calls } = fakeTrack(undefined)
    await assert.rejects(background.applyCallBackground(track), background.CallBackgroundError)
    assert.deepEqual(calls, [])
    assert.equal(background.callBackground.isApplying, false)
})

test("every preset has a gradient to show and to paint", async () => {
    const { background } = await loadBackground()
    for (const preset of background.CALL_BACKGROUND_PRESETS) {
        assert.ok(preset.stops.length >= 2)
        assert.match(background.presetGradient(preset), /^linear-gradient\(135deg, #/)
    }
})

const wasmPlugin = (command: "build" | "serve", ssr = false) => {
    const plugin = mediapipeVisionWasm()
    plugin.configResolved({ command, build: { ssr } })
    return plugin
}

test("the build serves MediaPipe from beside its own files, never from a CDN", () => {
    const plugin = wasmPlugin("build")
    const emitted: string[] = []
    plugin.generateBundle.call({ emitFile: (file: { fileName: string }) => emitted.push(file.fileName) })
    const version = JSON.parse(fs.readFileSync("node_modules/@mediapipe/tasks-vision/package.json", "utf8")).version
    assert.deepEqual(emitted.sort(), [
        `assets/mediapipe-vision-${version}/vision_wasm_internal.js`,
        `assets/mediapipe-vision-${version}/vision_wasm_internal.wasm`,
        `assets/mediapipe-vision-${version}/vision_wasm_nosimd_internal.js`,
        `assets/mediapipe-vision-${version}/vision_wasm_nosimd_internal.wasm`,
    ])
    const code = plugin.load(plugin.resolveId("virtual:mediapipe-vision"))
    assert.match(code, new RegExp(`"\\./mediapipe-vision-${version.replace(/\./g, "\\.")}"`))
    assert.match(code, /new URL\(folder, import\.meta\.url\)/)
})

test("the server-side build carries no MediaPipe files", () => {
    const plugin = wasmPlugin("build", true)
    const emitted: string[] = []
    plugin.generateBundle.call({ emitFile: (file: { fileName: string }) => emitted.push(file.fileName) })
    assert.deepEqual(emitted, [])
})

test("the dev server serves only the MediaPipe files", async () => {
    const plugin = wasmPlugin("serve")
    assert.match(plugin.load(plugin.resolveId("virtual:mediapipe-vision")), /"\/@aiku\/mediapipe-vision"/)
    let handler: (request: { url: string }, response: unknown, next: () => void) => void = () => undefined
    plugin.configureServer({ middlewares: { use: (_path: string, use: typeof handler) => (handler = use) } })

    let passedOn = false
    handler({ url: "/../../.env" }, {}, () => (passedOn = true))
    assert.ok(passedOn)

    const target = path.join(fs.mkdtempSync(path.join(os.tmpdir(), "wasm-")), "out")
    const headers: Record<string, string> = {}
    const response = Object.assign(fs.createWriteStream(target), { setHeader: (name: string, value: string) => (headers[name] = value) })
    await new Promise((resolve) => {
        response.on("finish", resolve)
        handler({ url: "/vision_wasm_internal.wasm?import" }, response, () => assert.fail("should serve the wasm"))
    })
    assert.equal(headers["Content-Type"], "application/wasm")
    assert.equal(fs.statSync(target).size, fs.statSync("node_modules/@mediapipe/tasks-vision/wasm/vision_wasm_internal.wasm").size)
})
