/*
 * Author: Louis Perez
 * GitHub: https://github.com/louis-perez
 */

import { ref } from "vue"

const SHOWN_FOR_MS = 2200

export const notice = ref<{ text: string, isProblem: boolean } | null>(null)

let hideTimer: ReturnType<typeof setTimeout> | undefined

export function showNotice(text: string, isProblem = false) {
    notice.value = { text, isProblem }
    clearTimeout(hideTimer)
    hideTimer = setTimeout(() => (notice.value = null), SHOWN_FOR_MS)
}
