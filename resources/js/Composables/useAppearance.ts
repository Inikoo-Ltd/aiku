import axios from "axios"
import { onBeforeMount, onUnmounted, ref } from "vue"
import { isDark } from "./isDark.ts"

export type Appearance = "system" | "light" | "dark"

export const APPEARANCES: Appearance[] = ["system", "light", "dark"]

const DARK_BROWSER_BAR = "#202328"
const LIGHT_BROWSER_BAR = "#f9fafb"

export const appearance = ref<Appearance>("system")

export const asAppearance = (value: unknown): Appearance => (APPEARANCES.includes(value as Appearance) ? (value as Appearance) : "system")

export const resolveIsDark = (choice: Appearance, deviceIsDark: boolean): boolean => choice === "dark" || (choice === "system" && deviceIsDark)

const deviceIsDark = () => window.matchMedia("(prefers-color-scheme: dark)")

const OTHER_WINDOWS_KEY = "aiku-appearance"
const DEVICE_COOKIE = "aiku_device_scheme"
const BUILT_STYLESHEET = /\/grp\/assets\/[^?#]+\.css$/
const HAS_BOTH_VALUES = /\.(night|rtl)\.css$/

let isSynced = false
let isListening = false
let lightOnlyHolders = 0
let lastSaved: Appearance | undefined
let saving: Promise<unknown> = Promise.resolve()
let followsLaterStylesheets = false
let loadingNightStylesheets: Promise<unknown> | undefined

const paint = (dark: boolean) => {
    const root = document.documentElement
    root.dataset.appearance = appearance.value
    root.classList.toggle("dark", dark)
    document.querySelector('meta[name="theme-color"]')?.setAttribute("content", dark ? DARK_BROWSER_BAR : LIGHT_BROWSER_BAR)
}

const builtStylesheets = () => [...document.querySelectorAll<HTMLLinkElement>('link[rel="stylesheet"]')].filter((link) => BUILT_STYLESHEET.test(link.href))

const nightTwin = (url: string) => (BUILT_STYLESHEET.test(url) && !HAS_BOTH_VALUES.test(url) ? url.replace(/\.css$/, ".night.css") : url)

/**
 * A stylesheet the app adds later, with the code of a page, is asked for by its light name: from the first dark moment
 * on it is fetched as its twin. One the page printed is added a second time, exactly as on a light page, so that a dark
 * page applies the same rules in the same order as a light one.
 */
const followLaterStylesheets = () => {
    if (followsLaterStylesheets) return
    followsLaterStylesheets = true
    const href = Object.getOwnPropertyDescriptor(HTMLLinkElement.prototype, "href") as PropertyDescriptor
    Object.defineProperty(HTMLLinkElement.prototype, "href", {
        ...href,
        set(this: HTMLLinkElement, url: string) {
            const twin = nightTwin(new URL(String(url), document.baseURI).href)
            href.set?.call(this, BUILT_STYLESHEET.test(twin) ? twin : url)
        },
    })
}

/**
 * The stylesheets of a light page carry no dark colours (nightStylesheetTwins in vite.app-plugins.mjs), so before a page
 * turns dark each one is replaced by its twin, in the same place: the twin is added beside it and the light one leaves
 * once the twin has arrived, so nothing flickers and a twin that fails leaves the page as it was. A light one that leaves
 * while still on its way would never say it has arrived, and the code of a page waits to hear it: it is said for it.
 * Nothing to do with hot reload, whose stylesheets carry both, on a right-to-left page, whose twins do, and on a page
 * printed dark.
 */
const nightStylesheets = (): Promise<unknown> | undefined => {
    const built = document.documentElement.dir === "rtl" ? [] : builtStylesheets()
    if (!built.length) return undefined
    followLaterStylesheets()
    const light = built.filter((link) => !HAS_BOTH_VALUES.test(link.href))
    if (!light.length) return undefined
    return (loadingNightStylesheets ??= Promise.all(light.map((link) => new Promise<void>((resolve, reject) => {
        const twin = link.cloneNode() as HTMLLinkElement
        twin.setAttribute("href", nightTwin(link.href))
        twin.addEventListener("load", () => { link.remove(); link.dispatchEvent(new Event("load")); resolve() }, { once: true })
        twin.addEventListener("error", () => { twin.remove(); reject(new Error(`No dark stylesheet for ${link.href}`)) }, { once: true })
        link.after(twin)
    }))).finally(() => { loadingNightStylesheets = undefined }))
}

/**
 * For the code about to show a page: the twins a dark page still waits for, so that the page is not shown light first.
 * Two seconds at most, a stylesheet that never comes must not keep a page from showing.
 */
export const nightStylesheetsOnTheirWay = () => loadingNightStylesheets && Promise.race([loadingNightStylesheets.catch(() => undefined), new Promise((resolve) => setTimeout(resolve, 2000))])

/**
 * The twins are fetched as soon as dark is wanted, also while a sign-in page or a print holds the page light: when that
 * ends the page is dark at once.
 */
const apply = () => {
    const isWanted = resolveIsDark(appearance.value, deviceIsDark().matches)
    const loading = isWanted ? nightStylesheets() : undefined
    if (loading) {
        loading.then(apply, () => undefined)
        return
    }
    const dark = isWanted && lightOnlyHolders === 0
    isDark.value = dark
    paint(dark)
}

const rememberDevice = () => {
    document.cookie = `${DEVICE_COOKIE}=${deviceIsDark().matches ? "dark" : "light"};path=/;max-age=31536000;samesite=lax`
}

const holdLight = (holders: number) => {
    lightOnlyHolders += holders
    if (isSynced) apply()
}

const start = (choice: Appearance) => {
    isSynced = true
    appearance.value = choice
    lastSaved = choice
    rememberDevice()
    apply()
    if (isListening) return
    isListening = true
    deviceIsDark().addEventListener("change", () => {
        rememberDevice()
        if (isSynced) apply()
    })
    window.addEventListener("beforeprint", () => holdLight(1))
    window.addEventListener("afterprint", () => holdLight(-1))
    window.addEventListener("storage", (event) => {
        const choice = event.key === OTHER_WINDOWS_KEY ? event.newValue?.split(" ")[0] : undefined
        if (!isSynced || !APPEARANCES.includes(choice as Appearance)) return
        appearance.value = choice as Appearance
        apply()
    })
}

const stop = () => {
    isSynced = false
    isDark.value = false
    paint(false)
    delete document.documentElement.dataset.appearance
}

/**
 * The page prints the signed-in person's choice on <html data-appearance> and paints it before the first frame. A page
 * without it (signed out, a preview of a web page, or shown to a supplier) stays light.
 */
export const useAppearanceSync = () => {
    if (typeof document === "undefined" || isSynced || !document.documentElement.dataset.appearance) return
    start(asAppearance(document.documentElement.dataset.appearance))
}

/**
 * For a layout with a look of its own (sign-in, a preview of a web page): light for as long as it is on screen, whatever
 * the choice. Paper is held light the same way while it prints.
 */
export const useLightOnly = () => {
    onBeforeMount(() => holdLight(1))
    onUnmounted(() => holdLight(-1))
}

/**
 * Every answer of the server carries the saved choice of whoever is signed in. It is followed only when it changes
 * between two answers (saved in the settings form, in another tab or on another device) and never read as the truth:
 * an answer already on its way when this person presses the switch still carries the old choice. The first answer
 * after signing in starts it, because the sign-in page was printed without a choice, and an answer without anyone
 * signed in ends it. A preview and an error page say nothing either way.
 */
export const followSavedAppearance = (saved: unknown, component = "") => {
    if (/^(Web\/Preview|Errors\/)/.test(component)) return
    if (!APPEARANCES.includes(saved as Appearance)) {
        if (isSynced) stop()
        return
    }
    const choice = saved as Appearance
    if (!isSynced) {
        start(choice)
        return
    }
    const hasChanged = choice !== lastSaved
    lastSaved = choice
    if (!hasChanged || choice === appearance.value) return
    appearance.value = choice
    apply()
}

/**
 * Two presses in a row are saved one after the other, so the last one pressed is the one kept. The other windows of
 * this browser (a second tab, the chat pane) are told once it is saved.
 */
export const setAppearance = async (choice: Appearance) => {
    const previous = appearance.value
    appearance.value = choice
    apply()
    const save = saving.catch(() => undefined).then(() => axios.patch(route("grp.models.profile.update"), { appearance: choice }))
    saving = save
    try {
        await save
        localStorage.setItem(OTHER_WINDOWS_KEY, `${choice} ${Date.now()}`)
    } catch (error) {
        if (saving === save) {
            appearance.value = previous
            apply()
        }
        throw error
    }
}
