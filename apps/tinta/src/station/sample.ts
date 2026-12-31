import type { Print, PrintKind, PrintReason, PrintState, Station, StationSource, StepKind } from "./types"

const CONNECTED_KEY = "tinta.sample-connected"
const LABEL_PRINTER = "Xprinter XP-410B"
const LABEL_PAPER = "100 × 150 mm"
const PRINTING_MS = 3000
const CODE_PATTERN = /^[A-HJ-NP-Z2-9]{8}$/
const DAY_SECONDS = 86400

type Scenario = "ready" | "problem" | "offline"

const scenario = (new URLSearchParams(location.search).get("scenario") ?? import.meta.env.VITE_SAMPLE_SCENARIO ?? "ready") as Scenario
const openedAt = Date.now()
const secondsAgo = (seconds: number) => new Date(openedAt - seconds * 1000).toISOString()

let nextId = 1

type SamplePrint = {
    ago: number
    kind: PrintKind
    reference: string
    askedBy: string
    state: PrintState
    steps: Array<[number, StepKind]>
    paper?: string
    reason?: PrintReason
}

const samplePrint = ({ ago, kind, reference, askedBy, state, steps, paper = LABEL_PAPER, reason }: SamplePrint): Print => ({
    id: nextId++,
    kind,
    reference,
    printer: LABEL_PRINTER,
    paper,
    askedBy,
    askedAt: secondsAgo(ago),
    state,
    reason,
    steps: [{ at: secondsAgo(ago), kind: "asked" }, ...steps.map(([after, step]) => ({ at: secondsAgo(ago - after), kind: step }))],
    isAskedAgain: false,
    canPrintAgain: true,
})

const queue = () => [
    samplePrint({ ago: 4, kind: "label", reference: "DN 104241", askedBy: "andi", state: "printing", steps: [[1, "taken"], [2, "printing"]] }),
    samplePrint({ ago: 4, kind: "leaflet", reference: "DN 104241", askedBy: "andi", state: "waiting", paper: "A6", steps: [[1, "taken"]] }),
    samplePrint({ ago: 2, kind: "label", reference: "DN 104240", askedBy: "sari", state: "waiting", steps: [[1, "taken"]] }),
]

const past = () => [
    samplePrint({ ago: 190, kind: "label", reference: "DN 104238", askedBy: "sari", state: "didNotPrint", reason: "outOfLabelsAndPrintNodeFailed", steps: [[1, "taken"], [3, "outOfLabels"], [7, "printNodeFailed"]] }),
    samplePrint({ ago: 232, kind: "label", reference: "DN 104237", askedBy: "andi", state: "throughPrintNode", reason: "notTakenInTime", steps: [[8, "notTaken"], [9, "throughPrintNode"]] }),
    samplePrint({ ago: 262, kind: "label", reference: "DN 104236", askedBy: "andi", state: "sent", steps: [[1, "taken"], [3, "sent"]] }),
    samplePrint({ ago: 394, kind: "leaflet", reference: "DN 104235", askedBy: "andi", state: "sent", paper: "A6", steps: [[1, "taken"], [3, "sent"]] }),
    samplePrint({ ago: 1445, kind: "label", reference: "DN 104229", askedBy: "budi", state: "noAnswer", reason: "stoppedBeforeAnswering", steps: [[1, "taken"], [601, "noAnswer"]] }),
    samplePrint({ ago: 1552, kind: "papers", reference: "PR 2210", askedBy: "sari", state: "sent", paper: "A4", steps: [[1, "taken"], [4, "sent"]] }),
    samplePrint({ ago: DAY_SECONDS + 300, kind: "label", reference: "DN 104102", askedBy: "budi", state: "sent", steps: [[1, "taken"], [3, "sent"]] }),
    samplePrint({ ago: DAY_SECONDS + 900, kind: "label", reference: "DN 104101", askedBy: "andi", state: "sent", steps: [[1, "taken"], [2, "sent"]] }),
    samplePrint({ ago: 5 * DAY_SECONDS, kind: "leaflet", reference: "DN 103877", askedBy: "sari", state: "sent", paper: "A6", steps: [[1, "taken"], [3, "sent"]] }),
]

const station: Station = {
    name: "Packing bench 1",
    computerName: "TABLE01",
    isOnline: scenario !== "offline",
    lastSeenAt: secondsAgo(scenario === "offline" ? 240 : 0),
    pausedUntil: null,
    startsWithComputer: true,
    isSleepOff: true,
    printers: [
        { name: LABEL_PRINTER, state: scenario === "problem" ? "notPrinting" : "working", paper: LABEL_PAPER },
        { name: "Zebra ZD220", state: "throughPrintNode", paper: LABEL_PAPER },
        { name: "Office laser", state: "oneUserOnly" },
    ],
    prints: [...(scenario === "ready" ? queue() : []), ...past()],
}

let isConnected = scenario !== "ready" || localStorage.getItem(CONNECTED_KEY) === "1"
let tellWindow: (station: Station | null) => void = () => undefined
let isFinishing = false

const changed = () => tellWindow(isConnected ? structuredClone(station) : null)

const now = () => new Date().toISOString()

function startNextPrint() {
    if (isFinishing || station.pausedUntil || !station.isOnline) {
        return
    }
    const current = station.prints.find((print) => print.state === "printing")
    const next = current ?? station.prints.filter((print) => print.state === "waiting").at(-1)
    if (!next) {
        return
    }
    if (!current) {
        next.state = "printing"
        next.steps.push({ at: now(), kind: "printing" })
    }
    finishPrinting(next)
}

function finishPrinting(print: Print) {
    isFinishing = true
    setTimeout(() => {
        isFinishing = false
        print.state = "sent"
        print.steps = [...print.steps.filter((step) => step.kind !== "printing"), { at: now(), kind: "sent" }]
        startNextPrint()
        changed()
    }, PRINTING_MS)
}

function addPrint({ kind, reference, printer, paper, askedBy }: Pick<Print, "kind" | "reference" | "printer" | "paper" | "askedBy">) {
    station.prints.unshift({ kind, reference, printer, paper, askedBy, id: nextId++, askedAt: now(), state: "waiting", steps: [{ at: now(), kind: "asked" }, { at: now(), kind: "taken" }], isAskedAgain: false, canPrintAgain: true })
    startNextPrint()
    changed()
}

export const sampleStation: StationSource = {
    load: async () => (isConnected ? structuredClone(station) : null),
    watch: (whenChanged) => {
        tellWindow = whenChanged
    },
    connect: async (code) => {
        if (!CODE_PATTERN.test(code)) {
            return "wrongCode"
        }
        isConnected = true
        localStorage.setItem(CONNECTED_KEY, "1")
        changed()
        return "connected"
    },
    disconnect: async () => {
        isConnected = false
        localStorage.removeItem(CONNECTED_KEY)
        changed()
        return true
    },
    lookBack: async () => undefined,
    printAgain: async (printId) => {
        const print = station.prints.find((candidate) => candidate.id === printId)
        if (print) {
            print.isAskedAgain = true
            addPrint(print)
        }
    },
    cancel: async (printId) => {
        station.prints = station.prints.filter((print) => print.id !== printId || print.state !== "waiting")
        changed()
    },
    printTestLabel: async (printerName) => {
        const printer = station.printers.find((candidate) => candidate.name === printerName)
        addPrint({ kind: "test", reference: station.computerName, printer: printerName, paper: printer?.paper ?? "", askedBy: station.computerName })
        return true
    },
    pause: async (minutes) => {
        station.pausedUntil = new Date(Date.now() + minutes * 60000).toISOString()
        changed()
    },
    resume: async () => {
        station.pausedUntil = null
        startNextPrint()
        changed()
    },
}
