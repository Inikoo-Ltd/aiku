import SwiftUI
import UIKit

struct VerbaAvatar: View {
    let initials: String
    let colour: Color
    var size: CGFloat = 36
    var isOnline: Bool?
    var isQuiet = false
    var ringColour: Color = VerbaColor.surface

    init(_ person: VerbaPerson, size: CGFloat = 36, showsPresence: Bool = true, ringColour: Color = VerbaColor.surface) {
        initials = person.initials
        colour = VerbaColor.avatarColour(for: person.id)
        self.size = size
        isOnline = showsPresence ? person.isOnline : nil
        isQuiet = showsPresence && person.isQuiet
        self.ringColour = ringColour
    }

    init(initials: String, colourSeed: Int, size: CGFloat = 36, isOnline: Bool? = nil, ringColour: Color = VerbaColor.surface) {
        self.initials = initials
        colour = VerbaColor.avatarColour(for: colourSeed)
        self.size = size
        self.isOnline = isOnline
        self.ringColour = ringColour
    }

    var body: some View {
        Text(verbatim: initials)
            .font(.system(size: size * 0.36, weight: .bold))
            .foregroundStyle(.white)
            .frame(width: size, height: size)
            .background(colour, in: RoundedRectangle(cornerRadius: size * 0.22))
            .overlay(alignment: .bottomTrailing) {
                if let isOnline {
                    Circle()
                        .fill(isQuiet ? VerbaColor.quiet : isOnline ? VerbaColor.online : VerbaColor.faint)
                        .frame(width: max(8, size * 0.26), height: max(8, size * 0.26))
                        .overlay(Circle().strokeBorder(ringColour, lineWidth: 2))
                        .offset(x: 3, y: 3)
                }
            }
            .accessibilityHidden(true)
    }
}

struct VerbaCountBadge: View {
    let count: Int
    var isMention = false
    var isQuiet = false

    var body: some View {
        Text(verbatim: isMention ? (count > 1 ? "@\(count)" : "@") : "\(count)")
            .font(.system(size: 11, weight: .bold))
            .foregroundStyle(isQuiet ? VerbaColor.sidebarStrong : .white)
            .padding(.horizontal, 5)
            .frame(minWidth: 18, minHeight: 18)
            .background(isQuiet ? VerbaColor.sidebarStrong.opacity(0.25) : VerbaColor.badge, in: Capsule())
    }
}

struct VerbaHeaderBar<Leading: View, Trailing: View>: View {
    var isDark = true
    @ViewBuilder var leading: Leading
    @ViewBuilder var trailing: Trailing

    var body: some View {
        HStack(spacing: 12) {
            leading
            Spacer(minLength: 8)
            trailing
        }
        .padding(.horizontal, 14)
        .frame(height: 52)
        .background(isDark ? VerbaColor.sidebar : VerbaColor.surface)
        .overlay(alignment: .bottom) {
            Rectangle().fill(isDark ? VerbaColor.sidebarBorder : VerbaColor.line).frame(height: 1)
        }
    }
}

struct VerbaIconButton: View {
    let systemName: String
    let label: String
    var tint: Color = VerbaColor.sidebarText
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            Image(systemName: systemName)
                .font(.system(size: 18, weight: .regular))
                .foregroundStyle(tint)
                .frame(width: 44, height: 44)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(L10n.text(label))
    }
}

struct VerbaPrimaryButton: View {
    let title: String
    var systemImage: String?
    var isCompact = false
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            HStack(spacing: 6) {
                if let systemImage {
                    Image(systemName: systemImage)
                }
                Text(L10n.text(title))
            }
            .font(.system(size: isCompact ? 14 : 15, weight: .bold))
            .foregroundStyle(.white)
            .padding(.horizontal, isCompact ? 12 : 16)
            .frame(minHeight: isCompact ? 34 : 44)
            .background(VerbaColor.primary, in: RoundedRectangle(cornerRadius: 8))
        }
        .buttonStyle(.plain)
    }
}

struct VerbaSecondaryButton: View {
    let title: String
    var systemImage: String?
    var tint: Color = VerbaColor.text
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            HStack(spacing: 6) {
                if let systemImage {
                    Image(systemName: systemImage)
                }
                Text(L10n.text(title))
            }
            .font(.system(size: 14, weight: .semibold))
            .foregroundStyle(tint)
            .padding(.horizontal, 12)
            .frame(minHeight: 34)
            .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 8))
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
        }
        .buttonStyle(.plain)
    }
}

struct VerbaSheetRow: View {
    let systemImage: String
    let title: String
    var tint: Color = VerbaColor.text
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            HStack(spacing: 14) {
                Image(systemName: systemImage)
                    .font(.system(size: 17))
                    .foregroundStyle(tint == VerbaColor.text ? VerbaColor.muted : tint)
                    .frame(width: 24)
                Text(L10n.text(title))
                    .font(.system(size: 16))
                    .foregroundStyle(tint)
                Spacer()
            }
            .frame(minHeight: 46)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }
}

struct VerbaSheet<Content: View>: View {
    var title: String?
    @ViewBuilder var content: Content

    var body: some View {
        VStack(alignment: .leading, spacing: 4) {
            if let title {
                Text(L10n.text(title))
                    .font(.system(size: 18, weight: .bold))
                    .foregroundStyle(VerbaColor.text)
                    .padding(.bottom, 8)
            }
            content
        }
        .padding(.horizontal, 20)
        .padding(.top, 24)
        .padding(.bottom, 12)
        .frame(maxWidth: .infinity, alignment: .leading)
    }
}

struct VerbaSheetDivider: View {
    var body: some View {
        Rectangle().fill(VerbaColor.line).frame(height: 1).padding(.vertical, 6)
    }
}

extension View {
    func verbaSheet<SheetContent: View>(isPresented: Binding<Bool>, isDark: Bool = false, @ViewBuilder content: @escaping () -> SheetContent) -> some View {
        sheet(isPresented: isPresented) {
            VerbaFittedSheet(isDark: isDark) { content() }
        }
    }

    func verbaSheet<Item: Identifiable, SheetContent: View>(item: Binding<Item?>, isDark: Bool = false, @ViewBuilder content: @escaping (Item) -> SheetContent) -> some View {
        sheet(item: item) { value in
            VerbaFittedSheet(isDark: isDark) { content(value) }
        }
    }
}

private struct VerbaFittedSheet<SheetContent: View>: View {
    var isDark = false
    @ViewBuilder var content: SheetContent
    @State private var height: CGFloat = 320

    var body: some View {
        ScrollView {
            content
                .onGeometryChange(for: CGFloat.self) { proxy in
                    proxy.size.height
                } action: { newValue in
                    height = newValue
                }
        }
        .scrollBounceBehavior(.basedOnSize)
        .presentationDetents([.height(min(max(height, 160), 720))])
        .presentationDragIndicator(.visible)
        .presentationBackground(isDark ? VerbaColor.callSheet : VerbaColor.surface)
        .presentationCornerRadius(16)
        .environment(\.colorScheme, isDark ? .dark : colorScheme)
    }

    @Environment(\.colorScheme) private var colorScheme
}

struct VerbaLoadProblem: View {
    let message: String
    let onRetry: () -> Void

    var body: some View {
        VStack(spacing: 10) {
            Text(verbatim: message)
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.muted)
                .multilineTextAlignment(.center)
            VerbaSecondaryButton(title: "Try again", action: onRetry)
        }
        .frame(maxWidth: .infinity)
        .padding(.vertical, 40)
        .padding(.horizontal, 24)
    }
}

struct VerbaDeskPhoto: View {
    let name: String
    let url: String?
    var size: CGFloat = 36

    var body: some View {
        Group {
            if let url {
                VerbaRemoteImage(url: url)
            } else {
                Text(verbatim: Self.initials(of: name))
                    .font(.system(size: size * 0.36, weight: .bold))
                    .foregroundStyle(.white)
                    .frame(maxWidth: .infinity, maxHeight: .infinity)
                    .background(VerbaColor.avatarColour(for: 0))
            }
        }
        .frame(width: size, height: size)
        .clipShape(Circle())
        .accessibilityHidden(true)
    }

    static func initials(of name: String) -> String {
        name.split(separator: " ").prefix(2).compactMap(\.first).map(String.init).joined().uppercased()
    }

    static func upload(from data: Data) -> UploadFile? {
        guard let image = UIImage(data: data) else { return nil }
        let longest = max(image.size.width, image.size.height)
        let scale = min(1, 1024 / max(longest, 1))
        let target = CGSize(width: image.size.width * scale, height: image.size.height * scale)
        let format = UIGraphicsImageRendererFormat()
        format.scale = 1
        let resized = UIGraphicsImageRenderer(size: target, format: format).image { _ in
            image.draw(in: CGRect(origin: .zero, size: target))
        }
        for quality in [0.85, 0.7, 0.5] {
            if let jpeg = resized.jpegData(compressionQuality: quality), jpeg.count <= 2_000_000 {
                return UploadFile(name: "v-desk-photo.jpg", mimeType: "image/jpeg", data: jpeg)
            }
        }
        return nil
    }
}

struct VerbaMeAvatar: View {
    let person: VerbaPerson
    var size: CGFloat = 30
    var ringColour: Color = VerbaColor.sidebar
    var showsPresence = true

    private var statusEmoji: String? {
        guard let emoji = person.statusEmoji, !emoji.isEmpty else { return nil }
        if let until = person.statusUntil, until <= .now { return nil }
        return emoji
    }

    var body: some View {
        VerbaAvatar(person, size: size, showsPresence: showsPresence && statusEmoji == nil, ringColour: ringColour)
            .overlay(alignment: .bottomTrailing) {
                if let statusEmoji {
                    Text(verbatim: statusEmoji)
                        .font(.system(size: max(10, size * 0.34)))
                        .padding(1)
                        .background(ringColour, in: Circle())
                        .offset(x: 4, y: 4)
                        .accessibilityHidden(true)
                }
            }
    }
}

struct VerbaPulsingDot: View {
    var colour: Color = VerbaColor.badge
    var size: CGFloat = 9
    var isPulsing = true
    @State private var isExpanded = false

    var body: some View {
        Circle()
            .fill(colour)
            .frame(width: size, height: size)
            .background {
                Circle()
                    .fill(colour.opacity(isPulsing ? 0.45 : 0))
                    .scaleEffect(isExpanded ? 2.2 : 1)
                    .opacity(isExpanded ? 0 : 1)
            }
            .onAppear {
                guard isPulsing else { return }
                withAnimation(.easeOut(duration: 1.4).repeatForever(autoreverses: false)) {
                    isExpanded = true
                }
            }
            .accessibilityHidden(true)
    }
}

struct VerbaTag: View {
    let text: String
    var isOnSidebar = false

    var body: some View {
        Text(verbatim: text)
            .font(.system(size: 11, weight: .semibold))
            .foregroundStyle(isOnSidebar ? VerbaColor.sidebarText : VerbaColor.muted)
            .lineLimit(1)
            .padding(.horizontal, 6)
            .padding(.vertical, 1)
            .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(isOnSidebar ? VerbaColor.sidebarBorder : VerbaColor.lineStrong))
    }
}
