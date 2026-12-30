import SwiftUI

struct AccountProfileSection {
    let make: @MainActor () -> AnyView
    var refresh: @MainActor () async -> Void = {}
}

extension EnvironmentValues {
    @Entry var accountProfileWork: AccountProfileSection?
}

struct AccountProfileView<Extra: View>: View {
    @Environment(AppRouter.self) private var router
    @Environment(\.accountProfileWork) private var work
    @Environment(Session.self) private var session
    @Environment(AuthStore.self) private var authStore
    @Environment(\.signOut) private var signOut
    private let languages = LanguageStore.shared
    @ViewBuilder var extra: Extra

    init(@ViewBuilder extra: () -> Extra) {
        self.extra = extra()
    }

    var body: some View {
        AppScreen(title: "Profile", kicker: "Account", showsTabBar: false, spacing: 16) {
            userCard
            if let work {
                work.make()
            }
            extra
            section("App") {
                Card {
                    ShellValueRow(title: "Appearance", value: "Theme & dark mode") {
                        router.open(ShellRoute.appearance)
                    }
                    RowDivider()
                    ShellValueRow(title: "Language", value: languages.current.nativeName) {
                        router.open(ShellRoute.language)
                    }
                    RowDivider()
                    ShellValueRow(title: "Version", value: AccountProfileText.version(
                        name: Bundle.main.object(forInfoDictionaryKey: "CFBundleShortVersionString") as? String,
                        build: Bundle.main.object(forInfoDictionaryKey: "CFBundleVersion") as? String
                    ))
                }
            }
            section("Security") {
                Card {
                    ShellValueRow(title: "Change password") {
                        router.open(ShellRoute.changePassword)
                    }
                    .accessibilityIdentifier("account.profile.changePassword")
                }
            }
            AikuButton("Log out", icon: .logout, kind: .danger) {
                signOut()
            }
            .accessibilityIdentifier("account.profile.logout")
        }
        .task {
            await work?.refresh()
            await authStore.refreshProfile()
        }
        .screenRefreshable {
            await authStore.refreshProfile()
            await work?.refresh()
        }
    }

    private var userCard: some View {
        HStack(spacing: 14) {
            if session.hasProfile {
                Avatar(session.profile.initials, size: 56)
            } else {
                SkeletonBlock(width: 56, height: 56, radius: 28)
            }
            VStack(alignment: .leading, spacing: 2) {
                if session.hasProfile {
                    Text(session.profile.name)
                        .font(.aiku(17, .bold))
                        .foregroundStyle(AikuColor.text)
                    Text(verbatim: "\(session.profile.username) · \(L10n.text(session.profile.role))")
                        .font(.aiku(13))
                        .foregroundStyle(AikuColor.text3)
                    if let organisation {
                        Text(organisation)
                            .font(.aiku(13))
                            .foregroundStyle(AikuColor.text3)
                            .lineLimit(1)
                    }
                } else {
                    SkeletonBlock(width: 170, height: 16)
                        .padding(.vertical, 2)
                    SkeletonBlock(width: 120, height: 11)
                        .padding(.vertical, 2)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            if authStore.isRefreshingProfile {
                ProgressView()
            }
        }
        .padding(16)
        .cardSurface()
        .accessibilityElement(children: .combine)
    }

    private var organisation: String? {
        authStore.mobileProfile?.organisation?.name.trimmingCharacters(in: .whitespaces).nilIfEmpty
    }

    private func section<Content: View>(_ title: String, @ViewBuilder content: () -> Content) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionHeading(title)
            content()
        }
    }
}

extension AccountProfileView where Extra == EmptyView {
    init() {
        self.init { EmptyView() }
    }
}

enum AccountProfileText {
    static func version(name: String?, build: String?) -> String {
        switch (name, build) {
        case let (name?, build?): "\(name) (\(build))"
        case let (name?, nil): name
        default: "—"
        }
    }
}

struct AccountDestination: View {
    let route: ShellRoute

    var body: some View {
        switch route {
        case .profile: AccountProfileView()
        case .appearance: ShellAppearanceView()
        case .language: ShellLanguageView()
        case .changePassword: ShellChangePasswordView()
        default: EmptyView()
        }
    }
}
