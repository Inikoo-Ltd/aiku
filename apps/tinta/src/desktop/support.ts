import { failedCount, queueCount, station } from "../station/station"
import { version } from "./desktop"

export async function copySupportDetails() {
    const current = station.value
    if (!current) {
        return false
    }
    const details = [
        `Tinta ${version.value}`,
        `Computer: ${current.computerName} (${current.name})`,
        `aiku: ${current.server ?? ""} ${current.isOnline ? "connected" : `last seen ${current.lastSeenAt}`}`,
        `Prints today: ${queueCount.value} in the queue, ${failedCount.value} failed`,
        ...current.printers.map((printer) => `Printer: ${printer.name}, ${printer.state}, ${printer.paper ?? "no paper set"}`),
        navigator.userAgent,
    ].join("\n")
    return navigator.clipboard.writeText(details).then(() => true, () => false)
}
