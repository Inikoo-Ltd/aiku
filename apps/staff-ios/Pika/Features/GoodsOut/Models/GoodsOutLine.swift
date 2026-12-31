import Foundation

enum GoodsOutNotPickedReason: String, CaseIterable, Hashable, Sendable {
    case outOfStock
    case cancelledByCustomer
    case cancelledByWarehouse
    case notApplicable

    @MainActor
    var title: String {
        switch self {
        case .outOfStock: L10n.text("Out of stock")
        case .cancelledByCustomer: L10n.text("Cancelled by customer")
        case .cancelledByWarehouse: L10n.text("Cancelled by warehouse")
        case .notApplicable: L10n.text("Not applicable")
        }
    }

    @MainActor
    var chipText: String {
        switch self {
        case .outOfStock: L10n.text("Not picked · out of stock")
        case .cancelledByCustomer: L10n.text("Not picked · cancelled by customer")
        case .cancelledByWarehouse: L10n.text("Not picked · cancelled by warehouse")
        case .notApplicable: L10n.text("Not picked · not applicable")
        }
    }

    @MainActor
    var statusText: String {
        switch self {
        case .outOfStock: L10n.text("Not picked · Out of stock")
        case .cancelledByCustomer: L10n.text("Not picked · Cancelled by customer")
        case .cancelledByWarehouse: L10n.text("Not picked · Cancelled by warehouse")
        case .notApplicable: L10n.text("Not picked · Not applicable")
        }
    }
}

enum GoodsOutWaitingReason: String, CaseIterable, Hashable, Sendable {
    case warehouse
    case customerService

    var title: String {
        switch self {
        case .warehouse: "Waiting for the warehouse"
        case .customerService: "Pass to CS"
        }
    }

    var detail: String {
        switch self {
        case .warehouse: "Stock is somewhere in the warehouse, someone needs to find it"
        case .customerService: "Customer service needs to decide (substitute, refund…)"
        }
    }

    @MainActor
    var chipText: String {
        switch self {
        case .warehouse: L10n.text("Waiting · warehouse")
        case .customerService: L10n.text("Waiting · CS")
        }
    }
}

enum GoodsOutLineOutcome: Hashable, Sendable {
    case notPicked(GoodsOutNotPickedReason)
    case waiting(GoodsOutWaitingReason, note: String)
}

enum GoodsOutLineStatus: Hashable, Sendable {
    case toPick
    case partlyPicked
    case picked
    case notPicked(GoodsOutNotPickedReason)
    case waiting(GoodsOutWaitingReason)

    var tone: Tone {
        switch self {
        case .toPick: .neutral
        case .partlyPicked: .info
        case .picked: .success
        case .notPicked: .danger
        case .waiting: .warn
        }
    }

    @MainActor
    var chip: Chip? {
        switch self {
        case .toPick, .partlyPicked: nil
        case .picked: Chip("Picked", .success)
        case .notPicked(let reason): Chip(reason.chipText, .danger)
        case .waiting(let reason): Chip(reason.chipText, .warn)
        }
    }
}

struct GoodsOutLine: Identifiable, Hashable, Sendable {
    let sko: String
    let name: String
    var location: String
    var required: Int
    var picked = 0
    var pickedFrom: String?
    var locationStock: Int?
    var outcome: GoodsOutLineOutcome?
    var packedInto: [Int: Int] = [:]
    var apiID: Int?
    var orgStockID: Int?
    var stockLocations: [GoodsOutStockLocation] = []
    var pickings: [GoodsOutLinePicking] = []
    var quantityToPick: Double?
    var requiredQuantity: Double?
    var pickedQuantity: Double?
    var requiredLabel: String?
    var pickedLabel: String?
    var toPickLabel: String?
    var quantityWaitingWarehouse: Double = 0
    var noteToPickers: String?
    var barcode: String?
    var packing: GoodsOutLinePacking?
    var imageURL: String?
    var unNumbers: String?
    var replacementReason: String?
    var isIndivisibleSet = false
    var quantityNotPicked: Double = 0
    var quantityNotPickedLabel: String?
    var quantityWaitingCrm: Double = 0
    var quantityWaitingWarehouseLabel: String?
    var quantityWaitingCrmLabel: String?
    var canUndoWaiting = false

    var id: String { apiID.map { "line-\($0)" } ?? sko }
    var remaining: Int {
        guard let exactRemaining else { return max(0, required - picked) }
        return Self.wholeUp(exactRemaining)
    }
    var isComplete: Bool { remaining == 0 }
    var hasPicked: Bool { (pickedQuantity ?? Double(picked)) > Self.tolerance }

    var exactRemaining: Double? {
        guard let requiredQuantity else { return nil }
        return max(0, requiredQuantity - (pickedQuantity ?? 0))
    }

    var showsFractions: Bool {
        [requiredQuantity, pickedQuantity, quantityToPick].contains { quantity in
            quantity.map { abs($0 - $0.rounded()) > Self.tolerance } ?? false
        }
    }

    var requiredText: String {
        showsFractions ? requiredLabel ?? Self.decimal(requiredQuantity ?? Double(required)) : "\(required)"
    }

    var pickedText: String {
        showsFractions ? pickedLabel ?? Self.decimal(pickedQuantity ?? Double(picked)) : "\(picked)"
    }

    var remainingText: String {
        guard showsFractions, let exactRemaining else { return "\(remaining)" }
        if let toPickLabel, let quantityToPick, abs(quantityToPick - exactRemaining) < Self.tolerance { return toPickLabel }
        return Self.decimal(exactRemaining)
    }

    static let tolerance = 0.0005

    static func wholeUp(_ quantity: Double) -> Int {
        max(0, Int((quantity - tolerance).rounded(.up)))
    }

    static func decimal(_ quantity: Double) -> String {
        quantity.formatted(.number.precision(.fractionLength(0...3)).grouping(.never).locale(Locale(identifier: "en_GB")))
    }
    var isHandled: Bool { isComplete || outcome != nil }
    var pickLocation: String { pickedFrom ?? location }

    var isWaiting: Bool {
        if case .waiting = outcome { return true }
        return false
    }

    var waitingNote: String? {
        if case .waiting(_, let note) = outcome { return note }
        return nil
    }

    var status: GoodsOutLineStatus {
        if isComplete { return .picked }
        switch outcome {
        case .notPicked(let reason): return .notPicked(reason)
        case .waiting(let reason, _): return .waiting(reason)
        case nil: return hasPicked ? .partlyPicked : .toPick
        }
    }

    @MainActor
    var swipeStatusText: String {
        switch status {
        case .toPick: L10n.text("To pick")
        case .partlyPicked, .picked: showsFractions ? L10n.format("Picked %@ of %@", pickedText, requiredText) : L10n.format("Picked %lld of %lld", picked, required)
        case .notPicked(let reason): reason.statusText
        case .waiting(let reason): reason.chipText
        }
    }

    mutating func pick(_ quantity: Int, from otherLocation: String? = nil) {
        guard quantity > 0 else { return }
        picked = min(required, picked + quantity)
        if let requiredQuantity {
            pickedQuantity = min(requiredQuantity, (pickedQuantity ?? 0) + Double(quantity))
            pickedLabel = isComplete ? requiredLabel : nil
        }
        if let otherLocation, otherLocation != location {
            pickedFrom = otherLocation
        }
        if isComplete {
            outcome = nil
        }
    }

    mutating func markNotPicked(_ reason: GoodsOutNotPickedReason) {
        guard !isComplete else { return }
        outcome = .notPicked(reason)
    }

    mutating func setWaiting(_ reason: GoodsOutWaitingReason, note: String) {
        guard !isComplete else { return }
        outcome = .waiting(reason, note: note.trimmingCharacters(in: .whitespacesAndNewlines))
    }

    mutating func reset() {
        picked = 0
        pickedFrom = nil
        outcome = nil
    }
}

@MainActor
extension GoodsOutLine {
    var progressText: String {
        showsFractions ? L10n.format("%@ of %@", pickedText, requiredText) : L10n.format("%lld of %lld", picked, required)
    }

    var pickedTitle: String {
        showsFractions ? L10n.format("%@ · %@ of %@ picked", sko, pickedText, requiredText) : L10n.format("%@ · %lld of %lld picked", sko, picked, required)
    }

    var leftText: String {
        showsFractions ? L10n.format("%@ left on this item", remainingText) : L10n.format("%lld left on this item", remaining)
    }

    var stillToPickText: String {
        showsFractions ? L10n.format("%@ · %@ still to pick", name, remainingText) : L10n.format("%@ · %lld still to pick", name, remaining)
    }

    var pickAllTitle: String {
        showsFractions ? L10n.format("Pick all %@", remainingText) : L10n.format("Pick all %lld", remaining)
    }

    var notPickedTitle: String {
        showsFractions ? L10n.format("Mark %@ as not picked", remainingText) : L10n.format("Mark %lld as not picked", remaining)
    }

    var pickedSwipeTitle: String {
        showsFractions ? L10n.format("Picked ×%@", remainingText) : L10n.format("Picked ×%lld", remaining)
    }

    var pickedAllToast: String {
        showsFractions ? L10n.format("%@ picked ×%@", sko, remainingText) : L10n.format("%@ picked ×%lld", sko, remaining)
    }

    func pickedToast(from location: String) -> String {
        showsFractions ? L10n.format("%@ picked ×%@ from %@", sko, remainingText, location) : L10n.format("%@ picked ×%lld from %@", sko, remaining, location)
    }

    func notFoundText(on reference: String) -> String {
        showsFractions
            ? L10n.format("Delivery note %@ · %@ not found in %@", reference, remainingText, pickLocation)
            : L10n.format("Delivery note %@ · %lld not found in %@", reference, remaining, pickLocation)
    }
}
