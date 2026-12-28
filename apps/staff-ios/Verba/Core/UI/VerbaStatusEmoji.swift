import SwiftUI

struct VerbaStatusEmoji: View {
    let person: VerbaPerson?
    var size: CGFloat = 13

    var body: some View {
        if let person, !person.isApp, !person.nameMarks.isEmpty {
            HStack(spacing: 2) {
                ForEach(person.nameMarks, id: \.self) { mark in
                    Text(verbatim: mark.emoji)
                        .font(.system(size: size))
                        .accessibilityLabel(Text(verbatim: mark.label.isEmpty ? mark.emoji : mark.label))
                }
            }
            .fixedSize()
        }
    }
}
