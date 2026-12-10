import { invoke } from "@tauri-apps/api/core"
import { fileBytes } from "../api/media"

async function asPng(bytes: ArrayBuffer): Promise<Blob> {
    const bitmap = await createImageBitmap(new Blob([bytes]))
    const canvas = document.createElement("canvas")
    canvas.width = bitmap.width
    canvas.height = bitmap.height
    canvas.getContext("2d")?.drawImage(bitmap, 0, 0)
    bitmap.close()
    return new Promise((resolve, reject) => canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error("no png"))), "image/png"))
}

export async function copyImage(url: string) {
    try {
        const png = asPng(await fileBytes(url))
        await navigator.clipboard.write([new ClipboardItem({ "image/png": png })])
    } catch (error) {
        void invoke("report_problem", { message: `[copy image] ${String((error as Error)?.message ?? error)}` }).catch(() => undefined)
    }
}
