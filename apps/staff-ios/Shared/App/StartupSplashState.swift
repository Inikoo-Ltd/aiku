import Foundation

enum StartupDestination: Equatable, Sendable {
    case undecided
    case signIn
    case signedIn
    case updateRequired

    static func resolve(isUpdateRequired: Bool, isSignedIn: Bool, isWaitingForProfile: Bool, warehouseGate: WarehouseGate?) -> StartupDestination {
        if isUpdateRequired { return .updateRequired }
        if !isSignedIn { return .signIn }
        if isWaitingForProfile || warehouseGate == .loading { return .undecided }
        return .signedIn
    }
}

struct StartupSplashState: Equatable, Sendable {
    static let minimumVisible: Duration = .milliseconds(400)
    static let progressDelay: Duration = .milliseconds(1_500)
    static let crossfade: TimeInterval = 0.25

    private(set) var isVisible = true
    private(set) var showsProgress = false
    private var hasShownLongEnough = false
    private var destination = StartupDestination.undecided

    mutating func minimumVisibleTimePassed() {
        hasShownLongEnough = true
        hideWhenSettled()
    }

    mutating func progressDelayPassed() {
        if isVisible {
            showsProgress = true
        }
    }

    mutating func reached(_ destination: StartupDestination) {
        self.destination = destination
        hideWhenSettled()
    }

    private mutating func hideWhenSettled() {
        if hasShownLongEnough, destination != .undecided {
            isVisible = false
        }
    }
}
