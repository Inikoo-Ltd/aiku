import SwiftUI

struct ShellOutlineTag: View {
    let text: String

    var body: some View {
        Text(L10n.text(text))
            .font(.aiku(11, .semibold))
            .foregroundStyle(AikuColor.text3)
            .lineLimit(1)
            .padding(.horizontal, 6)
            .padding(.vertical, 2)
            .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(AikuColor.borderStrong))
    }
}

struct ShellValueRow: View {
    let title: String
    var value: String?
    var valueTone: Tone?
    var action: (() -> Void)?

    var body: some View {
        if let action {
            Button(action: action) { label }
                .buttonStyle(.plain)
        } else {
            label
        }
    }

    private var label: some View {
        HStack(spacing: 12) {
            Text(L10n.text(title))
                .font(.aiku(15))
                .foregroundStyle(AikuColor.text)
                .frame(maxWidth: .infinity, alignment: .leading)
            if let value {
                Text(L10n.text(value))
                    .font(.aiku(14))
                    .foregroundStyle(valueTone?.foreground ?? AikuColor.text3)
                    .multilineTextAlignment(.trailing)
                    .lineLimit(2)
                    .minimumScaleFactor(0.9)
                    .fixedSize(horizontal: false, vertical: true)
            }
            if action != nil {
                AppIcon.chevronRight.image
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(AikuColor.faint)
                    .accessibilityHidden(true)
            }
        }
        .padding(.horizontal, 16)
        .frame(minHeight: 52)
        .contentShape(Rectangle())
    }
}

struct ShellRadioDot: View {
    let isOn: Bool

    var body: some View {
        Circle()
            .strokeBorder(isOn ? AikuColor.primary : AikuColor.borderStrong, lineWidth: isOn ? 7 : 2)
            .background(Circle().fill(AikuColor.surface))
            .frame(width: 22, height: 22)
            .accessibilityHidden(true)
    }
}

struct ShellGroupHeading: View {
    let title: String
    var icon: AppIcon?
    var note: String?

    var body: some View {
        HStack(spacing: 8) {
            if let icon {
                icon.image
                    .font(.system(size: 14))
                    .accessibilityHidden(true)
            }
            Text(L10n.text(title).uppercased(with: LanguageStore.shared.locale))
                .font(.aiku(12, .bold))
                .tracking(0.7)
                .accessibilityAddTraits(.isHeader)
            Spacer(minLength: 8)
            if let note {
                Text(L10n.text(note))
                    .font(.aiku(11, .semibold))
                    .foregroundStyle(AikuColor.text4)
            }
        }
        .foregroundStyle(AikuColor.text3)
        .padding(.horizontal, 4)
    }
}
