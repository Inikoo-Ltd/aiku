import Foundation
import Observation

struct InventoryService: Sendable {
    var dashboard: @Sendable (Int) async throws -> MobileInventoryDashboard = { _ in throw APIError.unexpectedBody }
    var orgStocks: @Sendable (Int, MobileOrgStocksQuery) async throws -> MobileOrgStocksPage = { _, _ in throw APIError.unexpectedBody }
    var orgStock: @Sendable (Int, Int) async throws -> MobileOrgStockDetail = { _, _ in throw APIError.unexpectedBody }
    var movements: @Sendable (Int, Int, String?, Int) async throws -> MobileOrgStockMovementsPage = { _, _, _, _ in throw APIError.unexpectedBody }
    var reasons: @Sendable () async throws -> MobileStockMovementReasons = { throw APIError.unexpectedBody }
    var audit: @Sendable (Int, Int, [MobileOrgStockAuditCount], String, Bool) async throws -> MobileOrgStockWriteResult = { _, _, _, _, _ in throw APIError.unexpectedBody }
    var move: @Sendable (Int, [MobileOrgStockMoveTarget], String) async throws -> MobileOrgStockWriteResult = { _, _, _ in throw APIError.unexpectedBody }
    var consume: @Sendable (Int, MobileOrgStockConsumeBody) async throws -> MobileOrgStockWriteResult = { _, _ in throw APIError.unexpectedBody }
    var addLocation: @Sendable (Int, Int, MobileOrgStockAddLocationBody) async throws -> MobileOrgStockWriteResult = { _, _, _ in throw APIError.unexpectedBody }
    var removeLocations: @Sendable (Int, Int, [Int]) async throws -> MobileOrgStockWriteResult = { _, _, _ in throw APIError.unexpectedBody }
    var findLocations: @Sendable (Int, String) async throws -> [MobileLocation] = { _, _ in throw APIError.unexpectedBody }
    var families: @Sendable (Int, Int) async throws -> MobileOrgStockFamiliesPage = { _, _ in throw APIError.unexpectedBody }
    var scan: @Sendable (Int, String) async throws -> MobileScanResult = { _, _ in throw APIError.unexpectedBody }
    var recentMovements: @Sendable (Int, Int) async throws -> MobileOrgStockMovementsPage = { _, _ in throw APIError.unexpectedBody }

    static let movementsPageSize = 50
    static let recentMovementsCount = 5
    static let familyOptionsPageSize = 150

    static func live(_ client: APIClient) -> InventoryService {
        InventoryService(
            dashboard: { try await client.fetchInventoryDashboard(warehouseID: $0) },
            orgStocks: { try await client.fetchOrgStocks(warehouseID: $0, query: $1) },
            orgStock: { try await client.fetchOrgStock(warehouseID: $0, id: $1) },
            movements: { try await client.fetchOrgStockMovements(warehouseID: $0, id: $1, flow: $2, page: $3, perPage: movementsPageSize) },
            reasons: { try await client.fetchStockMovementReasons() },
            audit: { try await client.auditOrgStock(warehouseID: $0, id: $1, counts: $2, clientRequestID: $3, isWarningConfirmed: $4) },
            move: { try await client.moveOrgStock(fromLinkID: $0, targets: $1, clientRequestID: $2) },
            consume: { try await client.consumeOrgStock(linkID: $0, body: $1) },
            addLocation: { try await client.addOrgStockLocation(warehouseID: $0, id: $1, body: $2) },
            removeLocations: { try await client.removeOrgStockLocations(warehouseID: $0, id: $1, linkIDs: $2) },
            findLocations: { warehouseID, search in
                try await client.fetchLocations(warehouseID: warehouseID, query: MobileLocationsQuery(search: search, perPage: 20)).data
            },
            families: { try await client.fetchOrgStockFamilies(warehouseID: $0, state: InventoryFamilyState.active.remoteValue, page: $1, perPage: familyOptionsPageSize) },
            scan: { try await client.scan(warehouseID: $0, code: $1) },
            recentMovements: { try await client.fetchOrgStockMovements(warehouseID: $0, id: $1, flow: nil, page: 1, perPage: recentMovementsCount) }
        )
    }
}

enum InventoryLive {
    @MainActor
    static func message(for error: Error) -> String {
        if let failure = error as? InventoryStockError {
            return failure.message
        }
        if let apiError = error as? APIError {
            switch apiError {
            case .offline: return L10n.text("You need an internet connection to do this. Check the connection and try again.")
            case .unauthorized: return L10n.text("Your session has ended. Sign in again.")
            case .http(403): return L10n.text("You need stock edit rights to change the stock.")
            default: return apiError.localizedDescription
            }
        }
        if error is DecodingError {
            return L10n.text("Aiku sent something the app could not read.")
        }
        return error.localizedDescription
    }

    static func quantityText(_ value: Double?, label: String?) -> String {
        if let label = label?.trimmingCharacters(in: .whitespacesAndNewlines), !label.isEmpty {
            return FractionGlyphs.apply(label)
        }
        guard let value else { return "0" }
        return value.formatted(.number.precision(.fractionLength(0...3)).locale(Locale(identifier: "en_GB")))
    }

    static func wholeQuantity(_ value: Double) -> Int {
        Int(value.rounded(.towardZero))
    }

    static func date(_ iso: String?) -> Date? {
        guard let iso, !iso.isEmpty else { return nil }
        return ServerInstant.date(iso)
    }

    static func dayText(_ iso: String?, timeZone: TimeZone = .current) -> String? {
        date(iso).map { $0.formatted(Date.FormatStyle(timeZone: timeZone).day(.twoDigits).month(.abbreviated).locale(L10n.formatLocale)) }
    }

    static func momentText(_ iso: String?, timeZone: TimeZone = .current) -> String? {
        date(iso).map {
            $0.formatted(Date.FormatStyle(timeZone: timeZone).day(.defaultDigits).month(.abbreviated).hour(.twoDigits(amPM: .omitted)).minute(.twoDigits).locale(L10n.formatLocale))
        }
    }

    static func dashboard(_ remote: MobileInventoryDashboard) -> InventoryDashboardSummary {
        InventoryDashboardSummary(
            currentSkos: remote.numberCurrentOrgStocks,
            abnormalities: remote.numberAbnormalities,
            replenishmentsWholesale: remote.replenishmentsWholesale,
            replenishmentsDropshipping: remote.replenishmentsDropshipping,
            lowStockAudits: remote.lowStockAudits,
            belowMinimum: remote.belowMinimumStock,
            withMinimum: remote.numberWithMinimumStock,
            negativeStocks: remote.negativeStocks,
            wrongWeights: remote.wrongWeights,
            withoutProduct: remote.withoutProducts,
            stockValueLabel: InventoryMoney.label(remote.stockValue, currencyCode: remote.currencyCode),
            utilisationPercent: remote.utilisation.map { Int(($0 * 100).rounded()) },
            usedLocations: max(0, remote.numberLocations - remote.numberEmptyLocations),
            totalLocations: remote.numberLocations
        )
    }

    @MainActor
    static func listItem(_ row: MobileOrgStockRow, scope: InventorySkoScope) -> InventorySkoListItem {
        let isAbnormalities = scope == .abnormalities
        let name = row.name?.trimmingCharacters(in: .whitespacesAndNewlines)
        let location = isAbnormalities ? nil : listLocation(row)
        let detail: String?
        if isAbnormalities {
            detail = dayText(row.lastSeenAt).map { L10n.format("Last seen %@", $0) }
        } else if location != nil {
            detail = nil
        } else {
            detail = L10n.format("%lld locations", row.numberLocations ?? 0)
        }
        return InventorySkoListItem(
            skoID: row.id,
            reference: row.code,
            subtitle: [name?.isEmpty == false ? name : nil, detail].compactMap { $0 }.joined(separator: " · "),
            chip: InventorySkoState.listChip(remote: row.state, label: row.stateLabel),
            quantityText: isAbnormalities ? nil : quantityText(row.quantityAvailable?.value, label: row.quantityAvailableLabel),
            location: location,
            imageURL: nonEmpty(row.imageUrl)
        )
    }

    static func listLocation(_ row: MobileOrgStockRow) -> InventorySkoListLocation? {
        guard let place = row.location, let linkID = row.locationOrgStockId else { return nil }
        let quantity = row.locationQuantity?.value
        let label = row.locationQuantityLabel.map { $0.hasPrefix("-") ? String($0.dropFirst()) : $0 }
        return InventorySkoListLocation(
            locationOrgStockID: linkID,
            code: place.code,
            quantityText: quantity.map { value in
                let magnitude = label.map { FractionGlyphs.apply($0) } ?? plainQuantityText(abs(value))
                return value < 0 ? "−\(magnitude)" : magnitude
            },
            isNegative: (quantity ?? 0) < 0
        )
    }

    static func plainQuantityText(_ value: Double) -> String {
        value.formatted(.number.grouping(.never).precision(.fractionLength(0...2)).locale(Locale(identifier: "en_GB")))
    }

    @MainActor
    static func levels(_ link: MobileOrgStockDetail.Link) -> String? {
        let minimum = link.minStock?.value.map { quantityText($0, label: nil) }
        let maximum = link.maxStock?.value.map { quantityText($0, label: nil) }
        let replenish = link.replenishmentStock?.value.map { quantityText($0, label: nil) }
        return InventorySkoLocation.levels(minimum: minimum, maximum: maximum, replenish: replenish)
    }

    @MainActor
    static func location(_ link: MobileOrgStockDetail.Link) -> InventorySkoLocation {
        let type = InventoryLocationType(rawValue: link.type ?? "") ?? .storing
        let channel: InventoryChannel? = link.isDefaultWholesale ? .wholesale : link.isDefaultDropshipping ? .dropshipping : nil
        return InventorySkoLocation(
            code: link.location.code,
            type: type,
            channel: type == .picking ? channel : nil,
            quantity: link.quantity.value,
            minimum: link.minStock?.value.map(wholeQuantity),
            maximum: link.maxStock?.value.map(wholeQuantity),
            replenish: link.replenishmentStock?.value.map(wholeQuantity),
            lastAudited: ListDates.recordDate(link.auditedAt),
            link: InventoryLocationLink(
                linkID: link.locationOrgStockId,
                locationID: link.location.id,
                exactQuantity: link.quantity.value,
                quantityLabel: quantityText(link.quantity.value, label: link.quantityLabel),
                isDefaultWholesale: link.isDefaultWholesale,
                isDefaultDropshipping: link.isDefaultDropshipping,
                levels: levels(link),
                version: link.version
            )
        )
    }

    @MainActor
    static func sko(_ remote: MobileOrgStockDetail, canEditStocks fallback: Bool) -> InventorySko {
        let state = InventorySkoState(rawValue: remote.state) ?? .active
        let familyTitle = remote.family.map { family in
            [family.code, family.name].compactMap { $0?.trimmingCharacters(in: .whitespacesAndNewlines) }.filter { !$0.isEmpty }.joined(separator: " · ")
        }
        let stock = remote.quantityInLocations?.value ?? 0
        return InventorySko(
            reference: remote.code,
            name: remote.name ?? remote.code,
            familyCode: remote.family?.code,
            state: state,
            supplierCode: nil,
            unitsPerSko: remote.packedIn?.value.map(wholeQuantity) ?? 0,
            barcode: nonEmpty(remote.barcode),
            unitBarcode: nonEmpty(remote.unitBarcode),
            pickerNote: nonEmpty(remote.noteToPickers),
            reserved: wholeQuantity(remote.quantityReserved?.value ?? 0),
            toBePicked: wholeQuantity(remote.quantityToBePicked?.value ?? 0),
            coverDays: remote.cover?.days,
            isOnDemand: remote.isOnDemand ?? false,
            unitValue: 0,
            criticalAt: 0,
            lowAt: 0,
            excessAt: 0,
            abnormalityNote: nil,
            locations: remote.locations.map { location($0) },
            packerNote: nonEmpty(remote.noteToPackers),
            live: InventorySkoLiveFacts(
                id: remote.id,
                stateLabel: nonEmpty(remote.stateLabel) ?? L10n.text(state.title),
                familyTitle: familyTitle?.isEmpty == false ? familyTitle : nil,
                stockLabel: quantityText(stock, label: remote.quantityInLocationsLabel),
                stockIsNegative: stock < 0,
                reservedLabel: quantityText(remote.quantityReserved?.value, label: remote.quantityReservedLabel),
                toBePickedLabel: quantityText(remote.quantityToBePicked?.value, label: remote.quantityToBePickedLabel),
                canEditStocks: remote.can?.editStocks ?? fallback,
                stockQuantity: stock,
                packedIn: remote.packedIn?.value,
                imageURL: nonEmpty(remote.imageUrl)
            )
        )
    }

    @MainActor
    static func movement(_ remote: MobileOrgStockMovement, skoCode: String) -> InventoryMovementDisplay {
        let quantity = remote.quantity?.value ?? 0
        let tone: Tone = switch remote.flow {
        case "in": .success
        case "audit": quantity < 0 ? .warn : .success
        default: .neutral
        }
        let type = nonEmpty(remote.typeLabel) ?? remote.type
        let running = remote.runningQuantityOrgStock?.value.map { L10n.format("running %@", quantityText($0, label: remote.runningQuantityOrgStockLabel)) }
        let parts: [String?] = [
            nonEmpty(remote.reasonLabel),
            nonEmpty(remote.parentReference),
            nonEmpty(remote.note),
            nonEmpty(remote.user?.name),
            momentText(remote.date),
            running,
        ]
        return InventoryMovementDisplay(
            id: "\(remote.id)",
            title: remote.location?.code ?? skoCode,
            subtitle: parts.compactMap { $0 }.joined(separator: " · "),
            chip: Chip("\(type) \(signedQuantity(quantity, label: remote.quantityLabel))", tone)
        )
    }

    static func signedQuantity(_ value: Double, label: String?) -> String {
        let magnitude = quantityText(abs(value), label: label?.replacingOccurrences(of: "-", with: ""))
        return value > 0 ? "+\(magnitude)" : value < 0 ? "−\(magnitude)" : "0"
    }

    static func auditCounts(
        for sko: InventorySko,
        counted: [String: Double],
        reasons: [String: String],
        note: String = "",
        seen: [String: InventoryLocationLink] = [:]
    ) -> [MobileOrgStockAuditCount] {
        let sharedNote = nonEmpty(note)
        return sko.locations.compactMap { location in
            guard let link = seen[location.code] ?? location.link, let count = counted[location.code] else { return nil }
            return MobileOrgStockAuditCount(
                locationOrgStockId: link.linkID,
                quantity: count,
                reason: count == link.exactQuantity ? nil : reasons[location.code],
                note: sharedNote,
                seenQuantity: link.exactQuantity
            )
        }
    }

    static func reasonChoices(_ reasons: MobileStockMovementReasons, change: Double) -> [InventoryReasonChoice] {
        let options = change < 0 ? reasons.decrease : change > 0 ? reasons.increase : []
        return options.map { InventoryReasonChoice(id: $0.value, title: $0.label) }
    }

    @MainActor
    static func locationOption(_ location: MobileLocation) -> InventoryLocationOption {
        let area = location.area.flatMap { area in
            [area.name, area.code].compactMap { $0?.trimmingCharacters(in: .whitespacesAndNewlines) }.first { !$0.isEmpty }
        }
        let slots = location.numberOrgStockSlots
        let status: String? = location.status == "operational" ? nil : location.status.replacingOccurrences(of: "_", with: " ").capitalized
        let contents = slots == 0 ? L10n.text("empty") : L10n.format("%lld SKOs", slots)
        let parts: [String?] = [area.map { L10n.format("Area %@", $0) }, contents, status]
        return InventoryLocationOption(code: location.code, detail: parts.compactMap { $0 }.joined(separator: " · "), locationID: location.id)
    }

    static func nonEmpty(_ text: String?) -> String? {
        guard let trimmed = text?.trimmingCharacters(in: .whitespacesAndNewlines), !trimmed.isEmpty else { return nil }
        return trimmed
    }

    static func resolveID(reference: String, warehouseID: Int, service: InventoryService) async throws -> Int? {
        let query = MobileOrgStocksQuery(bucket: InventorySkoScope.all.bucket, search: reference, perPage: 20)
        let page = try await service.orgStocks(warehouseID, query)
        return page.data.first { $0.code.caseInsensitiveCompare(reference.trimmingCharacters(in: .whitespacesAndNewlines)) == .orderedSame }?.id
    }
}

@MainActor
@Observable
final class InventoryDashboardFeed {
    static let shared = InventoryDashboardFeed()

    private(set) var summary: InventoryDashboardSummary?
    private(set) var isLoading = false
    private(set) var loadError: LoadProblem?
    private(set) var loadedWarehouseID: Int?
    @ObservationIgnored private let service: InventoryService

    init(service: InventoryService = .live(.shared)) {
        self.service = service
    }

    func load(warehouseID: Int) async {
        if loadedWarehouseID != warehouseID {
            summary = nil
        }
        isLoading = true
        defer { isLoading = false }
        do {
            summary = InventoryLive.dashboard(try await service.dashboard(warehouseID))
            loadedWarehouseID = warehouseID
            loadError = nil
        } catch where error.isCancellation {
            return
        } catch {
            loadError = LoadProblem(error, InventoryLive.message(for: error))
        }
    }
}

struct InventorySkoListRequest: Hashable, Sendable {
    var warehouseID: Int
    var scope: InventorySkoScope
    var search: String
    var filter: InventoryLiveSkoFilter

    func query(page: Int, perPage: Int) -> MobileOrgStocksQuery {
        filter.query(scope: scope, search: search, page: page, perPage: perPage)
    }
}

struct InventoryFamilyOption: Identifiable, Hashable, Sendable {
    let id: Int
    let code: String
    let name: String

    var title: String { name.isEmpty || name == code ? code : "\(code) · \(name)" }
}

enum InventorySkoScanOutcome: Equatable, Sendable {
    case open(id: Int)
    case noMatch(code: String)
    case failed(code: String, message: String)
}

enum InventoryScannedLocation: Equatable, Sendable {
    case found(InventoryLocationOption)
    case notALocation(code: String)
    case failed(message: String)
}

@MainActor
@Observable
final class InventorySkoListFeed {
    static let pageSize = 50
    static let maxFamilyPages = 10

    var filter = InventoryLiveSkoFilter()
    private(set) var items: [InventorySkoListItem] = []
    private(set) var counts: MobileOrgStocksPage.Counts?
    private(set) var total: Int?
    private(set) var currentPage = 0
    private(set) var lastPage = 0
    private(set) var isLoading = false
    private(set) var isLoadingMore = false
    private(set) var loadError: LoadProblem?
    private(set) var loadedRequest: InventorySkoListRequest?
    private(set) var familyOptions: [InventoryFamilyOption]?
    private(set) var filterOptions: MobileOrgStocksPage.FilterOptions?
    private(set) var lookingUpCode: String?
    @ObservationIgnored private let service: InventoryService

    init(service: InventoryService = .live(.shared)) {
        self.service = service
    }

    var hasMorePages: Bool {
        currentPage > 0 && currentPage < lastPage
    }

    func reload(_ request: InventorySkoListRequest) async {
        isLoading = true
        defer { isLoading = false }
        do {
            let page = try await service.orgStocks(request.warehouseID, request.query(page: 1, perPage: Self.pageSize))
            items = page.data.map { InventoryLive.listItem($0, scope: request.scope) }
            apply(page)
            loadedRequest = request
            loadError = nil
        } catch where error.isCancellation {
            return
        } catch {
            loadError = LoadProblem(error, InventoryLive.message(for: error))
        }
    }

    func loadNextPage() async {
        guard hasMorePages, !isLoading, !isLoadingMore, let request = loadedRequest else { return }
        isLoadingMore = true
        defer { isLoadingMore = false }
        do {
            let page = try await service.orgStocks(request.warehouseID, request.query(page: currentPage + 1, perPage: Self.pageSize))
            guard loadedRequest == request else { return }
            let known = Set(items.map(\.id))
            items += page.data.map { InventoryLive.listItem($0, scope: request.scope) }.filter { !known.contains($0.id) }
            apply(page)
        } catch where error.isCancellation {
            return
        } catch {
            loadError = LoadProblem(error, InventoryLive.message(for: error))
        }
    }

    func total(for request: InventorySkoListRequest) async -> Int? {
        if request == loadedRequest, let total {
            return total
        }
        return try? await service.orgStocks(request.warehouseID, request.query(page: 1, perPage: 1)).meta.total
    }

    func loadFamilyOptions(warehouseID: Int) async {
        guard familyOptions == nil else { return }
        var options: [InventoryFamilyOption] = []
        var page = 1
        var lastPage = 1
        while page <= lastPage, page <= Self.maxFamilyPages {
            guard let result = try? await service.families(warehouseID, page) else { return }
            options += result.data.compactMap { family in
                family.id.map { InventoryFamilyOption(id: $0, code: family.code, name: family.name ?? family.code) }
            }
            lastPage = result.meta.lastPage
            page += 1
        }
        familyOptions = options
    }

    func skoID(scanned code: String, warehouseID: Int) async -> Int? {
        let trimmed = code.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !trimmed.isEmpty, let result = try? await service.scan(warehouseID, trimmed) else { return nil }
        return result.scanType == .sko ? result.sko?.id : nil
    }

    func lookUpScan(_ code: String, warehouseID: Int) async -> InventorySkoScanOutcome? {
        let scanned = code.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !scanned.isEmpty, lookingUpCode == nil else { return nil }
        lookingUpCode = scanned
        defer { lookingUpCode = nil }
        do {
            let result = try await service.scan(warehouseID, scanned)
            guard result.scanType == .sko, let sko = result.sko else { return .noMatch(code: scanned) }
            return .open(id: sko.id)
        } catch APIError.http(404) {
            return .noMatch(code: scanned)
        } catch {
            return .failed(code: scanned, message: GoodsInText.scanProblem(code: scanned, error: error))
        }
    }

    private func apply(_ page: MobileOrgStocksPage) {
        total = page.meta.total
        currentPage = page.meta.currentPage
        lastPage = page.meta.lastPage
        if let pageCounts = page.counts {
            counts = pageCounts
        }
        if let options = page.filters {
            filterOptions = options
        }
    }
}

@MainActor
@Observable
final class InventorySkoFeed {
    enum Target: Hashable, Sendable {
        case id(Int)
        case reference(String)
    }

    let warehouseID: Int
    let target: Target
    let canEditStocksFallback: Bool
    private(set) var orgStockID: Int?
    private(set) var detail: MobileOrgStockDetail?
    private(set) var copyAt: Date?
    private(set) var isLoading = false
    private(set) var isNotFound = false
    private(set) var loadError: LoadProblem?
    private(set) var reasons: MobileStockMovementReasons?
    private(set) var reasonsError: String?
    private(set) var recentMovements: [InventoryMovementDisplay]?
    private(set) var reloadsAfterRefusal = 0
    @ObservationIgnored private let service: InventoryService
    @ObservationIgnored private let reasonsMemory: StockMovementReasonsMemory
    @ObservationIgnored private var isFollowingOfflineWork = false

    init(
        warehouseID: Int,
        target: Target,
        canEditStocks: Bool,
        service: InventoryService = .live(.shared),
        reasonsMemory: StockMovementReasonsMemory = .shared
    ) {
        self.warehouseID = warehouseID
        self.target = target
        self.canEditStocksFallback = canEditStocks
        self.service = service
        self.reasonsMemory = reasonsMemory
        if case .id(let id) = target {
            orgStockID = id
        }
    }

    var offlineQueue: OfflineRecordQueue? {
        orgStockID.map { OfflineRecordQueue(warehouseID: warehouseID, record: .orgStock($0)) }
    }

    var shownDetail: MobileOrgStockDetail? {
        detail.map { StockOfflineOverlay.apply(offlineQueue?.unsent ?? [], to: $0) }
    }

    var sko: InventorySko? {
        shownDetail.map { InventoryLive.sko($0, canEditStocks: canEditStocksFallback) }
    }

    var title: String {
        if let sko { return sko.reference }
        if case .reference(let reference) = target { return reference }
        return "SKO"
    }

    func load() async {
        isLoading = true
        defer { isLoading = false }
        do {
            guard let id = try await resolvedID() else {
                isNotFound = true
                return
            }
            apply(try await service.orgStock(warehouseID, id))
            copyAt = nil
            loadError = nil
            await loadRecentMovements(id: id)
        } catch where error.isCancellation {
            return
        } catch APIError.http(statusCode: 404) {
            isNotFound = true
        } catch APIError.offline {
            guard let copy = offlineQueue?.copy(MobileOrgStockDetail.self) else {
                loadError = LoadProblem(APIError.offline, InventoryLive.message(for: APIError.offline))
                return
            }
            apply(copy.value)
            copyAt = copy.downloadedAt
            loadError = nil
        } catch {
            loadError = LoadProblem(error, InventoryLive.message(for: error))
        }
    }

    private func loadRecentMovements(id: Int) async {
        guard let page = try? await service.recentMovements(warehouseID, id) else { return }
        let code = detail?.code ?? title
        recentMovements = page.data.prefix(InventoryService.recentMovementsCount).map { InventoryLive.movement($0, skoCode: code) }
    }

    func loadReasons() async {
        guard reasons == nil else { return }
        if let remembered = reasonsMemory.reasons {
            reasons = remembered
            reasonsError = nil
            return
        }
        reasonsError = nil
        do {
            let loaded = try await service.reasons()
            reasonsMemory.reasons = loaded
            reasons = loaded
            reasonsError = nil
        } catch where error.isCancellation {
            return
        } catch {
            reasonsError = InventoryLive.message(for: error)
        }
    }

    func reasonChoices(change: Double) -> [InventoryReasonChoice] {
        reasons.map { InventoryLive.reasonChoices($0, change: change) } ?? []
    }

    func audit(counted: [String: Double], reasons chosen: [String: String], note: String = "", seen: [String: InventoryLocationLink] = [:], isWarningConfirmed: Bool = false) async throws -> String {
        let (sko, id) = try current()
        let counts = InventoryLive.auditCounts(for: sko, counted: counted, reasons: chosen, note: note, seen: seen)
        guard !counts.isEmpty else { throw InventoryStockError.nothingSelected }
        let requestID = GoodsInText.newRequestID()
        return try await write(.auditOrgStock, payload: offlineAudit(counts, of: sko, seen: seen, requestID: requestID)) {
            try await service.audit(warehouseID, id, counts, requestID, isWarningConfirmed)
        } fallback: { "Audit saved" }
    }

    func offlineAudit(_ counts: [MobileOrgStockAuditCount], of sko: InventorySko, seen: [String: InventoryLocationLink], requestID: String) -> OfflinePayload? {
        guard let orgStockID else { return nil }
        let links = sko.locations.compactMap { seen[$0.code] ?? $0.link }
        let versions = Dictionary(links.compactMap { link in link.version.map { (link.linkID, $0) } }, uniquingKeysWith: { first, _ in first })
        return StockOfflinePayloads.auditOrgStock(orgStockID: orgStockID, counts: counts, versions: versions, clientRequestID: requestID)
    }

    func move(from source: String, targets: [InventoryMoveTarget]) async throws -> String {
        let (sko, _) = try current()
        guard !targets.isEmpty else { throw InventoryStockError.nothingSelected }
        guard targets.allSatisfy({ $0.code != source }) else { throw InventoryStockError.sameLocation }
        guard targets.allSatisfy({ $0.quantity > 0 }) else { throw InventoryStockError.quantityMustBePositive }
        let from = try link(source, in: sko)
        let moves = try targets.map { try StockOfflineMove(linkID: link($0.code, in: sko).linkID, quantity: $0.quantity) }
        let remoteTargets = moves.map { MobileOrgStockMoveTarget(locationOrgStockId: $0.linkID, quantity: $0.quantity) }
        let requestID = GoodsInText.newRequestID()
        let payload = StockOfflinePayloads.moveToRows(sourceLinkID: from.linkID, moves: moves, clientRequestID: requestID)
        return try await write(.moveStock, payload: payload) {
            try await service.move(from.linkID, remoteTargets, requestID)
        } fallback: { "Stock moved" }
    }

    func consume(location code: String, quantity: Double, note: String) async throws -> String {
        let (sko, _) = try current()
        guard quantity > 0 else { throw InventoryStockError.quantityMustBePositive }
        let link = try link(code, in: sko)
        let body = MobileOrgStockConsumeBody(quantity: quantity, note: InventoryLive.nonEmpty(note))
        try await waitForOfflineWork()
        return try finish(await service.consume(link.linkID, body), fallback: "Consumption recorded")
    }

    func addLocation(_ option: InventoryLocationOption, type: InventoryLocationType) async throws -> String {
        let (sko, id) = try current()
        guard let locationID = option.locationID else { throw InventoryStockError.nothingSelected }
        guard !sko.locations.contains(where: { $0.link?.locationID == locationID }) else {
            throw InventoryStockError.locationAlreadyAssigned(option.code)
        }
        let body = MobileOrgStockAddLocationBody(locationId: locationID, type: type.rawValue)
        try await waitForOfflineWork()
        return try finish(await service.addLocation(warehouseID, id, body), fallback: "Location added")
    }

    func removeLocations(_ codes: Set<String>) async throws -> String {
        let (sko, id) = try current()
        guard !codes.isEmpty else { throw InventoryStockError.nothingSelected }
        let linkIDs = try codes.sorted().map { try link($0, in: sko).linkID }
        let removed = L10n.format("%lld locations removed", codes.count)
        try await waitForOfflineWork()
        return try finish(await service.removeLocations(warehouseID, id, linkIDs), fallback: removed)
    }

    private func write(
        _ operation: OfflineOperation,
        payload: OfflinePayload?,
        online: () async throws -> MobileOrgStockWriteResult,
        fallback: () -> String
    ) async throws -> String {
        guard let queue = offlineQueue else { throw InventoryStockError.nothingSelected }
        if let payload {
            if queue.shouldQueue, queue.enqueue(operation, payload: payload) != nil {
                return OfflineRecordText.queued
            }
        } else {
            try await waitForOfflineWork()
        }
        do {
            return try finish(await online(), fallback: fallback())
        } catch APIError.offline {
            if let payload, queue.enqueue(operation, payload: payload, mayBeSaved: true) != nil {
                return OfflineRecordText.queued
            }
            throw APIError.offline
        } catch {
            if !error.isCancellation, (error as? APIError)?.countWarning == nil {
                await reloadAfterRefusal()
            }
            throw error
        }
    }

    private func reloadAfterRefusal() async {
        guard let orgStockID, let fresh = try? await service.orgStock(warehouseID, orgStockID) else { return }
        apply(fresh)
        copyAt = nil
        reloadsAfterRefusal += 1
    }

    private func waitForOfflineWork() async throws {
        if let reason = await offlineQueue?.blockingReason() {
            throw InventoryStockError.waitingForOfflineWork(reason)
        }
    }

    func locationOptions(search: String) async throws -> [InventoryLocationOption] {
        let query = search.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !query.isEmpty else { return [] }
        let taken = Set(sko?.locations.compactMap { $0.link?.locationID } ?? [])
        return try await service.findLocations(warehouseID, query)
            .filter { $0.allowStocks && !taken.contains($0.id) }
            .map { InventoryLive.locationOption($0) }
    }

    func scannedLocationOption(_ code: String) async -> InventoryScannedLocation {
        let scanned = code.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !scanned.isEmpty else { return .notALocation(code: scanned) }
        do {
            let result = try await service.scan(warehouseID, scanned)
            guard result.scanType == .location, let found = result.location else { return .notALocation(code: scanned) }
            if sko?.locations.contains(where: { $0.link?.locationID == found.id }) == true {
                return .failed(message: InventoryStockError.locationAlreadyAssigned(found.code).message)
            }
            let options = (try? await locationOptions(search: found.code)) ?? []
            let area = found.warehouseArea.flatMap { $0.name ?? $0.code }.map { L10n.format("Area %@", $0) } ?? ""
            return .found(options.first { $0.locationID == found.id } ?? InventoryLocationOption(code: found.code, detail: area, locationID: found.id))
        } catch APIError.http(404) {
            return .notALocation(code: scanned)
        } catch {
            return .failed(message: GoodsInText.scanProblem(code: scanned, error: error))
        }
    }

    private func resolvedID() async throws -> Int? {
        if let orgStockID { return orgStockID }
        guard case .reference(let reference) = target else { return nil }
        let id = try await InventoryLive.resolveID(reference: reference, warehouseID: warehouseID, service: service)
        orgStockID = id
        return id
    }

    private func current() throws -> (InventorySko, Int) {
        guard let sko, let orgStockID else { throw InventoryStockError.nothingSelected }
        return (sko, orgStockID)
    }

    private func link(_ code: String, in sko: InventorySko) throws -> InventoryLocationLink {
        guard let link = sko.location(code)?.link else { throw InventoryStockError.unknownLocation(code) }
        return link
    }

    private func apply(_ remote: MobileOrgStockDetail) {
        if orgStockID != remote.id || !isFollowingOfflineWork {
            isFollowingOfflineWork = true
            OfflineRecordFollowers.shared.follow(.orgStock(remote.id), by: self) { feed in
                Task { await feed.load() }
            }
        }
        orgStockID = remote.id
        detail = remote
        isNotFound = false
    }

    private func finish(_ result: MobileOrgStockWriteResult, fallback: String) -> String {
        apply(result.data)
        copyAt = nil
        return InventoryLive.nonEmpty(result.result?.message) ?? fallback
    }
}

@MainActor
@Observable
final class InventoryMovementsFeed {
    let warehouseID: Int
    let target: InventorySkoFeed.Target
    private(set) var orgStockID: Int?
    private(set) var skoCode: String
    private(set) var items: [InventoryMovementDisplay] = []
    private(set) var total: Int?
    private(set) var currentPage = 0
    private(set) var lastPage = 0
    private(set) var isLoading = false
    private(set) var isLoadingMore = false
    private(set) var isNotFound = false
    private(set) var loadError: LoadProblem?
    private(set) var loadedFilter: InventoryHistoryFilter?
    @ObservationIgnored private let service: InventoryService

    init(warehouseID: Int, target: InventorySkoFeed.Target, skoCode: String, service: InventoryService = .live(.shared)) {
        self.warehouseID = warehouseID
        self.target = target
        self.skoCode = skoCode
        self.service = service
        if case .id(let id) = target {
            orgStockID = id
        }
    }

    var hasMorePages: Bool {
        currentPage > 0 && currentPage < lastPage
    }

    func reload(_ filter: InventoryHistoryFilter) async {
        isLoading = true
        defer { isLoading = false }
        do {
            guard let id = try await resolvedID() else {
                isNotFound = true
                return
            }
            let page = try await service.movements(warehouseID, id, filter.flow, 1)
            items = page.data.map { InventoryLive.movement($0, skoCode: skoCode) }
            apply(page.meta)
            loadedFilter = filter
            loadError = nil
        } catch where error.isCancellation {
            return
        } catch APIError.http(statusCode: 404) {
            isNotFound = true
        } catch {
            loadError = LoadProblem(error, InventoryLive.message(for: error))
        }
    }

    func loadNextPage() async {
        guard hasMorePages, !isLoading, !isLoadingMore, let filter = loadedFilter, let id = orgStockID else { return }
        isLoadingMore = true
        defer { isLoadingMore = false }
        do {
            let page = try await service.movements(warehouseID, id, filter.flow, currentPage + 1)
            guard loadedFilter == filter else { return }
            let known = Set(items.map(\.id))
            items += page.data.map { InventoryLive.movement($0, skoCode: skoCode) }.filter { !known.contains($0.id) }
            apply(page.meta)
        } catch where error.isCancellation {
            return
        } catch {
            loadError = LoadProblem(error, InventoryLive.message(for: error))
        }
    }

    private func resolvedID() async throws -> Int? {
        if let orgStockID { return orgStockID }
        guard case .reference(let reference) = target else { return nil }
        let id = try await InventoryLive.resolveID(reference: reference, warehouseID: warehouseID, service: service)
        orgStockID = id
        return id
    }

    private func apply(_ meta: MobileLocationsPage.Meta) {
        total = meta.total
        currentPage = meta.currentPage
        lastPage = meta.lastPage
    }
}

@MainActor
final class StockMovementReasonsMemory {
    static let shared = StockMovementReasonsMemory()
    var reasons: MobileStockMovementReasons?
}
