import SwiftUI

struct HiruMainView: View {
    @State private var router = AppRouter()
    @State private var toasts = ToastCenter()

    var body: some View {
        NavigationStack(path: $router.path) {
            HiruHomeView()
                .navigationDestination(for: ClockingRoute.self) { route in
                    ClockingDestination(route: route)
                        .onAppear { CurrentScreen.name = String(describing: route) }
                }
                .navigationDestination(for: ShellRoute.self) { route in
                    AccountDestination(route: route)
                        .onAppear { CurrentScreen.name = String(describing: route) }
                }
        }
        .environment(router)
        .environment(toasts)
        .onChange(of: router.path.isEmpty, initial: true) { _, isHome in
            if isHome {
                CurrentScreen.name = "home"
            }
        }
    }
}
