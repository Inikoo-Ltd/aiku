import SwiftUI

struct WarehouseGateView: View {
    let gate: WarehouseGate
    let onRetry: () -> Void
    let onSignOut: () -> Void
    @State private var toasts = ToastCenter()

    var body: some View {
        Group {
            switch gate {
            case .ready, .loading:
                SystemLoadingDashboardView(caption: "Loading your warehouses…")
            case .offline:
                offline
            case .serverError(let problem):
                serverError(problem)
            case .appKeyRejected:
                failed(message: "Its app key wasn’t accepted. Ask your administrator to check the app’s set-up.", code: nil)
            case .failed(let problem):
                failed(message: problem.message, code: problem.code)
            }
        }
        .environment(toasts)
    }

    private var offline: some View {
        SystemStateScreen {
            SystemStateBody(
                icon: SystemStateIcon(icon: .offline, foreground: AikuColor.text3, background: AikuColor.surface2),
                title: "You’re offline",
                message: Text("No internet connection. Scans and counts are saved on this phone and will sync automatically when you’re back online.")
            ) {
                ErrorHelp(code: .unreachable, alignment: .center)
            }
        } actions: {
            AikuButton("Try again", icon: .retry, action: onRetry)
                .accessibilityIdentifier("warehouses.offline.retry")
        }
    }

    private func serverError(_ problem: LoadProblem) -> some View {
        SystemStateScreen {
            SystemStateBody(
                icon: SystemStateIcon(icon: .server, foreground: AikuColor.danger, background: AikuColor.dangerSoft),
                title: "Something went wrong",
                message: Text("Aiku didn’t respond. Your last action was not saved. Try again in a moment.")
            ) {
                ErrorHelp(code: problem.code ?? .serverError, alignment: .center)
            }
        } actions: {
            AikuButton("Try again", icon: .retry, action: onRetry)
                .accessibilityIdentifier("warehouses.server.retry")
        }
    }

    private func failed(message: String, code: ErrorCode?) -> some View {
        SystemStateScreen {
            SystemStateBody(
                icon: SystemStateIcon(icon: .warning, foreground: AikuColor.warn, background: AikuColor.warnSoft),
                title: "Couldn’t load your warehouses",
                message: Text(L10n.text(message))
            ) {
                if let code {
                    ErrorHelp(code: code, alignment: .center)
                }
            }
        } actions: {
            AikuButton("Try again", icon: .retry, action: onRetry)
                .accessibilityIdentifier("warehouses.failed.retry")
            AikuButton("Sign out", icon: .logout, kind: .danger, action: onSignOut)
                .accessibilityIdentifier("warehouses.failed.signOut")
        }
    }
}
