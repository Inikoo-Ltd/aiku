import Foundation
import Observation

enum WarehouseLoadFailure: Equatable, Sendable {
    case offline
    case serverError(LoadProblem)
    case appKeyRejected
    case failed(LoadProblem)

    static func endsSession(_ error: Error) -> Bool {
        guard let apiError = error as? APIError else { return false }
        if apiError == .unauthorized { return true }
        return statusCode(of: apiError) == 403
    }

    static func of(_ error: Error) -> WarehouseLoadFailure {
        let problem = LoadProblem(error, error.localizedDescription)
        guard let apiError = error as? APIError else {
            return error is DecodingError ? .serverError(problem) : .failed(problem)
        }
        switch apiError {
        case .offline:
            return .offline
        case .invalidResponse, .unexpectedBody:
            return .serverError(problem)
        default:
            guard let status = statusCode(of: apiError) else { return .failed(problem) }
            if status == 404 { return .appKeyRejected }
            return status >= 500 ? .serverError(problem) : .failed(problem)
        }
    }

    private static func statusCode(of error: APIError) -> Int? {
        switch error {
        case .http(let statusCode):
            return statusCode
        case .rejected(_, let statusCode):
            return statusCode
        default:
            return nil
        }
    }
}

enum WarehouseGate: Equatable, Sendable {
    case loading
    case offline
    case serverError(LoadProblem)
    case appKeyRejected
    case failed(LoadProblem)
    case ready

    static func resolve(hasList: Bool, hasAnswer: Bool, failure: WarehouseLoadFailure?) -> WarehouseGate {
        if hasList || hasAnswer { return .ready }
        switch failure {
        case nil: return .loading
        case .offline: return .offline
        case .serverError(let problem): return .serverError(problem)
        case .appKeyRejected: return .appKeyRejected
        case .failed(let problem): return .failed(problem)
        }
    }
}

@MainActor
@Observable
final class WarehouseStore {
    static let shared = WarehouseStore()

    private(set) var warehouses: [MobileWarehouse] = []
    private(set) var selectedID: Int?
    private(set) var loadError: String?
    private(set) var loadFailure: WarehouseLoadFailure?
    private(set) var hasSessionEnded = false
    private(set) var answeredUserID: Int?

    @ObservationIgnored private let defaults: UserDefaults
    @ObservationIgnored private let cache: WarehouseCaching
    @ObservationIgnored private var userID: Int?
    @ObservationIgnored private var fetchedUserID: Int?

    init(defaults: UserDefaults = .standard, cache: WarehouseCaching = FileWarehouseCache.standard) {
        self.defaults = defaults
        self.cache = cache
    }

    var isLive: Bool { !warehouses.isEmpty }

    func gate(for userID: Int) -> WarehouseGate {
        WarehouseGate.resolve(
            hasList: self.userID == userID,
            hasAnswer: answeredUserID == userID,
            failure: loadFailure
        )
    }

    var selected: MobileWarehouse? {
        warehouses.first { $0.id == selectedID }
    }

    func restoreCached(for userID: Int) {
        guard self.userID != userID || warehouses.isEmpty, let cached = cache.load(for: userID) else { return }
        apply(cached, for: userID)
    }

    func load(for userID: Int, apiClient: APIClient) async {
        guard fetchedUserID != userID || warehouses.isEmpty else { return }
        restoreCached(for: userID)
        await refresh(for: userID, apiClient: apiClient)
    }

    func refresh(for userID: Int, apiClient: APIClient) async {
        do {
            let fetched = try await apiClient.fetchWarehouses()
            apply(fetched, for: userID)
            fetchedUserID = userID
            answeredUserID = userID
            loadError = nil
            loadFailure = nil
            hasSessionEnded = false
            try? cache.save(fetched, for: userID)
        } catch where error.isCancellation {
            return
        } catch where WarehouseLoadFailure.endsSession(error) {
            cache.clear()
            hasSessionEnded = true
        } catch {
            if self.userID != userID || warehouses.isEmpty {
                loadError = error.localizedDescription
                loadFailure = WarehouseLoadFailure.of(error)
            }
        }
    }

    func retry(for userID: Int, apiClient: APIClient) async {
        loadError = nil
        loadFailure = nil
        await refresh(for: userID, apiClient: apiClient)
    }

    func select(_ warehouseID: Int) {
        guard warehouses.contains(where: { $0.id == warehouseID }) else { return }
        selectedID = warehouseID
        persist()
    }

    func reset() {
        warehouses = []
        selectedID = nil
        loadError = nil
        loadFailure = nil
        hasSessionEnded = false
        answeredUserID = nil
        userID = nil
        fetchedUserID = nil
        cache.clear()
    }

    private func apply(_ fetched: [MobileWarehouse], for userID: Int) {
        self.userID = userID
        if warehouses != fetched {
            warehouses = fetched
        }
        let stored = defaults.object(forKey: Self.key(for: userID)) as? Int
        let chosen = fetched.first { $0.id == stored } ?? fetched.first(where: \.can.viewLocations) ?? fetched.first
        if selectedID != chosen?.id {
            selectedID = chosen?.id
        }
        persist()
    }

    private func persist() {
        guard let userID else { return }
        if let selectedID {
            defaults.set(selectedID, forKey: Self.key(for: userID))
        } else {
            defaults.removeObject(forKey: Self.key(for: userID))
        }
    }

    static func key(for userID: Int) -> String {
        "warehouse.selected.\(userID)"
    }
}
