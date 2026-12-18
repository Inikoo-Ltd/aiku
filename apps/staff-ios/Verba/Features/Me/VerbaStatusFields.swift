import SwiftUI

struct VerbaStatusEmojiButton: View {
    @Binding var emoji: String?
    @State private var isPicking = false

    var body: some View {
        Button {
            isPicking = true
        } label: {
            Group {
                if let emoji {
                    Text(verbatim: emoji).font(.system(size: 18))
                } else {
                    Image(systemName: "face.smiling").font(.system(size: 18)).foregroundStyle(VerbaColor.muted)
                }
            }
            .frame(width: 36, height: 44)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(L10n.text("Choose an emoji"))
        .verbaSheet(isPresented: $isPicking) {
            VerbaEmojiPickerSheet { picked in
                emoji = picked
                isPicking = false
            }
        }
    }
}

struct VerbaStatusUntilPicker: View {
    @Binding var until: Date

    var body: some View {
        DatePicker(L10n.text("Clear after"), selection: $until, in: Date()..., displayedComponents: [.date, .hourAndMinute])
            .labelsHidden()
            .environment(\.locale, L10n.formatLocale)
            .frame(maxWidth: .infinity, minHeight: 44, alignment: .leading)
    }
}
