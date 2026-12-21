import type { LocalVideoTrack } from "livekit-client"
import type { BackgroundProcessorWrapper, SwitchBackgroundProcessorOptions } from "@livekit/track-processors"
import { reactive } from "vue"
import { phrase } from "../i18n"

export type CallBackgroundChoice = { mode: "none" } | { mode: "blur" } | { mode: "preset", preset: string } | { mode: "upload" }

export interface CallBackgroundPreset {
    id: string
    label: string
    stops: string[]
}

export const CALL_BACKGROUND_PRESETS: CallBackgroundPreset[] = [
    { id: "studio", label: phrase("Studio grey"), stops: ["#f3f4f6", "#9ca3af", "#374151"] },
    { id: "ocean", label: phrase("Ocean"), stops: ["#cffafe", "#0e7490", "#164e63"] },
    { id: "forest", label: phrase("Forest"), stops: ["#dcfce7", "#15803d", "#14532d"] },
    { id: "sunset", label: phrase("Sunset"), stops: ["#fde68a", "#f97316", "#9d174d"] },
    { id: "night", label: phrase("Night"), stops: ["#6366f1", "#312e81", "#0f172a"] },
]

const CHOICE_KEY = "verba.call-background"
const DATABASE_NAME = "verba-call-background"
const IMAGE_STORE = "background"
const IMAGE_KEY = "uploaded"
const PROCESSOR_NAME = "verba-call-background"
const BLUR_RADIUS = 12
const UPLOAD_MAX_WIDTH = 1920
const UPLOAD_MAX_HEIGHT = 1080

export class CallBackgroundError extends Error {}

function rememberedChoice(): CallBackgroundChoice {
    try {
        const saved = JSON.parse(localStorage.getItem(CHOICE_KEY) ?? "null")
        if (saved?.mode === "blur" || saved?.mode === "upload") {
            return { mode: saved.mode }
        }
        if (saved?.mode === "preset" && CALL_BACKGROUND_PRESETS.some((preset) => preset.id === saved.preset)) {
            return { mode: "preset", preset: saved.preset }
        }
    } catch {
        return { mode: "none" }
    }
    return { mode: "none" }
}

export const callBackground = reactive<{ choice: CallBackgroundChoice, uploadedUrl: string | null, isApplying: boolean }>({
    choice: rememberedChoice(),
    uploadedUrl: null,
    isApplying: false,
})

export function chooseCallBackground(choice: CallBackgroundChoice) {
    callBackground.choice = choice
    localStorage.setItem(CHOICE_KEY, JSON.stringify(choice))
}

export const isChosenBackground = (choice: CallBackgroundChoice) =>
    callBackground.choice.mode === choice.mode && (choice.mode !== "preset" || (callBackground.choice.mode === "preset" && callBackground.choice.preset === choice.preset))

export const presetGradient = (preset: CallBackgroundPreset) => `linear-gradient(135deg, ${preset.stops.join(", ")})`

const presetUrls = new Map<string, string>()

async function presetImageUrl(presetId: string): Promise<string> {
    const cached = presetUrls.get(presetId)
    if (cached) {
        return cached
    }
    const preset = CALL_BACKGROUND_PRESETS.find((candidate) => candidate.id === presetId) ?? CALL_BACKGROUND_PRESETS[0]
    const canvas = document.createElement("canvas")
    canvas.width = 1280
    canvas.height = 720
    const context = canvas.getContext("2d")
    if (!context) {
        throw new CallBackgroundError()
    }
    const gradient = context.createLinearGradient(0, 0, canvas.width, canvas.height)
    preset.stops.forEach((stop, index) => gradient.addColorStop(index / (preset.stops.length - 1), stop))
    context.fillStyle = gradient
    context.fillRect(0, 0, canvas.width, canvas.height)
    const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, "image/png"))
    if (!blob) {
        throw new CallBackgroundError()
    }
    const url = URL.createObjectURL(blob)
    presetUrls.set(presetId, url)
    return url
}

const openImageDatabase = () => new Promise<IDBDatabase>((resolve, reject) => {
    const request = indexedDB.open(DATABASE_NAME, 1)
    request.onupgradeneeded = () => request.result.createObjectStore(IMAGE_STORE)
    request.onsuccess = () => resolve(request.result)
    request.onerror = () => reject(request.error)
})

async function withImageStore<T>(mode: IDBTransactionMode, action: (store: IDBObjectStore) => IDBRequest<T>): Promise<T> {
    const database = await openImageDatabase()
    try {
        return await new Promise<T>((resolve, reject) => {
            const request = action(database.transaction(IMAGE_STORE, mode).objectStore(IMAGE_STORE))
            request.onsuccess = () => resolve(request.result)
            request.onerror = () => reject(request.error)
        })
    } finally {
        database.close()
    }
}

function showUploadedImage(blob: Blob | null) {
    if (callBackground.uploadedUrl) {
        URL.revokeObjectURL(callBackground.uploadedUrl)
    }
    callBackground.uploadedUrl = blob ? URL.createObjectURL(blob) : null
}

export async function loadUploadedBackground() {
    if (callBackground.uploadedUrl) {
        return
    }
    const blob = await withImageStore<Blob | undefined>("readonly", (store) => store.get(IMAGE_KEY)).catch(() => undefined)
    showUploadedImage(blob instanceof Blob ? blob : null)
}

async function shrinkImage(file: File): Promise<Blob> {
    const bitmap = await createImageBitmap(file)
    const scale = Math.min(1, UPLOAD_MAX_WIDTH / bitmap.width, UPLOAD_MAX_HEIGHT / bitmap.height)
    const canvas = document.createElement("canvas")
    canvas.width = Math.round(bitmap.width * scale)
    canvas.height = Math.round(bitmap.height * scale)
    canvas.getContext("2d")?.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
    bitmap.close()
    const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, "image/jpeg", 0.85))
    if (!blob) {
        throw new CallBackgroundError()
    }
    return blob
}

export async function keepUploadedBackground(file: File) {
    const blob = await shrinkImage(file)
    await withImageStore("readwrite", (store) => store.put(blob, IMAGE_KEY))
    showUploadedImage(blob)
}

export async function forgetUploadedBackground() {
    await withImageStore("readwrite", (store) => store.delete(IMAGE_KEY)).catch(() => undefined)
    showUploadedImage(null)
}

export async function forgetCallBackground() {
    localStorage.removeItem(CHOICE_KEY)
    callBackground.choice = { mode: "none" }
    await forgetUploadedBackground()
}

async function processorModeFor(choice: CallBackgroundChoice): Promise<SwitchBackgroundProcessorOptions | null> {
    if (choice.mode === "blur") {
        return { mode: "background-blur", blurRadius: BLUR_RADIUS }
    }
    if (choice.mode === "preset") {
        return { mode: "virtual-background", imagePath: await presetImageUrl(choice.preset) }
    }
    if (choice.mode === "upload") {
        await loadUploadedBackground()
        if (!callBackground.uploadedUrl) {
            throw new CallBackgroundError()
        }
        return { mode: "virtual-background", imagePath: callBackground.uploadedUrl }
    }
    return null
}

export async function applyCallBackground(track: LocalVideoTrack) {
    callBackground.isApplying = true
    try {
        const mode = await processorModeFor(callBackground.choice)
        const current = track.getProcessor()
        if (!mode) {
            if (current) {
                await track.stopProcessor()
            }
            return
        }
        const { BackgroundProcessor, supportsBackgroundProcessors } = await import("@livekit/track-processors")
        if (!supportsBackgroundProcessors()) {
            throw new CallBackgroundError()
        }
        if (current?.name === PROCESSOR_NAME) {
            await (current as BackgroundProcessorWrapper).switchTo(mode)
            return
        }
        await track.setProcessor(BackgroundProcessor(mode, PROCESSOR_NAME))
    } catch (error) {
        throw error instanceof CallBackgroundError ? error : new CallBackgroundError(String(error))
    } finally {
        callBackground.isApplying = false
    }
}
