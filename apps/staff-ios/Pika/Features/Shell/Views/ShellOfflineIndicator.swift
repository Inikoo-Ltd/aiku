import SwiftUI

struct ShellOfflineIndicator: View {
    let showsNeedYou: Bool
    @Environment(AppRouter.self) private var router
    private let offline = OfflineWork.shared

    var body: some View {
        if let state = OfflineIndicatorState.resolve(
            isOnline: offline.isOnline,
            waiting: offline.waitingCount,
            needYou: offline.needsYouCount,
            showsNeedYou: showsNeedYou
        ) {
            if state.opensConflicts {
                Button {
                    router.open(SystemRoute.conflicts)
                } label: {
                    bar(state)
                }
                .buttonStyle(.plain)
                .accessibilityIdentifier("shell.offlineIndicator.needYou")
            } else {
                bar(state)
                    .accessibilityElement(children: .combine)
                    .accessibilityIdentifier("shell.offlineIndicator")
            }
        }
    }

    private func bar(_ state: OfflineIndicatorState) -> some View {
        let look = Self.look(state.kind)
        return HStack(spacing: 8) {
            look.icon.image
                .font(.system(size: 17))
                .accessibilityHidden(true)
            Text(state.text)
                .font(.aiku(15, .semibold))
                .frame(maxWidth: .infinity, alignment: .leading)
            if state.opensConflicts {
                AppIcon.chevronRight.image
                    .font(.system(size: 14, weight: .semibold))
                    .accessibilityHidden(true)
            }
        }
        .foregroundStyle(look.foreground)
        .padding(.horizontal, 14)
        .padding(.vertical, 12)
        .frame(minHeight: 48)
        .background(look.background, in: RoundedRectangle(cornerRadius: 8))
        .contentShape(Rectangle())
        .padding(.horizontal, 16)
        .padding(.top, 8)
    }

    private static func look(_ kind: OfflineIndicatorKind) -> (icon: AppIcon, foreground: Color, background: Color) {
        switch kind {
        case .offline: (AppIcon.offline, AikuColor.toastText, AikuColor.toastBg)
        case .needYou: (AppIcon.warning, AikuColor.warnInk, AikuColor.warnSoft)
        case .syncing: (AppIcon.sync, AikuColor.text2, AikuColor.surface2)
        }
    }
}
