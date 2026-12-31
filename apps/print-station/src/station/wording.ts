import { t } from "../i18n"
import type { IconName } from "../icons"
import type { Condition } from "./station"
import type { Print, PrintKind, PrintReason, PrintState, StepKind } from "./types"

export type Tone = "muted" | "accent" | "good" | "amber" | "bad"

export const kindLook: Record<PrintKind, { icon: IconName, name: () => string }> = {
    label: { icon: "label", name: () => t("Shipment label") },
    leaflet: { icon: "leaflet", name: () => t("Leaflet") },
    papers: { icon: "papers", name: () => t("Pallet papers") },
    test: { icon: "testLabel", name: () => t("Test label") },
}

const stateLook: Record<PrintState, { icon: IconName, tone: Tone, name: () => string }> = {
    printing: { icon: "printing", tone: "accent", name: () => t("Printing now") },
    waiting: { icon: "waiting", tone: "muted", name: () => t("Waiting") },
    sent: { icon: "sent", tone: "good", name: () => t("Sent to the printer") },
    throughPrintNode: { icon: "detour", tone: "amber", name: () => t("Through PrintNode") },
    didNotPrint: { icon: "failed", tone: "bad", name: () => t("Did not print") },
    noAnswer: { icon: "noAnswer", tone: "bad", name: () => t("No answer") },
    cancelled: { icon: "cancel", tone: "muted", name: () => t("Cancelled") },
}

export function lookOf(print: Print, isNext: boolean) {
    const look = stateLook[print.state]
    return { icon: look.icon, tone: look.tone, name: isNext ? t("Next") : look.name() }
}

export const reasonText: Record<PrintReason, () => string> = {
    outOfLabelsAndPrintNodeFailed: () => t("The printer had no labels left, and PrintNode could not print it either."),
    outOfLabels: () => t("The printer had no labels left."),
    notTakenInTime: () => t("This computer did not take it within 8 seconds."),
    notTakenAndPrintNodeFailed: () => t("This computer did not take it within 8 seconds, and PrintNode could not print it either."),
    couldNotPrint: () => t("The printer on this computer could not print it."),
    couldNotPrintAndPrintNodeFailed: () => t("The printer on this computer could not print it, and PrintNode could not either."),
    stoppedBeforeAnswering: () => t("This computer took it and stopped before it could say what happened. Look at the printer first: it may have come out."),
}

export const stepLook: Record<StepKind, { tone?: Tone, text: () => string }> = {
    asked: { text: () => t("Asked for in aiku") },
    taken: { text: () => t("Taken by this computer") },
    printing: { tone: "accent", text: () => t("Printing now") },
    sent: { tone: "good", text: () => t("Sent to the printer") },
    outOfLabels: { tone: "bad", text: () => t("Printer out of labels") },
    printerOff: { tone: "bad", text: () => t("Printer switched off or not connected") },
    printerGone: { tone: "bad", text: () => t("Printer not on this computer any more") },
    couldNotPrint: { tone: "bad", text: () => t("The printer could not print it") },
    cancelled: { text: () => t("Cancelled on this computer") },
    printNodeFailed: { tone: "bad", text: () => t("PrintNode failed too") },
    notTaken: { tone: "amber", text: () => t("Not taken in time") },
    throughPrintNode: { text: () => t("Sent through PrintNode") },
    noAnswer: { tone: "bad", text: () => t("No answer for 10 minutes") },
}

export const conditionText: Record<Condition, () => string> = {
    notConnected: () => t("Not connected to aiku"),
    noInternet: () => t("No internet"),
    paused: () => t("Paused"),
    printerProblem: () => t("Printer problem"),
    ready: () => t("Ready to print"),
}
