import Foundation
import Observation

enum LocationsEmptySlotsKind: Hashable, Codable, Sendable {
    case toRemove
    case removedLastWeek

    static let switchOrder: [LocationsEmptySlotsKind] = [.toRemove, .removedLastWeek]

    var switchTitle: String {
        switch self {
        case .toRemove: "To remove"
        case .removedLastWeek: "Removed"
        }
    }

    var title: String {
        switch self {
        case .toRemove: "To remove now"
        case .removedLastWeek: "Removed automatically"
        }
    }

    @MainActor
    func screenTitle(total: String) -> String {
        switch self {
        case .toRemove: L10n.format("To remove now · %@", total)
        case .removedLastWeek: L10n.format("Removed automatically · %@", total)
        }
    }

    var remoteKind: MobileEmptyLocationSlotsKind {
        switch self {
        case .toRemove: .toRemove
        case .removedLastWeek: .removed
        }
    }

    var emptyTitle: String {
        switch self {
        case .toRemove: "No empty locations to remove"
        case .removedLastWeek: "Nothing removed automatically yet"
        }
    }
}

struct LocationsEmptySlot: Identifiable, Hashable, Sendable {
    var id: Int
    var skoReference: String
    var name: String
    var locationCode: String
    var removedOn: Date?
}

struct LocationsEmptySlotsRequest: Hashable, Sendable {
    var warehouseID: Int
    var search: String
    var kind: LocationsEmptySlotsKind = .toRemove
}

@MainActor
@Observable
final class LocationsEmptySlotsFeed {
    static let pageSize = 50

    private(set) var kind: LocationsEmptySlotsKind
    private(set) var slots: [LocationsEmptySlot] = []
    private(set) var total: Int?
    private(set) var currentPage = 0
    private(set) var lastPage = 0
    private(set) var isLoading = false
    private(set) var isLoadingMore = false
    private(set) var loadError: LoadProblem?
    @ObservationIgnored private var loadedRequest: LocationsEmptySlotsRequest?

    init(kind: LocationsEmptySlotsKind) {
        self.kind = kind
    }

    var hasMorePages: Bool {
        currentPage > 0 && currentPage < lastPage
    }

    func show(_ chosen: LocationsEmptySlotsKind) {
        guard chosen != kind else { return }
        kind = chosen
        slots = []
        total = nil
        currentPage = 0
        lastPage = 0
        loadError = nil
        loadedRequest = nil
    }

    func reload(_ request: LocationsEmptySlotsRequest, apiClient: APIClient) async {
        isLoading = true
        defer { isLoading = false }
        do {
            let loadingKind = kind
            let page = try await apiClient.fetchEmptyLocationSlots(warehouseID: request.warehouseID, kind: loadingKind.remoteKind, search: request.search, perPage: Self.pageSize)
            guard loadingKind == kind else { return }
            slots = page.data.map(LocationsEmptySlot.init(remote:))
            apply(page.meta)
            loadedRequest = request
            loadError = nil
        } catch where error.isCancellation {
            return
        } catch {
            loadError = LoadProblem(error, error.localizedDescription)
        }
    }

    func loadNextPage(apiClient: APIClient) async {
        guard hasMorePages, !isLoading, !isLoadingMore, let request = loadedRequest else { return }
        isLoadingMore = true
        defer { isLoadingMore = false }
        do {
            let loadingKind = kind
            let page = try await apiClient.fetchEmptyLocationSlots(warehouseID: request.warehouseID, kind: loadingKind.remoteKind, search: request.search, page: currentPage + 1, perPage: Self.pageSize)
            guard loadedRequest == request, loadingKind == kind else { return }
            let known = Set(slots.map(\.id))
            slots.append(contentsOf: page.data.map(LocationsEmptySlot.init(remote:)).filter { !known.contains($0.id) })
            apply(page.meta)
        } catch where error.isCancellation {
            return
        } catch {
            loadError = LoadProblem(error, error.localizedDescription)
        }
    }

    private func apply(_ meta: MobileLocationsPage.Meta) {
        total = meta.total
        currentPage = meta.currentPage
        lastPage = meta.lastPage
    }
}
