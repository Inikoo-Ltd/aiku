import SwiftUI
import UIKit

@MainActor
enum VerbaAppState {
    static var isInFront: Bool {
        UIApplication.shared.applicationState == .active
    }
}

extension View {
    func verbaScenePhase() -> some View {
        modifier(VerbaScenePhaseModifier())
    }
}

private struct VerbaScenePhaseModifier: ViewModifier {
    @State private var phase = ScenePhase.inactive

    func body(content: Content) -> some View {
        content
            .environment(\.scenePhase, phase)
            .onReceive(NotificationCenter.default.publisher(for: UIApplication.didBecomeActiveNotification)) { _ in phase = .active }
            .onReceive(NotificationCenter.default.publisher(for: UIApplication.willResignActiveNotification)) { _ in phase = .inactive }
            .onReceive(NotificationCenter.default.publisher(for: UIApplication.willEnterForegroundNotification)) { _ in phase = .inactive }
            .onReceive(NotificationCenter.default.publisher(for: UIApplication.didEnterBackgroundNotification)) { _ in phase = .background }
    }
}
