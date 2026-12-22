import SwiftUI

private struct ReturnToAppReloadModifier: ViewModifier {
    @Environment(\.scenePhase) private var scenePhase
    @State private var hasLeftApp = false
    let action: @MainActor () async -> Void

    func body(content: Content) -> some View {
        content.onChange(of: scenePhase) { _, phase in
            switch phase {
            case .background:
                hasLeftApp = true
            case .active where hasLeftApp:
                hasLeftApp = false
                Task { await action() }
            default:
                break
            }
        }
    }
}

extension View {
    func reloadOnReturnToApp(perform action: @escaping @MainActor () async -> Void) -> some View {
        modifier(ReturnToAppReloadModifier(action: action))
    }
}
