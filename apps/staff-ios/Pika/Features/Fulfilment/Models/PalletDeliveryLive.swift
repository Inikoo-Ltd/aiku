import Foundation
import Observation

enum PalletDeliveryFilter: String, CaseIterable, Hashable, Sendable {
    case active
    case confirmed
    case received
    case bookingIn = "booking_in"
    case bookedIn = "booked_in"
    case notReceived = "not_received"

    var title: String {
        switch self {
        case .active: "Active"
        case .confirmed: "Confirmed"
        case .received: "Received"
        case .bookingIn: "Booking in"
        case .bookedIn: "Booked in"
        case .notReceived: "Not received"
        }
    }

    func count(in counts: MobilePalletDeliveriesPage.Counts?) -> Int? {
        guard let counts else { return nil }
        switch self {
        case .active: return counts.active
        case .confirmed: return counts.confirmed
        case .received: return counts.received
        case .bookingIn: return counts.bookingIn
        case .bookedIn: return counts.bookedIn
        case .notReceived: return counts.notReceived
        }
    }
}

enum PalletDeliverySort: String, CaseIterable, Hashable, Sendable {
    case reference
    case bookedIn = "-booked_in_at"

    static let options: [ListSortOption<PalletDeliverySort>] = [
        ListSortOption(sort: nil, label: "Expected"),
        ListSortOption(sort: .reference, label: "Reference"),
        ListSortOption(sort: .bookedIn, label: "Booked in")
    ]

    static let dateLabel = "Booked in"
}

enum PalletDeliveriesOffline {
    private static let activeStates: Set<String> = ["confirmed", "received", "booking_in"]

    static func rows(
        _ rows: [MobilePalletDeliveryRow],
        state: PalletDeliveryFilter,
        search: String,
        dates: ListDateRange,
        sort: PalletDeliverySort?,
        in timeZone: TimeZone = OrganisationTimeZone.current
    ) -> [MobilePalletDeliveryRow] {
        let kept = rows.filter { row in
            isIn(row, state)
                && SavedListFilter.matches(search, row.reference, row.customerReference, row.customer?.name)
                && SavedListFilter.within(row.bookedInAt, range: dates, in: timeZone)
        }
        switch sort {
        case nil:
            return ascendingThenNewest(kept, key: { SavedListFilter.day($0.estimatedDeliveryDate, in: timeZone) })
        case .reference?:
            return ascendingThenNewest(kept, key: { PalletDeliveryText.sortKey($0.reference) })
        case .bookedIn?:
            return SavedListFilter.sorted(kept, descending: true, id: \.id, key: { bookedIn($0) })
        }
    }

    private static func isIn(_ row: MobilePalletDeliveryRow, _ state: PalletDeliveryFilter) -> Bool {
        state == .active ? activeStates.contains(row.state) : row.state == state.rawValue
    }

    private static func bookedIn(_ row: MobilePalletDeliveryRow) -> Date? {
        guard let bookedInAt = row.bookedInAt else { return nil }
        return ListDates.instant(bookedInAt)
    }

    private static func ascendingThenNewest<Key: Comparable>(_ rows: [MobilePalletDeliveryRow], key: (MobilePalletDeliveryRow) -> Key?) -> [MobilePalletDeliveryRow] {
        rows.sorted { lhs, rhs in
            switch (key(lhs), key(rhs)) {
            case let (left?, right?) where left != right:
                return left < right
            case (.some, nil):
                return true
            case (nil, .some):
                return false
            default:
                return lhs.id > rhs.id
            }
        }
    }
}

enum PalletDeliveryText {
    static func deliveryTone(_ state: String) -> Tone {
        switch state {
        case "received": .info
        case "booking_in": .info
        case "booked_in": .success
        case "not_received": .danger
        default: .neutral
        }
    }

    static func palletTone(_ pallet: MobileDeliveryPallet) -> Tone {
        if pallet.status == "incident" { return pallet.incident?.state == "other_incident" ? .warn : .danger }
        switch pallet.state {
        case "not_received": return .danger
        case "storing", "booked_in": return .success
        case "received", "booking_in": return .info
        default: return pallet.status == "returning" ? .info : .neutral
        }
    }

    static func palletChip(_ pallet: MobileDeliveryPallet) -> String? {
        [pallet.incident?.stateLabel, pallet.stateLabel, pallet.statusLabel]
            .compactMap { $0?.trimmingCharacters(in: .whitespacesAndNewlines) }
            .first { !$0.isEmpty }
    }

    static func quoted(_ reference: String?) -> String? {
        guard let reference = reference?.trimmingCharacters(in: .whitespacesAndNewlines), !reference.isEmpty else { return nil }
        return "“\(reference)”"
    }

    static func typeText(_ pallet: MobileDeliveryPallet) -> String? {
        if let label = pallet.typeLabel, !label.isEmpty { return label }
        return pallet.type?.capitalized
    }

    @MainActor
    static func locationText(_ pallet: MobileDeliveryPallet) -> String {
        pallet.location?.code ?? L10n.text("no location yet")
    }

    @MainActor
    static func palletSubtitle(_ pallet: MobileDeliveryPallet) -> String {
        let items = pallet.numberStoredItems ?? pallet.storedItems?.count ?? 0
        return joined([
            typeText(pallet),
            quoted(pallet.customerReference),
            locationText(pallet),
            items > 0 ? L10n.format("%lld stored items", items) : nil
        ])
    }

    @MainActor
    static func countsText(_ counts: MobilePalletDeliveryCounts) -> String? {
        let parts = [
            counts.pallets > 0 ? L10n.format("%lld pallets", counts.pallets) : nil,
            counts.boxes > 0 ? L10n.format("%lld boxes", counts.boxes) : nil,
            counts.oversizes > 0 ? L10n.format("%lld oversize", counts.oversizes) : nil
        ].compactMap { $0 }
        return parts.isEmpty ? nil : parts.joined(separator: ", ")
    }

    @MainActor
    static func bookInProgress(booked: Int, of total: Int) -> String {
        L10n.format("%lld of %lld booked in", booked, total)
    }

    static func day(_ iso: String?) -> String? {
        guard let iso, !iso.isEmpty else { return nil }
        if let date = InventoryLive.date(iso) { return GoodsInDates.dayMonth(date) }
        let formatter = DateFormatter()
        formatter.locale = Locale(identifier: "en_US_POSIX")
        formatter.dateFormat = "yyyy-MM-dd"
        return formatter.date(from: iso).map(GoodsInDates.dayMonth)
    }

    static func rowMoment(_ row: MobilePalletDeliveryRow, in timeZone: TimeZone = OrganisationTimeZone.current) -> (date: String?, caption: String?) {
        let moment: (value: String?, caption: String)
        switch row.state {
        case "confirmed": moment = (row.estimatedDeliveryDate, RecordDateCaption.expected)
        case "booked_in": moment = (row.bookedInAt, RecordDateCaption.bookedIn)
        default: moment = (row.receivedAt, RecordDateCaption.received)
        }
        guard let date = ListDates.recordDate(moment.value, in: timeZone) else { return (nil, nil) }
        return (date, RecordDateCaption.unlessRepeating(moment.caption, status: row.stateLabel))
    }

    static func rowChip(_ row: MobilePalletDeliveryRow) -> Chip {
        Chip(row.stateLabel?.nilIfEmpty ?? row.state, deliveryTone(row.state))
    }

    @MainActor
    static func rowDetails(_ row: MobilePalletDeliveryRow) -> [String] {
        let progress: String? = row.state == "booking_in"
            ? bookInProgress(booked: row.counts.bookedIn, of: max(row.counts.total - row.counts.notReceived, 0))
            : countsText(row.counts)
        return [quoted(row.customerReference), progress].compactMap { $0 }
    }

    static func sortKey(_ value: String?) -> String? {
        guard let trimmed = value?.trimmingCharacters(in: .whitespacesAndNewlines), !trimmed.isEmpty else { return nil }
        return trimmed.lowercased()
    }

    static func joined(_ parts: [String?]) -> String {
        parts.compactMap { $0?.trimmingCharacters(in: .whitespacesAndNewlines) }.filter { !$0.isEmpty }.joined(separator: " · ")
    }

    static func message(for error: Error) -> String {
        if let apiError = error as? APIError {
            switch apiError {
            case .offline: return "You need an internet connection to do this. Check the connection and try again."
            case .unauthorized: return "Your session has ended. Sign in again."
            case .http(403): return "You don’t have the right to do this in this warehouse."
            case .http(404): return GoodsInText.notFound
            default: return apiError.localizedDescription
            }
        }
        if error is DecodingError {
            return "Aiku sent something the app could not read."
        }
        return error.localizedDescription
    }
}

extension MobilePalletDeliveryWrite {
    var actionKey: String {
        switch self {
        case .receive: "receive"
        case .startBooking: "start_booking"
        case .finishBooking: "finish_booking"
        case .bookIn: "book_in"
        case .notReceived: "not_received"
        case .notReceivedRemaining: "not_received_remaining"
        case .undoNotReceived: "undo_not_received"
        }
    }
}

extension MobileDeliveryPallet {
    func action(_ key: String) -> MobileFulfilmentAction? {
        availableActions?.first { $0.key == key }
    }

    func can(_ key: String) -> Bool {
        guard let action = action(key) else { return false }
        return action.disabledReason == nil
    }

    var isWorkable: Bool { can("book_in") || can("not_received") }

    func isLabelled(_ code: String) -> Bool {
        let scanned = code.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !scanned.isEmpty else { return false }
        return reference.caseInsensitiveCompare(scanned) == .orderedSame
            || customerReference?.caseInsensitiveCompare(scanned) == .orderedSame
    }
}

extension MobilePalletDeliveryDetail {
    func action(_ key: String) -> MobileFulfilmentAction? {
        availableActions?.first { $0.key == key }
    }

    var palletList: [MobileDeliveryPallet] { pallets ?? [] }

    func pallet(_ id: Int) -> MobileDeliveryPallet? {
        palletList.first { $0.id == id }
    }

    func palletLabelled(_ code: String) -> MobileDeliveryPallet? {
        let scanned = code.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !scanned.isEmpty else { return nil }
        if let exact = palletList.first(where: { $0.reference.caseInsensitiveCompare(scanned) == .orderedSame }) { return exact }
        let matches = palletList.filter { $0.isLabelled(scanned) }
        return matches.count == 1 ? matches[0] : nil
    }

    func at(_ state: String) -> String? {
        timeline?.first { $0.state == state }?.at
    }

    var bookInTotal: Int { palletList.filter { $0.state != "not_received" }.count }
    var bookedInCount: Int { palletList.filter { $0.state == "booked_in" }.count }

    var nextToBookIn: MobileDeliveryPallet? {
        palletList.first { $0.can("book_in") && $0.location == nil }
    }

    var canScanForBookIn: Bool {
        state == "booking_in" && palletList.contains { $0.isWorkable }
    }
}

@MainActor
@Observable
final class PalletDeliveriesFeed {
    static let shared = PalletDeliveriesFeed()

    var filter: PalletDeliveryFilter = .active
    var search = ""
    var listFilter = ListFilter<PalletDeliverySort>()
    private(set) var rows: [MobilePalletDeliveryRow] = []
    private(set) var counts: MobilePalletDeliveriesPage.Counts?
    private(set) var total: Int?
    private(set) var isLoading = false
    private(set) var isLoadingMore = false
    private(set) var loadError: LoadProblem?
    private(set) var nextPageError: LoadProblem?
    private(set) var currentPage = 0
    private(set) var lastPage = 0
    private(set) var loadedRequest: Request?
    private(set) var saved: SavedRows<MobilePalletDeliveryRow>?
    private let savedLists: SavedLists
    private let currentUserID: @MainActor () -> Int?

    init(savedLists: SavedLists = .shared, currentUserID: @escaping @MainActor () -> Int? = { OfflineWork.shared.userID }) {
        self.savedLists = savedLists
        self.currentUserID = currentUserID
    }

    struct Request: Hashable, Sendable {
        let warehouseID: Int
        let filter: PalletDeliveryFilter
        let search: String
        let dates: ListDateRange
        let sort: PalletDeliverySort?
    }

    func request(warehouseID: Int) -> Request {
        Request(
            warehouseID: warehouseID,
            filter: filter,
            search: search.trimmingCharacters(in: .whitespacesAndNewlines),
            dates: listFilter.dates,
            sort: listFilter.sort
        )
    }

    var hasMorePages: Bool { currentPage > 0 && currentPage < lastPage }
    var isShowingSavedRows: Bool { saved != nil }
    var savedAt: Date? { saved?.savedAt }

    func previewTotal(for draft: ListFilter<PalletDeliverySort>, warehouseID: Int) -> Int? {
        let current = request(warehouseID: warehouseID)
        if let saved {
            return PalletDeliveriesOffline.rows(saved.rows, state: current.filter, search: current.search, dates: draft.dates, sort: nil).count
        }
        guard draft.dates == listFilter.dates, loadedRequest == current, loadError == nil else { return nil }
        return total
    }

    func reset() {
        rows = []
        counts = nil
        total = nil
        loadError = nil
        nextPageError = nil
        currentPage = 0
        lastPage = 0
        loadedRequest = nil
        saved = nil
        filter = .active
        search = ""
        listFilter = ListFilter()
    }

    func reload(warehouseID: Int, apiClient: APIClient) async {
        let request = request(warehouseID: warehouseID)
        isLoading = true
        nextPageError = nil
        defer { isLoading = false }
        do {
            let page = try await apiClient.fetchPalletDeliveries(warehouseID: warehouseID, query: query(request, page: 1))
            guard request == self.request(warehouseID: warehouseID) else { return }
            rows = page.data
            counts = page.counts
            total = page.meta.total
            currentPage = page.meta.currentPage
            lastPage = page.meta.lastPage
            saved = nil
            loadedRequest = request
            loadError = nil
        } catch where error.isCancellation {
            return
        } catch APIError.offline {
            guard request == self.request(warehouseID: warehouseID) else { return }
            guard !showSavedRows(request) else { return }
            loadError = LoadProblem(APIError.offline, PalletDeliveryText.message(for: APIError.offline))
            loadedRequest = request
        } catch {
            loadError = LoadProblem(error, PalletDeliveryText.message(for: error))
            loadedRequest = request
        }
    }

    private func showSavedRows(_ request: Request) -> Bool {
        guard let userID = currentUserID(),
              let found = savedLists.rows(MobilePalletDeliveryRow.self, userID: userID, warehouseID: request.warehouseID, kind: .palletDeliveries) else { return false }
        saved = found
        rows = PalletDeliveriesOffline.rows(found.rows, state: request.filter, search: request.search, dates: request.dates, sort: request.sort)
        currentPage = 1
        lastPage = 1
        loadedRequest = request
        loadError = nil
        return true
    }

    func loadNextPage(apiClient: APIClient) async {
        guard let request = loadedRequest, hasMorePages, !isLoadingMore else { return }
        isLoadingMore = true
        nextPageError = nil
        defer { isLoadingMore = false }
        do {
            let page = try await apiClient.fetchPalletDeliveries(warehouseID: request.warehouseID, query: query(request, page: currentPage + 1))
            guard request == loadedRequest else { return }
            let known = Set(rows.map(\.id))
            rows.append(contentsOf: page.data.filter { !known.contains($0.id) })
            counts = page.counts
            total = page.meta.total
            currentPage = page.meta.currentPage
            lastPage = page.meta.lastPage
        } catch where error.isCancellation {
            return
        } catch {
            guard request == loadedRequest else { return }
            nextPageError = LoadProblem(error, PalletDeliveryText.message(for: error))
        }
    }

    private func query(_ request: Request, page: Int) -> MobilePalletDeliveriesQuery {
        MobilePalletDeliveriesQuery(
            state: request.filter.rawValue,
            search: request.search,
            dates: request.dates,
            sort: request.sort?.rawValue,
            page: page
        )
    }
}

struct PalletDeliveryDone: Equatable {
    let message: String
    let tone: Tone
}

@MainActor
@Observable
final class PalletDeliveryLive {
    let warehouseID: Int
    let deliveryID: Int
    private let apiClient: APIClient

    private(set) var delivery: MobilePalletDeliveryDetail?
    private(set) var loadError: LoadProblem?
    private(set) var working: MobilePalletDeliveryWrite?
    private(set) var done: PalletDeliveryDone?
    private(set) var fieldError: String?
    var openPalletID: Int?

    var locationQuery = ""
    private(set) var locationResults: [MobileFulfilmentLocation] = []
    private(set) var isSearchingLocations = false
    private(set) var locationError: String?
    var pickedLocation: MobileFulfilmentLocation?

    init(warehouseID: Int, deliveryID: Int, apiClient: APIClient) {
        self.warehouseID = warehouseID
        self.deliveryID = deliveryID
        self.apiClient = apiClient
    }

    var isWorking: Bool { working != nil }
    var openPallet: MobileDeliveryPallet? { openPalletID.flatMap { delivery?.pallet($0) } }

    func isWorking(on actionKey: String) -> Bool {
        working?.actionKey == actionKey
    }

    func load() async {
        guard !isWorking else { return }
        do {
            delivery = try await apiClient.fetchPalletDelivery(warehouseID: warehouseID, id: deliveryID)
            loadError = nil
        } catch where error.isCancellation {
            return
        } catch {
            loadError = LoadProblem(error, PalletDeliveryText.message(for: error))
        }
    }

    func clearDone() {
        done = nil
    }

    func openPallet(_ id: Int) {
        resetFinder()
        fieldError = nil
        openPalletID = id
    }

    func closePallet() {
        resetFinder()
        fieldError = nil
        openPalletID = nil
    }

    func receive() async { await act(.receive) }
    func startBooking() async { await act(.startBooking) }
    func finishBooking() async { await act(.finishBooking) }
    func notReceived(_ palletID: Int) async { await act(.notReceived(palletID: palletID)) }
    func notReceivedRemaining() async { await act(.notReceivedRemaining) }
    func undoNotReceived(_ palletID: Int) async { await act(.undoNotReceived(palletID: palletID)) }

    func bookIn(_ palletID: Int, location: MobileFulfilmentLocation) async {
        await act(.bookIn(palletID: palletID, body: MobilePalletBookInBody(locationId: location.id, locationCode: nil)))
    }

    func bookIn(_ palletID: Int, scannedCode: String) async {
        await act(.bookIn(palletID: palletID, body: MobilePalletBookInBody(locationId: nil, locationCode: scannedCode)))
    }

    enum ScanOutcome: Equatable {
        case openedPallet
        case bookingIn
        case notOnDelivery(String)
        case ignored
    }

    func scanForBookIn(_ code: String) async -> ScanOutcome {
        let scanned = code.trimmingCharacters(in: .whitespacesAndNewlines)
        guard let delivery, !scanned.isEmpty, !isWorking else { return .ignored }
        if let labelled = delivery.palletLabelled(scanned) {
            openPallet(labelled.id)
            return .openedPallet
        }
        if let open = openPallet, open.can("book_in") {
            await bookIn(open.id, scannedCode: scanned)
            return .bookingIn
        }
        return .notOnDelivery(scanned)
    }

    func searchLocations(_ query: String) async {
        locationQuery = query
        let needle = query.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !needle.isEmpty else {
            locationResults = []
            locationError = nil
            isSearchingLocations = false
            return
        }
        try? await Task.sleep(for: .milliseconds(300))
        guard !Task.isCancelled, needle == locationQuery.trimmingCharacters(in: .whitespacesAndNewlines) else { return }
        isSearchingLocations = true
        defer { isSearchingLocations = false }
        do {
            let found = try await apiClient.fetchFulfilmentLocations(warehouseID: warehouseID, search: needle)
            guard needle == locationQuery.trimmingCharacters(in: .whitespacesAndNewlines) else { return }
            locationResults = found
            if let picked = pickedLocation, let refreshed = found.first(where: { $0.id == picked.id }) {
                pickedLocation = refreshed
            }
            locationError = nil
        } catch where error.isCancellation {
            return
        } catch {
            locationError = PalletDeliveryText.message(for: error)
        }
    }

    private func resetFinder() {
        locationQuery = ""
        locationResults = []
        locationError = nil
        pickedLocation = nil
        isSearchingLocations = false
    }

    static func doneMessage(_ write: MobilePalletDeliveryWrite, delivery: MobilePalletDeliveryDetail) -> String? {
        switch write {
        case .receive:
            return L10n.format("%@ marked as received", delivery.reference)
        case .startBooking:
            return L10n.format("Booking in started for %@", delivery.reference)
        case .finishBooking:
            return L10n.format("%@ set as booked in", delivery.reference)
        case .bookIn(let palletID, let body):
            let pallet = delivery.pallet(palletID)
            return L10n.format("%@ booked in at %@", pallet?.reference ?? "", pallet?.location?.code ?? body.locationCode ?? "")
        case .notReceived(let palletID):
            return L10n.format("%@ set as not received", delivery.pallet(palletID)?.reference ?? "")
        case .undoNotReceived(let palletID):
            return L10n.format("%@ set back to received", delivery.pallet(palletID)?.reference ?? "")
        case .notReceivedRemaining:
            return nil
        }
    }

    private func act(_ write: MobilePalletDeliveryWrite) async {
        guard delivery != nil, !isWorking else { return }
        working = write
        fieldError = nil
        do {
            let result = try await apiClient.writePalletDelivery(warehouseID: warehouseID, deliveryID: deliveryID, write: write)
            working = nil
            delivery = result.data
            loadError = nil
            if write.palletID != nil {
                closePallet()
            }
            let nothingChanged = result.result?.status == "nothing_changed"
            let serverMessage = result.result?.message?.trimmingCharacters(in: .whitespacesAndNewlines)
            let message = serverMessage?.isEmpty == false ? serverMessage : Self.doneMessage(write, delivery: result.data)
            done = PalletDeliveryDone(message: message ?? "Done", tone: nothingChanged ? .info : .success)
        } catch {
            defer { working = nil }
            if case .bookIn = write, case .validation(_, _, let fields) = error as? APIError {
                fieldError = (fields["location_id"] ?? fields["location_code"])?.first
            }
            done = PalletDeliveryDone(message: PalletDeliveryText.message(for: error), tone: .danger)
            if GoodsInText.isUnsure(error), let fresh = try? await apiClient.fetchPalletDelivery(warehouseID: warehouseID, id: deliveryID) {
                delivery = fresh
            }
        }
    }
}
