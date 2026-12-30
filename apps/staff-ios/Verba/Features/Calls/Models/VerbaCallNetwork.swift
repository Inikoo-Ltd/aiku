import Foundation
import Network

@MainActor
final class VerbaCallNetwork {
    private var monitor: NWPathMonitor?
    private let changed: @MainActor @Sendable (Bool) -> Void

    init(changed: @escaping @MainActor @Sendable (Bool) -> Void) {
        self.changed = changed
    }

    func start() {
        guard monitor == nil else { return }
        let monitor = NWPathMonitor()
        let changed = changed
        monitor.pathUpdateHandler = { path in
            let isExpensive = path.isExpensive
            Task { @MainActor in changed(isExpensive) }
        }
        monitor.start(queue: DispatchQueue(label: "io.aiku.verba.call-network"))
        self.monitor = monitor
    }

    func stop() {
        monitor?.cancel()
        monitor = nil
    }
}
