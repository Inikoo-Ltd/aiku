import SwiftUI

struct VerbaComposer: View {
    let placeholder: String
    @Binding var draft: String
    @Binding var replyingTo: VerbaQuote?
    var showsPolish = false
    var isFocused: FocusState<Bool>.Binding
    var onSendLater: (() -> Void)?
    var onAttach: (() -> Void)?
    var onEmoji: (() -> Void)?
    var onGif: (() -> Void)?
    let onSend: () -> Void
    @State private var showsFormatting = true
    @State private var isRecording = false

    private var canSend: Bool {
        !draft.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 0) {
            if let replyingTo {
                replyStrip(replyingTo)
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
                actionBar
            }
        }
        .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 10))
        .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(VerbaColor.lineStrong))
        .padding(.horizontal, 10)
        .padding(.top, 6)
        .padding(.bottom, 8)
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
        HStack(spacing: 14) {
            ForEach(["bold", "italic", "strikethrough"], id: \.self) { name in
                Image(systemName: name)
            }
            Rectangle().fill(VerbaColor.line).frame(width: 1, height: 16)
            Image(systemName: "list.number")
            Image(systemName: "list.bullet")
            Rectangle().fill(VerbaColor.line).frame(width: 1, height: 16)
            Image(systemName: "text.quote")
            Image(systemName: "chevron.left.forwardslash.chevron.right")
            Text(verbatim: "{ }").font(.system(size: 13, weight: .semibold))
        }
        .font(.system(size: 14))
        .foregroundStyle(VerbaColor.muted)
        .padding(.horizontal, 12)
        .frame(height: 34)
        .accessibilityHidden(true)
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
            composerIcon("at", label: "Mention someone") { draft += "@" }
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
            Rectangle().fill(VerbaColor.line).frame(width: 1, height: 18)
            composerIcon("mic", label: "Record a voice note") { isRecording = true }
            Spacer(minLength: 4)
            if showsPolish {
                polishButton(showsLabel: showsPolishLabel)
            }
            sendButton
        }
    }

    private var sendButton: some View {
        Image(systemName: "paperplane.fill")
            .font(.system(size: 14))
            .foregroundStyle(canSend ? .white : VerbaColor.faint)
            .frame(width: 38, height: 32)
            .background(canSend ? VerbaColor.primary : .clear, in: RoundedRectangle(cornerRadius: 6))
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
    }

    private func polishButton(showsLabel: Bool) -> some View {
        Button {} label: {
            Group {
                if showsLabel {
                    Text("Polish & send")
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
        .accessibilityLabel("Polish & send")
    }

    private var recordingBar: some View {
        VStack(alignment: .leading, spacing: 10) {
            HStack(spacing: 8) {
                Circle().fill(VerbaColor.badge).frame(width: 8, height: 8)
                Text(L10n.format("Recording · %@", "0:42"))
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.text)
                Text(L10n.format("%lld seconds left", 138))
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.muted)
            }
            HStack(spacing: 8) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel") { isRecording = false }
                VerbaPrimaryButton(title: "Send voice note", isCompact: true) { isRecording = false }
            }
        }
        .padding(12)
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

struct VerbaMessageActions: View {
    let message: VerbaMessage
    let hasTranslation: Bool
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
    var onTogglePin: (() -> Void)?
    var onEditedVersions: (() -> Void)?
    var onEdit: (() -> Void)?
    var onDelete: (() -> Void)?
    var onReceipts: (() -> Void)?

    private var isMine: Bool { message.authorID == VerbaStore.meID }

    var body: some View {
        VerbaSheet {
            HStack(spacing: 8) {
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
            if isDesk {
                deskRows
            } else {
                chatRows
            }
        }
    }

    @ViewBuilder
    private var deskRows: some View {
        VerbaSheetRow(systemImage: "bubble.left.and.text.bubble.right", title: "Reply in thread", action: onReplyInThread ?? onReply)
        VerbaSheetRow(systemImage: "doc.on.doc", title: "Copy text", action: onCopy)
        VerbaSheetRow(systemImage: message.isPinned ? "pin.slash" : "pin", title: message.isPinned ? "Unpin from channel" : "Pin to channel", action: onTogglePin ?? onDismiss)
        if let onEditedVersions {
            VerbaSheetRow(systemImage: "clock.arrow.circlepath", title: "Edited versions", action: onEditedVersions)
        }
        ownRows
    }

    @ViewBuilder
    private var ownRows: some View {
        if isMine {
            if let onReceipts {
                VerbaSheetRow(systemImage: "checkmark.circle", title: "Who has read this", action: onReceipts)
            }
            if !message.body.isEmpty, let onEdit {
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
            VerbaSheetRow(systemImage: "doc.on.doc", title: "Copy text", action: onCopy)
            VerbaSheetRow(systemImage: "arrowshape.turn.up.right", title: "Forward…", action: onForward ?? onDismiss)
            if hasTranslation {
                VerbaSheetRow(systemImage: "character.bubble", title: "Show translation", action: onTranslate)
            }
            VerbaSheetDivider()
            VerbaSheetRow(systemImage: "checklist", title: "Create a task from this message", action: onCreateTask ?? onDismiss)
            VerbaSheetRow(systemImage: "lifepreserver", title: "Raise a ticket", action: onRaiseTicket ?? onDismiss)
            VerbaSheetRow(systemImage: "plus", title: "Add to ticket…", action: onAddToTicket ?? onDismiss)
            VerbaSheetDivider()
            VerbaSheetRow(systemImage: "alarm", title: "Remind me in an hour") { remind(at: VerbaSchedule.inAnHour()) }
            VerbaSheetRow(systemImage: "alarm", title: "Remind me tomorrow at 9:00") { remind(at: VerbaSchedule.tomorrowAtNine()) }
            VerbaSheetRow(systemImage: "alarm", title: "Remind me at a time…", action: onRemindAtTime ?? onDismiss)
            if isMine {
                VerbaSheetDivider()
                if let onEditedVersions {
                    VerbaSheetRow(systemImage: "clock.arrow.circlepath", title: "Edited versions", action: onEditedVersions)
                }
                ownRows
            }
    }

    private func remind(at date: Date) {
        if let onRemind {
            onRemind(date)
        } else {
            onDismiss()
        }
    }
}
