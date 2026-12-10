import SwiftUI

enum ShellMenuBadge: Hashable, Sendable {
    case pill(Chip)
    case fulfilmentTag
}

struct ShellMenuRow: View {
    let title: String
    var subtitle: String?
    var subtitleTone: Tone?
    let icon: AppIcon
    var iconTone: Tone = .info
    var badge: ShellMenuBadge?
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            HStack(spacing: 12) {
                IconTile(icon, tone: iconTone, size: 36, radius: 8)
                VStack(alignment: .leading, spacing: 2) {
                    Text(L10n.text(title))
                        .font(.aiku(15, .semibold))
                        .foregroundStyle(AikuColor.text)
                    if let subtitle {
                        Text(L10n.text(subtitle))
                            .font(.aiku(12))
                            .foregroundStyle(subtitleTone?.foreground ?? AikuColor.text3)
                    }
                }
                .multilineTextAlignment(.leading)
                .frame(maxWidth: .infinity, alignment: .leading)
                if let badge {
                    ShellMenuBadgeView(badge: badge)
                }
                AppIcon.chevronRight.image
                    .font(.system(size: 14, weight: .semibold))
                    .foregroundStyle(AikuColor.faint)
                    .accessibilityHidden(true)
            }
            .padding(.horizontal, 16)
            .padding(.vertical, 6)
            .frame(minHeight: 56)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }
}

struct ShellMenuBadgeView: View {
    let badge: ShellMenuBadge

    var body: some View {
        switch badge {
        case .pill(let chip):
            StatusChip(chip, style: .pill)
        case .fulfilmentTag:
            ShellOutlineTag(text: "Fulfilment")
        }
    }
}
