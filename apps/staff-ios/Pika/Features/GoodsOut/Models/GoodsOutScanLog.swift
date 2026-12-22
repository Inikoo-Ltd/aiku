import Foundation

struct GoodsOutScanLogEntry: Identifiable, Hashable, Sendable {
    let id: UUID
    let code: String
    let time: Date
    let outcome: GoodsOutScanOutcome
    let message: String?

    init(id: UUID = UUID(), code: String, time: Date, outcome: GoodsOutScanOutcome, message: String? = nil) {
        self.id = id
        self.code = code
        self.time = time
        self.outcome = outcome
        self.message = message
    }

    var sko: String {
        switch outcome {
        case .picked(let sko, _), .lineComplete(let sko): sko
        case .notOnNote(let code), .nothingChanged(let code), .failed(let code): code
        case .notPicking: code
        }
    }

    var chip: Chip {
        switch outcome {
        case .picked: Chip("+1", .success)
        case .lineComplete: Chip("Already picked", .warn)
        case .nothingChanged: Chip("Nothing changed", .info)
        case .notOnNote, .notPicking, .failed: Chip("Could not pick", .danger)
        }
    }

    @MainActor
    var detail: String {
        let stamp = GoodsOutDateFormat.time(time)
        switch outcome {
        case .picked: return L10n.format("%@ · It belongs to this order", stamp)
        case .lineComplete: return L10n.format("%@ · every unit of this line is picked", stamp)
        case .notOnNote: return L10n.format("%@ · not on this delivery note", stamp)
        case .notPicking: return L10n.format("%@ · the delivery note is not being picked", stamp)
        case .nothingChanged, .failed:
            guard let message else { return stamp }
            return "\(stamp) · \(L10n.text(message))"
        }
    }
}
