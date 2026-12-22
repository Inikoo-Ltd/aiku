import SwiftUI

struct ShellLogOutButton: View {
    let accessibilityID: String
    @Environment(\.signOut) private var signOut
    @State private var isConfirming = false
    private let offline = OfflineWork.shared

    var body: some View {
        AikuButton("Log out", icon: .logout, kind: .danger) {
            if ShellProfileContent.warnsBeforeSignOut(isOnline: offline.isOnline, waiting: offline.waitingCount) {
                isConfirming = true
            } else {
                signOut()
            }
        }
        .accessibilityIdentifier(accessibilityID)
        .aikuConfirm(
            "Work waiting to sync",
            isPresented: $isConfirming,
            message: ShellProfileContent.signOutWaitingMessage(offline.waitingCount),
            confirmTitle: "Log out",
            isDestructive: true
        ) {
            signOut()
        }
    }
}
