import Foundation
import GameController
import Observation

enum ExternalScanner {
    @MainActor static var isConnected: Bool { GCKeyboard.coalesced != nil }
}

@MainActor
@Observable
final class ExternalScannerMonitor {
    static let shared = ExternalScannerMonitor()

    private(set) var isConnected = ExternalScanner.isConnected
    @ObservationIgnored private var observers: [NSObjectProtocol] = []

    private init() {
        let center = NotificationCenter.default
        let changes: [Notification.Name] = [.GCKeyboardDidConnect, .GCKeyboardDidDisconnect]
        observers = changes.map { name in
            center.addObserver(forName: name, object: nil, queue: .main) { [weak self] _ in
                MainActor.assumeIsolated { self?.refresh() }
            }
        }
    }

    private func refresh() {
        isConnected = ExternalScanner.isConnected
    }
}
