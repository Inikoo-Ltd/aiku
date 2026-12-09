import { emitTo } from "@tauri-apps/api/event"
import { WebviewWindow } from "@tauri-apps/api/webviewWindow"
import { encodeForUrl } from "./callWindows"

export interface FloatingVideo {
    url: string
    name: string
    at: number
}

export const VIDEO_WINDOW = "video"

const WIDTH = 480
const HEIGHT = 300
const MARGIN = 20

export async function openFloatingVideo(video: FloatingVideo) {
    const existing = await WebviewWindow.getByLabel(VIDEO_WINDOW)
    if (existing) {
        await emitTo(VIDEO_WINDOW, "video:open", video).catch(() => undefined)
        await existing.show().catch(() => undefined)
        await existing.setFocus().catch(() => undefined)
        return
    }
    const screenBox = window.screen as Screen & { availLeft?: number, availTop?: number }
    new WebviewWindow(VIDEO_WINDOW, {
        url: `index.html?view=video&video=${encodeForUrl(video)}`,
        title: video.name,
        width: WIDTH,
        height: HEIGHT,
        minWidth: 280,
        minHeight: 180,
        x: (screenBox.availLeft ?? 0) + screenBox.availWidth - WIDTH - MARGIN,
        y: (screenBox.availTop ?? 0) + screenBox.availHeight - HEIGHT - MARGIN,
        decorations: false,
        alwaysOnTop: true,
        resizable: true,
        focus: true,
    })
}
