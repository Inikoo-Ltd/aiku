import { computed, ref } from "vue"

export type ColourMode = "light" | "dark"
export type ColourChoice = ColourMode | "system"

const STORAGE_KEY = "verba.colour-mode"

const deviceDark = window.matchMedia("(prefers-color-scheme: dark)")
const isDeviceDark = ref(deviceDark.matches)

export const colourChoice = ref<ColourChoice>(rememberedChoice())
export const colourMode = computed<ColourMode>(() => (colourChoice.value === "system" ? (isDeviceDark.value ? "dark" : "light") : colourChoice.value))

function rememberedChoice(): ColourChoice {
    const saved = localStorage.getItem(STORAGE_KEY)
    return saved === "light" || saved === "dark" ? saved : "system"
}

export function applyRememberedColourMode() {
    document.documentElement.dataset.mode = colourMode.value
}

function switchColourMode() {
    const root = document.documentElement
    root.classList.add("mode-switching")
    applyRememberedColourMode()
    window.setTimeout(() => root.classList.remove("mode-switching"), 260)
}

export function setColourMode(choice: ColourChoice) {
    colourChoice.value = choice
    localStorage.setItem(STORAGE_KEY, choice)
    switchColourMode()
}

deviceDark.addEventListener("change", (event) => {
    isDeviceDark.value = event.matches
    switchColourMode()
})

window.addEventListener("storage", (event) => {
    if (event.key === STORAGE_KEY) {
        colourChoice.value = rememberedChoice()
        applyRememberedColourMode()
    }
})
