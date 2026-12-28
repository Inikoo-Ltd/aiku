/**
 * Whether the back office shows its dark view right now (INI-791). It lives apart from useAppearance.ts, which sets it,
 * because components shared with the shops and the customer area read it too: their builds take the reading out
 * (withoutDarkView in vite.app-plugins.mjs), and where they cannot, this one line is all they carry of it.
 */
import { ref } from "vue"

export const isDark = ref(false)
