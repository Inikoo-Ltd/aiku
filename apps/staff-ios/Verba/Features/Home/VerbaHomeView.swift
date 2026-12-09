import SwiftUI

struct VerbaHomeView: View {
    @Environment(AppRouter.self) private var router
    @Environment(Session.self) private var session

    var body: some View {
        ScreenScaffold(showsTabBar: false, spacing: 20) {
            HeaderContainer {
                header
            }
        } content: {
            EmptyState(
                icon: .chat,
                title: "Verba is on its way",
                message: "Your chats, V·Ops, V·Desks, activity and calls come to this app next."
            )
        } footer: {
            EmptyView()
        }
    }

    private var header: some View {
        HStack(spacing: 12) {
            Button {
                router.open(ShellRoute.profile)
            } label: {
                if session.hasProfile {
                    Avatar(session.profile.initials, size: 44)
                        .overlay(Circle().strokeBorder(Color.white.opacity(0.25), lineWidth: 2))
                } else {
                    SkeletonBlock(width: 44, height: 44, radius: 22, color: AikuColor.onNav.opacity(0.25))
                }
            }
            .buttonStyle(.plain)
            .accessibilityLabel("Your profile and settings")
            .accessibilityIdentifier("verba.home.profile")
            Text(verbatim: "Verba")
                .font(.aiku(20, .bold))
                .foregroundStyle(AikuColor.onNav)
                .frame(maxWidth: .infinity, alignment: .leading)
                .accessibilityAddTraits(.isHeader)
        }
        .padding(.top, 4)
        .padding(.bottom, 8)
    }
}
