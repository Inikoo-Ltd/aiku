import SwiftUI

struct SessionExpiredView: View {
    let onSignIn: () -> Void
    @State private var toasts = ToastCenter()

    var body: some View {
        SystemStateScreen {
            SystemStateBody(
                icon: SystemStateIcon(icon: .lock, foreground: AikuColor.link, background: AikuColor.soft),
                title: "Session expired",
                message: Text("Your session has ended. Sign in again.")
            ) {
                ErrorHelp(code: .sessionExpired, alignment: .center)
            }
        } actions: {
            AikuButton("Sign in again", icon: .next, action: onSignIn)
                .accessibilityIdentifier("system.session.signIn")
        }
        .environment(toasts)
    }
}
