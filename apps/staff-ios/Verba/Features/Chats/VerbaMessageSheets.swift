import SwiftUI

struct VerbaForwardSheet: View {
    let message: VerbaMessage
    let currentChatID: String
    let onForwarded: (String) -> Void
    let onClose: () -> Void
    @State private var query = ""
    @State private var isSending = false
    @State private var problem: String?
    @State private var attempt: VerbaForwardAttempt?
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: "Forward to…") {
            Text("It arrives marked Forwarded, without who wrote it.")
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
                .padding(.bottom, 10)
            TextField(L10n.text("Find a chat"), text: $query)
                .font(.system(size: 15))
                .textInputAutocapitalization(.never)
                .autocorrectionDisabled()
                .padding(.horizontal, 12)
                .frame(height: 44)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
                .accessibilityIdentifier("verba.forward.search")
                .padding(.bottom, 6)
            if let problem {
                Text(verbatim: problem)
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(VerbaColor.badge)
            }
            if targets.isEmpty {
                Text("No chat matches.")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                    .frame(minHeight: 44)
            }
            ForEach(targets) { chat in
                Button {
                    forward(to: chat)
                } label: {
                    Text(verbatim: store.place(of: chat.id))
                        .font(.system(size: 16))
                        .foregroundStyle(VerbaColor.text)
                        .frame(maxWidth: .infinity, minHeight: 44, alignment: .leading)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .disabled(isSending)
                .opacity(isSending ? 0.5 : 1)
            }
            HStack {
                if isSending {
                    ProgressView()
                }
                Spacer()
                VerbaSecondaryButton(title: "Cancel", action: onClose)
            }
            .padding(.top, 8)
        }
    }

    private func forward(to chat: VerbaChat) {
        guard !isSending else { return }
        isSending = true
        problem = nil
        let current = attempt.flatMap { $0.chatID == chat.id ? $0 : nil } ?? VerbaForwardAttempt(chatID: chat.id)
        attempt = current
        Task {
            problem = await store.forward(message, from: currentChatID, to: chat.id, key: current.key)
            isSending = false
            if problem == nil {
                onForwarded(store.place(of: chat.id))
            }
        }
    }

    private var targets: [VerbaChat] {
        let needle = query.trimmingCharacters(in: .whitespaces)
        let all = store.forwardTargets.filter { $0.id != currentChatID }
        guard !needle.isEmpty else { return Array(all.prefix(Self.shownTargets)) }
        return Array(all.filter { chat in
            store.place(of: chat.id).localizedCaseInsensitiveContains(needle)
                || store.title(of: chat).localizedCaseInsensitiveContains(needle)
                || (chat.directPersonID.flatMap(store.ownName(of:)) ?? "").localizedCaseInsensitiveContains(needle)
        }.prefix(Self.shownTargets))
    }

    private static let shownTargets = 40
}

struct VerbaForwardAttempt: Equatable {
    let chatID: String
    let key = UUID().uuidString
}

struct VerbaSendLaterSheet: View {
    let chatID: String
    var title = "Send later"
    var changingID: Int?
    let onPick: (Date) -> Void
    var onShowScheduled: (() -> Void)?
    @State private var choosesTime = false
    @State private var chosen = Date.now.addingTimeInterval(7200)
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: title) {
            let inAnHour = VerbaSchedule.inAnHour()
            let tomorrow = VerbaSchedule.tomorrowAtNine()
            VerbaSheetRow(systemImage: "clock", title: L10n.format("In an hour (%@)", VerbaSchedule.time(inAnHour))) {
                onPick(inAnHour)
            }
            VerbaSheetRow(systemImage: "sunrise", title: L10n.format("Tomorrow at %@ (%@)", VerbaSchedule.time(tomorrow), VerbaSchedule.weekday(tomorrow))) {
                onPick(tomorrow)
            }
            let monday = VerbaSchedule.nextMondayAtNine()
            if monday != tomorrow {
                VerbaSheetRow(systemImage: "calendar.badge.clock", title: L10n.format("Next Monday at 9:00 (%@)", VerbaSchedule.shortDay(monday))) {
                    onPick(monday)
                }
            }
            VerbaSheetRow(systemImage: "calendar", title: "Choose a time…") {
                withAnimation { choosesTime.toggle() }
            }
            if choosesTime {
                DatePicker(L10n.text("Send at"), selection: $chosen, in: Date.now..., displayedComponents: [.date, .hourAndMinute])
                    .font(.system(size: 15))
                    .tint(VerbaColor.accent)
                    .environment(\.locale, L10n.formatLocale)
                    .environment(\.timeZone, VerbaSchedule.timeZone)
                    .padding(.leading, 38)
                HStack {
                    Spacer()
                    VerbaPrimaryButton(title: "Schedule", isCompact: true) { onPick(chosen) }
                        .accessibilityIdentifier("verba.sendLater.schedule")
                }
                .padding(.vertical, 4)
            }
            if let onShowScheduled {
                VerbaSheetDivider()
                VerbaSheetRow(systemImage: "paperplane", title: "Scheduled messages", action: onShowScheduled)
            }
            if let current = currentSchedule {
                Text(L10n.format("Scheduled for %@.", VerbaSchedule.label(current)))
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.muted)
                    .padding(.top, 6)
            }
        }
        .task { await store.loadScheduled() }
    }
}

private extension VerbaSendLaterSheet {
    var currentSchedule: Date? {
        if let changingID {
            return store.scheduledMessage(changingID)?.sendAt
        }
        return store.nextScheduled(in: chatID)?.sendAt
    }
}

struct VerbaScheduledMessagesSheet: View {
    let onChangeTime: (Int) -> Void
    let onChangeText: (Int) -> Void
    let onClose: () -> Void
    @Environment(ToastCenter.self) private var toasts
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: "Scheduled messages") {
            if let problem = store.scheduledProblem {
                Text(verbatim: problem)
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(VerbaColor.badge)
            }
            if store.scheduled.isEmpty {
                Text("Nothing is scheduled.")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                    .padding(.vertical, 8)
            }
            ForEach(store.scheduledByTime) { item in
                row(item)
                VerbaSheetDivider()
            }
            HStack {
                Spacer()
                VerbaSecondaryButton(title: "Close", action: onClose)
            }
            .padding(.top, 4)
        }
        .task { await store.loadScheduled() }
    }

    private func row(_ item: VerbaScheduledMessage) -> some View {
        VStack(alignment: .leading, spacing: 4) {
            Text(verbatim: "\(store.chat(item.chatID) == nil ? item.place : store.place(of: item.chatID)) · \(VerbaSchedule.label(item.sendAt))")
                .font(.system(size: 13, weight: .bold))
                .foregroundStyle(VerbaColor.text)
            Text(verbatim: item.body)
                .font(.system(size: 15))
                .foregroundStyle(VerbaColor.text)
            if let failure = item.failure {
                Text(verbatim: failure)
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(VerbaColor.badge)
            }
            FlowLayout(spacing: 8, lineSpacing: 8) {
                if item.failure == nil {
                    VerbaSecondaryButton(title: "Send now") {
                        Task {
                            if await store.sendScheduledNow(item.id) {
                                toasts.show(L10n.text("Sent"))
                            }
                        }
                    }
                    if !item.hasMentions {
                        VerbaSecondaryButton(title: "Edit") { onChangeText(item.id) }
                    }
                    VerbaSecondaryButton(title: "Change time") { onChangeTime(item.id) }
                }
                VerbaSecondaryButton(title: "Delete", tint: VerbaColor.badge) {
                    Task {
                        if await store.deleteScheduled(item.id) {
                            toasts.show(L10n.text("Scheduled message deleted"))
                        }
                    }
                }
            }
            .padding(.top, 4)
        }
        .padding(.vertical, 4)
    }
}

struct VerbaScheduledTextSheet: View {
    let id: Int
    let onClose: () -> Void
    @State private var problem: String?
    @State private var isSaving = false
    private let store = VerbaStore.shared

    var body: some View {
        VerbaTextEditSheet(
            title: "Edit message",
            label: "",
            initial: store.scheduledMessage(id)?.body ?? "",
            isMultiline: true,
            problem: problem,
            isSaving: isSaving,
            textLimit: textLimit,
            onSave: save,
            onClose: onClose
        )
    }

    private var textLimit: VerbaTextLimit {
        store.scheduledMessage(id)?.goesToSlack == true ? .slack : .verba
    }

    private func save(_ text: String) {
        guard !isSaving else { return }
        isSaving = true
        problem = nil
        Task {
            problem = await store.changeScheduledText(id, to: text)
            isSaving = false
            if problem == nil {
                onClose()
            }
        }
    }
}

struct VerbaNotifyEveryoneSheet: View {
    let onConfirm: () -> Void
    let onClose: () -> Void

    var body: some View {
        VerbaSheet(title: "Notify everyone?") {
            VerbaNotifyEveryoneQuestion(onConfirm: onConfirm, onClose: onClose)
        }
    }
}

struct VerbaNotifyEveryoneQuestion: View {
    let onConfirm: () -> Void
    let onClose: () -> Void

    var body: some View {
        VStack(alignment: .leading, spacing: 10) {
            Text("This will notify everyone in this channel.")
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.text)
            HStack(spacing: 8) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel", action: onClose)
                VerbaPrimaryButton(title: "Notify everyone", isCompact: true, action: onConfirm)
                    .accessibilityIdentifier("verba.notifyEveryone.confirm")
            }
        }
        .padding(.top, 4)
    }
}

struct VerbaEditMessageSheet: View {
    let message: VerbaMessage
    let chatID: String
    let onClose: () -> Void
    @State private var text = ""
    @State private var initial = ""
    @State private var mentions: [VerbaMentionable] = []
    @State private var problem: String?
    @State private var isSaving = false
    @State private var asksEveryone = false
    @FocusState private var isFocused: Bool
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: "Edit message") {
            if !matches.isEmpty {
                VerbaSlackMentionList(people: matches, onPick: insertMention)
            }
            TextField(L10n.text("Edit message"), text: $text, axis: .vertical)
                .font(.system(size: 14))
                .lineLimit(2...6)
                .focused($isFocused)
                .padding(.horizontal, 12)
                .padding(.vertical, 10)
                .frame(minHeight: 42)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(problem == nil ? VerbaColor.accent : VerbaColor.badge, lineWidth: 1.5))
                .disabled(isSaving)
            if let note = textLimit.note(for: text) {
                Text(verbatim: note)
                    .font(.system(size: 12))
                    .foregroundStyle(textLimit.isTooLong(text) ? VerbaColor.badge : VerbaColor.muted)
            }
            if let problem {
                Text(verbatim: problem).font(.system(size: 13)).foregroundStyle(VerbaColor.badge)
            }
            if asksEveryone {
                VerbaNotifyEveryoneQuestion(onConfirm: { save(notifiesEveryone: true) }, onClose: { asksEveryone = false })
            } else {
                HStack(spacing: 8) {
                    Spacer()
                    VerbaSecondaryButton(title: "Cancel", action: onClose)
                    VerbaPrimaryButton(title: isSaving ? "Saving…" : "Save", isCompact: true) { save() }
                        .disabled(!canSave)
                        .opacity(canSave ? 1 : 0.5)
                }
                .padding(.top, 10)
            }
        }
        .onAppear {
            let box = VerbaSlackMentions.boxText(message.editText, people: message.isSlack ? (store.mentionables(in: chatID) ?? []) + store.channelMentionables(in: chatID) : [])
            mentions = box.chosen
            initial = box.text
            text = box.text
            isFocused = true
        }
        .onChange(of: text) { _, written in
            mentions = VerbaSlackMentions.stillChosen(mentions, in: written)
            asksEveryone = false
        }
    }

    private var textLimit: VerbaTextLimit {
        message.isSlack ? .slack : .verba
    }

    private var canSave: Bool {
        let trimmed = text.trimmingCharacters(in: .whitespacesAndNewlines)
        return !isSaving && !trimmed.isEmpty && trimmed != initial && !textLimit.isTooLong(text)
    }

    private var mentionQuery: String? {
        let word = text.split(omittingEmptySubsequences: false) { $0 == " " || $0 == "\n" }.last ?? ""
        return word.hasPrefix("@") ? word.dropFirst().lowercased() : nil
    }

    private var matches: [VerbaMentionable] {
        guard message.isSlack, text != initial, let query = mentionQuery else { return [] }
        return VerbaSlackMentions.matching(query, in: store.mentionables(in: chatID) ?? [])
    }

    private func insertMention(_ person: VerbaMentionable) {
        guard mentionQuery != nil, let at = text.lastIndex(of: "@") else { return }
        text = String(text[..<at]) + "@\(person.label) "
        if !mentions.contains(person) {
            mentions.append(person)
        }
    }

    private func save(notifiesEveryone: Bool = false) {
        guard !isSaving else { return }
        isSaving = true
        problem = nil
        asksEveryone = false
        Task {
            let outcome = await store.edit(message.id, in: chatID, to: text, mentions: mentions, notifiesEveryone: notifiesEveryone)
            isSaving = false
            switch outcome {
            case .done: onClose()
            case .asksEveryone: asksEveryone = true
            case .refused(let reason): problem = reason
            }
        }
    }
}

struct VerbaCreateTaskSheet: View {
    let message: VerbaMessage
    let chatID: String
    let authorName: String
    let onCreated: (String) -> Void
    let onClose: () -> Void
    @State private var subject = ""
    @State private var details = ""
    @State private var hasLoadedDraft = false
    @State private var isPrivate = true
    @State private var hasAgreedToCopy = false
    @State private var priorities: [VerbaAPITaskOption] = []
    @State private var departments: [VerbaAPITaskOption] = []
    @State private var priority = "normal"
    @State private var due: Date?
    @State private var assigneeID: Int?
    @State private var department: VerbaAPITaskOption?
    @State private var showsSubjectError = false
    @State private var showsPersonError = false
    @State private var isSending = false
    @State private var problem: String?
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: "Create a task") {
            if !hasLoadedDraft {
                ProgressView()
                    .frame(maxWidth: .infinity, minHeight: 120)
            } else if isPrivate, !hasAgreedToCopy {
                VerbaCopyQuestion(onContinue: { hasAgreedToCopy = true }, onClose: onClose)
            } else {
                form
            }
        }
        .task { await loadOptions() }
        .task { await loadDraft() }
    }

    private var form: some View {
        VStack(alignment: .leading, spacing: 4) {
            HStack(spacing: 2) {
                VerbaFieldLabel(title: "Subject")
                Text(verbatim: "*").foregroundStyle(VerbaColor.badge)
            }
            TextField("", text: $subject)
                .font(.system(size: 15))
                .padding(.horizontal, 12)
                .frame(height: 44)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(showsSubjectError ? VerbaColor.badge : VerbaColor.lineStrong))
                .onChange(of: subject) { showsSubjectError = false }
                .accessibilityIdentifier("verba.task.subject")
            if showsSubjectError {
                Text("Give the task a subject.")
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.badge)
            }
            VerbaFieldLabel(title: "Description")
                .padding(.top, 10)
            TextEditor(text: $details)
                .font(.system(size: 15))
                .scrollContentBackground(.hidden)
                .padding(.horizontal, 7)
                .frame(height: 88)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
            HStack(alignment: .top, spacing: 10) {
                field(title: "Priority") {
                    Menu {
                        ForEach(priorities, id: \.value) { option in
                            Button(option.label) { priority = option.value }
                        }
                    } label: {
                        menuLabel(priorities.first { $0.value == priority }?.label ?? L10n.text("Normal"))
                    }
                    .disabled(priorities.isEmpty)
                }
                field(title: "Due") {
                    dueChoice
                }
            }
            .padding(.top, 10)
            HStack(alignment: .top, spacing: 10) {
                field(title: "Who does it") {
                    Menu {
                        Button(L10n.text("Nobody")) { assigneeID = nil }
                        Button(L10n.text("Me")) { assigneeID = VerbaStore.meID }
                        ForEach(store.coworkers.filter { $0.id > 0 && $0.id != VerbaStore.meID && $0.id != VerbaStore.aikuID && !$0.isApp }) { person in
                            Button(person.name) { assigneeID = person.id }
                        }
                    } label: {
                        menuLabel(assigneeName)
                    }
                }
                field(title: assigneeID == nil ? "or a department" : "and include a department") {
                    Menu {
                        Button(L10n.text("None")) { department = nil }
                        ForEach(departments, id: \.value) { option in
                            Button(option.label) { department = option }
                        }
                    } label: {
                        menuLabel(department?.label ?? L10n.text("None"))
                    }
                    .disabled(departments.isEmpty)
                }
            }
            .padding(.top, 10)
            .onChange(of: assigneeID) { showsPersonError = false }
            .onChange(of: department) { showsPersonError = false }
            if showsPersonError {
                Text(L10n.text("Pick a person, a department, or both"))
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.badge)
            }
            if let problem {
                Text(verbatim: problem)
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(VerbaColor.badge)
                    .padding(.top, 6)
            }
            HStack(spacing: 10) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel", action: onClose)
                VerbaPrimaryButton(title: "Create a task", isCompact: true, action: create)
                    .disabled(isSending)
                    .opacity(isSending ? 0.5 : 1)
                    .accessibilityIdentifier("verba.task.create")
            }
            .padding(.top, 14)
        }
    }

    @ViewBuilder
    private var dueChoice: some View {
        if let due {
            HStack(spacing: 0) {
                DatePicker(L10n.text("Due"), selection: Binding(get: { due }, set: { self.due = $0 }), in: Date.now..., displayedComponents: .date)
                    .labelsHidden()
                    .tint(VerbaColor.accent)
                    .environment(\.locale, L10n.formatLocale)
                Button {
                    self.due = nil
                } label: {
                    Image(systemName: "xmark.circle.fill")
                        .font(.system(size: 16))
                        .foregroundStyle(VerbaColor.faint)
                        .frame(width: 32, height: 44)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityLabel(Text(L10n.text("Clear")))
                .accessibilityIdentifier("verba.task.clearDue")
            }
            .frame(maxWidth: .infinity, minHeight: 44, alignment: .leading)
        } else {
            Button {
                self.due = .now
            } label: {
                menuLabel(L10n.text("No due date"))
            }
            .buttonStyle(.plain)
            .accessibilityIdentifier("verba.task.due")
        }
    }

    private var assigneeName: String {
        guard let assigneeID else { return L10n.text("Nobody") }
        return assigneeID == VerbaStore.meID ? L10n.text("Me") : store.person(assigneeID)?.name ?? ""
    }

    private func loadDraft() async {
        guard !hasLoadedDraft else { return }
        let draft = try? await store.messageDraft(of: message.id, in: chatID)
        guard !Task.isCancelled else { return }
        isPrivate = draft?.isPrivate ?? true
        subject = isPrivate ? "" : draft?.subject ?? ""
        let author = draft?.author.map(store.shownName(for:)) ?? authorName
        details = String((L10n.format("Asked by %@ in Verba:", author) + "\n" + (draft?.description ?? message.body)).prefix(5000))
        hasLoadedDraft = true
    }

    private func loadOptions() async {
        guard let options = try? await store.taskOptions() else { return }
        priorities = options.priorities ?? []
        departments = options.departments ?? []
    }

    private func field<Content: View>(title: String, @ViewBuilder content: () -> Content) -> some View {
        VStack(alignment: .leading, spacing: 0) {
            VerbaFieldLabel(title: title)
                .lineLimit(1)
                .minimumScaleFactor(0.8)
            content()
        }
        .frame(maxWidth: .infinity, alignment: .leading)
    }

    private func menuLabel(_ text: String) -> some View {
        HStack {
            Text(verbatim: text)
                .font(.system(size: 15))
                .foregroundStyle(VerbaColor.text)
                .lineLimit(1)
            Spacer(minLength: 4)
            Image(systemName: "chevron.up.chevron.down")
                .font(.system(size: 11))
                .foregroundStyle(VerbaColor.muted)
        }
        .padding(.horizontal, 12)
        .frame(height: 44)
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
        .contentShape(Rectangle())
    }

    private func create() {
        let trimmed = subject.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !trimmed.isEmpty else {
            showsSubjectError = true
            return
        }
        guard assigneeID != nil || department != nil else {
            showsPersonError = true
            return
        }
        let formatter = DateFormatter()
        formatter.locale = Locale(identifier: "en_US_POSIX")
        formatter.dateFormat = "yyyy-MM-dd"
        let draft = VerbaTaskDraft(
            subject: trimmed,
            description: details,
            priority: priority,
            dueDay: due.map { formatter.string(from: $0) },
            assigneeID: assigneeID,
            department: department?.value,
            confirmsCopy: isPrivate && hasAgreedToCopy
        )
        isSending = true
        problem = nil
        Task {
            do {
                let reference = try await store.createTask(draft, from: message.id, in: chatID)
                isSending = false
                onCreated(reference)
            } catch {
                isSending = false
                problem = error.localizedDescription
            }
        }
    }
}

struct VerbaRemindSheet: View {
    let onPick: (Date) -> Void
    let onClose: () -> Void
    @State private var chosen = Date.now.addingTimeInterval(7200)

    var body: some View {
        VerbaSheet(title: "Remind me at a time…") {
            DatePicker(L10n.text("Remind me at"), selection: $chosen, in: Date.now..., displayedComponents: [.date, .hourAndMinute])
                .font(.system(size: 15))
                .tint(VerbaColor.accent)
                .environment(\.locale, L10n.formatLocale)
                .environment(\.timeZone, VerbaSchedule.timeZone)
                .padding(.vertical, 4)
            HStack(spacing: 10) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel", action: onClose)
                VerbaPrimaryButton(title: "Remind me", isCompact: true) { onPick(chosen) }
                    .accessibilityIdentifier("verba.remind.save")
            }
            .padding(.top, 10)
        }
    }
}

struct VerbaCopyQuestion: View {
    let onContinue: () -> Void
    let onClose: () -> Void

    var body: some View {
        VStack(alignment: .leading, spacing: 14) {
            Text(L10n.text("Only the people in this chat can read this message. If you continue, its words are copied, and everyone who can open the ticket or task can read them. The subject can be seen by more people, so keep private details out of it."))
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.text)
                .fixedSize(horizontal: false, vertical: true)
            HStack(spacing: 10) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel", action: onClose)
                VerbaPrimaryButton(title: "Copy and continue", isCompact: true, action: onContinue)
                    .accessibilityIdentifier("verba.copy.continue")
            }
        }
    }
}

struct VerbaOptionMenu: View {
    let title: String
    let options: [VerbaAPIOption]
    @Binding var value: String?
    var noneTitle: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 0) {
            VerbaFieldLabel(title: title)
                .lineLimit(1)
                .minimumScaleFactor(0.8)
            Menu {
                if let noneTitle {
                    Button(L10n.text(noneTitle)) { value = nil }
                }
                ForEach(options, id: \.value) { option in
                    Button(option.label.prefix(1).uppercased() + option.label.dropFirst()) { value = option.value }
                }
            } label: {
                HStack {
                    Text(verbatim: selectedLabel)
                        .font(.system(size: 15))
                        .foregroundStyle(VerbaColor.text)
                        .lineLimit(1)
                    Spacer(minLength: 4)
                    Image(systemName: "chevron.up.chevron.down")
                        .font(.system(size: 11))
                        .foregroundStyle(VerbaColor.muted)
                }
                .padding(.horizontal, 12)
                .frame(height: 44)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
                .contentShape(Rectangle())
            }
        }
        .frame(maxWidth: .infinity, alignment: .leading)
    }

    private var selectedLabel: String {
        guard let label = options.first(where: { $0.value == value })?.label else { return L10n.text(noneTitle ?? "") }
        return label.prefix(1).uppercased() + label.dropFirst()
    }
}

struct VerbaRaiseTicketSheet: View {
    let message: VerbaMessage
    let chatID: String
    let authorName: String
    let onRaised: (String) -> Void
    let onClose: () -> Void
    @State private var draft: VerbaAPIMessageDraft?
    @State private var subject = ""
    @State private var details = ""
    @State private var priority: String? = "normal"
    @State private var module: String?
    @State private var kind: String?
    @State private var type: String?
    @State private var page = ""
    @State private var files: [VerbaPendingFile] = []
    @State private var isMutedForMe = false
    @State private var picksFiles = false
    @State private var showsSubjectError = false
    @State private var hasAgreedToCopy = false
    @State private var isSending = false
    @State private var problem: String?
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: "Raise a ticket") {
            if let draft, draft.isPrivate != false, !hasAgreedToCopy {
                VerbaCopyQuestion(onContinue: { hasAgreedToCopy = true }, onClose: onClose)
            } else if let draft {
                form(draft)
            } else if let problem {
                Text(verbatim: problem)
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(VerbaColor.badge)
            } else {
                ProgressView()
                    .frame(maxWidth: .infinity, minHeight: 120)
            }
        }
        .task { await loadDraft() }
        .verbaSheet(isPresented: $picksFiles) {
            VerbaAttachSheet(room: VerbaTicketFiles.count - files.count) { picked, leftOut, unreadable, _ in
                picksFiles = false
                let added = VerbaTicketFiles.adding(picked, leftOut: leftOut, unreadable: unreadable, to: files)
                files = added.files
                problem = added.problem
            }
        }
    }

    @ViewBuilder
    private var pictures: some View {
        VerbaFieldLabel(title: "Pictures and files")
            .padding(.top, 10)
        ForEach(files) { file in
            HStack(spacing: 10) {
                Image(systemName: file.upload.mimeType.hasPrefix("image/") ? "photo" : "doc")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                Text(verbatim: file.upload.name)
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.text)
                    .lineLimit(1)
                    .truncationMode(.middle)
                Spacer()
                Button {
                    files.removeAll { $0.id == file.id }
                } label: {
                    Image(systemName: "xmark.circle.fill")
                        .foregroundStyle(VerbaColor.faint)
                        .frame(width: 44, height: 36)
                }
                .buttonStyle(.plain)
                .accessibilityLabel(Text(L10n.text("Remove")))
            }
        }
        if files.count < VerbaTicketFiles.count {
            VerbaSheetRow(systemImage: "plus", title: "Add photos or files") { picksFiles = true }
                .accessibilityIdentifier("verba.ticket.addFiles")
        }
    }

    @ViewBuilder
    private func form(_ draft: VerbaAPIMessageDraft) -> some View {
        Text(L10n.format("Asked by %@", draft.author.map(store.shownName(for:)) ?? authorName))
            .font(.system(size: 13))
            .foregroundStyle(VerbaColor.muted)
            .padding(.bottom, 10)
        HStack(spacing: 2) {
            VerbaFieldLabel(title: "Subject")
            Text(verbatim: "*").foregroundStyle(VerbaColor.badge)
        }
        TextField("", text: $subject)
            .font(.system(size: 15))
            .padding(.horizontal, 12)
            .frame(height: 44)
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(showsSubjectError ? VerbaColor.badge : VerbaColor.lineStrong))
            .onChange(of: subject) { showsSubjectError = false }
            .accessibilityIdentifier("verba.ticket.subject")
        if showsSubjectError {
            Text("Give the ticket a subject.")
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.badge)
        }
        VerbaFieldLabel(title: "Description")
            .padding(.top, 10)
        TextEditor(text: $details)
            .font(.system(size: 15))
            .scrollContentBackground(.hidden)
            .padding(.horizontal, 7)
            .frame(height: 88)
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
        HStack(alignment: .top, spacing: 10) {
            VerbaOptionMenu(title: "Priority", options: draft.priorities ?? [], value: $priority)
            if let kinds = draft.kinds, !kinds.isEmpty {
                VerbaOptionMenu(title: "Kind", options: kinds, value: $kind)
            }
        }
        .padding(.top, 10)
        HStack(alignment: .top, spacing: 10) {
            if let modules = draft.modules, !modules.isEmpty, draft.kinds?.isEmpty == false {
                VerbaOptionMenu(title: "Module", options: modules, value: $module, noneTitle: "Which part of aiku")
            }
            if let types = draft.types, !types.isEmpty {
                VerbaOptionMenu(title: "Type", options: types, value: $type)
            }
        }
        .padding(.top, 10)
        VerbaFieldLabel(title: "Page where it happens")
            .padding(.top, 10)
        TextField("", text: $page, prompt: Text(verbatim: "https://app.aiku.io/..."))
            .font(.system(size: 15))
            .keyboardType(.URL)
            .textInputAutocapitalization(.never)
            .autocorrectionDisabled()
            .padding(.horizontal, 12)
            .frame(height: 44)
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
            .accessibilityIdentifier("verba.ticket.page")
        pictures
        Toggle(isOn: $isMutedForMe) {
            Text("Mute this ticket for me")
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.text)
        }
        .tint(VerbaColor.accent)
        .padding(.top, 10)
        .accessibilityIdentifier("verba.ticket.mute")
        if let problem {
            Text(verbatim: problem)
                .font(.system(size: 13, weight: .semibold))
                .foregroundStyle(VerbaColor.badge)
                .padding(.top, 6)
        }
        HStack(spacing: 10) {
            Spacer()
            VerbaSecondaryButton(title: "Cancel", action: onClose)
            VerbaPrimaryButton(title: "Raise a ticket", isCompact: true, action: raise)
                .disabled(isSending)
                .opacity(isSending ? 0.5 : 1)
                .accessibilityIdentifier("verba.ticket.raise")
        }
        .padding(.top, 14)
    }

    private func loadDraft() async {
        guard draft == nil else { return }
        do {
            let loaded = try await store.messageDraft(of: message.id, in: chatID)
            subject = loaded.isPrivate == false ? loaded.subject ?? "" : ""
            details = loaded.description ?? message.body
            kind = loaded.kinds?.first?.value
            type = loaded.types?.first?.value
            draft = loaded
        } catch {
            problem = error.localizedDescription
        }
    }

    private func raise() {
        let trimmed = subject.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !trimmed.isEmpty else {
            showsSubjectError = true
            return
        }
        let address = page.trimmingCharacters(in: .whitespacesAndNewlines)
        let fields = VerbaTicketFields(subject: trimmed, description: details, priority: priority, module: module, kind: kind, type: type, referenceURL: address.isEmpty ? nil : address, confirmsCopy: draft?.isPrivate != false && hasAgreedToCopy, isMutedForMe: isMutedForMe, files: files.map(\.upload))
        isSending = true
        problem = nil
        Task {
            defer { isSending = false }
            do {
                let reference = try await store.raiseTicket(fields, from: message.id, in: chatID)
                onRaised(reference)
            } catch {
                problem = error.localizedDescription
            }
        }
    }
}

struct VerbaAddToTicketSheet: View {
    let message: VerbaMessage
    let chatID: String
    let onAdded: (String) -> Void
    let onClose: () -> Void
    @State private var query = ""
    @State private var found: [VerbaTicket] = []
    @State private var hasSearched = false
    @State private var hasLoadedDraft = false
    @State private var isPrivate = true
    @State private var hasAgreedToCopy = false
    @State private var isSending = false
    @State private var problem: String?
    @State private var hasThread = false
    @State private var wholeThread = false
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: "Add to ticket…") {
            if !hasLoadedDraft {
                ProgressView()
                    .frame(maxWidth: .infinity, minHeight: 120)
            } else if isPrivate, !hasAgreedToCopy {
                VerbaCopyQuestion(onContinue: { hasAgreedToCopy = true }, onClose: onClose)
            } else {
                search
            }
        }
        .task {
            guard !hasLoadedDraft else { return }
            let draft = try? await store.messageDraft(of: message.id, in: chatID)
            guard !Task.isCancelled else { return }
            hasThread = draft?.hasThread ?? false
            isPrivate = draft?.isPrivate ?? true
            hasLoadedDraft = true
        }
        .task(id: query) {
            try? await Task.sleep(for: .milliseconds(query.isEmpty ? 0 : 350))
            guard !Task.isCancelled else { return }
            do {
                found = try await store.searchTickets(query.trimmingCharacters(in: .whitespaces))
                hasSearched = true
            } catch where error.isCancellation {
                return
            } catch {
                problem = error.localizedDescription
            }
        }
    }

    private var search: some View {
        VStack(alignment: .leading, spacing: 4) {
            TextField(L10n.text("Find a ticket"), text: $query)
                .font(.system(size: 15))
                .textInputAutocapitalization(.never)
                .autocorrectionDisabled()
                .padding(.horizontal, 12)
                .frame(height: 44)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
                .accessibilityIdentifier("verba.ticket.search")
                .padding(.bottom, 6)
            if hasThread {
                Toggle(isOn: $wholeThread) {
                    Text("Add the whole thread (only messages the ticket does not have yet)")
                        .font(.system(size: 13))
                        .foregroundStyle(VerbaColor.text)
                }
                .tint(VerbaColor.accent)
                .padding(.bottom, 6)
                .accessibilityIdentifier("verba.ticket.wholeThread")
            }
            if let problem {
                Text(verbatim: problem)
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(VerbaColor.badge)
            }
            if hasSearched && found.isEmpty {
                Text("No open ticket matches.")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                    .frame(minHeight: 44)
            }
            ForEach(found) { ticket in
                Button {
                    add(ticket)
                } label: {
                    VStack(alignment: .leading, spacing: 2) {
                        Text(verbatim: [ticket.id, ticket.status].filter { !$0.isEmpty }.joined(separator: " · "))
                            .font(.system(size: 13, weight: .bold))
                            .foregroundStyle(VerbaColor.muted)
                        Text(verbatim: ticket.subject)
                            .font(.system(size: 16))
                            .foregroundStyle(VerbaColor.text)
                            .multilineTextAlignment(.leading)
                    }
                    .frame(maxWidth: .infinity, minHeight: 44, alignment: .leading)
                    .padding(.vertical, 4)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .disabled(isSending)
                .opacity(isSending ? 0.5 : 1)
            }
            HStack {
                Spacer()
                VerbaSecondaryButton(title: "Cancel", action: onClose)
            }
            .padding(.top, 8)
        }
    }

    private func add(_ ticket: VerbaTicket) {
        isSending = true
        Task {
            defer { isSending = false }
            do {
                onAdded(try await store.addToTicket(ticket.id, messageID: message.id, in: chatID, wholeThread: wholeThread, confirmsCopy: isPrivate && hasAgreedToCopy))
            } catch {
                problem = error.localizedDescription
            }
        }
    }
}
