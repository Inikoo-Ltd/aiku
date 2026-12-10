import SwiftUI

enum ContinueAsCopy {
    static let note = "Pika, Hiru and Verba share one sign-in. Signing out in any of the three signs you out of all three."

    @MainActor
    static func via(_ appName: String) -> String {
        L10n.format("via %@", appName)
    }

    @MainActor
    static func button(_ firstName: String) -> String {
        L10n.format("Continue as %@", firstName)
    }
}

struct ContinueAsView: View {
    let offered: SharedSignIn
    let onSignInAsSomeoneElse: () -> Void

    @Environment(AuthStore.self) private var authStore
    @State private var isContinuing = false
    @State private var failure: LoginFailure?

    var body: some View {
        AuthLayout(showsLanguage: false, showsQuote: false, note: ContinueAsCopy.note) {
            VStack(spacing: 18) {
                if let failure {
                    InlineAlert(tone: .danger, title: failure.title, message: failure.message)
                        .accessibilityIdentifier("continueAs.error")
                }
                person
                continueButton
                otherAccountLink
            }
            .frame(maxWidth: .infinity)
        }
        .accessibilityIdentifier("continueAs.root")
    }

    private var person: some View {
        VStack(spacing: 4) {
            Avatar(offered.initials, size: 64)
                .padding(.bottom, 10)
            Text(verbatim: offered.name)
                .font(.aiku(18, .bold))
                .foregroundStyle(AikuColor.text)
            if let organisation = offered.organisation {
                Text(verbatim: organisation)
                    .font(.aiku(14))
                    .foregroundStyle(AikuColor.text3)
            }
            HStack(spacing: 6) {
                AppIcon.shield.image
                    .font(.system(size: 13))
                    .foregroundStyle(AikuColor.success)
                Text(ContinueAsCopy.via(offered.appName))
                    .font(.aiku(13))
                    .foregroundStyle(AikuColor.text3)
            }
            .padding(.top, 4)
        }
        .multilineTextAlignment(.center)
        .accessibilityElement(children: .combine)
    }

    private var continueButton: some View {
        Button(action: continueAsOffered) {
            HStack(spacing: 10) {
                if isContinuing {
                    ProgressView().tint(AikuColor.onPrimary)
                }
                Text(ContinueAsCopy.button(offered.firstName))
            }
        }
        .buttonStyle(AuthPrimaryButtonStyle())
        .opacity(isContinuing ? 0.85 : 1)
        .disabled(isContinuing)
        .accessibilityIdentifier("continueAs.continue")
    }

    private var otherAccountLink: some View {
        Button(action: onSignInAsSomeoneElse) {
            Text(L10n.text("Sign in as someone else"))
                .font(.aiku(14, .semibold))
                .foregroundStyle(AikuColor.primary)
                .frame(minHeight: 44)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .disabled(isContinuing)
        .accessibilityIdentifier("continueAs.someoneElse")
    }

    private func continueAsOffered() {
        guard !isContinuing else { return }
        isContinuing = true
        failure = nil
        Task {
            do throws(LoginFailure) {
                try await authStore.continueAs(offered)
            } catch {
                failure = error
            }
            isContinuing = false
        }
    }
}
