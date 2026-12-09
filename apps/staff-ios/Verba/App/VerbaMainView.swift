import SwiftUI

struct VerbaMainView: View {
    @State private var router = AppRouter()
    @State private var toasts = ToastCenter()

    var body: some View {
        NavigationStack(path: $router.path) {
            VerbaHomeView()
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
