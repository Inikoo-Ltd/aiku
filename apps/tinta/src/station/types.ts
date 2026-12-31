export type PrintKind = "label" | "leaflet" | "papers" | "test"

export type PrintState = "printing" | "waiting" | "sent" | "throughPrintNode" | "didNotPrint" | "noAnswer" | "cancelled"

export type StepKind = "asked" | "taken" | "printing" | "sent" | "outOfLabels" | "printNodeFailed" | "notTaken" | "throughPrintNode" | "noAnswer" | "printerOff" | "printerGone" | "couldNotPrint" | "cancelled"

export type PrintReason = "outOfLabels" | "outOfLabelsAndPrintNodeFailed" | "notTakenInTime" | "notTakenAndPrintNodeFailed" | "stoppedBeforeAnswering" | "couldNotPrint" | "couldNotPrintAndPrintNodeFailed"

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
    canPrintAgain: boolean
}

export type PrinterState = "working" | "notPrinting" | "throughPrintNode" | "oneUserOnly" | "notSetUp"

export type Printer = {
    id?: number
    name: string
    state: PrinterState
    paper?: string
}

export type Station = {
    name: string
    computerName: string
    isOnline: boolean
    isAikuInTrouble?: boolean
    server?: string
    lastSeenAt: string
    pausedUntil: string | null
    startsWithComputer: boolean
    isSleepOff: boolean | null
    printers: Printer[]
    prints: Print[]
}

export type ConnectResult = "connected" | "wrongCode" | "noInternet" | "tooManyTries" | "notAvailable" | "aikuProblem" | "notKept"

export type StationSource = {
    load: () => Promise<Station | null>
    watch: (whenChanged: (station: Station | null) => void) => void
    connect: (code: string) => Promise<ConnectResult>
    disconnect: () => Promise<boolean>
    lookBack: (days: number) => Promise<void>
    printAgain: (printId: number) => Promise<void>
    cancel: (printId: number) => Promise<void>
    printTestLabel: (printerName: string) => Promise<boolean>
    pause: (minutes: number) => Promise<void>
    resume: () => Promise<void>
}
