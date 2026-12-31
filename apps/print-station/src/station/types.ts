export type PrintKind = "label" | "leaflet" | "papers" | "test"

export type PrintState = "printing" | "waiting" | "sent" | "throughPrintNode" | "didNotPrint" | "noAnswer"

export type StepKind = "asked" | "taken" | "printing" | "sent" | "outOfLabels" | "printNodeFailed" | "notTaken" | "throughPrintNode" | "noAnswer"

export type PrintReason = "outOfLabelsAndPrintNodeFailed" | "notTakenInTime" | "stoppedBeforeAnswering"

export type Step = { at: string, kind: StepKind }

export type Print = {
    id: number
    kind: PrintKind
    reference: string
    printer: string
    paper: string
    askedBy: string
    askedAt: string
    state: PrintState
    reason?: PrintReason
    steps: Step[]
    isAskedAgain: boolean
}

export type PrinterState = "working" | "notPrinting" | "throughPrintNode" | "oneUserOnly"

export type Printer = {
    name: string
    state: PrinterState
    paper?: string
}

export type Station = {
    name: string
    computerName: string
    isOnline: boolean
    lastSeenAt: string
    pausedUntil: string | null
    startsWithComputer: boolean
    isSleepOff: boolean
    printers: Printer[]
    prints: Print[]
}

export type ConnectResult = "connected" | "wrongCode" | "noInternet"

export type StationSource = {
    load: () => Promise<Station | null>
    watch: (whenChanged: (station: Station | null) => void) => void
    connect: (code: string) => Promise<ConnectResult>
    disconnect: () => Promise<void>
    printAgain: (printId: number) => Promise<void>
    cancel: (printId: number) => Promise<void>
    printTestLabel: (printerName: string) => Promise<void>
    pause: (minutes: number) => Promise<void>
    resume: () => Promise<void>
}
