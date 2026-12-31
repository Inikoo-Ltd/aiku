import { computed, reactive, ref, watch } from "vue"
import { isDesktop } from "../desktop/desktop"
import { aikuStation } from "./aiku"
import { sampleStation } from "./sample"
import type { Print, Station } from "./types"

const PAUSE_MINUTES = 15

const source = isDesktop && !import.meta.env.VITE_SAMPLE_SCENARIO ? aikuStation : sampleStation

export const station = ref<Station | null>(null)

export const isQueued = (print: Print) => print.state === "printing" || print.state === "waiting"
export const isFailure = (print: Print) => print.state === "didNotPrint" || print.state === "noAnswer"
export const isOpenFailure = (print: Print) => isFailure(print) && !print.isAskedAgain
export const isSent = (print: Print) => print.state === "sent" || print.state === "throughPrintNode"

export const isToday = (iso: string) => new Date(iso).toDateString() === new Date().toDateString()

const todaysPrints = computed(() => (station.value?.prints ?? []).filter((print) => isToday(print.askedAt) || isQueued(print)))

export const queueCount = computed(() => todaysPrints.value.filter(isQueued).length)
export const failedCount = computed(() => todaysPrints.value.filter(isOpenFailure).length)
export const printCountOf = (printerName: string) => todaysPrints.value.filter((print) => print.printer === printerName).length

export const isPaused = computed(() => Boolean(station.value?.pausedUntil))
export const brokenPrinter = computed(() => station.value?.printers.find((printer) => printer.state === "notPrinting") ?? null)
export const stationPrinters = computed(() => station.value?.printers.filter((printer) => printer.state === "working" || printer.state === "notPrinting") ?? [])
export const testablePrinter = computed(() => stationPrinters.value[0] ?? station.value?.printers.find((printer) => printer.state === "notSetUp"))

export type Condition = "notConnected" | "noInternet" | "paused" | "printerProblem" | "ready"

export const condition = computed<Condition>(() => {
    if (!station.value) {
        return "notConnected"
    }
    if (!station.value.isOnline) {
        return "noInternet"
    }
    if (isPaused.value) {
        return "paused"
    }
    return brokenPrinter.value ? "printerProblem" : "ready"
})

export async function startStation() {
    source.watch((changed) => {
        station.value = changed
    })
    station.value = await source.load()
}

let resumeTimer: number | undefined

watch(() => station.value?.pausedUntil, (pausedUntil) => {
    clearTimeout(resumeTimer)
    if (pausedUntil) {
        resumeTimer = window.setTimeout(() => void source.resume(), Math.max(0, new Date(pausedUntil).getTime() - Date.now()))
    }
})

export const connect = (code: string) => source.connect(code)
export const disconnect = () => source.disconnect()
export const lookBack = (days: number) => source.lookBack(days)
export const printAgain = (print: Print) => source.printAgain(print.id)
export const cancelPrint = (print: Print) => source.cancel(print.id)
export const togglePause = () => (isPaused.value ? source.resume() : source.pause(PAUSE_MINUTES))

const TEST_NOTE_MS = 4000

export const testedPrinters = reactive(new Set<string>())
export const untestedPrinters = reactive(new Set<string>())

export async function printTestLabel(printerName: string | undefined) {
    if (!printerName) {
        return
    }
    const isSent = await source.printTestLabel(printerName).catch(() => false)
    const notes = isSent ? testedPrinters : untestedPrinters
    notes.add(printerName)
    window.setTimeout(() => notes.delete(printerName), TEST_NOTE_MS)
}
