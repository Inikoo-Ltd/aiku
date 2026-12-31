import { invoke } from "@tauri-apps/api/core"
import { listen } from "@tauri-apps/api/event"
import type { ConnectResult, Print, PrinterState, PrintKind, PrintReason, PrintState, Station, StationSource, Step, StepKind } from "./types"

type Hand = "waiting" | "printing" | "sent" | "notPrinted" | "unsure" | "cancelled"

type EnginePrint = {
    id: number
    kind: string | null
    title: string
    printer: string
    paper: string | null
    asked_by: string | null
    asked_at: string
    taken_at: string | null
    finished_at: string | null
    state: "queued" | "claimed" | "done" | "failed" | "fell_back"
    printnode_failed: boolean
    has_no_answer: boolean
    is_cancelled: boolean
    problem: string | null
    hand: Hand | null
    can_print_again: boolean
    is_asked_again: boolean
}

type EnginePrinter = {
    id: number
    name: string
    paper: string | null
    through: "station" | "printnode" | null
    problem: string | null
}

type EngineStation = {
    name: string
    computer_name: string
    server: string
    is_online: boolean
    is_aiku_in_trouble: boolean
    last_seen_at: string
    paused_until: string | null
    starts_with_computer: boolean
    is_sleep_off: boolean | null
    printers: EnginePrinter[]
    prints: EnginePrint[]
}

const kinds: Record<string, PrintKind> = {
    shipment_label: "label",
    leaflet: "leaflet",
    pallet_return_papers: "papers",
    test_label: "test",
}

const problemSteps: Record<string, StepKind> = {
    out_of_paper: "outOfLabels",
    printer_off: "printerOff",
    printer_gone: "printerGone",
}

const handStates: Record<Hand, PrintState> = {
    waiting: "waiting",
    printing: "printing",
    sent: "sent",
    notPrinted: "didNotPrint",
    unsure: "noAnswer",
    cancelled: "cancelled",
}

function stateOf(print: EnginePrint): PrintState {
    if (print.hand) {
        return handStates[print.hand]
    }
    if (print.is_cancelled) {
        return "cancelled"
    }
    if (print.has_no_answer) {
        return "noAnswer"
    }
    if (print.state === "done") {
        return "sent"
    }
    if (print.state === "fell_back") {
        return print.printnode_failed ? "didNotPrint" : "throughPrintNode"
    }
    if (print.state === "failed") {
        return "didNotPrint"
    }
    return print.state === "queued" ? "waiting" : "printing"
}

const isOutOfLabels = (print: EnginePrint) => print.problem === "out_of_paper"

function reasonOf(print: EnginePrint, state: PrintState): PrintReason | undefined {
    if (state === "noAnswer") {
        return "stoppedBeforeAnswering"
    }
    if (state !== "didNotPrint" && state !== "throughPrintNode") {
        return undefined
    }
    if (!print.taken_at) {
        return print.printnode_failed ? "notTakenAndPrintNodeFailed" : "notTakenInTime"
    }
    if (print.printnode_failed) {
        return isOutOfLabels(print) ? "outOfLabelsAndPrintNodeFailed" : "couldNotPrintAndPrintNodeFailed"
    }
    return isOutOfLabels(print) ? "outOfLabels" : "couldNotPrint"
}

function stepsOf(print: EnginePrint, state: PrintState): Step[] {
    const steps: Step[] = [{ at: print.asked_at, kind: "asked" }]
    if (print.taken_at) {
        steps.push({ at: print.taken_at, kind: "taken" })
    }
    const endedAt = print.finished_at ?? print.taken_at ?? print.asked_at
    const add = (kind: StepKind) => steps.push({ at: endedAt, kind })
    if (state === "printing" || state === "sent" || state === "noAnswer" || state === "cancelled") {
        add(state)
    } else if (state === "didNotPrint" || state === "throughPrintNode") {
        add(print.taken_at ? (problemSteps[print.problem ?? ""] ?? "couldNotPrint") : "notTaken")
        if (state === "throughPrintNode" || print.printnode_failed) {
            add(state === "throughPrintNode" ? "throughPrintNode" : "printNodeFailed")
        }
    }
    return steps
}

function printFrom(print: EnginePrint): Print {
    const state = stateOf(print)
    return {
        id: print.id,
        kind: kinds[print.kind ?? ""] ?? "label",
        reference: print.title,
        printer: print.printer,
        paper: print.paper ?? "",
        askedBy: print.asked_by ?? "",
        askedAt: print.asked_at,
        state,
        reason: reasonOf(print, state),
        steps: stepsOf(print, state),
        isAskedAgain: print.is_asked_again,
        canPrintAgain: print.can_print_again,
    }
}

function printerStateOf(printer: EnginePrinter): PrinterState {
    if (printer.through === "station") {
        return printer.problem ? "notPrinting" : "working"
    }
    return printer.through === "printnode" ? "throughPrintNode" : "notSetUp"
}

let printerIds = new Map<string, number>()

function stationFrom(station: EngineStation | null): Station | null {
    if (!station) {
        return null
    }
    printerIds = new Map(station.printers.map((printer) => [printer.name, printer.id]))
    return {
        name: station.name,
        computerName: station.computer_name,
        server: station.server,
        isOnline: station.is_online,
        isAikuInTrouble: station.is_aiku_in_trouble,
        lastSeenAt: station.last_seen_at,
        pausedUntil: station.paused_until,
        startsWithComputer: station.starts_with_computer,
        isSleepOff: station.is_sleep_off,
        printers: station.printers.map((printer) => ({ id: printer.id, name: printer.name, state: printerStateOf(printer), paper: printer.paper ?? undefined })),
        prints: station.prints.map(printFrom),
    }
}

export const aikuStation: StationSource = {
    load: async () => stationFrom(await invoke<EngineStation | null>("station")),
    watch: (whenChanged) => void listen<EngineStation | null>("station-changed", ({ payload }) => whenChanged(stationFrom(payload))),
    connect: (code) => invoke<ConnectResult>("connect", { code }),
    disconnect: () => invoke<boolean>("disconnect"),
    lookBack: (days) => invoke("look_back", { days }),
    printAgain: async (printId) => void (await invoke("print_again", { printId })),
    cancel: (printId) => invoke("cancel_print", { printId }),
    printTestLabel: async (printerName) => {
        const printerId = printerIds.get(printerName)
        return printerId !== undefined && invoke<boolean>("print_test_label", { printerId })
    },
    pause: (minutes) => invoke("pause", { minutes }),
    resume: () => invoke("resume"),
}
