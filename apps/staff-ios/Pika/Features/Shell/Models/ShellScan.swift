import Foundation
import Observation

enum ShellScanKind: String, Hashable, Sendable {
    case location
    case sko
    case deliveryNote
    case stockDelivery
    case palletDelivery
    case pallet

    @MainActor
    func scanned(_ code: String) -> String {
        switch self {
        case .location: L10n.format("Scanned %@ · it’s a location", code)
        case .sko: L10n.format("Scanned %@ · it’s a SKO", code)
        case .deliveryNote: L10n.format("Scanned %@ · it’s a delivery note", code)
        case .stockDelivery: L10n.format("Scanned %@ · it’s a stock delivery", code)
        case .palletDelivery: L10n.format("Scanned %@ · it’s a fulfilment delivery", code)
        case .pallet: L10n.format("Scanned %@ · it’s a pallet", code)
        }
    }

    @MainActor
    var found: String {
        switch self {
        case .location: L10n.text("Location found")
        case .sko: L10n.text("SKO found")
        case .deliveryNote: L10n.text("Delivery note found")
        case .stockDelivery: L10n.text("Stock delivery found")
        case .palletDelivery: L10n.text("Fulfilment delivery found")
        case .pallet: L10n.text("Pallet found")
        }
    }

    var icon: AppIcon {
        switch self {
        case .location: .locations
        case .sko: .sko
        case .deliveryNote: .deliveryNote
        case .stockDelivery: .stockDelivery
        case .palletDelivery, .pallet: .pallet
        }
    }

    var openTitle: String {
        switch self {
        case .location: "Open location"
        case .sko: "Open SKO"
        case .deliveryNote: "Open delivery note"
        case .stockDelivery: "Open stock delivery"
        case .palletDelivery: "Open fulfilment delivery"
        case .pallet: "Open pallet"
        }
    }

    @MainActor
    var fallbackDetail: String {
        switch self {
        case .location: L10n.text("Location")
        case .sko: L10n.text("SKO")
        case .deliveryNote: L10n.text("Delivery note")
        case .stockDelivery: L10n.text("Stock delivery")
        case .palletDelivery: L10n.text("Fulfilment delivery")
        case .pallet: L10n.text("Pallet")
        }
    }
}

struct ShellScanRow: Identifiable, Hashable, Sendable {
    var id: String { title }
    let title: String
    let detail: String
    let link: ShellLink
}

struct ShellScanTarget: Hashable, Sendable {
    let code: String
    let kind: ShellScanKind
    let detail: String
    let link: ShellLink?
    var rows: [ShellScanRow] = []
}

enum ShellScanOutcome: Hashable, Sendable {
    case found(ShellScanTarget)
    case notFound(code: String)
    case failed(code: String, problem: LoadProblem)
    case needsWarehouse
    case sessionExpired
}

@MainActor
enum ShellScanCatalog {
    static let capabilities: [(icon: AppIcon, text: String)] = [
        (.sko, "SKO barcode → SKO and its locations"),
        (.locations, "Location label → Location detail"),
        (.deliveryNote, "Delivery note or tracking number → Delivery note detail"),
        (.stockDelivery, "Stock delivery reference → Stock delivery"),
        (.pallet, "Fulfilment delivery reference → Fulfilment delivery"),
        (.pallet, "Pallet label → Pallet")
    ]

    static func target(from result: MobileScanResult) -> ShellScanTarget? {
        switch result.scanType {
        case .sko:
            return result.sko.map(skoTarget)
        case .location:
            return result.location.map(locationTarget)
        case .deliveryNote:
            return result.deliveryNote.map(deliveryNoteTarget)
        case .stockDelivery:
            return result.stockDelivery.map(stockDeliveryTarget)
        case .palletDelivery:
            return result.palletDelivery.map(palletDeliveryTarget)
        case .pallet:
            return result.pallet.map(palletTarget)
        case .unknown:
            return nil
        }
    }

    private static func skoTarget(_ sko: MobileScannedSko) -> ShellScanTarget {
        let name = sko.name?.trimmingCharacters(in: .whitespacesAndNewlines)
        let stock = sko.quantityInLocations.map { L10n.format("%@ in locations", $0.trimmed) }
        let detail = [name?.isEmpty == false ? name : ShellScanKind.sko.fallbackDetail, stock].compactMap { $0 }.joined(separator: " · ")
        let rows = sko.locations.map { location in
            ShellScanRow(
                title: location.code,
                detail: location.quantity.map { L10n.format("%@ here", $0.trimmed) } ?? L10n.text("Location"),
                link: .locations(.location(code: location.code))
            )
        }
        return ShellScanTarget(code: sko.code, kind: .sko, detail: detail, link: .inventory(.skoID(id: sko.id)), rows: rows)
    }

    private static func locationTarget(_ location: MobileScannedLocation) -> ShellScanTarget {
        let area = location.warehouseArea.flatMap { area in
            [area.name, area.code].compactMap { $0?.trimmingCharacters(in: .whitespacesAndNewlines) }.first { !$0.isEmpty }
        }
        let skos = location.numberOrgStocks.map { L10n.format("%lld SKOs", Int($0)) }
        let parts = [area.map { L10n.format("Area %@", $0) }, skos].compactMap { $0 }
        return ShellScanTarget(
            code: location.code,
            kind: .location,
            detail: parts.isEmpty ? ShellScanKind.location.fallbackDetail : parts.joined(separator: " · "),
            link: .locations(.location(code: location.code))
        )
    }

    private static func deliveryNoteTarget(_ note: MobileScannedDeliveryNote) -> ShellScanTarget {
        let items = note.numberItems.map { L10n.format("%lld items", Int($0)) }
        let parts = [note.stateLabel, note.customerName, items].compactMap { $0?.trimmingCharacters(in: .whitespacesAndNewlines) }.filter { !$0.isEmpty }
        return ShellScanTarget(
            code: note.reference,
            kind: .deliveryNote,
            detail: parts.isEmpty ? ShellScanKind.deliveryNote.fallbackDetail : parts.joined(separator: " · "),
            link: .goodsOut(.deliveryNoteID(id: note.id))
        )
    }

    private static func stockDeliveryTarget(_ delivery: MobileScannedStockDelivery) -> ShellScanTarget {
        ShellScanTarget(
            code: delivery.reference,
            kind: .stockDelivery,
            detail: delivery.stateLabel ?? ShellScanKind.stockDelivery.fallbackDetail,
            link: .goodsIn(.stockDelivery(id: delivery.id, reference: delivery.reference))
        )
    }

    private static func palletDeliveryTarget(_ delivery: MobileScannedPalletDelivery) -> ShellScanTarget {
        ShellScanTarget(
            code: delivery.reference,
            kind: .palletDelivery,
            detail: delivery.stateLabel ?? ShellScanKind.palletDelivery.fallbackDetail,
            link: .fulfilment(.palletDelivery(id: delivery.id, reference: delivery.reference))
        )
    }

    private static func palletTarget(_ pallet: MobileScannedPallet) -> ShellScanTarget {
        let parts = [pallet.stateLabel, pallet.locationCode].compactMap { $0?.trimmingCharacters(in: .whitespacesAndNewlines) }.filter { !$0.isEmpty }
        return ShellScanTarget(
            code: pallet.reference,
            kind: .pallet,
            detail: parts.isEmpty ? ShellScanKind.pallet.fallbackDetail : parts.joined(separator: " · "),
            link: .fulfilment(.pallet(id: pallet.id, reference: pallet.reference))
        )
    }

    static func problem(_ error: Error) -> String {
        switch error as? APIError {
        case .offline: "Scanning needs internet. Check Wi-Fi and try again."
        case .http(403): "You can’t look codes up in this warehouse."
        default: error.localizedDescription
        }
    }
}

@MainActor
@Observable
final class ShellScanLookup {
    typealias Service = @Sendable (Int, String) async throws -> MobileScanResult

    private(set) var outcome: ShellScanOutcome?
    private(set) var lookingUpCode: String?

    @ObservationIgnored private let service: Service

    init(service: @escaping Service) {
        self.service = service
    }

    static func live(_ client: APIClient) -> ShellScanLookup {
        ShellScanLookup { try await client.scan(warehouseID: $0, code: $1) }
    }

    var isLookingUp: Bool { lookingUpCode != nil }

    @discardableResult
    func lookUp(_ rawCode: String, warehouseID: Int?) async -> ShellScanOutcome? {
        let code = rawCode.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !code.isEmpty, !isLookingUp else { return nil }
        guard let warehouseID else {
            outcome = .needsWarehouse
            return outcome
        }
        lookingUpCode = code
        defer { lookingUpCode = nil }
        let result: ShellScanOutcome
        do {
            let response = try await service(warehouseID, code)
            result = ShellScanCatalog.target(from: response).map(ShellScanOutcome.found) ?? .notFound(code: response.code.isEmpty ? code : response.code)
        } catch APIError.unauthorized {
            result = .sessionExpired
        } catch APIError.http(statusCode: 404) {
            result = .notFound(code: code)
        } catch where error.isCancellation {
            return nil
        } catch {
            result = .failed(code: code, problem: LoadProblem(error, ShellScanCatalog.problem(error)))
        }
        outcome = result
        return result
    }

    func clear() {
        outcome = nil
    }
}

struct RepeatedScanFilter: Equatable, Sendable {
    static let quietPeriod: TimeInterval = 2

    private var lastCode: String?
    private var lastSeenAt = Date.distantPast

    mutating func accepts(_ code: String, at date: Date) -> Bool {
        let isRepeat = code == lastCode && date.timeIntervalSince(lastSeenAt) <= Self.quietPeriod
        lastCode = code
        lastSeenAt = date
        return !isRepeat
    }
}

enum ShellScanStatus: Equatable, Sendable {
    case listening
    case lookingUp(code: String)
    case offline(code: String)
    case forbidden(code: String)
    case serverTrouble(code: String)

    static func resolve(lookingUpCode: String?, outcome: ShellScanOutcome?) -> ShellScanStatus {
        if let lookingUpCode {
            return .lookingUp(code: lookingUpCode)
        }
        guard case .failed(let code, let problem) = outcome else { return .listening }
        switch problem.code {
        case .some(.unreachable): return .offline(code: code)
        case .some(.noAccess): return .forbidden(code: code)
        default: return .serverTrouble(code: code)
        }
    }

    var isFailed: Bool {
        switch self {
        case .listening, .lookingUp: false
        case .offline, .forbidden, .serverTrouble: true
        }
    }

    @MainActor
    var text: String {
        switch self {
        case .listening: L10n.text("Listening · camera or scanner device")
        case .lookingUp(let code): L10n.format("Looking up %@…", code)
        case .offline(let code): L10n.format("Couldn’t look up %@ · no connection", code)
        case .forbidden(let code): L10n.format("You can’t look up %@ in this warehouse", code)
        case .serverTrouble(let code): L10n.format("Couldn’t look up %@ · aiku is having trouble", code)
        }
    }
}
