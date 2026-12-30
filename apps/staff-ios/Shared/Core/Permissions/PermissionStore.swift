import Foundation
import Observation

@MainActor
@Observable
final class PermissionStore {
    private(set) var current: UserPermissions?
    private(set) var isRefreshing = false
    private(set) var lastRefreshError: String?

    @ObservationIgnored private let fetch: @Sendable () async throws -> UserPermissions
    @ObservationIgnored private let cache: PermissionCaching
    @ObservationIgnored private let updateSource: PermissionUpdateSource
    @ObservationIgnored private var listeningTask: Task<Void, Never>?
    @ObservationIgnored private var listeningUserID: Int?
    @ObservationIgnored private var signOuts = 0

    init(
        fetch: @escaping @Sendable () async throws -> UserPermissions,
        cache: PermissionCaching = FilePermissionCache.standard,
        updateSource: PermissionUpdateSource = NoPermissionUpdates()
    ) {
        self.fetch = fetch
        self.cache = cache
        self.updateSource = updateSource
        current = cache.load()
    }

    convenience init(apiClient: APIClient, live: LiveUpdates) {
        self.init(fetch: { try await apiClient.fetchPermissions() }, updateSource: LivePermissionUpdates(live: live))
    }

    func allows(_ permission: String) -> Bool {
        current?.allows(permission) ?? false
    }

    func refresh() async {
        guard !isRefreshing else { return }
        isRefreshing = true
        let startedAt = signOuts
        defer { if startedAt == signOuts { isRefreshing = false } }

        do {
            let fetched = try await fetch()
            guard startedAt == signOuts else { return }
            current = fetched
            lastRefreshError = nil
            try? cache.save(fetched)
            listenForUpdates(userID: fetched.userID)
        } catch where error.isCancellation {
            return
        } catch {
            guard startedAt == signOuts else { return }
            lastRefreshError = error.localizedDescription
        }
    }

    /// An answer that arrives after this belongs to the person who signed out, so it is dropped.
    func clear() {
        signOuts += 1
        isRefreshing = false
        listeningTask?.cancel()
        listeningTask = nil
        listeningUserID = nil
        current = nil
        lastRefreshError = nil
        cache.clear()
    }

    private func listenForUpdates(userID: Int) {
        guard listeningUserID != userID else { return }
        listeningTask?.cancel()
        listeningUserID = userID
        let updates = updateSource.updates(forUserID: userID)
        listeningTask = Task { [weak self] in
            for await _ in updates {
                await self?.refresh()
            }
        }
    }
}
