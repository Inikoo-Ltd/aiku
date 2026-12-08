import { ref } from "vue"

export type ColourMode = "light" | "dark"

const STORAGE_KEY = "verba.colour-mode"

export const colourMode = ref<ColourMode>(rememberedMode())

function rememberedMode(): ColourMode {
    return localStorage.getItem(STORAGE_KEY) === "dark" ? "dark" : "light"
}

export function applyRememberedColourMode() {
    document.documentElement.dataset.mode = colourMode.value
}

export function setColourMode(mode: ColourMode) {
    colourMode.value = mode
    localStorage.setItem(STORAGE_KEY, mode)
    const root = document.documentElement
    root.classList.add("mode-switching")
    root.dataset.mode = mode
    window.setTimeout(() => root.classList.remove("mode-switching"), 260)
}

window.addEventListener("storage", (event) => {
    if (event.key === STORAGE_KEY) {
        colourMode.value = rememberedMode()
        applyRememberedColourMode()
    }
})
