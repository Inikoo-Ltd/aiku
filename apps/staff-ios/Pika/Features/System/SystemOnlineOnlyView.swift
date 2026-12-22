import SwiftUI

struct SystemOnlineOnlyView: View {
    var reference: String?
    @Environment(AppRouter.self) private var router
    private let offline = OfflineWork.shared

    var body: some View {
        AppScreen(title: reference ?? L10n.text("Delivery note"), kicker: "Needs a connection") {
            if offline.isOnline {
                InlineAlert(tone: .success, title: "You are back online. Go back to carry on.")
            } else {
                InlineAlert(
                    tone: .warn,
                    title: "This needs a connection",
                    message: "Starting, finishing or taking over work, packing, finalising, dispatch and picking sessions are checked by Aiku straight away, so they only work online."
                )
            }
            Text(waitingText)
                .font(.aiku(14))
                .foregroundStyle(AikuColor.text3)
                .fixedSize(horizontal: false, vertical: true)
                .frame(maxWidth: .infinity, alignment: .leading)
                .padding(.horizontal, 4)
            if offline.waitingCount > 0 {
                AikuButton("View waiting work", icon: .clock, kind: .secondary) {
                    router.open(SystemRoute.syncQueue)
                }
                .accessibilityIdentifier("system.onlineOnly.viewWaiting")
            }
            AikuButton("Back", kind: .tertiary) {
                router.back()
            }
            .accessibilityIdentifier("system.onlineOnly.back")
        }
    }

    private var waitingText: String {
        offline.waitingCount > 0
            ? L10n.format("Actions waiting to sync on this phone: %lld. They are safe and are sent as soon as you are back online.", offline.waitingCount)
            : L10n.text("Nothing from you is waiting to sync on this phone.")
    }
}

struct OnlineOnlyGate<Content: View>: View {
    let reference: String
    @ViewBuilder var content: Content
    private let offline = OfflineWork.shared

    var body: some View {
        if offline.isOnline {
            content
        } else {
            SystemOnlineOnlyView(reference: reference)
        }
    }
}
