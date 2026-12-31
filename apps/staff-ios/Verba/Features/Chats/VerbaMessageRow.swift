import SwiftUI

struct VerbaMessageRow: View {
    let message: VerbaMessage
    let author: VerbaPerson?
    let startsRun: Bool
    let showsOriginal: Bool
    let onToggleOriginal: () -> Void
    let onReact: (String) -> Void
    let onApprove: (Bool) -> Void
    let onLongPress: () -> Void
    var onOpenProfile: (() -> Void)?
    var onOpenThread: (() -> Void)?
    var onOpenAttachment: (() -> Void)?
    var onDownload: (() -> Void)?
    var onOpenExtraFile: ((Int) -> Void)?
    var onDownloadExtraFile: ((Int) -> Void)?
    var onAlertAction: ((VerbaAlertAction) -> Void)?
    var onOpenReceipts: (() -> Void)?
    var onRetry: (() -> Void)?
    var onDiscard: (() -> Void)?
    var isWorking = false
    var replyAuthors: [VerbaPerson] = []
    var recordChips: [VerbaRecordChip] = []
    var recordCards: [VerbaRecordCard] = []
    var onAsk: ((VerbaRecordAsk) -> Void)?
    var onShareAnswer: (() -> Void)?
    var repeatsGap = false
    var onOpenQuote: ((Int) -> Void)?
    var onSwipeReply: (() -> Void)?
    var onSwipeForward: (() -> Void)?
    var onCallBack: ((Bool) -> Void)?
    var threadOrigin: String?
    var onOpenThreadOrigin: (() -> Void)?
    @Environment(\.openURL) private var openURL
    @State private var swipeOffset: CGFloat = 0
    @State private var isSwipeArmed = false
    private let settings = VerbaSettings.shared
    private static let swipeThreshold: CGFloat = 72

    private var isMine: Bool { message.authorID == VerbaStore.meID }

    private var usesBubble: Bool {
        settings.messageStyle == .bubbles && message.alert == nil && !message.isDeleted
    }

    private var isOnRight: Bool {
        usesBubble && isMine && settings.ownSide == .right
    }

    var body: some View {
        if !message.isGap {
            row
        } else if !repeatsGap {
            Text("Some messages here could not be brought over from Slack.")
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.muted)
                .multilineTextAlignment(.center)
                .frame(maxWidth: .infinity)
                .padding(.horizontal, 24)
                .padding(.vertical, 8)
        }
    }

    private var row: some View {
        Group {
            if isOnRight {
                rightRow
            } else {
                standardRow
            }
        }
        .padding(.horizontal, 14)
        .padding(.top, startsRun || isOnRight ? 10 : 2)
        .contentShape(Rectangle())
        .offset(x: swipeOffset)
        .background(alignment: swipeOffset > 0 ? .leading : .trailing) {
            swipeHint
        }
        .onLongPressGesture(minimumDuration: 0.4) {
            guard !message.isDeleted, message.alert == nil else { return }
            onLongPress()
        }
        .simultaneousGesture(swipeGesture, including: onSwipeReply == nil && onSwipeForward == nil ? .subviews : .all)
        .sensoryFeedback(.impact(weight: .medium), trigger: isSwipeArmed) { _, armed in armed }
        .accessibilityElement(children: .combine)
        .accessibilityAction(named: Text(L10n.text("Message actions"))) { onLongPress() }
        .modifier(VerbaSwipeActions(onReply: onSwipeReply, onForward: onSwipeForward))
    }

    @ViewBuilder
    private var swipeHint: some View {
        if swipeOffset != 0 {
            let isReply = swipeOffset > 0
            Label(L10n.text(isReply ? "Reply" : "Forward"), systemImage: isReply ? "arrowshape.turn.up.left" : "arrowshape.turn.up.right")
                .font(.system(size: 14, weight: .semibold))
                .foregroundStyle(isSwipeArmed ? VerbaColor.text : VerbaColor.muted)
                .padding(.horizontal, 20)
                .opacity(min(1, abs(swipeOffset) / Self.swipeThreshold))
        }
    }

    private var swipeGesture: some Gesture {
        DragGesture(minimumDistance: 24)
            .onChanged { value in
                guard abs(value.translation.width) > abs(value.translation.height) * 1.5 else { return }
                let limit = Self.swipeThreshold * 1.6
                let width = value.translation.width
                let allowed = width > 0 ? (onSwipeReply == nil ? 0 : min(width, limit)) : (onSwipeForward == nil ? 0 : max(width, -limit))
                swipeOffset = allowed
                isSwipeArmed = VerbaSwipe.isArmed(offset: allowed, threshold: Self.swipeThreshold)
            }
            .onEnded { _ in
                let offset = swipeOffset
                withAnimation(.spring(duration: 0.25)) {
                    swipeOffset = 0
                }
                isSwipeArmed = false
                switch VerbaSwipe.action(offset: offset, threshold: Self.swipeThreshold) {
                case .reply: onSwipeReply?()
                case .forward: onSwipeForward?()
                case nil: break
                }
            }
    }

    private var rightRow: some View {
        HStack(alignment: .top, spacing: 0) {
            Spacer(minLength: 56)
            VStack(alignment: .trailing, spacing: 3) {
                if message.isForwarded {
                    Label("Forwarded", systemImage: "arrowshape.turn.up.right")
                        .font(.system(size: 11).italic())
                        .foregroundStyle(VerbaColor.muted)
                }
                VStack(alignment: .leading, spacing: 4) {
                    myBubbleLine
                    content
                }
                .modifier(VerbaBubbleStyle(isMine: true))
            }
        }
    }

    private var standardRow: some View {
        HStack(alignment: .top, spacing: 10) {
            if startsRun, let author {
                profileButton {
                    VerbaAvatar(author, size: 36, showsPresence: false)
                }
            } else {
                Color.clear.frame(width: 36, height: 1)
            }
            VStack(alignment: .leading, spacing: 4) {
                if message.isForwarded {
                    Label("Forwarded", systemImage: "arrowshape.turn.up.right")
                        .font(.system(size: 11).italic())
                        .foregroundStyle(VerbaColor.muted)
                }
                if startsRun, !usesBubble {
                    nameLine
                }
                if usesBubble {
                    VStack(alignment: .leading, spacing: 4) {
                        if startsRun {
                            if isMine {
                                myBubbleLine
                            } else {
                                nameLine
                            }
                        }
                        content
                    }
                    .modifier(VerbaBubbleStyle(isMine: isMine))
                } else {
                    content
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        }
    }

    private var myBubbleLine: some View {
        HStack(spacing: 4) {
            Text(verbatim: "\(author?.name ?? "") · \(message.time)")
            if message.isImportant {
                importantFlag
            }
            if message.isPinned {
                Image(systemName: "pin.fill").foregroundStyle(Color(hex: 0x9A6A00))
            }
            if message.isEdited {
                Text("(edited)")
            }
            ticks
        }
        .font(.system(size: 12))
        .foregroundStyle(VerbaColor.muted)
    }

    private var nameLine: some View {
        HStack(spacing: 6) {
            profileButton {
                Text(verbatim: author?.name ?? "")
                    .font(.system(size: 14, weight: .bold))
                    .foregroundStyle(VerbaColor.text)
            }
            VerbaStatusEmoji(person: author)
            if author?.isApp == true, author?.id != VerbaStore.aikuID {
                Text(verbatim: "APP")
                    .font(.system(size: 9, weight: .bold))
                    .foregroundStyle(VerbaColor.muted)
                    .padding(.horizontal, 4)
                    .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 3))
            }
            if message.isImportant {
                importantFlag
            }
            if message.isPinned {
                Label("Pinned", systemImage: "pin.fill")
                    .font(.system(size: 10, weight: .semibold))
                    .foregroundStyle(Color(hex: 0x9A6A00))
                    .padding(.horizontal, 5)
                    .padding(.vertical, 1)
                    .background(VerbaColor.cautionSoft, in: RoundedRectangle(cornerRadius: 4))
            }
            if isMine {
                ticks
            }
            Text(verbatim: message.time)
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.faint)
            if message.isEdited {
                Text("(edited)")
                    .font(.system(size: 11))
                    .foregroundStyle(VerbaColor.faint)
            }
        }
    }

    @ViewBuilder
    private var ticks: some View {
        if let onOpenReceipts, !message.readBy.isEmpty || !message.deliveredTo.isEmpty {
            Button(action: onOpenReceipts) {
                tickIcon
                    .frame(minWidth: 24, minHeight: 24)
                    .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel("Who has read this")
        } else {
            tickIcon
        }
    }

    @ViewBuilder
    private var tickIcon: some View {
        switch message.delivery {
        case .read:
            Image(systemName: "checkmark.circle.fill").font(.system(size: 11)).foregroundStyle(VerbaColor.link)
                .accessibilityLabel("Read")
        case .delivered:
            Image(systemName: "checkmark.circle").font(.system(size: 11)).foregroundStyle(VerbaColor.faint)
                .accessibilityLabel("Delivered")
        case .sent:
            Image(systemName: "checkmark").font(.system(size: 10, weight: .semibold)).foregroundStyle(VerbaColor.faint)
                .accessibilityLabel("Sent")
        case .sending, .failed:
            EmptyView()
        }
    }

    @ViewBuilder
    private var content: some View {
        if message.isDeleted {
            Text("This message was deleted.")
                .font(.system(size: 14).italic())
                .foregroundStyle(VerbaColor.muted)
        } else {
            if let onOpenThreadOrigin {
                Button(action: onOpenThreadOrigin) {
                    (Text(L10n.text("replied to a thread:")) + Text(verbatim: threadOrigin.map { " \($0)" } ?? "").bold())
                        .font(.system(size: 13))
                        .foregroundStyle(VerbaColor.link)
                        .lineLimit(2)
                        .multilineTextAlignment(.leading)
                        .frame(minHeight: 30, alignment: .leading)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
            }
            if let quote = message.quote {
                quoteBox(quote)
            }
            if !message.body.isEmpty {
                bodyText
            }
            if message.translation != nil {
                Button(action: onToggleOriginal) {
                    Text(L10n.text(showsOriginal ? "Show translation" : "Show original"))
                        .font(.system(size: 12))
                        .underline()
                        .foregroundStyle(VerbaColor.muted)
                }
                .buttonStyle(.plain)
            }
            if stripsPictures {
                pictureStrip
            } else if let attachment = message.attachment {
                attachmentView(attachment)
            }
            ForEach(Array(message.moreFiles.enumerated()), id: \.offset) { index, file in
                if !(stripsPictures && file.isImage && file.imageURL != nil) {
                    extraFileView(file, position: index + 1)
                }
            }
            if !recordCards.isEmpty {
                VStack(alignment: .leading, spacing: 4) {
                    ForEach(recordCards, id: \.url) { card in
                        recordCard(card)
                        if let onAsk, !card.asks.isEmpty {
                            HStack(spacing: 6) {
                                ForEach(card.asks, id: \.self) { ask in
                                    Button {
                                        onAsk(ask)
                                    } label: {
                                        Text(L10n.text(ask.title))
                                            .font(.system(size: 12, weight: .semibold))
                                            .foregroundStyle(VerbaColor.link)
                                            .padding(.horizontal, 8)
                                            .frame(minHeight: 30)
                                            .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 4))
                                            .overlay(RoundedRectangle(cornerRadius: 4).strokeBorder(VerbaColor.line))
                                    }
                                    .buttonStyle(.plain)
                                }
                            }
                        }
                    }
                }
            }
            if !recordChips.isEmpty {
                recordChipRow
            }
            if let card = message.callCard {
                callCard(card)
            } else if let note = message.note {
                Text(L10n.text(note))
                    .font(.system(size: 12).italic())
                    .foregroundStyle(VerbaColor.muted)
            }
            if let assistant = message.assistant {
                assistantLine(assistant)
            }
            if let approval = message.approval {
                approvalCard(approval)
            }
            if let alert = message.alert {
                alertCard(alert)
            }
            if message.delivery == .failed {
                HStack(spacing: 8) {
                    Label("Not sent", systemImage: "exclamationmark.circle")
                        .foregroundStyle(VerbaColor.badge)
                    if let onRetry {
                        Button(action: onRetry) {
                            Label("Retry", systemImage: "arrow.clockwise")
                                .foregroundStyle(VerbaColor.link)
                                .frame(minHeight: 44)
                                .contentShape(Rectangle())
                        }
                        .buttonStyle(.plain)
                    }
                    if let onDiscard {
                        Button(action: onDiscard) {
                            Text("Delete")
                                .foregroundStyle(VerbaColor.link)
                                .frame(minHeight: 44)
                                .contentShape(Rectangle())
                        }
                        .buttonStyle(.plain)
                    }
                }
                .font(.system(size: 12))
            }
            if message.replyCount > 0 {
                threadLink
            }
            if !message.reactions.isEmpty {
                reactions
            }
        }
    }

    @ViewBuilder
    private func profileButton<Label: View>(@ViewBuilder label: () -> Label) -> some View {
        if let onOpenProfile, author?.isApp == false {
            Button(action: onOpenProfile) {
                label()
            }
            .buttonStyle(.plain)
            .accessibilityLabel(L10n.format("Open %@'s profile", author?.name ?? ""))
        } else {
            label()
        }
    }

    private var threadLink: some View {
        Button {
            onOpenThread?()
        } label: {
            HStack(spacing: 6) {
                HStack(spacing: -4) {
                    ForEach(replyAuthors.prefix(3)) { person in
                        VerbaAvatar(person, size: 20, showsPresence: false)
                            .overlay(RoundedRectangle(cornerRadius: 5).strokeBorder(VerbaColor.surface, lineWidth: 1.5))
                    }
                }
                Text(L10n.format("%lld replies", message.replyCount))
                    .font(.system(size: 12, weight: .bold))
                    .foregroundStyle(VerbaColor.link)
                if onOpenThread != nil {
                    Image(systemName: "chevron.right")
                        .font(.system(size: 10, weight: .semibold))
                        .foregroundStyle(VerbaColor.faint)
                }
            }
            .frame(minHeight: 32)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .disabled(onOpenThread == nil)
        .accessibilityIdentifier("verba.thread.open")
    }

    private var bodyText: some View {
        let showsTranslation = message.translation != nil && !showsOriginal
        let text = showsTranslation ? message.translation ?? message.body : message.body
        let styled = message.slackNodes.flatMap { showsTranslation ? nil : VerbaMessageText.slackStyled($0) }.flatMap { $0.characters.isEmpty ? nil : $0 }
        return VerbaMessageText.text(styled ?? VerbaMessageText.styled(text, marks: !message.isSlack), glyph: VerbaCustomEmojiImages.glyph)
            .font(.system(size: 15))
            .foregroundStyle(VerbaColor.text)
            .tint(VerbaColor.link)
            .fixedSize(horizontal: false, vertical: true)
    }

    static func styledMentions(_ text: String) -> AttributedString {
        VerbaMessageText.styled(text, marks: false)
    }

    private var importantFlag: some View {
        Label("Important", systemImage: "flag.fill")
            .font(.system(size: 11, weight: .semibold))
            .foregroundStyle(Color(hex: 0xC81E1E))
            .labelStyle(.titleAndIcon)
    }

    @ViewBuilder
    private func quoteBox(_ quote: VerbaQuote) -> some View {
        let box = HStack(spacing: 8) {
            Rectangle().fill(VerbaColor.accent).frame(width: 3)
            Text(verbatim: "\(quote.author): \(quote.text)")
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
                .lineLimit(2)
                .multilineTextAlignment(.leading)
                .padding(.vertical, 6)
        }
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(VerbaColor.surfaceSoft)
        .clipShape(RoundedRectangle(cornerRadius: 4))
        if let messageID = quote.messageID, let onOpenQuote {
            Button {
                onOpenQuote(messageID)
            } label: {
                box.contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityHint(Text(L10n.text("Shows the quoted message")))
        } else {
            box
        }
    }

    @ViewBuilder
    private func attachmentView(_ attachment: VerbaAttachment) -> some View {
        switch attachment {
        case .photo(let label):
            Button {
                onOpenAttachment?()
            } label: {
                if let url = message.imageURL {
                    VerbaRemoteImage(url: url, fallbackURL: message.fileURL)
                        .frame(width: 220, height: 160)
                        .clipShape(RoundedRectangle(cornerRadius: 8))
                } else {
                    RoundedRectangle(cornerRadius: 8)
                        .fill(VerbaColor.accentSoft)
                        .frame(width: 220, height: 140)
                        .overlay(Text(verbatim: "[\(label)]").font(.system(size: 12)).foregroundStyle(VerbaColor.muted))
                }
            }
            .buttonStyle(.plain)
            .accessibilityLabel(Text(verbatim: label))
            .accessibilityHint(Text(L10n.text("Opens the file")))
        case .gif(let name):
            if let url = message.imageURL {
                VerbaRemoteImage(url: url, contentMode: .fit)
                    .frame(width: 200, height: 160)
                    .clipShape(RoundedRectangle(cornerRadius: 8))
            } else {
                VerbaGifTile(name: name)
                    .frame(width: 160, height: 160)
            }
        case .voice(let seconds):
            VerbaVoiceNoteView(message: message, seconds: seconds)
        case .file(let name, let kind, let size):
            if VerbaVideo.isVideo(name: name, kind: kind), let url = message.fileURL {
                VerbaVideoTile(url: url, name: name, size: size)
            } else {
                fileCard(name: name, kind: kind, size: size)
            }
        }
    }

    private var stripsPictures: Bool {
        guard case .photo? = message.attachment, message.imageURL != nil else { return false }
        return message.moreFiles.contains { $0.isImage && $0.imageURL != nil }
    }

    private var firstPictureLabel: String {
        if case .photo(let label)? = message.attachment, !label.isEmpty { return label }
        return L10n.text("Photo")
    }

    private var pictureStrip: some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(spacing: 6) {
                if let url = message.imageURL {
                    pictureSquare(url: url, fallbackURL: message.fileURL, label: firstPictureLabel) { onOpenAttachment?() }
                }
                ForEach(Array(message.moreFiles.enumerated()), id: \.offset) { index, file in
                    if file.isImage, let url = file.imageURL {
                        pictureSquare(url: url, fallbackURL: file.fileURL, label: file.name) { onOpenExtraFile?(index + 1) }
                    }
                }
            }
        }
        .frame(maxWidth: 300, alignment: .leading)
    }

    private func pictureSquare(url: String, fallbackURL: String?, label: String, onOpen: @escaping () -> Void) -> some View {
        Button(action: onOpen) {
            VerbaRemoteImage(url: url, fallbackURL: fallbackURL)
                .frame(width: 120, height: 120)
                .clipShape(RoundedRectangle(cornerRadius: 8))
        }
        .buttonStyle(.plain)
        .accessibilityLabel(Text(verbatim: label))
        .accessibilityHint(Text(L10n.text("Opens the file")))
    }

    @ViewBuilder
    private func extraFileView(_ file: VerbaExtraFile, position: Int) -> some View {
        if file.isImage, let url = file.imageURL {
            Button {
                onOpenExtraFile?(position)
            } label: {
                VerbaRemoteImage(url: url, fallbackURL: file.fileURL)
                    .frame(width: 220, height: 160)
                    .clipShape(RoundedRectangle(cornerRadius: 8))
            }
            .buttonStyle(.plain)
            .accessibilityLabel(Text(verbatim: file.name))
            .accessibilityHint(Text(L10n.text("Opens the file")))
        } else if VerbaVideo.isVideo(name: file.name, kind: file.kind), let url = file.fileURL {
            VerbaVideoTile(url: url, name: file.name, size: file.size)
        } else {
            fileCard(name: file.name, kind: file.kind, size: file.size, onOpen: { onOpenExtraFile?(position) }, onSave: { onDownloadExtraFile?(position) })
        }
    }

    private func fileCard(name: String, kind: String, size: String) -> some View {
        fileCard(name: name, kind: kind, size: size, onOpen: { onOpenAttachment?() }, onSave: { onDownload?() })
    }

    private func fileCard(name: String, kind: String, size: String, onOpen: @escaping () -> Void, onSave: @escaping () -> Void) -> some View {
        HStack(spacing: 10) {
            Button {
                onOpen()
            } label: {
                HStack(spacing: 10) {
                Text(verbatim: kind)
                    .font(.system(size: 10, weight: .heavy))
                    .foregroundStyle(.white)
                    .frame(width: 36, height: 36)
                    .background(Color(hex: 0xC2412D), in: RoundedRectangle(cornerRadius: 6))
                VStack(alignment: .leading, spacing: 2) {
                    Text(verbatim: name)
                        .font(.system(size: 14, weight: .bold))
                        .foregroundStyle(VerbaColor.text)
                        .lineLimit(1)
                    Text(verbatim: "\(kind) · \(size)")
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.muted)
                }
                Spacer(minLength: 8)
                }
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            Button {
                onSave()
            } label: {
                Image(systemName: "arrow.down.to.line")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                    .frame(width: 32, height: 32)
                    .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(VerbaColor.lineStrong))
                    .frame(width: 44, height: 44)
                    .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel("Save to the phone")
        }
        .padding(.leading, 10)
        .padding(.vertical, 4)
        .frame(maxWidth: 300, alignment: .leading)
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
    }

    private var recordChipRow: some View {
        ViewThatFits(in: .horizontal) {
            HStack(spacing: 4) { recordChipButtons }
            VStack(alignment: .leading, spacing: 4) { recordChipButtons }
        }
    }

    private var recordChipButtons: some View {
        ForEach(recordChips, id: \.reference) { chip in
            Button {
                if let url = chip.url { openURL(url) }
            } label: {
                HStack(spacing: 4) {
                    Image(systemName: chip.isTicket ? "ticket" : "checklist")
                        .foregroundStyle(VerbaColor.muted)
                    Text(verbatim: chip.reference)
                        .fontWeight(.medium)
                        .foregroundStyle(VerbaColor.text)
                    if let status = chip.statusLabel {
                        Text(verbatim: status)
                            .foregroundStyle(VerbaColor.muted)
                    }
                }
                .font(.system(size: 12))
                .lineLimit(1)
                .padding(.horizontal, 6)
                .padding(.vertical, 3)
                .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 4))
                .overlay(RoundedRectangle(cornerRadius: 4).strokeBorder(VerbaColor.lineStrong))
            }
            .buttonStyle(.plain)
            .disabled(chip.url == nil)
            .accessibilityLabel(Text(verbatim: [chip.reference, chip.statusLabel, chip.subject].compactMap { $0 }.joined(separator: ", ")))
        }
    }

    private func recordCard(_ card: VerbaRecordCard) -> some View {
        Button {
            if let url = URL(string: card.url) { openURL(url) }
        } label: {
            HStack(spacing: 0) {
                Rectangle()
                    .fill(VerbaColor.lineStrong)
                    .frame(width: 3)
                VStack(alignment: .leading, spacing: 2) {
                    HStack(spacing: 6) {
                        Image(systemName: card.systemImage)
                            .font(.system(size: 11))
                            .foregroundStyle(VerbaColor.muted)
                        Text(verbatim: card.title)
                            .font(.system(size: 14, weight: .semibold))
                            .foregroundStyle(VerbaColor.text)
                            .lineLimit(1)
                        if let status = card.status {
                            Text(verbatim: status)
                                .font(.system(size: 11))
                                .foregroundStyle(VerbaColor.textSoft)
                                .padding(.horizontal, 5)
                                .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 3))
                                .lineLimit(1)
                        }
                        Spacer(minLength: 4)
                        if let amount = card.amount {
                            Text(verbatim: Self.money(amount, currency: card.currency))
                                .font(.system(size: 13, weight: .medium).monospacedDigit())
                                .foregroundStyle(VerbaColor.text)
                                .lineLimit(1)
                        }
                    }
                    if let subtitle = card.subtitle, !subtitle.isEmpty {
                        Text(verbatim: subtitle)
                            .font(.system(size: 13))
                            .foregroundStyle(VerbaColor.textSoft)
                            .lineLimit(1)
                    }
                    let details = recordDetails(card)
                    if !details.isEmpty {
                        Text(verbatim: details.joined(separator: "   "))
                            .font(.system(size: 12).monospacedDigit())
                            .foregroundStyle(VerbaColor.muted)
                            .lineLimit(2)
                    }
                }
                .padding(.horizontal, 10)
                .padding(.vertical, 6)
            }
            .frame(maxWidth: 320, alignment: .leading)
            .background(VerbaColor.surface)
            .clipShape(RoundedRectangle(cornerRadius: 6))
            .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(VerbaColor.line))
        }
        .buttonStyle(.plain)
    }

    private func recordDetails(_ card: VerbaRecordCard) -> [String] {
        var details: [String] = []
        if let context = card.context, !context.isEmpty {
            details.append(context)
        }
        if let date = card.date {
            details.append(date.formatted(.dateTime.day().month(.abbreviated).year().locale(L10n.formatLocale)))
        }
        for figure in card.figures {
            let value = figure.value.map { $0.formatted(.number.precision(.fractionLength(0...2)).locale(L10n.formatLocale)) } ?? "—"
            details.append("\(L10n.text(figure.label)) \(value)")
        }
        return details
    }

    private static func money(_ value: Double, currency: String?) -> String {
        guard let currency, !currency.isEmpty else {
            return value.formatted(.number.precision(.fractionLength(0...2)))
        }
        return value.formatted(.currency(code: currency).locale(Locale(identifier: "en_GB")))
    }

    private func assistantLine(_ assistant: VerbaAssistantNote) -> some View {
        VStack(alignment: .leading, spacing: 4) {
            if assistant.isFromAssistant {
                Label {
                    if let owner = assistant.ownerName {
                        Text(L10n.format("Answer by %@'s assistant", owner))
                    } else {
                        Text("Assistant")
                    }
                } icon: {
                    Image(systemName: "sparkles")
                }
                .font(.system(size: 12, weight: .semibold))
                .foregroundStyle(VerbaColor.accent)
            }
            if let status = assistant.status {
                Text(assistantStatus(status))
                    .font(.system(size: 12).italic())
                    .foregroundStyle(VerbaColor.muted)
            }
            if assistant.shareULID != nil, let onShareAnswer {
                HStack(spacing: 8) {
                    VerbaSecondaryButton(title: "Share where I asked", action: onShareAnswer)
                        .accessibilityIdentifier("verba.assistant.share")
                    if isWorking {
                        ProgressView().controlSize(.small)
                    }
                }
                .disabled(isWorking)
            }
        }
    }

    private func assistantStatus(_ status: VerbaAssistantNote.Status) -> String {
        switch status {
        case .working: L10n.text("Aiku is working on it…")
        case .waitingForAiku: L10n.text("Waiting for Aiku…")
        case .waitingForAssistant(let name): L10n.format("Waiting for %@'s assistant", name)
        case .answeredPrivately(let name): L10n.format("Answered privately to %@", name)
        }
    }

    private func approvalCard(_ approval: VerbaApproval) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            Text(verbatim: approval.tool)
                .font(.system(size: 13, weight: .bold))
                .foregroundStyle(VerbaColor.text)
            if approval.status == .pending {
                if let details = approval.details {
                    ScrollView {
                        Text(verbatim: details)
                            .font(.system(size: 12, design: .monospaced))
                            .foregroundStyle(VerbaColor.text)
                            .frame(maxWidth: .infinity, alignment: .leading)
                            .textSelection(.enabled)
                    }
                    .frame(maxHeight: 220)
                    .padding(8)
                    .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 6))
                }
                Text("Nothing has been done yet. If you approve, Aiku does exactly this, once.")
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                HStack(spacing: 8) {
                    VerbaPrimaryButton(title: "Approve", isCompact: true) { onApprove(true) }
                    VerbaSecondaryButton(title: "No") { onApprove(false) }
                    if isWorking {
                        ProgressView().controlSize(.small)
                    }
                }
                .disabled(isWorking)
            } else {
                Text(approvalOutcome(approval.status))
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
            }
        }
        .padding(12)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(VerbaColor.accentSoft, in: RoundedRectangle(cornerRadius: 8))
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.accent.opacity(0.35)))
    }

    private func approvalOutcome(_ status: VerbaApproval.Status) -> LocalizedStringKey {
        switch status {
        case .approved: "You approved this"
        case .declined: "You said no, nothing was done"
        case .expired, .pending: "This ran out of time, nothing was done"
        }
    }

    private func alertCard(_ alert: VerbaAlertCard) -> some View {
        let tint: Color = switch alert.status {
        case .resolved: VerbaColor.primary
        case .acknowledged: Color(hex: 0xB45309)
        case .open: VerbaColor.badge
        }
        let background: Color = switch alert.status {
        case .resolved: VerbaColor.successSoft
        case .acknowledged: VerbaColor.cautionSoft
        case .open: VerbaColor.dangerSoft
        }
        return VStack(alignment: .leading, spacing: 6) {
            FlowLayout(spacing: 10, lineSpacing: 4) {
                HStack(spacing: 6) {
                    Image(systemName: alert.status == .resolved ? "checkmark.circle.fill" : "light.beacon.max")
                        .font(.system(size: 12))
                        .foregroundStyle(tint)
                    Text(verbatim: alertStateText(alert))
                        .font(.system(size: 12, weight: .heavy))
                        .foregroundStyle(tint)
                }
                if alert.occurrences > 1 {
                    Text(L10n.format("Fired %1$lld times", alert.occurrences))
                        .font(.system(size: 12, weight: .bold))
                        .foregroundStyle(VerbaColor.text)
                        .padding(.horizontal, 7)
                        .padding(.vertical, 1)
                        .background(tint.opacity(0.15), in: Capsule())
                }
                if let lastSeen = alertLastSeen(alert) {
                    Text(verbatim: lastSeen)
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.faint)
                }
            }
            if alert.status == .resolved, let note = alert.resolutionNote, !note.isEmpty {
                Text(verbatim: note)
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.text)
            }
            if alert.status != .resolved {
                HStack(spacing: 8) {
                    if alert.status == .open {
                        VerbaPrimaryButton(title: "I'm on it", isCompact: true) { onAlertAction?(.take) }
                    }
                    VerbaSecondaryButton(title: "Resolve", systemImage: "checkmark") { onAlertAction?(.resolve) }
                    VerbaSecondaryButton(title: "Reply", systemImage: "arrowshape.turn.up.left") { onAlertAction?(.reply) }
                    if isWorking {
                        ProgressView().controlSize(.small)
                    }
                }
                .disabled(isWorking)
            }
        }
        .padding(12)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(background, in: RoundedRectangle(cornerRadius: 8))
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(tint.opacity(0.35)))
    }

    private func alertStateText(_ alert: VerbaAlertCard) -> String {
        switch alert.status {
        case .resolved:
            alert.resolvedBy.map { L10n.format("Resolved by %1$@", VerbaStore.shared.shownName(for: $0)) } ?? L10n.text("Resolved")
        case .acknowledged:
            alert.acknowledgedBy.map { L10n.format("%1$@ is on it", VerbaStore.shared.shownName(for: $0)) } ?? L10n.text("Someone is on it")
        case .open:
            L10n.text("Needs someone")
        }
    }

    private func alertLastSeen(_ alert: VerbaAlertCard) -> String? {
        guard let seen = alert.lastSeenAt else { return nil }
        let seconds = max(0, Int(Date.now.timeIntervalSince(seen)))
        guard seconds >= 60 else { return L10n.format("Last seen %@", L10n.text("just now")) }
        let ago: String = switch VerbaLastSeen(seconds: seconds) {
        case .minutes(let count): L10n.format("%lld min ago", count)
        case .hours(let count): L10n.format("%lld h ago", count)
        case .days(let count): L10n.format("%lld days ago", count)
        }
        return L10n.format("Last seen %@", ago)
    }

    private var reactions: some View {
        HStack(spacing: 6) {
            ForEach(message.reactions, id: \.emoji) { reaction in
                Button {
                    onReact(reaction.emoji)
                } label: {
                    HStack(spacing: 4) {
                        VerbaEmojiGlyph(emoji: reaction.emoji)
                        Text(verbatim: "\(reaction.count)")
                            .font(.system(size: 12, weight: .semibold))
                            .foregroundStyle(reaction.isMine ? VerbaColor.link : VerbaColor.textSoft)
                    }
                    .padding(.horizontal, 8)
                    .frame(minHeight: 26)
                    .background(reaction.isMine ? VerbaColor.mentionSoft : VerbaColor.surfaceSoft, in: Capsule())
                    .overlay(Capsule().strokeBorder(reaction.isMine ? VerbaColor.link.opacity(0.5) : VerbaColor.line))
                }
                .buttonStyle(.plain)
            }
        }
    }
}

enum VerbaAlertAction {
    case take
    case resolve
    case reply
}

struct VerbaGifTile: View {
    let name: String

    private static let fills: [Color] = [Color(hex: 0xE4E0EC), Color(hex: 0xDFE8F1), Color(hex: 0xECE4DC)]

    var body: some View {
        RoundedRectangle(cornerRadius: 6)
            .fill(Self.fills[abs(name.unicodeScalars.reduce(0) { $0 + Int($1.value) }) % Self.fills.count])
            .overlay(alignment: .topLeading) {
                Text(verbatim: "GIF")
                    .font(.system(size: 9, weight: .heavy))
                    .foregroundStyle(.white)
                    .padding(.horizontal, 4)
                    .padding(.vertical, 2)
                    .background(Color.black.opacity(0.45), in: RoundedRectangle(cornerRadius: 3))
                    .padding(5)
            }
            .overlay {
                Text(verbatim: "[\(name)]")
                    .font(.system(size: 11))
                    .foregroundStyle(Color(hex: 0x6B6A73))
                    .multilineTextAlignment(.center)
                    .padding(4)
            }
            .accessibilityElement()
            .accessibilityLabel(Text(verbatim: "GIF: \(name)"))
    }
}

struct VerbaVoiceNoteView: View {
    let message: VerbaMessage
    let seconds: Int
    private let player = VerbaVoicePlayer.shared
    private static let bars: [CGFloat] = [6, 12, 18, 10, 14, 8, 16, 20, 9]
    private static let barCount = 26

    private var isCurrent: Bool { player.isCurrent(message.id) }
    private var isLoading: Bool { player.loadingID == message.id }
    private var playedBars: Int { isCurrent ? Int((player.progress * Double(Self.barCount)).rounded()) : 0 }

    private var timeLabel: String {
        let total = seconds > 0 ? seconds : Int((player.knownDurations[message.id] ?? 0).rounded())
        let shown = isCurrent ? Int((player.progress * Double(total)).rounded()) : total
        return String(format: "%d:%02d", shown / 60, shown % 60)
    }

    var body: some View {
        HStack(spacing: 10) {
            Button(action: toggle) {
                Group {
                    if isLoading {
                        ProgressView().controlSize(.mini).tint(.white)
                    } else {
                        Image(systemName: isCurrent && player.isPlaying ? "pause.fill" : "play.fill")
                            .font(.system(size: 12))
                            .foregroundStyle(.white)
                    }
                }
                .frame(width: 28, height: 28)
                .background(VerbaColor.accent, in: Circle())
                .frame(width: 44, height: 44)
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .disabled(message.voiceURL == nil || isLoading)
            .padding(.vertical, -8)
            .padding(.leading, -8)
            .accessibilityLabel(isCurrent && player.isPlaying ? "Pause voice message" : "Play voice message")
            HStack(spacing: 2) {
                ForEach(0..<Self.barCount, id: \.self) { index in
                    Capsule()
                        .fill(index < playedBars ? VerbaColor.accent : VerbaColor.lineStrong)
                        .frame(width: 2.5, height: Self.bars[index % Self.bars.count])
                }
            }
            .accessibilityHidden(true)
            Text(verbatim: timeLabel)
                .font(.system(size: 12).monospacedDigit())
                .foregroundStyle(VerbaColor.muted)
            if player.failedID == message.id {
                Image(systemName: "exclamationmark.circle")
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.badge)
                    .accessibilityLabel("The voice message could not be played.")
            } else {
                Button(action: player.cycleRate) {
                    Text(verbatim: rateLabel)
                        .font(.system(size: 11, weight: .bold))
                        .foregroundStyle(VerbaColor.textSoft)
                        .padding(.horizontal, 6)
                        .padding(.vertical, 2)
                        .background(VerbaColor.surface, in: Capsule())
                        .frame(minWidth: 44, minHeight: 32)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .padding(.vertical, -6)
                .accessibilityLabel("Playback speed")
                .accessibilityValue(Text(verbatim: rateLabel))
            }
        }
        .padding(.horizontal, 8)
        .padding(.vertical, 6)
        .background(VerbaColor.surfaceSoft, in: Capsule())
        .accessibilityElement(children: .contain)
        .accessibilityLabel("Voice message")
    }

    private var rateLabel: String {
        player.rate == 1.5 ? "1.5x" : "\(Int(player.rate))x"
    }

    private func toggle() {
        guard let url = message.voiceURL else { return }
        Task {
            if await player.toggle(message.id, url: url) {
                VerbaStore.shared.markVoiceListened(message)
            }
        }
    }
}

enum VerbaSwipe {
    enum Action: Equatable {
        case reply
        case forward
    }

    static func isArmed(offset: CGFloat, threshold: CGFloat) -> Bool {
        abs(offset) >= threshold
    }

    static func action(offset: CGFloat, threshold: CGFloat) -> Action? {
        guard isArmed(offset: offset, threshold: threshold) else { return nil }
        return offset > 0 ? .reply : .forward
    }
}

private struct VerbaSwipeActions: ViewModifier {
    let onReply: (() -> Void)?
    let onForward: (() -> Void)?

    func body(content: Content) -> some View {
        content
            .accessibilityActions {
                if let onReply {
                    Button(L10n.text("Reply"), action: onReply)
                }
                if let onForward {
                    Button(L10n.text("Forward"), action: onForward)
                }
            }
    }

}

extension VerbaMessageRow {
    fileprivate func callCard(_ card: VerbaCallEntryCard) -> some View {
        HStack(spacing: 10) {
            Image(systemName: card.systemImage)
                .font(.system(size: 15, weight: .semibold))
                .foregroundStyle(card.outcome == .answered ? VerbaColor.online : card.outcome == .cancelled ? VerbaColor.muted : VerbaColor.badge)
                .frame(width: 34, height: 34)
                .background(VerbaColor.surfaceSoft, in: Circle())
            VStack(alignment: .leading, spacing: 2) {
                Text(L10n.text(card.titleKey))
                    .font(.system(size: 14, weight: .bold))
                    .foregroundStyle(VerbaColor.text)
                Text(verbatim: card.detail(callerName: author?.name ?? ""))
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
            }
            .accessibilityElement(children: .combine)
            Spacer(minLength: 8)
            if let onCallBack {
                Button {
                    onCallBack(card.callsByVideo)
                } label: {
                    Label(L10n.text(card.actionKey), systemImage: card.actionImage)
                        .font(.system(size: 13, weight: .semibold))
                        .lineLimit(1)
                        .fixedSize()
                        .foregroundStyle(VerbaColor.text)
                        .padding(.horizontal, 12)
                        .frame(minHeight: 36)
                        .overlay(Capsule().strokeBorder(VerbaColor.lineStrong))
                        .frame(minHeight: 44)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .disabled(VerbaCallCenter.shared.active != nil)
            }
        }
        .padding(10)
        .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 10))
        .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(VerbaColor.line))
    }
}
