import Foundation

enum OfflineIndicatorKind: Equatable, Sendable {
    case offline
    case needYou
    case syncing
}

struct OfflineIndicatorState: Equatable, Sendable {
    let kind: OfflineIndicatorKind
    let count: Int

    static func resolve(isOnline: Bool, waiting: Int, needYou: Int, showsNeedYou: Bool = true) -> OfflineIndicatorState? {
        if !isOnline {
            return OfflineIndicatorState(kind: .offline, count: waiting)
        }
        if showsNeedYou, needYou > 0 {
            return OfflineIndicatorState(kind: .needYou, count: needYou)
        }
        if waiting > 0 {
            return OfflineIndicatorState(kind: .syncing, count: waiting)
        }
        return nil
    }

    var opensConflicts: Bool { kind == .needYou }

    @MainActor
    var text: String {
        switch kind {
        case .offline: count > 0 ? L10n.format("Offline · %lld waiting", count) : L10n.text("Offline")
        case .needYou: L10n.format("%lld need you", count)
        case .syncing: L10n.format("Syncing %lld", count)
        }
    }
}
