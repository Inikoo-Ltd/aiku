import SwiftUI

struct VerbaBrowseDesksSheet: View {
    enum Mode: Hashable {
        case browse, newPublic, newPrivate

        var title: String {
            switch self {
            case .browse: "Browse V·Desks"
            case .newPublic: "New public V·Desk"
            case .newPrivate: "New private V·Desk"
            }
        }
    }

    var startsWith: Mode = .browse
    let onOpen: (String) -> Void
    @Environment(\.dismiss) private var dismiss
    @Environment(ToastCenter.self) private var toasts
    @State private var mode: Mode = .browse
    @State private var query = ""
    @State private var name = ""
    @State private var topic = ""
    @State private var error: String?
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: "V·Desks") {
            HStack(spacing: 16) {
                ForEach([Mode.browse, .newPublic, .newPrivate], id: \.self) { option in
                    Button {
                        mode = option
                        error = nil
                    } label: {
                        Text(L10n.text(option.title))
                            .font(.system(size: 13, weight: mode == option ? .bold : .regular))
                            .foregroundStyle(mode == option ? VerbaColor.text : VerbaColor.muted)
                            .frame(minHeight: 36)
                            .overlay(alignment: .bottom) {
                                if mode == option {
                                    Rectangle().fill(VerbaColor.accent).frame(height: 2)
                                }
                            }
                    }
                    .buttonStyle(.plain)
                    .accessibilityAddTraits(mode == option ? .isSelected : [])
                }
            }
            .padding(.bottom, 8)
            if mode == .browse {
                browse
            } else {
                newDesk
            }
        }
        .onAppear { mode = startsWith }
    }

    private var browse: some View {
        VStack(alignment: .leading, spacing: 8) {
            searchField
            ForEach(shownDesks) { desk in
                HStack(spacing: 10) {
                    VStack(alignment: .leading, spacing: 1) {
                        Text(verbatim: "# \(desk.title)").font(.system(size: 14, weight: .bold)).foregroundStyle(VerbaColor.text)
                        Text(verbatim: deskLine(desk)).font(.system(size: 13)).foregroundStyle(VerbaColor.muted)
                    }
                    Spacer(minLength: 6)
                    if desk.isMember {
                        VerbaSecondaryButton(title: "Open") { onOpen(desk.id) }
                    } else {
                        VerbaPrimaryButton(title: "Join", isCompact: true) {
                            store.join(desk.id)
                            toasts.show(L10n.format("You joined #%@", desk.title))
                            onOpen(desk.id)
                        }
                    }
                }
                .frame(minHeight: 48)
            }
            if shownDesks.isEmpty {
                Text("No V·Desks match.").font(.system(size: 14)).foregroundStyle(VerbaColor.muted).padding(.vertical, 12)
            }
            HStack {
                Spacer()
                VerbaSecondaryButton(title: "Cancel") { dismiss() }
            }
            .padding(.top, 6)
        }
    }

    private var searchField: some View {
        VStack(alignment: .leading, spacing: 4) {
            Text("Find a V·Desk").font(.system(size: 13, weight: .bold)).foregroundStyle(VerbaColor.text)
            TextField(L10n.text("Name or topic"), text: $query)
                .font(.system(size: 14))
                .autocorrectionDisabled()
                .textInputAutocapitalization(.never)
                .padding(.horizontal, 12)
                .frame(height: 40)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
        }
    }

    private var newDesk: some View {
        VStack(alignment: .leading, spacing: 8) {
            Text(L10n.text(mode == .newPrivate ? "Only the people you add can see a private V·Desk." : "Everyone in your organisation can find and join a public V·Desk."))
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
            VerbaFieldLabel(title: "Name")
            HStack(spacing: 4) {
                Text(verbatim: "#").foregroundStyle(VerbaColor.muted)
                TextField(L10n.text("e.g. returns-team"), text: $name)
                    .autocorrectionDisabled()
                    .textInputAutocapitalization(.never)
            }
            .font(.system(size: 15))
            .padding(.horizontal, 12)
            .frame(height: 42)
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(error == nil ? VerbaColor.lineStrong : VerbaColor.badge))
            if let error {
                Text(L10n.text(error)).font(.system(size: 13)).foregroundStyle(VerbaColor.badge)
            }
            VerbaFieldLabel(title: "Topic (optional)")
            TextField(L10n.text("What is this V·Desk for?"), text: $topic)
                .font(.system(size: 15))
                .padding(.horizontal, 12)
                .frame(height: 42)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
            HStack(spacing: 8) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel") { dismiss() }
                VerbaPrimaryButton(title: "Create", isCompact: true, action: create)
            }
            .padding(.top, 6)
        }
    }

    private var shownDesks: [VerbaChat] {
        let trimmed = query.trimmingCharacters(in: .whitespaces).replacingOccurrences(of: "#", with: "")
        return store.publicDesks.filter {
            trimmed.isEmpty || $0.title.localizedCaseInsensitiveContains(trimmed) || ($0.topic ?? "").localizedCaseInsensitiveContains(trimmed)
        }
    }

    private func deskLine(_ desk: VerbaChat) -> String {
        let members = L10n.format("%lld members", desk.memberCount)
        guard let topic = desk.topic else { return members }
        return "\(topic) · \(members)"
    }

    private func create() {
        guard !VerbaStore.deskName(name).isEmpty else {
            error = "Give the V·Desk a name."
            return
        }
        guard !store.isDeskNameTaken(name) else {
            error = "A V·Desk with this name already exists."
            return
        }
        guard let id = store.createDesk(name: name, topic: topic, isPrivate: mode == .newPrivate) else { return }
        toasts.show(L10n.format("#%@ created", VerbaStore.deskName(name)))
        onOpen(id)
    }
}

struct VerbaDeskOptionsSheet: View {
    let chat: VerbaChat
    let onChangeTopic: () -> Void
    let onRename: () -> Void
    let onLeave: () -> Void
    let onArchive: () -> Void

    var body: some View {
        VerbaSheet(title: "# \(chat.title)") {
            VerbaSheetRow(systemImage: "text.bubble", title: "Change topic", action: onChangeTopic)
            VerbaSheetRow(systemImage: "pencil", title: "Rename", action: onRename)
            VerbaSheetDivider()
            VerbaSheetRow(systemImage: "rectangle.portrait.and.arrow.right", title: "Leave", action: onLeave)
            VerbaSheetRow(systemImage: "archivebox", title: "Archive", tint: Color(hex: 0xB4233F), action: onArchive)
        }
    }
}

struct VerbaTextEditSheet: View {
    let title: String
    let label: String
    let initial: String
    var allowsEmpty = false
    var isMultiline = false
    let onSave: (String) -> Void
    let onClose: () -> Void
    @State private var text = ""
    @FocusState private var isFocused: Bool

    var body: some View {
        VerbaSheet(title: title) {
            if !label.isEmpty {
                VerbaFieldLabel(title: label)
            }
            TextField(L10n.text(label.isEmpty ? title : label), text: $text, axis: isMultiline ? .vertical : .horizontal)
                .font(.system(size: 14))
                .lineLimit(isMultiline ? 2...6 : 1...1)
                .focused($isFocused)
                .padding(.horizontal, 12)
                .padding(.vertical, 10)
                .frame(minHeight: 42)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.accent, lineWidth: 1.5))
            HStack(spacing: 8) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel", action: onClose)
                VerbaPrimaryButton(title: "Save", isCompact: true) { onSave(text) }
                    .disabled(!canSave)
                    .opacity(canSave ? 1 : 0.5)
            }
            .padding(.top, 10)
        }
        .onAppear {
            text = initial
            isFocused = true
        }
    }

    private var canSave: Bool {
        let trimmed = text.trimmingCharacters(in: .whitespacesAndNewlines)
        return trimmed != initial && (allowsEmpty || !trimmed.isEmpty)
    }
}

struct VerbaEditedVersionsSheet: View {
    let message: VerbaMessage

    var body: some View {
        VerbaSheet(title: "Edited versions") {
            version(label: "Now", text: message.body)
            ForEach(Array(message.earlierVersions.enumerated()), id: \.offset) { index, text in
                VerbaSheetDivider()
                version(label: index == message.earlierVersions.count - 1 ? "First version" : "Earlier", text: text)
            }
        }
    }

    private func version(label: String, text: String) -> some View {
        VStack(alignment: .leading, spacing: 3) {
            Text(L10n.text(label)).font(.system(size: 11, weight: .bold)).foregroundStyle(VerbaColor.muted)
            Text(verbatim: text).font(.system(size: 15)).foregroundStyle(VerbaColor.text)
        }
        .padding(.vertical, 4)
    }
}

struct VerbaReceiptsSheet: View {
    let message: VerbaMessage
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: L10n.format("Delivered · %lld of %lld read", message.readBy.count, total)) {
            if !message.readBy.isEmpty {
                heading(L10n.format("Read · %lld", message.readBy.count))
                ForEach(message.readBy, id: \.self, content: row)
            }
            if !message.readBy.isEmpty, !message.deliveredTo.isEmpty {
                VerbaSheetDivider()
            }
            if !message.deliveredTo.isEmpty {
                heading(L10n.format("Delivered, not read yet · %lld", message.deliveredTo.count))
                ForEach(message.deliveredTo, id: \.self, content: row)
            }
            if total == 0 {
                Text("Not delivered to anyone yet.").font(.system(size: 14)).foregroundStyle(VerbaColor.muted)
            }
        }
    }

    private var total: Int { message.readBy.count + message.deliveredTo.count }

    private func heading(_ text: String) -> some View {
        Text(verbatim: text)
            .font(.system(size: 11, weight: .bold))
            .foregroundStyle(VerbaColor.muted)
            .padding(.top, 4)
    }

    @ViewBuilder
    private func row(_ receipt: VerbaReceipt) -> some View {
        if let person = store.person(receipt.personID) {
            HStack(spacing: 8) {
                VerbaAvatar(person, size: 22, showsPresence: false)
                Text(verbatim: person.name).font(.system(size: 14, weight: .bold)).foregroundStyle(VerbaColor.text)
                Spacer()
                Text(L10n.format("Today %@", receipt.time)).font(.system(size: 12)).foregroundStyle(VerbaColor.faint)
            }
            .frame(minHeight: 34)
        }
    }
}

struct VerbaPinnedSheet: View {
    let chatID: String
    let onOpen: (Int) -> Void
    let onUnpin: (Int) -> Void
    let onClose: () -> Void
    private let store = VerbaStore.shared

    var body: some View {
        let pinned = store.pinned(in: chatID)
        VStack(alignment: .leading, spacing: 8) {
            HStack {
                Text(L10n.format("Pinned (%lld)", pinned.count))
                    .font(.system(size: 17, weight: .black))
                    .foregroundStyle(VerbaColor.text)
                Spacer()
                VerbaIconButton(systemName: "xmark", label: "Close", tint: VerbaColor.muted, action: onClose)
            }
            if pinned.isEmpty {
                Text("Nothing is pinned here yet. Hold a message and choose Pin to channel.")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                    .padding(.vertical, 8)
            }
            ForEach(pinned) { message in
                Button {
                    onOpen(message.id)
                } label: {
                    HStack(alignment: .top, spacing: 10) {
                        if let author = store.person(message.authorID) {
                            VerbaAvatar(author, size: 32, showsPresence: false)
                        }
                        VStack(alignment: .leading, spacing: 2) {
                            HStack(spacing: 6) {
                                Text(verbatim: store.person(message.authorID)?.name ?? "").font(.system(size: 14, weight: .bold))
                                Text(verbatim: message.day == "Today" ? message.time : message.day).font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
                            }
                            .foregroundStyle(VerbaColor.text)
                            Text(verbatim: message.body).font(.system(size: 15)).foregroundStyle(VerbaColor.text).multilineTextAlignment(.leading)
                        }
                        Spacer(minLength: 0)
                    }
                    .padding(10)
                    .frame(maxWidth: .infinity, alignment: .leading)
                    .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .contextMenu {
                    Button(L10n.text("Unpin"), systemImage: "pin.slash") { onUnpin(message.id) }
                }
            }
        }
        .padding(.horizontal, 20)
        .padding(.top, 20)
        .padding(.bottom, 12)
    }
}
