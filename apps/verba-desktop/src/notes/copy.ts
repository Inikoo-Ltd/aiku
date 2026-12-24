import { invoke } from "@tauri-apps/api/core"

const KEPT_MS = 30_000

export async function copyPrivately(text: string) {
    if (await invoke<boolean>("notes_copy", { text })) {
        return
    }
    await navigator.clipboard.writeText(text)
    setTimeout(() => {
        void navigator.clipboard
            .readText()
            .then((current) => (current === text ? navigator.clipboard.writeText("") : undefined))
            .catch(() => undefined)
    }, KEPT_MS)
}
