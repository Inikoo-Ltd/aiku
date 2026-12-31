import SwiftUI

private struct LiveReloadKey: Equatable {
    let channel: String?
    let events: Set<String>
}

@MainActor
private final class LatestLiveReload {
    var action: @MainActor () async -> Void = {}
}

private struct LiveReloadModifier: ViewModifier {
    let channel: String?
    let events: Set<String>
    let live: LiveUpdates
    let action: @MainActor () async -> Void
    @State private var latest = LatestLiveReload()

    func body(content: Content) -> some View {
        latest.action = action
        return content.task(id: LiveReloadKey(channel: channel, events: events)) {
            guard let channel else { return }
            for await _ in live.settledEvents(on: channel, named: events) {
                await latest.action()
            }
        }
        .onChange(of: live.gaps) {
            guard channel != nil else { return }
            Task { await action() }
        }
    }
}

extension View {
    func liveReload(
        on channel: String?,
        events: Set<String>,
        live: LiveUpdates = .shared,
        perform action: @escaping @MainActor () async -> Void
    ) -> some View {
        modifier(LiveReloadModifier(channel: channel, events: events, live: live, action: action))
    }
}
