import SwiftUI

struct VerbaChatWallpaperSheet: View {
    let chatID: String
    let onClose: () -> Void
    @Environment(ToastCenter.self) private var toasts
    @State private var isSaving = false
    @State private var problem: String?
    private let store = VerbaStore.shared
    private let settings = VerbaSettings.shared

    private var chat: VerbaChat? { store.chat(chatID) }

    private var shown: VerbaChatWallpaper {
        chat?.wallpaper ?? VerbaChatWallpaper(pattern: settings.wallpaperPattern, colourHex: settings.wallpaperHex)
    }

    var body: some View {
        VerbaSheet(title: "Wallpaper for this chat") {
            Text("Only you see it, and only in this chat.")
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
                .padding(.bottom, 10)
            VerbaWallpaper(pattern: shown.pattern, colourHex: shown.colourHex ?? settings.wallpaperHex)
                .frame(height: 90)
                .clipShape(RoundedRectangle(cornerRadius: 8))
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
            VerbaSettingsHeading(title: "Wallpaper pattern")
            FlowLayout(spacing: 6, lineSpacing: 6) {
                VerbaChoiceChip(title: VerbaWallpaperPattern.plain.title, isOn: chat?.wallpaper != nil && shown.pattern == .plain) {
                    save(pattern: "none", colour: colourKey(of: shown.colourHex))
                }
                ForEach(store.wallpaperPatterns, id: \.key) { pattern in
                    VerbaChoiceChip(title: patternTitle(pattern), isOn: chat?.wallpaper != nil && shown.pattern.rawValue == pattern.key) {
                        save(pattern: pattern.key, colour: colourKey(of: shown.colourHex))
                    }
                }
            }
            VerbaSettingsHeading(title: "Wallpaper colour")
            FlowLayout(spacing: 0, lineSpacing: 0) {
                ForEach(store.wallpaperColours, id: \.key) { colour in
                    if let hex = VerbaChatWallpaper.hex(colour.hex) {
                        VerbaSwatch(hex: hex, isOn: chat?.wallpaper?.colourHex == hex, label: L10n.text("Wallpaper colour")) {
                            save(pattern: chat?.wallpaper == nil ? patternKey(settings.wallpaperPattern) : patternKey(shown.pattern), colour: colour.key)
                        }
                    }
                }
            }
            if let problem {
                Text(verbatim: problem)
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(VerbaColor.badge)
                    .padding(.top, 6)
            }
            HStack(spacing: 10) {
                if chat?.wallpaper != nil {
                    VerbaSecondaryButton(title: "Use my general wallpaper") {
                        save(pattern: nil, colour: nil)
                    }
                    .accessibilityIdentifier("verba.wallpaper.reset")
                }
                Spacer()
                VerbaPrimaryButton(title: "Done", isCompact: true, action: onClose)
            }
            .padding(.top, 14)
            .disabled(isSaving)
        }
        .onAppear { store.markWallpapersSeen() }
    }

    private func patternTitle(_ pattern: VerbaAPIWallpaperPattern) -> String {
        let title = L10n.text(pattern.label ?? pattern.key)
        return pattern.isNew == true ? L10n.format("%@ · New", title) : title
    }

    private func patternKey(_ pattern: VerbaWallpaperPattern) -> String {
        pattern == .plain || !store.wallpaperPatterns.contains(where: { $0.key == pattern.rawValue }) ? "none" : pattern.rawValue
    }

    private func colourKey(of hex: UInt32?) -> String {
        store.wallpaperColours.first { VerbaChatWallpaper.hex($0.hex) == hex }?.key ?? "none"
    }

    private func save(pattern: String?, colour: String?) {
        isSaving = true
        problem = nil
        Task {
            problem = await store.setWallpaper(of: chatID, pattern: pattern, colour: colour)
            isSaving = false
        }
    }
}
