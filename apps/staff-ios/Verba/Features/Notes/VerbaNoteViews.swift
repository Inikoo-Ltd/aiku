import SwiftUI

struct VerbaNotesList: View {
    @State private var deleting: String?
    private var store: VerbaNotesStore { VerbaNotesStore.shared }

    var body: some View {
        @Bindable var store = VerbaNotesStore.shared
        let notes = store.shownNotes
        VStack(spacing: 10) {
            TextField(L10n.text("Search"), text: $store.search)
                .autocorrectionDisabled()
                .textInputAutocapitalization(.never)
                .padding(.horizontal, 12)
                .frame(height: 40)
                .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 8))
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
            HStack(spacing: 10) {
                VerbaSecondaryButton(title: "New note", systemImage: "square.and.pencil") { store.newNote(checklist: false) }
                VerbaSecondaryButton(title: "New checklist", systemImage: "checklist") { store.newNote(checklist: true) }
                Spacer(minLength: 0)
            }
            if let problem = store.problem {
                Text(verbatim: problem)
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.badge)
                    .frame(maxWidth: .infinity, alignment: .leading)
            }
            ScrollView {
                LazyVStack(spacing: 8) {
                    if notes.isEmpty, !store.hasLoaded, store.problem == nil {
                        ProgressView().padding(.top, 40)
                    } else if notes.isEmpty {
                        Text(L10n.text(store.search.isEmpty ? "Nothing here yet." : "No notes found."))
                            .font(.system(size: 15))
                            .foregroundStyle(VerbaColor.muted)
                            .padding(.top, 40)
                    }
                    ForEach(notes) { row($0) }
                }
            }
            .scrollDismissesKeyboard(.immediately)
            .refreshable { await store.refresh() }
        }
        .padding(14)
        .alert(L10n.text("Delete this note? It cannot be brought back."), isPresented: Binding(get: { deleting != nil }, set: { if !$0 { deleting = nil } }), presenting: deleting) { id in
            Button(L10n.text("Delete"), role: .destructive) { Task { await store.delete(id) } }
            Button(L10n.text("Cancel"), role: .cancel) {}
        }
    }

    private func row(_ item: VerbaNoteItem) -> some View {
        Button {
            if item.note == nil {
                deleting = item.id
            } else {
                store.open(item.id)
            }
        } label: {
            VStack(alignment: .leading, spacing: 3) {
                if let note = item.note {
                    HStack(spacing: 6) {
                        if note.secret {
                            Image(systemName: "lock.fill")
                                .font(.system(size: 12))
                                .foregroundStyle(VerbaColor.muted)
                                .accessibilityLabel(L10n.text("Secret"))
                        }
                        Text(verbatim: note.listTitle ?? L10n.text("New note"))
                            .font(.system(size: 15, weight: .semibold))
                            .foregroundStyle(VerbaColor.text)
                    }
                    if let preview = note.listPreview {
                        Text(verbatim: preview)
                            .font(.system(size: 13))
                            .foregroundStyle(VerbaColor.textSoft)
                    }
                } else {
                    Label(L10n.text("This note cannot be opened"), systemImage: "exclamationmark.triangle")
                        .font(.system(size: 15))
                        .foregroundStyle(VerbaColor.muted)
                    Label(L10n.text("Delete"), systemImage: "trash")
                        .font(.system(size: 13, weight: .semibold))
                        .foregroundStyle(VerbaColor.badge)
                }
                Text(item.updatedAt, format: .dateTime.day().month(.abbreviated).year())
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
            }
            .lineLimit(1)
            .padding(12)
            .frame(maxWidth: .infinity, alignment: .leading)
            .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 10))
            .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(VerbaColor.line))
        }
        .buttonStyle(.plain)
    }
}

struct VerbaNoteView: View {
    let item: VerbaNoteItem
    @State private var isShown: Bool
    @State private var focused: Int?
    @State private var asksDelete = false
    private var store: VerbaNotesStore { VerbaNotesStore.shared }

    private static let titleLine = -1

    init(item: VerbaNoteItem) {
        self.item = item
        _isShown = State(initialValue: item.note?.secret != true || item.version == 0)
        _focused = State(initialValue: item.version == 0 ? 0 : nil)
    }

    var body: some View {
        let note = item.note ?? VerbaNotePlain()
        VStack(spacing: 0) {
            ScrollView {
                VStack(alignment: .leading, spacing: 10) {
                    if store.conflicts[item.id] != nil {
                        conflict(note)
                    }
                    ZStack(alignment: .topLeading) {
                        if note.title.isEmpty {
                            Text(L10n.text("Title"))
                                .font(.title2.bold())
                                .foregroundStyle(VerbaColor.faint)
                                .padding(.top, 4)
                        }
                        VerbaNoteTextView(
                            text: note.title,
                            isSecret: note.secret,
                            isTitle: true,
                            isFocused: focused == Self.titleLine,
                            onFocus: { focused = Self.titleLine },
                            onChange: { title in store.edit(item.id) { $0.title = title } },
                            onReturn: { _, _ in focused = 0 }
                        )
                    }
                    Toggle(L10n.text("Secret"), isOn: Binding(get: { note.secret }, set: { isSecret in
                        isShown = true
                        store.edit(item.id) { $0.secret = isSecret }
                    }))
                    if note.secret {
                        HStack {
                            if !isShown {
                                VerbaSecondaryButton(title: "Show", systemImage: "eye") { isShown = true }
                            }
                            VerbaSecondaryButton(title: "Copy", systemImage: "doc.on.doc") { VerbaNotesClipboard.copy(note.text) }
                        }
                    }
                    if isShown || !note.secret {
                        blocks(note)
                    } else {
                        Text(verbatim: "••••••••")
                            .foregroundStyle(VerbaColor.muted)
                    }
                }
                .padding(16)
            }
            .scrollDismissesKeyboard(.interactively)
            footer
        }
        .background(VerbaColor.surface)
        .alert(L10n.text("Delete this note? It cannot be brought back."), isPresented: $asksDelete) {
            Button(L10n.text("Delete"), role: .destructive) { Task { await store.delete(item.id) } }
            Button(L10n.text("Cancel"), role: .cancel) {}
        }
    }

    @ViewBuilder
    private func blocks(_ note: VerbaNotePlain) -> some View {
        ForEach(VerbaChecklist.blocks(note.text)) { block in
            if block.isCheck {
                HStack(alignment: .top, spacing: 8) {
                    Button {
                        replace(block, with: [VerbaChecklist.line(block.content, done: !block.isDone)])
                    } label: {
                        Image(systemName: block.isDone ? "checkmark.square.fill" : "square")
                            .font(.system(size: 20))
                            .foregroundStyle(block.isDone ? VerbaColor.primary : VerbaColor.muted)
                            .frame(width: 32, height: 32)
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(Text(verbatim: block.content))
                    .accessibilityAddTraits(block.isDone ? .isSelected : [])
                    text(block, note: note) { before, after in
                        if before.isEmpty, after.isEmpty {
                            replace(block, with: [""])
                            focused = block.id
                        } else {
                            replace(block, with: [VerbaChecklist.line(before, done: block.isDone), VerbaChecklist.line(after, done: false)])
                            focused = block.id + 1
                        }
                    }
                }
            } else {
                text(block, note: note, onReturn: nil)
            }
        }
    }

    private func text(_ block: VerbaChecklist.Block, note: VerbaNotePlain, onReturn: ((String, String) -> Void)?) -> some View {
        VerbaNoteTextView(
            text: block.content,
            isSecret: note.secret,
            isDone: block.isCheck && block.isDone,
            isFocused: focused.map(block.contains) ?? false,
            onFocus: {
                if focused.map(block.contains) != true { focused = block.id }
            },
            onChange: { content in
                let lines = VerbaChecklist.lines(content)
                if block.isCheck {
                    replace(block, with: [VerbaChecklist.line(lines.joined(separator: " "), done: block.isDone)])
                } else {
                    if let check = lines.firstIndex(where: VerbaChecklist.isCheck) {
                        focused = block.id + check
                    }
                    replace(block, with: lines)
                }
            },
            onReturn: onReturn
        )
    }

    private func replace(_ block: VerbaChecklist.Block, with lines: [String]) {
        store.edit(item.id) { $0.text = VerbaChecklist.replacing(block, with: lines, in: $0.text) }
    }

    private func conflict(_ note: VerbaNotePlain) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            Text(L10n.text("This note changed on another device."))
                .font(.system(size: 14, weight: .semibold))
                .foregroundStyle(VerbaColor.text)
            VerbaSecondaryButton(title: "Copy mine and load the newer one") {
                VerbaNotesClipboard.copy([note.title, note.text].filter { !$0.isEmpty }.joined(separator: "\n"))
                store.loadNewer(item.id)
            }
        }
        .padding(12)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(VerbaColor.dangerSoft, in: RoundedRectangle(cornerRadius: 8))
    }

    private var footer: some View {
        HStack {
            Group {
                if let refusal = store.refusals[item.id] {
                    Text(verbatim: refusal).foregroundStyle(VerbaColor.badge)
                } else {
                    switch store.saveState(item.id) {
                    case .unsaved: Text(verbatim: "")
                    case .saving: Text(L10n.text("Saving…"))
                    case .saved: Text(L10n.text("Saved"))
                    case .failed: Text(L10n.text("Not saved. Trying again.")).foregroundStyle(VerbaColor.badge)
                    }
                }
            }
            .font(.system(size: 13))
            .foregroundStyle(VerbaColor.muted)
            Spacer()
            VerbaIconButton(systemName: "trash", label: "Delete", tint: VerbaColor.badge) { asksDelete = true }
        }
        .padding(.horizontal, 14)
        .background(VerbaColor.surface)
        .overlay(alignment: .top) { Rectangle().fill(VerbaColor.line).frame(height: 1) }
    }
}
