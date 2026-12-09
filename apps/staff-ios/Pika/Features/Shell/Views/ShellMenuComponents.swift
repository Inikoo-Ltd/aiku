import SwiftUI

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

struct ShellWarehouseRow: View {
    let label: String
    let lines: [String]
    var showsIcon = true
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            HStack(spacing: 12) {
                if showsIcon {
                    AppIcon.faWarehouseAlt.image
                        .font(.system(size: 19))
                        .foregroundStyle(AikuColor.ink)
                        .accessibilityHidden(true)
                }
                VStack(alignment: .leading, spacing: 2) {
                    Text(L10n.text(label))
                        .font(.aiku(12))
                        .foregroundStyle(AikuColor.text3)
                    let shownLines = lines.filter { !$0.isEmpty }
                    if shownLines.isEmpty {
                        SkeletonBlock(width: 180, height: 14)
                            .padding(.vertical, 3)
                    } else {
                        ForEach(Array(shownLines.enumerated()), id: \.offset) { _, line in
                            Text(line)
                                .font(.aiku(15, .semibold))
                                .foregroundStyle(AikuColor.text)
                                .lineLimit(2)
                                .minimumScaleFactor(0.85)
                        }
                    }
                }
                .multilineTextAlignment(.leading)
                .frame(maxWidth: .infinity, alignment: .leading)
                Text("Change")
                    .font(.aiku(14, .semibold))
                    .foregroundStyle(AikuColor.link)
            }
            .padding(.horizontal, 14)
            .padding(.vertical, 8)
            .frame(minHeight: 56)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityHint("Change organisation and warehouse")
        .accessibilityIdentifier("shell.changeWarehouse")
    }
}
