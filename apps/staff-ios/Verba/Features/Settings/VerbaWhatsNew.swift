import SwiftUI

struct VerbaWhatsNewSheet: View {
    var note: VerbaReleaseNote = VerbaReleases.latest
    let onClose: () -> Void
    @State private var showsEarlier = false

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 14) {
                HStack(spacing: 8) {
                    Text("What's new").font(.system(size: 16, weight: .black)).foregroundStyle(VerbaColor.text)
                    Text(verbatim: note.date).font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
                    Spacer()
                    VerbaIconButton(systemName: "xmark", label: "Close", tint: VerbaColor.muted, action: onClose)
                }
                banner(note)
                section("New", tint: VerbaColor.accent, items: note.added)
                section("Fixed", tint: Color(hex: 0x1F9D55), items: note.fixed)
                if showsEarlier {
                    ForEach(VerbaReleases.notes.dropFirst()) { earlier in
                        banner(earlier)
                        ForEach(earlier.highlights, id: \.self) { line in
                            Label(L10n.text(line), systemImage: "circle.fill")
                                .labelStyle(VerbaBulletLabelStyle())
                                .font(.system(size: 14))
                                .foregroundStyle(VerbaColor.textSoft)
                        }
                    }
                } else {
                    HStack(spacing: 4) {
                        Text("Missed an update?")
                        Button("See earlier updates") { withAnimation { showsEarlier = true } }
                            .foregroundStyle(VerbaColor.link)
                    }
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                    .padding(12)
                    .frame(maxWidth: .infinity, alignment: .leading)
                    .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 8))
                }
            }
            .padding(20)
        }
        .background(VerbaColor.surface)
        .onAppear { VerbaSettings.shared.seenReleaseVersion = VerbaReleases.latest.version }
    }

    private func banner(_ note: VerbaReleaseNote) -> some View {
        VStack(alignment: .leading, spacing: 4) {
            Text(L10n.text(note.headline)).font(.system(size: 18, weight: .black))
            Text(L10n.format("Verba %@", note.version)).font(.system(size: 12))
        }
        .foregroundStyle(.white)
        .padding(16)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(LinearGradient(colors: [Color(hex: 0x7C5CFF), Color(hex: 0x4B2AA8)], startPoint: .topLeading, endPoint: .bottomTrailing), in: RoundedRectangle(cornerRadius: 8))
    }

    @ViewBuilder
    private func section(_ title: String, tint: Color, items: [VerbaReleaseNote.Item]) -> some View {
        if !items.isEmpty {
            VStack(alignment: .leading, spacing: 8) {
                HStack(spacing: 8) {
                    Text(L10n.text(title)).font(.system(size: 13, weight: .black)).foregroundStyle(tint)
                    Rectangle().fill(tint.opacity(0.45)).frame(height: 1)
                }
                ForEach(items, id: \.self) { item in
                    (Text(L10n.text(item.title)).fontWeight(.heavy) + Text(verbatim: " ") + Text(L10n.text(item.text)))
                        .font(.system(size: 14))
                        .foregroundStyle(VerbaColor.textSoft)
                }
            }
        }
    }
}

struct VerbaUpdateCard: View {
    private let appVersions = AppVersionStore.shared

    var body: some View {
        if case .available(_, let latestVersionName, let updateURL) = appVersions.banner {
            HStack(spacing: 12) {
                Image(systemName: "arrow.down.circle.fill")
                    .font(.system(size: 26))
                    .foregroundStyle(VerbaColor.accent)
                VStack(alignment: .leading, spacing: 2) {
                    Text(L10n.format("Verba %@ is ready", latestVersionName))
                        .font(.system(size: 14, weight: .bold))
                        .foregroundStyle(VerbaColor.text)
                    Text(updateURL == nil ? "Ask your supervisor to install it when convenient." : "Update when you have a moment.")
                        .font(.system(size: 13))
                        .foregroundStyle(VerbaColor.muted)
                }
                Spacer(minLength: 4)
                if let updateURL {
                    VerbaUpdateButton(updateURL: updateURL)
                }
                Button {
                    appVersions.dismissBanner()
                } label: {
                    Image(systemName: "xmark")
                        .font(.system(size: 13, weight: .semibold))
                        .foregroundStyle(VerbaColor.muted)
                        .frame(width: 32, height: 44)
                }
                .buttonStyle(.plain)
                .accessibilityLabel("Later")
            }
            .padding(.leading, 12)
            .padding(.vertical, 8)
            .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 12))
            .shadow(color: .black.opacity(0.12), radius: 12, y: 4)
            .padding(.horizontal, 12)
            .padding(.bottom, 8)
            .transition(.move(edge: .bottom).combined(with: .opacity))
        }
    }
}

struct VerbaUpdateButton: View {
    let updateURL: URL
    @Environment(\.openURL) private var openURL
    @Environment(ToastCenter.self) private var toasts

    var body: some View {
        VerbaPrimaryButton(title: "Update", isCompact: true) {
            openURL(updateURL) { accepted in
                if !accepted {
                    toasts.show("No app on this phone can open the update link.", tone: .danger)
                }
            }
        }
    }
}
