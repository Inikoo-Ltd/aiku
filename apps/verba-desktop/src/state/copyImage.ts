import { invoke } from "@tauri-apps/api/core"
import { fileBytes } from "../api/media"
import { t } from "../i18n"
import { showNotice } from "./notice"

async function asPng(bytes: ArrayBuffer): Promise<Blob> {
    const bitmap = await createImageBitmap(new Blob([bytes]))
    const canvas = document.createElement("canvas")
    canvas.width = bitmap.width
    canvas.height = bitmap.height
    canvas.getContext("2d")?.drawImage(bitmap, 0, 0)
    bitmap.close()
    return new Promise((resolve, reject) => canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error("no png"))), "image/png"))
}

export const pictureAt = (event: MouseEvent) => (event.target as HTMLElement | null)?.closest<HTMLElement>("[data-picture-url]")?.dataset.pictureUrl ?? null

export const pictureToCopy = (clicked: string | null, pictures: string[]) => clicked ?? (pictures.length === 1 ? pictures[0] : null)

export async function copyImage(url: string) {
    try {
        await navigator.clipboard.write([new ClipboardItem({ "image/png": fileBytes(url).then(asPng) })])
        showNotice(t("Image copied"))
    } catch (error) {
        showNotice(t("Could not copy the image"), true)
        void invoke("report_problem", { message: `[copy image] ${String((error as Error)?.message ?? error)}` }).catch(() => undefined)
    }
}
