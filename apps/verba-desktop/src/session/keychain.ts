import { invoke } from "@tauri-apps/api/core"

export type KeychainSecret = "session-token" | "local-data-key"

export const readSecret = (name: KeychainSecret) => invoke<string | null>("secret_get", { name })

export const storeSecret = (name: KeychainSecret, value: string) => invoke<void>("secret_set", { name, value })

export const forgetSecret = (name: KeychainSecret) => invoke<void>("secret_delete", { name })
