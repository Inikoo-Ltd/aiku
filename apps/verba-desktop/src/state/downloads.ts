import { invoke } from "@tauri-apps/api/core"
import { save } from "@tauri-apps/plugin-dialog"
import { reactive } from "vue"
import { fileBytes } from "../api/media"
import { t } from "../i18n"

export interface DownloadItem {
    id: number
    name: string
    path: string
    state: "saving" | "saved" | "failed"
}

const SHOWN_FOR_MS = 12_000

let nextId = 0

export const downloads = reactive({ items: [] as DownloadItem[] })

export function dismissDownload(id: number) {
    downloads.items = downloads.items.filter((item) => item.id !== id)
}

export async function downloadFile(url: string, fileName: string) {
    const path = await save({ defaultPath: fileName, title: t("Save :name", { name: fileName }) }).catch(() => null)
    if (!path) {
        return
    }
    const item = reactive<DownloadItem>({ id: ++nextId, name: path.split(/[\/]/).pop() || fileName, path, state: "saving" })
    downloads.items = [...downloads.items.slice(-2), item]
    try {
        const bytes = await fileBytes(url)
        await invoke("save_download", new Uint8Array(bytes), { headers: { "x-save-path": encodeURIComponent(path) } })
        item.state = "saved"
    } catch (error) {
        void invoke("report_problem", { message: `[save file] ${String((error as Error)?.message ?? error)}` }).catch(() => undefined)
        item.state = "failed"
    }
    setTimeout(() => dismissDownload(item.id), SHOWN_FOR_MS)
}

export const openDownload = (item: DownloadItem) => invoke("open_download", { path: item.path }).catch(() => undefined)

export const showDownload = (item: DownloadItem) => invoke("show_download", { path: item.path }).catch(() => undefined)
