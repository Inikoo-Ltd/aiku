import SwiftUI

struct VerbaSearchView: View {
    @Environment(AppRouter.self) private var router
    @State private var query = ""
    @FocusState private var isFocused: Bool
    private let store = VerbaStore.shared

    var body: some View {
        VStack(spacing: 0) {
            HStack(spacing: 6) {
                VerbaIconButton(systemName: "arrow.left", label: "Back", tint: VerbaColor.text) {
                    router.back()
                }
                TextField(L10n.text("Search, or try from: in: has: mentions: before: after:"), text: $query)
                    .font(.system(size: 15))
                    .focused($isFocused)
                    .submitLabel(.search)
            }
            .padding(.horizontal, 8)
            .frame(minHeight: 56)
            .overlay(alignment: .bottom) {
                Rectangle().fill(VerbaColor.line).frame(height: 1)
            }
            ScrollView {
                VStack(alignment: .leading, spacing: 8) {
                    if query.trimmingCharacters(in: .whitespaces).isEmpty {
                        suggestions
                    } else {
                        results
                    }
                }
                .padding(16)
            }
        }
        .background(VerbaColor.surface)
        .verbaStatusBar(onDarkHeader: false)
        .onAppear { isFocused = true }
    }

    private var suggestions: some View {
        VStack(alignment: .leading, spacing: 8) {
            ScrollView(.horizontal, showsIndicators: false) {
                HStack(spacing: 6) {
                    chip("From me", systemImage: "person")
                    chip("Mentions me", systemImage: "at")
                    chip("Has a file", systemImage: "paperclip")
                    chip("Has a link", systemImage: "link")
                }
            }
            heading("Unread")
            ForEach(store.chats.filter { $0.unread > 0 && !$0.isMuted }.prefix(3)) { chat in
                chatRow(chat)
            }
            heading("Recent places")
            ForEach(store.chats.filter { $0.kind == .ops }.prefix(2)) { chat in
                chatRow(chat)
            }
            heading("Filters")
            filterRow("From a specific person", syntax: "from: person", systemImage: "person")
            filterRow("In a chat, V-Ops chat or V-Desk", syntax: "in: chat", systemImage: "number")
            filterRow("Has a file or a link", syntax: "has: file or link", systemImage: "paperclip")
            filterRow("Mentions a specific person", syntax: "mentions: person", systemImage: "at")
            filterRow("Before a date", syntax: "before: date", systemImage: "calendar")
            filterRow("After a date", syntax: "after: date", systemImage: "calendar")
        }
    }

    private var results: some View {
        let found = store.messages.flatMap { chatID, list in
            list.filter { $0.body.localizedCaseInsensitiveContains(query) }.map { (chatID, $0) }
        }
        return VStack(alignment: .leading, spacing: 10) {
            if found.isEmpty {
                Text("Nothing found")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
            }
            ForEach(found, id: \.1.id) { chatID, message in
                Button {
                    router.replace(with: VerbaRoute.chat(id: chatID))
                } label: {
                    HStack(alignment: .top, spacing: 10) {
                        if let author = store.person(message.authorID) {
                            VerbaAvatar(author, size: 32, showsPresence: false)
                        }
                        VStack(alignment: .leading, spacing: 3) {
                            HStack(spacing: 6) {
                                Text(verbatim: store.person(message.authorID)?.name ?? "").font(.system(size: 13, weight: .bold))
                                Text(verbatim: store.chat(chatID).map(store.title(of:)) ?? "").font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
                                Spacer()
                                Text(verbatim: "\(message.day) \(message.time)").font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
                            }
                            Text(highlighted(message.body))
                                .font(.system(size: 14))
                                .multilineTextAlignment(.leading)
                        }
                        .foregroundStyle(VerbaColor.text)
                    }
                    .padding(12)
                    .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
                }
                .buttonStyle(.plain)
            }
        }
    }

    private func highlighted(_ text: String) -> AttributedString {
        var attributed = AttributedString(text)
        if let range = attributed.range(of: query, options: .caseInsensitive) {
            attributed[range].backgroundColor = VerbaColor.cautionSoft
        }
        return attributed
    }

    private func chip(_ title: String, systemImage: String) -> some View {
        Label(L10n.text(title), systemImage: systemImage)
            .font(.system(size: 13, weight: .semibold))
            .foregroundStyle(VerbaColor.textSoft)
            .padding(.horizontal, 10)
            .frame(minHeight: 30)
            .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(VerbaColor.lineStrong))
    }

    private func heading(_ title: String) -> some View {
        Text(L10n.text(title).uppercased())
            .font(.system(size: 11, weight: .bold))
            .foregroundStyle(VerbaColor.muted)
            .padding(.top, 10)
    }

    private func chatRow(_ chat: VerbaChat) -> some View {
        Button {
            router.replace(with: VerbaRoute.chat(id: chat.id))
        } label: {
            HStack(spacing: 10) {
                if let personID = chat.directPersonID, let person = store.person(personID) {
                    VerbaAvatar(person, size: 30, showsPresence: false)
                } else {
                    Image(systemName: "number")
                        .foregroundStyle(VerbaColor.muted)
                        .frame(width: 30, height: 30)
                        .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 6))
                }
                Text(verbatim: store.title(of: chat)).font(.system(size: 14, weight: .bold)).foregroundStyle(VerbaColor.text)
                Spacer()
                if chat.unread > 0 {
                    VerbaCountBadge(count: chat.unread)
                }
            }
            .frame(minHeight: 44)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }

    private func filterRow(_ title: String, syntax: String, systemImage: String) -> some View {
        Button {
            query = syntax.components(separatedBy: " ").first.map { "\($0) " } ?? ""
        } label: {
            HStack(spacing: 10) {
                Image(systemName: systemImage).foregroundStyle(VerbaColor.muted).frame(width: 24)
                Text(L10n.text(title)).font(.system(size: 14)).foregroundStyle(VerbaColor.text)
                Spacer()
                Text(verbatim: syntax).font(.system(size: 12, design: .monospaced)).foregroundStyle(VerbaColor.muted)
            }
            .frame(minHeight: 40)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }
}
