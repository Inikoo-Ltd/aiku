import GameController

enum ExternalScanner {
    @MainActor static var isConnected: Bool { GCKeyboard.coalesced != nil }
}
