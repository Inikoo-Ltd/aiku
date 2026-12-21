import SwiftUI

struct VerbaChatHistoryView: View {
    let chat: VerbaChat?
    private let store = VerbaStore.shared

    var body: some View {
        let events = (chat?.memberEvents ?? []).filter { $0.what != nil }
        ScrollView {
            VStack(alignment: .leading, spacing: 0) {
                Text(chat?.isOpenChannel == true ? "Open now: anyone in aiku can find it and join." : "Private now: only invited people can see it.")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                    .padding(.bottom, 10)
                if events.isEmpty {
                    Text("Nothing recorded yet.")
                        .font(.system(size: 14))
                        .foregroundStyle(VerbaColor.muted)
                }
                ForEach(Array(events.enumerated()), id: \.offset) { _, event in
                    VStack(alignment: .leading, spacing: 2) {
                        HStack(alignment: .firstTextBaseline, spacing: 6) {
                            Text(verbatim: event.whoID.flatMap(store.person)?.name ?? event.who ?? L10n.text("Someone"))
                                .font(.system(size: 15, weight: .bold))
                                .foregroundStyle(VerbaColor.text)
                            Text(L10n.text(event.what ?? ""))
                                .font(.system(size: 15, weight: event.kind == "opened" ? .semibold : .regular))
                                .foregroundStyle(event.kind == "opened" ? Color(hex: 0xB45309) : VerbaColor.textSoft)
                            if let subject = event.subjectID.flatMap(store.person)?.name ?? event.subject, !subject.isEmpty {
                                Text(verbatim: subject)
                                    .font(.system(size: 15))
                                    .foregroundStyle(VerbaColor.text)
                            }
                        }
                        if let at = event.at {
                            Text(verbatim: Self.when(at))
                                .font(.system(size: 12))
                                .foregroundStyle(VerbaColor.muted)
                        }
                    }
                    .frame(maxWidth: .infinity, minHeight: 44, alignment: .leading)
                    .padding(.vertical, 4)
                    .overlay(alignment: .bottom) {
                        Rectangle().fill(VerbaColor.line).frame(height: 1)
                    }
                    .accessibilityElement(children: .combine)
                }
            }
            .padding(16)
        }
    }

    private static func when(_ date: Date) -> String {
        let formatter = DateFormatter()
        formatter.locale = L10n.formatLocale
        formatter.dateFormat = L10n.datePattern("d MMM yyyy, HH:mm")
        return formatter.string(from: date)
    }
}
