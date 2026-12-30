import SwiftUI

struct VerbaNotesList: View {
    @State private var deleting: String?
    @State private var moving: VerbaNoteItem?
    @State private var managed: VerbaNoteCategory?
    private var store: VerbaNotesStore { VerbaNotesStore.shared }

    var body: some View {
        @Bindable var store = VerbaNotesStore.shared
        let notes = store.shownNotes
        let isSearching = !store.search.isEmpty
        let groups = store.isInHidden ? [] : store.categories.groups(notes, isSearching: isSearching)
        let hasCategories = groups.contains { $0.category != nil }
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
                    } else if notes.isEmpty, !hasCategories {
                        Text(L10n.text(store.search.isEmpty ? "Nothing here yet." : "No notes found."))
                            .font(.system(size: 15))
                            .foregroundStyle(VerbaColor.muted)
                            .padding(.top, 40)
                    }
                    if !hasCategories {
                        ForEach(notes) { row($0) }
                    } else {
                        ForEach(groups) { group in
                            let isCollapsed = !isSearching && store.categories.folded.contains(group.id)
                            VerbaNoteCategoryHeader(category: group.category, isCollapsed: isCollapsed) {
                                store.categories.toggleFolded(group.id)
                            } onManage: {
                                managed = group.category
                            }
                            if !isCollapsed {
                                if group.notes.isEmpty, group.category != nil {
                                    Text(L10n.text("Touch and hold a note to move it here."))
                                        .font(.system(size: 13))
                                        .foregroundStyle(VerbaColor.muted)
                                        .frame(maxWidth: .infinity, alignment: .leading)
                                }
                                ForEach(group.notes) { row($0) }
                            }
                        }
                    }
                }
            }
            .scrollDismissesKeyboard(.immediately)
            .refreshable { await store.refresh(isHidden: store.isInHidden) }
            if !store.isInHidden {
                hiddenRow
            } else if store.hasOnlyThisPhone {
                backupNote
            }
        }
        .padding(14)
        .verbaSheet(item: $moving) { note in
            VerbaMoveNoteToCategorySheet(noteID: note.id) { moving = nil }
        }
        .verbaSheet(item: $managed) { category in
            VerbaManageNoteCategorySheet(categoryID: category.id) { managed = nil }
        }
        .alert(L10n.text("Delete this note? It cannot be brought back."), isPresented: Binding(get: { deleting != nil }, set: { if !$0 { deleting = nil } }), presenting: deleting) { id in
            Button(L10n.text("Delete"), role: .destructive) { Task { await store.delete(id) } }
            Button(L10n.text("Cancel"), role: .cancel) {}
        }
    }

    private var backupNote: some View {
        VStack(alignment: .leading, spacing: 0) {
            Text(L10n.text("Only this phone can open these notes. If you lose it, erase it, remove its passcode or delete Verba, nobody can get them back. They do not move to a new phone."))
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
            Button(L10n.text("Save my 7 words")) { Task { await store.changePassphraseFromMenu() } }
                .font(.system(size: 14, weight: .semibold))
                .foregroundStyle(VerbaColor.text)
                .frame(minHeight: 44)
        }
        .frame(maxWidth: .infinity, alignment: .leading)
    }

    private var hiddenRow: some View {
        Button {
            Task { await store.enterHidden() }
        } label: {
            HStack(spacing: 10) {
                Image(systemName: "lock.fill")
                    .foregroundStyle(VerbaColor.muted)
                Text(L10n.text("Hidden"))
                    .font(.system(size: 15, weight: .semibold))
                    .foregroundStyle(VerbaColor.text)
                Spacer(minLength: 0)
                Image(systemName: "chevron.right")
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(VerbaColor.muted)
            }
            .padding(.horizontal, 12)
            .frame(minHeight: 44)
            .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 10))
            .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(VerbaColor.line))
        }
        .buttonStyle(.plain)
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
                    Text(verbatim: note.listTitle(isHidden: item.isHidden) ?? L10n.text("New note"))
                        .font(.system(size: 15, weight: .semibold))
                        .foregroundStyle(VerbaColor.text)
                    if !item.isHidden, let preview = note.listPreview {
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
        .contextMenu {
            if !item.isHidden, item.version > 0, store.categories.isLoaded {
                Button(L10n.text("Move to category"), systemImage: "folder") { moving = item }
            }
        }
    }
}

struct VerbaNoteView: View {
    let item: VerbaNoteItem
    @State private var focused: Int?
    @State private var asksDelete = false
    @State private var asksMove = false
    @State private var choosesCategory = false
    private var store: VerbaNotesStore { VerbaNotesStore.shared }

    private static let titleLine = -1

    init(item: VerbaNoteItem) {
        self.item = item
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
                            isSecret: item.isHidden,
                            isTitle: true,
                            isFocused: focused == Self.titleLine,
                            onFocus: { focused = Self.titleLine },
                            onChange: { title in store.edit(item.id) { $0.title = title } },
                            onReturn: { _, _ in focused = 0 }
                        )
                    }
                    HStack {
                        if item.isHidden {
                            VerbaSecondaryButton(title: "Copy", systemImage: "doc.on.doc") { VerbaNotesClipboard.copy(note.text) }
                        }
                        if item.version > 0 {
                            VerbaSecondaryButton(title: item.isHidden ? "Unhide" : "Hide", systemImage: item.isHidden ? "lock.open" : "lock") { asksMove = true }
                        }
                    }
                    if !item.isHidden, item.version > 0, store.categories.isLoaded {
                        VerbaSecondaryButton(title: "Move to category", systemImage: "folder") { choosesCategory = true }
                    }
                    blocks(note)
                }
                .padding(16)
            }
            .scrollDismissesKeyboard(.interactively)
            footer
        }
        .background(VerbaColor.surface)
        .verbaSheet(isPresented: $choosesCategory) {
            VerbaMoveNoteToCategorySheet(noteID: item.id) { choosesCategory = false }
        }
        .alert(L10n.text(item.isHidden ? "Unhide" : "Hide"), isPresented: $asksMove) {
            Button(L10n.text(item.isHidden ? "Unhide" : "Hide")) {
                Task {
                    if item.isHidden {
                        await store.unhide(item.id)
                    } else {
                        await store.hide(item.id)
                    }
                }
            }
            Button(L10n.text("Cancel"), role: .cancel) {}
        } message: {
            Text(L10n.text(item.isHidden
                ? "This note will open without your passphrase, and aiku will be able to read it."
                : "Until now aiku could read this note. If it holds a password, change that password after hiding the note."))
        }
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
                    if focused.map(block.contains) == true {
                        Button {
                            focused = nil
                            replace(block, with: [])
                        } label: {
                            Image(systemName: "xmark")
                                .font(.system(size: 13, weight: .semibold))
                                .foregroundStyle(VerbaColor.muted)
                                .frame(width: 32, height: 32)
                                .contentShape(Rectangle())
                        }
                        .buttonStyle(.plain)
                        .accessibilityLabel(Text(L10n.text("Remove line")))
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
            isSecret: item.isHidden,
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
                if let refusal = store.refusals[item.id] ?? store.problem {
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
