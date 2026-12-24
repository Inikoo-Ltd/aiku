import { invoke } from "@tauri-apps/api/core"
import { emitTo } from "@tauri-apps/api/event"

const NOTES_WINDOW = "notes"

export const openNotes = (title: string) => void invoke("open_notes_window", { title }).catch(() => undefined)

export const closeNotes = () => invoke<void>("close_notes_window").catch(() => undefined)

export const forwardToNotes = (change: Record<string, unknown>) => void emitTo(NOTES_WINDOW, "staff-notes-changed", change).catch(() => undefined)
