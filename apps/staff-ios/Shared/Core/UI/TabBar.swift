import SwiftUI

struct TabBarContainer<Items: View>: View {
    @ViewBuilder var items: Items

    var body: some View {
        HStack(alignment: .top, spacing: 0) {
            items
        }
        .padding(.horizontal, 8)
        .padding(.top, 8)
        .padding(.bottom, 4)
        .frame(maxWidth: .infinity)
        .background(AikuColor.nav.ignoresSafeArea(edges: .bottom))
    }
}

struct TabBarItem: View {
    let title: String
    let icon: AppIcon
    var badge = 0
    let isSelected: Bool
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            VStack(spacing: 4) {
                icon.image
                    .font(.system(size: 21, weight: .regular))
                    .frame(height: 24)
                    .overlay(alignment: .topTrailing) {
                        if badge > 0 {
                            CountBadge(count: badge).offset(x: 14, y: -6)
                        }
                    }
                Text(Hyphenation.softHyphens(in: L10n.text(title), locale: L10n.formatLocale))
                    .font(.aiku(11, .semibold))
                    .lineLimit(2)
                    .multilineTextAlignment(.center)
                    .fixedSize(horizontal: false, vertical: true)
            }
            .foregroundStyle(isSelected ? AikuColor.navAccent : AikuColor.onNav2)
            .frame(maxWidth: .infinity, minHeight: 52)
            .background(isSelected ? AikuColor.navAct : .clear, in: RoundedRectangle(cornerRadius: 8))
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(isSelected ? AikuColor.navRing : .clear))
            .padding(.horizontal, 4)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .frame(maxWidth: .infinity)
        .padding(.top, 4)
        .accessibilityLabel(badge > 0 ? "\(L10n.text(title)), \(badge)" : L10n.text(title))
        .accessibilityAddTraits(isSelected ? .isSelected : [])
        .accessibilityIdentifier("tab.\(title)")
    }
}
