import SwiftUI

struct VerbaComposer: View {
    let placeholder: String
    @Binding var draft: String
    @Binding var replyingTo: VerbaQuote?
    var onPolish: (() -> Void)?
    var isPolishing = false
    var polishTitle = VerbaComposerMode.polishAndSend.title
    var isFocused: FocusState<Bool>.Binding
    var onSendLater: (() -> Void)?
    var onAttach: (() -> Void)?
    var onEmoji: (() -> Void)?
    var onGif: (() -> Void)?
    var mentionCandidates: [VerbaPerson] = []
    var pendingFiles: Binding<[VerbaPendingFile]>?
    var quickReplies: [String] = []
    var onQuickReply: ((String) -> Void)?
    var onSendVoice: ((VerbaRecordedVoice) -> Void)?
    var slackPeople: [VerbaMentionable]?
    var slackChannels: [VerbaMentionable] = []
    var chosenMentions: Binding<[VerbaMentionable]>?
    var textLimit = VerbaTextLimit.verba
    var fileLimit = VerbaUploadFile.verbaFileCount
    let onSend: () -> Void
    @State private var showsFormatting = true
    @State private var addsLink = false
    @State private var recorder = VerbaVoiceRecorder()
    @State private var isStartingRecording = false

    private var isRecording: Bool { recorder.isRecording }

    private var files: [VerbaAttachment] { pendingFiles?.wrappedValue.map(\.attachment) ?? [] }

    private var canSend: Bool {
        (!draft.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty || !files.isEmpty) && !textLimit.isTooLong(draft)
    }

    private var mentionQuery: String? {
        let token = draft.split(omittingEmptySubsequences: false) { $0 == " " || $0 == "\n" }.last ?? ""
        guard token.hasPrefix("@") else { return nil }
        return token.dropFirst().lowercased()
    }

    private var mentionMatches: [VerbaPerson] {
        guard slackPeople == nil, let query = mentionQuery else { return [] }
        return Array(mentionCandidates.filter { person in
            person.id != VerbaStore.meID && (query.isEmpty || person.handle.lowercased().hasPrefix(query) || person.name.lowercased().hasPrefix(query))
        }.prefix(5))
    }

    private var slackMatches: [VerbaMentionable] {
        guard let slackPeople, let query = mentionQuery else { return [] }
        return VerbaSlackMentions.matching(query, in: slackPeople)
    }

    private var channelQuery: String? {
        let token = draft.split(omittingEmptySubsequences: false) { $0 == " " || $0 == "\n" }.last ?? ""
        guard token.hasPrefix(VerbaSlackMentions.channelPrefix) else { return nil }
        let query = token.dropFirst()
        guard query.allSatisfy({ $0.isLetter || $0.isNumber || $0 == "." || $0 == "_" || $0 == "-" }) else { return nil }
        return String(query)
    }

    private var channelMatches: [VerbaMentionable] {
        guard let query = channelQuery else { return [] }
        return VerbaSlackMentions.matchingChannels(query, in: slackChannels)
    }

    private var emojiQuery: String? {
        let token = draft.split(omittingEmptySubsequences: false) { $0 == " " || $0 == "\n" }.last ?? ""
        guard token.hasPrefix(":"), token.count > 2 else { return nil }
        return String(token.dropFirst())
    }

    private var emojiList: some View {
        let customMatches = VerbaCustomEmoji.matching(emojiQuery ?? "")
        let matches = Array(VerbaEmojiNames.matching(emojiQuery ?? "").prefix(max(0, 8 - customMatches.count)))
        return VStack(alignment: .leading, spacing: 0) {
            Text(L10n.format("Emoji matching %@", ":" + (emojiQuery ?? "")))
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.muted)
                .padding(.horizontal, 10)
                .padding(.vertical, 4)
            ForEach(customMatches, id: \.self) { name in
                Button {
                    insertEmoji(VerbaCustomEmoji.code(of: name))
                } label: {
                    HStack(spacing: 8) {
                        VerbaEmojiGlyph(emoji: VerbaCustomEmoji.code(of: name), side: 20)
                        Text(verbatim: VerbaCustomEmoji.code(of: name))
                            .font(.system(size: 14))
                            .foregroundStyle(VerbaColor.text)
                        Spacer()
                    }
                    .padding(.horizontal, 10)
                    .frame(minHeight: 44)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
            }
            ForEach(matches, id: \.name) { match in
                Button {
                    insertEmoji(match.emoji)
                } label: {
                    HStack(spacing: 8) {
                        Text(verbatim: match.emoji).font(.system(size: 18))
                        Text(verbatim: ":\(match.name):")
                            .font(.system(size: 14))
                            .foregroundStyle(VerbaColor.text)
                        Spacer()
                    }
                    .padding(.horizontal, 10)
                    .frame(minHeight: 44)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityLabel(Text(verbatim: "\(match.emoji) \(match.name)"))
            }
        }
        .padding(4)
        .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 12))
        .overlay(RoundedRectangle(cornerRadius: 12).strokeBorder(VerbaColor.lineStrong))
    }

    private func insertEmoji(_ emoji: String) {
        guard emojiQuery != nil, let colon = draft.lastIndex(of: ":") else { return }
        draft = String(draft[..<colon]) + emoji + " "
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 6) {
            if !VerbaEmojiNames.matching(emojiQuery ?? "").isEmpty || !VerbaCustomEmoji.matching(emojiQuery ?? "").isEmpty {
                emojiList
            }
            if !mentionMatches.isEmpty {
                mentionList
            } else if !slackMatches.isEmpty {
                VerbaSlackMentionList(people: slackMatches, onPick: insertMention)
            } else if !channelMatches.isEmpty {
                VerbaSlackMentionList(people: channelMatches, onPick: insertChannel)
            } else if draft.isEmpty, files.isEmpty, replyingTo == nil, !quickReplies.isEmpty, !isRecording {
                quickReplyRow
            }
            box
        }
        .padding(.horizontal, 10)
        .padding(.top, 6)
        .padding(.bottom, 8)
        .onChange(of: draft) { _, text in
            keepChosenMentions(in: text)
        }
    }

    private func keepChosenMentions(in text: String) {
        guard let chosenMentions else { return }
        let kept = VerbaSlackMentions.stillChosen(chosenMentions.wrappedValue, in: text)
        if kept != chosenMentions.wrappedValue {
            chosenMentions.wrappedValue = kept
        }
    }

    private func insertMention(_ person: VerbaMentionable) {
        guard mentionQuery != nil, let atIndex = draft.lastIndex(of: "@") else { return }
        draft = String(draft[..<atIndex]) + "@\(person.label) "
        if let chosenMentions, !chosenMentions.wrappedValue.contains(person) {
            chosenMentions.wrappedValue.append(person)
        }
    }

    private func insertChannel(_ channel: VerbaMentionable) {
        guard channelQuery != nil, let hashIndex = draft.lastIndex(of: "#") else { return }
        draft = String(draft[..<hashIndex]) + VerbaSlackMentions.typed(channel) + " "
        if let chosenMentions, !chosenMentions.wrappedValue.contains(channel) {
            chosenMentions.wrappedValue.append(channel)
        }
    }

    private var mentionList: some View {
        VStack(spacing: 0) {
            ForEach(mentionMatches) { person in
                Button {
                    insertMention(person)
                } label: {
                    HStack(spacing: 8) {
                        VerbaAvatar(person, size: 22, showsPresence: false)
                        Text(verbatim: person.name)
                            .font(.system(size: 14, weight: .bold))
                            .foregroundStyle(VerbaColor.text)
                        Text(verbatim: "@\(person.handle)")
                            .font(.system(size: 14))
                            .foregroundStyle(VerbaColor.muted)
                        Spacer()
                    }
                    .padding(.horizontal, 10)
                    .frame(minHeight: 44)
                    .background(person.id == mentionMatches.first?.id ? VerbaColor.surfaceSoft : .clear, in: RoundedRectangle(cornerRadius: 8))
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityLabel(Text(verbatim: "\(person.name), @\(person.handle)"))
            }
        }
        .padding(4)
        .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 12))
        .overlay(RoundedRectangle(cornerRadius: 12).strokeBorder(VerbaColor.lineStrong))
    }

    private var quickReplyRow: some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(spacing: 8) {
                ForEach(quickReplies, id: \.self) { reply in
                    Button {
                        onQuickReply?(reply)
                    } label: {
                        Text(L10n.text(reply))
                            .font(.system(size: 13))
                            .foregroundStyle(VerbaColor.text)
                            .padding(.horizontal, 12)
                            .frame(minHeight: 32)
                            .overlay(Capsule().strokeBorder(VerbaColor.lineStrong))
                            .contentShape(Capsule())
                    }
                    .buttonStyle(.plain)
                }
            }
            .padding(.vertical, 6)
        }
    }

    private func insertMention(_ person: VerbaPerson) {
        guard mentionQuery != nil, let atIndex = draft.lastIndex(of: "@") else { return }
        draft = String(draft[..<atIndex]) + "@\(person.handle) "
    }

    private var fileChips: some View {
        VStack(alignment: .leading, spacing: 4) {
            FlowLayout(spacing: 6, lineSpacing: 6) {
                ForEach(Array(files.enumerated()), id: \.offset) { index, file in
                    HStack(spacing: 4) {
                        Text(verbatim: Self.fileName(file))
                            .font(.system(size: 13))
                            .foregroundStyle(VerbaColor.text)
                            .lineLimit(1)
                        Button {
                            pendingFiles?.wrappedValue.remove(at: index)
                        } label: {
                            Image(systemName: "xmark")
                                .font(.system(size: 10, weight: .bold))
                                .foregroundStyle(VerbaColor.muted)
                                .frame(width: 24, height: 24)
                                .contentShape(Rectangle())
                        }
                        .buttonStyle(.plain)
                        .accessibilityLabel(Text(L10n.format("Remove %@", Self.fileName(file))))
                    }
                    .padding(.leading, 8)
                    .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 6))
                }
            }
        }
        .padding(.horizontal, 12)
        .padding(.top, 8)
    }

    static func fileName(_ attachment: VerbaAttachment) -> String {
        switch attachment {
        case .photo(let label): label
        case .file(let name, _, _): name
        case .gif(let name): name
        case .voice: L10n.text("Voice note")
        }
    }

    private var box: some View {
        VStack(alignment: .leading, spacing: 0) {
            if let replyingTo {
                replyStrip(replyingTo)
            }
            if !files.isEmpty {
                fileChips
            }
            if isRecording {
                recordingBar
            } else {
                if showsFormatting {
                    formattingBar
                }
                TextField("", text: $draft, prompt: Text(verbatim: placeholder).foregroundStyle(VerbaColor.faint), axis: .vertical)
                    .font(.system(size: 15))
                    .foregroundStyle(VerbaColor.text)
                    .lineLimit(1...6)
                    .focused(isFocused)
                    .padding(.horizontal, 12)
                    .padding(.vertical, 8)
                    .accessibilityIdentifier("verba.composer")
                if let note = textLimit.note(for: draft) {
                    Text(verbatim: note)
                        .font(.system(size: 12))
                        .foregroundStyle(textLimit.isTooLong(draft) ? VerbaColor.badge : VerbaColor.muted)
                        .padding(.horizontal, 12)
                        .padding(.bottom, 4)
                }
                if let problem = recorder.problem {
                    Text(verbatim: problem)
                        .font(.system(size: 13))
                        .foregroundStyle(VerbaColor.badge)
                        .padding(.horizontal, 12)
                        .padding(.bottom, 4)
                }
                actionBar
                if !files.isEmpty {
                    Text(L10n.format("Up to %lld files in one message.", fileLimit))
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.muted)
                        .padding(.horizontal, 12)
                        .padding(.bottom, 8)
                }
            }
        }
        .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 10))
        .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(VerbaColor.lineStrong))
    }

    private func replyStrip(_ quote: VerbaQuote) -> some View {
        HStack(spacing: 6) {
            (Text("Replying to ") + Text(verbatim: quote.author).bold() + Text(verbatim: ": \(quote.text)"))
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.muted)
                .lineLimit(1)
            Spacer()
            Button {
                replyingTo = nil
            } label: {
                Image(systemName: "xmark")
                    .font(.system(size: 12, weight: .semibold))
                    .foregroundStyle(VerbaColor.muted)
                    .frame(width: 32, height: 32)
            }
            .buttonStyle(.plain)
            .accessibilityLabel("Cancel reply")
        }
        .padding(.leading, 12)
        .overlay(alignment: .bottom) {
            Rectangle().fill(VerbaColor.line).frame(height: 1)
        }
    }

    private var formattingBar: some View {
        HStack(spacing: 2) {
            markButton("bold", label: "Bold", marker: "*")
            markButton("italic", label: "Italic", marker: "_")
            markButton("strikethrough", label: "Strikethrough", marker: "~")
            if textLimit == .verba {
                formatButton(label: "Link", isOn: false) {
                    addsLink = true
                } icon: {
                    Image(systemName: "link")
                }
            }
            Rectangle().fill(VerbaColor.line).frame(width: 1, height: 16).padding(.horizontal, 5)
            lineButton("list.number", label: "Numbered list", prefix: "1. ")
            lineButton("list.bullet", label: "Bullet list", prefix: "- ")
            Rectangle().fill(VerbaColor.line).frame(width: 1, height: 16).padding(.horizontal, 5)
            lineButton("text.quote", label: "Quote", prefix: "> ")
            markButton("chevron.left.forwardslash.chevron.right", label: "Code", marker: "`")
            formatButton(label: "Code block", isOn: VerbaComposerFormat.isOpen("```", in: draft)) {
                draft = VerbaComposerFormat.togglingBlock(in: draft)
            } icon: {
                Text(verbatim: "{ }").font(.system(size: 13, weight: .semibold))
            }
        }
        .font(.system(size: 14))
        .padding(.horizontal, 4)
        .frame(height: 34)
        .verbaSheet(isPresented: $addsLink) {
            VerbaLinkSheet { markup in
                draft = VerbaLinkMarkup.appending(markup, to: draft)
                addsLink = false
                isFocused.wrappedValue = true
            } onClose: {
                addsLink = false
            }
        }
    }

    private func markButton(_ systemName: String, label: String, marker: String) -> some View {
        formatButton(label: label, isOn: VerbaComposerFormat.isOpen(marker, in: draft)) {
            draft += marker
        } icon: {
            Image(systemName: systemName)
        }
    }

    private func lineButton(_ systemName: String, label: String, prefix: String) -> some View {
        formatButton(label: label, isOn: VerbaComposerFormat.lastLine(of: draft).hasPrefix(prefix)) {
            draft = VerbaComposerFormat.togglingPrefix(prefix, in: draft)
        } icon: {
            Image(systemName: systemName)
        }
    }

    private func formatButton(label: String, isOn: Bool, action: @escaping () -> Void, @ViewBuilder icon: () -> some View) -> some View {
        Button(action: action) {
            icon()
                .foregroundStyle(isOn ? VerbaColor.text : VerbaColor.muted)
                .frame(width: 30, height: 28)
                .background(isOn ? VerbaColor.surfaceSoft : .clear, in: RoundedRectangle(cornerRadius: 6))
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(L10n.text(label))
        .accessibilityAddTraits(isOn ? .isSelected : [])
    }

    private var actionBar: some View {
        ViewThatFits(in: .horizontal) {
            actionRow(showsPolishLabel: true)
            actionRow(showsPolishLabel: false)
        }
        .padding(.horizontal, 6)
        .padding(.bottom, 6)
    }

    private func actionRow(showsPolishLabel: Bool) -> some View {
        HStack(spacing: 2) {
            composerIcon("plus", label: "Add photos or files") { onAttach?() }
            composerIcon("textformat", label: "Formatting") { showsFormatting.toggle() }
            composerIcon("face.smiling", label: "Emoji") { onEmoji?() }
            composerIcon("at", label: "Mention someone") { draft = VerbaComposerFormat.mentionStart(in: draft) }
            Button {
                onGif?()
            } label: {
                Text(verbatim: "GIF")
                    .font(.system(size: 11, weight: .heavy))
                    .foregroundStyle(VerbaColor.muted)
                    .frame(width: 32, height: 34)
            }
            .buttonStyle(.plain)
            .accessibilityLabel("Send a GIF")
            Spacer(minLength: 4)
            if onPolish != nil {
                polishButton(showsLabel: showsPolishLabel)
            }
            if onSendVoice != nil, !canSend {
                composerIcon("mic", label: "Record a voice note") { startRecording() }
                    .disabled(isStartingRecording)
            } else {
                sendButton
            }
        }
    }

    private var sendButton: some View {
        HStack(spacing: 0) {
            Image(systemName: "paperplane.fill")
                .font(.system(size: 14))
                .foregroundStyle(canSend ? .white : VerbaColor.faint)
                .frame(width: 38, height: 32)
                .contentShape(Rectangle())
                .onTapGesture {
                    if canSend {
                        onSend()
                    }
                }
                .onLongPressGesture(minimumDuration: 0.4) {
                    onSendLater?()
                }
                .accessibilityElement()
                .accessibilityAddTraits(.isButton)
                .accessibilityLabel(L10n.text("Send"))
                .accessibilityHint(onSendLater == nil ? "" : L10n.text("Touch and hold to send later"))
                .accessibilityAction(named: L10n.text("Send later")) {
                    onSendLater?()
                }
                .accessibilityIdentifier("verba.send")
            if let onSendLater, files.isEmpty {
                Rectangle()
                    .fill((canSend ? Color.white : VerbaColor.faint).opacity(0.35))
                    .frame(width: 1, height: 16)
                Button(action: onSendLater) {
                    Image(systemName: "chevron.down")
                        .font(.system(size: 11, weight: .semibold))
                        .foregroundStyle(canSend ? .white : VerbaColor.faint)
                        .frame(width: 26, height: 32)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .disabled(!canSend)
                .accessibilityLabel(L10n.text("Send later"))
                .accessibilityIdentifier("verba.sendLater")
            }
        }
        .background(canSend ? VerbaColor.primary : .clear, in: RoundedRectangle(cornerRadius: 6))
    }

    private func polishButton(showsLabel: Bool) -> some View {
        Button {
            onPolish?()
        } label: {
            Group {
                if isPolishing {
                    ProgressView()
                        .controlSize(.small)
                        .frame(width: 32)
                } else if showsLabel {
                    Text(L10n.text(polishTitle))
                        .font(.system(size: 12, weight: .semibold))
                        .lineLimit(1)
                        .fixedSize()
                        .padding(.horizontal, 8)
                } else {
                    Image(systemName: "wand.and.stars")
                        .font(.system(size: 14))
                        .frame(width: 32)
                }
            }
            .foregroundStyle(VerbaColor.text)
            .frame(minHeight: 30)
            .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(VerbaColor.lineStrong))
        }
        .buttonStyle(.plain)
        .disabled(isPolishing || draft.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty)
        .accessibilityLabel(L10n.text(polishTitle))
    }

    private var recordingBar: some View {
        VStack(alignment: .leading, spacing: 10) {
            HStack(spacing: 8) {
                Circle().fill(VerbaColor.badge).frame(width: 8, height: 8)
                Text(L10n.format("Recording · %@", String(format: "%d:%02d", Int(recorder.elapsed) / 60, Int(recorder.elapsed) % 60)))
                    .font(.system(size: 14).monospacedDigit())
                    .foregroundStyle(VerbaColor.text)
                Text(L10n.format("%lld seconds left", recorder.secondsLeft))
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.muted)
            }
            HStack(spacing: 8) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel") { recorder.cancel() }
                VerbaPrimaryButton(title: "Send voice note", isCompact: true) { finishRecording() }
            }
        }
        .padding(12)
    }

    private func startRecording() {
        guard !isStartingRecording else { return }
        isStartingRecording = true
        isFocused.wrappedValue = false
        Task {
            await recorder.start()
            isStartingRecording = false
        }
    }

    private func finishRecording() {
        if let voice = recorder.finish() {
            onSendVoice?(voice)
        }
    }

    private func composerIcon(_ systemName: String, label: String, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Image(systemName: systemName)
                .font(.system(size: 16))
                .foregroundStyle(VerbaColor.muted)
                .frame(width: 32, height: 34)
        }
        .buttonStyle(.plain)
        .accessibilityLabel(L10n.text(label))
    }
}

struct VerbaSlackMentionList: View {
    let people: [VerbaMentionable]
    let onPick: (VerbaMentionable) -> Void

    var body: some View {
        VStack(spacing: 0) {
            ForEach(people) { person in
                Button {
                    onPick(person)
                } label: {
                    Text(verbatim: VerbaSlackMentions.typed(person))
                        .font(.system(size: 14, weight: .bold))
                        .foregroundStyle(VerbaColor.text)
                        .padding(.horizontal, 10)
                        .frame(maxWidth: .infinity, minHeight: 44, alignment: .leading)
                        .background(person.id == people.first?.id ? VerbaColor.surfaceSoft : .clear, in: RoundedRectangle(cornerRadius: 8))
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
            }
        }
        .padding(4)
        .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 12))
        .overlay(RoundedRectangle(cornerRadius: 12).strokeBorder(VerbaColor.lineStrong))
    }
}

struct VerbaMessageActions: View {
    let message: VerbaMessage
    let hasTranslation: Bool
    var showsOriginal = true
    var isCopyOnly = false
    let onReact: (String) -> Void
    let onReply: () -> Void
    let onCopy: () -> Void
    let onTranslate: () -> Void
    let onDismiss: () -> Void
    var onReplyInThread: (() -> Void)?
    var onForward: (() -> Void)?
    var onCreateTask: (() -> Void)?
    var onMoreReactions: (() -> Void)?
    var onRaiseTicket: (() -> Void)?
    var onAddToTicket: (() -> Void)?
    var onRemind: ((Date) -> Void)?
    var onRemindAtTime: (() -> Void)?
    var isDesk = false
    var isThreadReply = false
    var onTogglePin: (() -> Void)?
    var onEditedVersions: (() -> Void)?
    var onEdit: (() -> Void)?
    var onDelete: (() -> Void)?
    var onReceipts: (() -> Void)?
    var onMarkUnread: (() -> Void)?
    var onCopyImage: (() -> Void)?
    var onSeeReactions: (() -> Void)?
    var isInThread = false

    private var isMine: Bool { message.authorID == VerbaStore.meID }

    @ViewBuilder
    private var copyRows: some View {
        VerbaSheetRow(systemImage: "doc.on.doc", title: "Copy text", action: onCopy)
        if let onCopyImage {
            VerbaSheetRow(systemImage: "photo.on.rectangle", title: "Copy image", action: onCopyImage)
        }
    }

    var body: some View {
        if isCopyOnly {
            VerbaSheet {
                copyRows
                forwardRow
            }
        } else {
            actions
        }
    }

    private var actions: some View {
        VerbaSheet {
            HStack(spacing: 6) {
                ForEach(VerbaSample.quickReactions, id: \.self) { emoji in
                    Button {
                        onReact(emoji)
                    } label: {
                        Text(verbatim: emoji)
                            .font(.system(size: 22))
                            .frame(maxWidth: .infinity, minHeight: 44)
                            .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 8))
                    }
                    .buttonStyle(.plain)
                }
                Button(action: onMoreReactions ?? onDismiss) {
                    Image(systemName: "face.smiling")
                        .font(.system(size: 20))
                        .foregroundStyle(VerbaColor.muted)
                        .frame(maxWidth: .infinity, minHeight: 44)
                        .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 8))
                }
                .buttonStyle(.plain)
                .accessibilityLabel("More reactions")
            }
            VerbaSheetDivider()
            if isThreadReply {
                threadRows
            } else if isDesk {
                deskRows
            } else {
                chatRows
            }
        }
    }

    @ViewBuilder
    private var threadRows: some View {
        VerbaSheetRow(systemImage: "bubble.left", title: "Reply", action: onReply)
        copyRows
        if let onSeeReactions, !message.reactions.isEmpty {
            VerbaSheetRow(systemImage: "person.2", title: "See who reacted", action: onSeeReactions)
        }
        if let onForward {
            VerbaSheetRow(systemImage: "arrowshape.turn.up.right", title: "Forward…", action: onForward)
        }
        if hasTranslation {
            VerbaSheetRow(systemImage: "character.bubble", title: showsOriginal ? "Show translation" : "Show original", action: onTranslate)
        }
        if onRemind != nil, message.delivery != .failed {
            VerbaSheetDivider()
            VerbaSheetRow(systemImage: "alarm", title: "Remind me in an hour") { remind(at: VerbaSchedule.inAnHour()) }
            VerbaSheetRow(systemImage: "alarm", title: "Remind me tomorrow at 9:00") { remind(at: VerbaSchedule.tomorrowAtNine()) }
        }
    }

    @ViewBuilder
    private var deskRows: some View {
        if !isInThread {
            VerbaSheetRow(systemImage: "bubble.left.and.text.bubble.right", title: "Reply in thread", action: onReplyInThread ?? onReply)
        }
        copyRows
        forwardRow
        if !message.isSlack, hasTranslation {
            VerbaSheetRow(systemImage: "character.bubble", title: showsOriginal ? "Show translation" : "Show original", action: onTranslate)
        }
        markUnreadRow
        if let onTogglePin {
            VerbaSheetRow(systemImage: message.isPinned ? "pin.slash" : "pin", title: message.isPinned ? "Unpin from channel" : "Pin to channel", action: onTogglePin)
        }
        recordRows
        reminderRows
        if let onEditedVersions {
            VerbaSheetRow(systemImage: "clock.arrow.circlepath", title: "Edited versions", action: onEditedVersions)
        }
        ownRows
    }

    private var forwardAction: (() -> Void)? {
        if message.isSlack {
            return onForward
        }
        return onForward ?? onDismiss
    }

    @ViewBuilder
    private var forwardRow: some View {
        if let forwardAction {
            VerbaSheetRow(systemImage: "arrowshape.turn.up.right", title: "Forward…", action: forwardAction)
        }
    }

    @ViewBuilder
    private var markUnreadRow: some View {
        if let onMarkUnread {
            VerbaSheetRow(systemImage: "envelope.badge", title: "Mark as unread", action: onMarkUnread)
        }
        if let onSeeReactions, !message.reactions.isEmpty {
            VerbaSheetRow(systemImage: "person.2", title: "See who reacted", action: onSeeReactions)
        }
    }

    @ViewBuilder
    private var ownRows: some View {
        if isMine {
            if let onReceipts {
                VerbaSheetRow(systemImage: "checkmark.circle", title: "Who has read this", action: onReceipts)
            }
            if let onEdit {
                VerbaSheetRow(systemImage: "pencil", title: "Edit", action: onEdit)
            }
            if let onDelete {
                VerbaSheetRow(systemImage: "trash", title: "Delete", tint: Color(hex: 0xB4233F), action: onDelete)
            }
        }
    }

    @ViewBuilder
    private var chatRows: some View {
            VerbaSheetRow(systemImage: "bubble.left", title: "Reply", action: onReply)
            if let onReplyInThread {
                VerbaSheetRow(systemImage: "bubble.left.and.text.bubble.right", title: "Reply in thread", action: onReplyInThread)
            }
            copyRows
            forwardRow
            if hasTranslation {
                VerbaSheetRow(systemImage: "character.bubble", title: showsOriginal ? "Show translation" : "Show original", action: onTranslate)
            }
            markUnreadRow
            if let onTogglePin, message.id > 0 {
                VerbaSheetRow(systemImage: message.isPinned ? "pin.slash" : "pin", title: message.isPinned ? "Unpin" : "Pin to this conversation", action: onTogglePin)
            }
            recordRows
            reminderRows
            if isMine {
                VerbaSheetDivider()
                if let onEditedVersions {
                    VerbaSheetRow(systemImage: "clock.arrow.circlepath", title: "Edited versions", action: onEditedVersions)
                }
                ownRows
            }
    }

    @ViewBuilder
    private var recordRows: some View {
        if !message.isCallEntry {
            VerbaSheetDivider()
            VerbaSheetRow(systemImage: "checklist", title: "Create a task from this message", action: onCreateTask ?? onDismiss)
            VerbaSheetRow(systemImage: "lifepreserver", title: "Raise a ticket", action: onRaiseTicket ?? onDismiss)
            VerbaSheetRow(systemImage: "plus", title: "Add to ticket…", action: onAddToTicket ?? onDismiss)
        }
    }

    @ViewBuilder
    private var reminderRows: some View {
        VerbaSheetDivider()
        VerbaSheetRow(systemImage: "alarm", title: "Remind me in an hour") { remind(at: VerbaSchedule.inAnHour()) }
        VerbaSheetRow(systemImage: "alarm", title: "Remind me tomorrow at 9:00") { remind(at: VerbaSchedule.tomorrowAtNine()) }
        VerbaSheetRow(systemImage: "alarm", title: "Remind me at a time…", action: onRemindAtTime ?? onDismiss)
    }

    private func remind(at date: Date) {
        if let onRemind {
            onRemind(date)
        } else {
            onDismiss()
        }
    }
}

enum VerbaComposerFormat {
    static func lastLine(of text: String) -> Substring {
        text.split(separator: "\n", omittingEmptySubsequences: false).last ?? ""
    }

    static func isOpen(_ marker: String, in text: String) -> Bool {
        let outsideBlocks = marker == "```" ? text : text.components(separatedBy: "```").enumerated().filter { $0.offset.isMultiple(of: 2) }.map(\.element).joined()
        return !(outsideBlocks.components(separatedBy: marker).count - 1).isMultiple(of: 2)
    }

    static func togglingPrefix(_ prefix: String, in text: String) -> String {
        let line = lastLine(of: text)
        let start = String(text.dropLast(line.count))
        if line.hasPrefix(prefix) {
            return start + String(line.dropFirst(prefix.count))
        }
        let known = ["1. ", "- ", "• ", "> "].first { line.hasPrefix($0) }
        return start + prefix + String(line.dropFirst(known?.count ?? 0))
    }

    static func mentionStart(in text: String) -> String {
        guard let last = text.last, !last.isWhitespace else { return text + "@" }
        return text + " @"
    }

    static func togglingBlock(in text: String) -> String {
        text + (text.isEmpty || text.hasSuffix("\n") ? "" : "\n") + "```\n"
    }
}

enum VerbaLinkMarkup {
    static func webAddress(of typed: String) -> String? {
        let address = typed.trimmingCharacters(in: .whitespacesAndNewlines)
            .replacingOccurrences(of: "(", with: "%28")
            .replacingOccurrences(of: ")", with: "%29")
        let withScheme: String
        if let scheme = address.range(of: "^https?://", options: [.regularExpression, .caseInsensitive]) {
            withScheme = address[scheme].lowercased() + address[scheme.upperBound...]
        } else {
            withScheme = "https://" + address
        }
        let isWebAddress = withScheme.range(of: #"^https?://[^\s<>"]+\.[^\s<>"]+$"#, options: .regularExpression) != nil
        return isWebAddress ? withScheme : nil
    }

    static func markup(text: String, address: String) -> String {
        let label = text.replacingOccurrences(of: #"[\[\]\s]+"#, with: " ", options: .regularExpression)
            .trimmingCharacters(in: .whitespaces)
        return !label.isEmpty && label != address ? "[\(label)](\(address))" : address
    }

    static func appending(_ markup: String, to draft: String) -> String {
        guard let last = draft.last, !last.isWhitespace else { return draft + markup }
        return draft + " " + markup
    }
}

struct VerbaLinkSheet: View {
    let onInsert: (String) -> Void
    let onClose: () -> Void
    @State private var text = ""
    @State private var address = ""
    @State private var problem: String?
    @FocusState private var focusedField: Field?

    private enum Field {
        case text
        case address
    }

    var body: some View {
        VerbaSheet(title: "Add a link") {
            VerbaFieldLabel(title: "Text to show")
            field(text: $text, placeholder: "", for: .text)
            HStack(spacing: 2) {
                VerbaFieldLabel(title: "Web address")
                Text(verbatim: "*").font(.system(size: 13, weight: .bold)).foregroundStyle(VerbaColor.badge).padding(.bottom, 4)
            }
            .padding(.top, 6)
            field(text: $address, placeholder: "https://", for: .address)
                .keyboardType(.URL)
                .onChange(of: address) { problem = nil }
            if let problem {
                Text(verbatim: problem).font(.system(size: 13)).foregroundStyle(VerbaColor.badge)
            }
            HStack(spacing: 8) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel", action: onClose)
                VerbaPrimaryButton(title: "Add link", isCompact: true, action: addLink)
            }
            .padding(.top, 10)
        }
        .onAppear { focusedField = .text }
    }

    private func field(text: Binding<String>, placeholder: String, for kind: Field) -> some View {
        TextField(placeholder, text: text)
            .font(.system(size: 14))
            .autocorrectionDisabled(kind == .address)
            .textInputAutocapitalization(kind == .address ? .never : .sentences)
            .focused($focusedField, equals: kind)
            .submitLabel(kind == .text ? .next : .done)
            .onSubmit { kind == .text ? (focusedField = .address) : addLink() }
            .padding(.horizontal, 12)
            .frame(height: 42)
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(kind == .address && problem != nil ? VerbaColor.badge : VerbaColor.lineStrong))
    }

    private func addLink() {
        guard let webAddress = VerbaLinkMarkup.webAddress(of: address) else {
            problem = L10n.text("Enter a web address, such as https://www.example.com")
            focusedField = .address
            return
        }
        onInsert(VerbaLinkMarkup.markup(text: text, address: webAddress))
    }
}
