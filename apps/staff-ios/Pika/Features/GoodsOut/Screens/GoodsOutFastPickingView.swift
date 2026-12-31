import SwiftUI

struct GoodsOutFastPickingView: View {
    let reference: String
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    @State private var open: GoodsOutSwipeOpen?
    @State private var activeSheet: GoodsOutNoteSheet?
    private let store = GoodsOutStore.shared

    var body: some View {
        if !store.isRemote {
            GoodsOutNoWarehouseScreen(title: reference)
        } else if let note = store.note(reference) {
            ScreenScaffold(showsTabBar: false, spacing: 12) {
                header(note)
            } content: {
                if note.state == .picking {
                    list(note)
                } else {
                    EmptyState(
                        icon: .deliveryNote,
                        title: L10n.format("%@ is %@", note.reference, note.state.title.lowercased()),
                        message: "Fast picking works while a delivery note is being picked.",
                        actionTitle: "Open delivery note"
                    ) {
                        router.replace(with: GoodsOutRoute.deliveryNote(reference: note.reference))
                    }
                }
            } footer: {
                if note.state == .picking, note.canScanToPick, let target = store.scanTarget(on: note.reference), !target.isPacking {
                    GoodsOutNoteScanPanel(note: note, target: target)
                }
                footer(note)
            }
            .hardwareScanner(isEnabled: note.state == .picking && store.rights.canScanToPick && note.canScanToPick && activeSheet == nil) { code in
                scanned(code)
            }
            .aikuSheet(item: $activeSheet) { sheet in
                if case .pickedBay = sheet {
                    GoodsOutPickedBaySheet(note: note, setsPicked: true, close: { activeSheet = nil }) { updated in
                        openNote(updated.reference)
                    }
                } else if case .confirm(let key) = sheet {
                    GoodsOutConfirmActionSheet(note: note, key: key, close: { activeSheet = nil }) {
                        openNote(note.reference)
                    }
                } else {
                    GoodsOutNoteSheetView(sheet: sheet, reference: note.reference, present: { activeSheet = $0 }, close: { activeSheet = nil })
                }
            }
        }
    }

    private func header(_ note: GoodsOutDeliveryNote) -> some View {
        HeaderContainer {
            HStack(spacing: 8) {
                HeaderTitleRow(title: note.reference, kicker: "Fast picking · swipe")
                Text("\(note.handledLineCount) / \(note.lines.count)")
                    .font(.aiku(15, .bold))
                    .foregroundStyle(AikuColor.onNav)
                    .monospacedDigit()
                    .accessibilityLabel("\(note.handledLineCount) of \(note.lines.count) lines handled")
            }
            GeometryReader { proxy in
                ZStack(alignment: .leading) {
                    Capsule().fill(AikuColor.navPill)
                    Capsule()
                        .fill(AikuColor.navAccent)
                        .frame(width: proxy.size.width * progress(note))
                }
            }
            .frame(height: 6)
            .accessibilityHidden(true)
        }
    }

    private func progress(_ note: GoodsOutDeliveryNote) -> CGFloat {
        guard !note.lines.isEmpty else { return 0 }
        return CGFloat(note.handledLineCount) / CGFloat(note.lines.count)
    }

    @ViewBuilder
    private func list(_ note: GoodsOutDeliveryNote) -> some View {
        HStack(alignment: .top, spacing: 10) {
            AppIcon.swipe.image
                .font(.system(size: 18))
                .accessibilityHidden(true)
            Text("**Swipe** to show the action buttons · **swipe all the way** to do it at once · right = Picked, left = Partial / Not picked")
                .font(.aiku(13))
                .fixedSize(horizontal: false, vertical: true)
        }
        .foregroundStyle(AikuColor.ink)
        .padding(.horizontal, 12)
        .padding(.vertical, 10)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(AikuColor.soft, in: RoundedRectangle(cornerRadius: 8))
        Card {
            ForEach(Array(note.linesInPickRoute.enumerated()), id: \.element.id) { index, line in
                if index > 0 {
                    RowDivider()
                }
                GoodsOutSwipeRow(
                    rowID: line.id,
                    open: $open,
                    leadingActions: line.isHandled ? [] : [pickAction(note, line)],
                    trailingActions: line.isHandled ? [] : (allowsNotPicked(note) ? [partialAction(line), notPickedAction(note, line)] : [partialAction(line)]),
                    fullLeading: line.isHandled ? nil : { pickAll(note, line) },
                    fullTrailing: line.isHandled || !allowsNotPicked(note) ? nil : { notPicked(note, line) }
                ) {
                    GoodsOutFastPickRow(line: line, isSending: store.isSending(line.id, on: note.reference)) {
                        open = nil
                        activeSheet = .itemActions(line: line.id)
                    }
                }
            }
        }
        Text("Sorted by pick route · scanner still works: scan = +1")
            .font(.aiku(12))
            .foregroundStyle(AikuColor.text3)
            .frame(maxWidth: .infinity)
    }

    @ViewBuilder
    private func footer(_ note: GoodsOutDeliveryNote) -> some View {
        if note.state == .picking {
            if note.allLinesHandled {
                AikuButton("All handled · Go to packing", isLoading: store.isWorking(on: note.reference)) {
                    finish(note)
                }
                .accessibilityIdentifier("goodsOut.goToPacking")
            } else {
                let left = note.linesStillToHandle
                Text(L10n.format("%lld items left", left))
                    .font(.aiku(15, .semibold))
                    .foregroundStyle(AikuColor.text4)
                    .frame(maxWidth: .infinity, minHeight: 52)
                    .background(AikuColor.bg, in: RoundedRectangle(cornerRadius: 8))
                    .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(AikuColor.borderStrong))
            }
        }
    }

    private func scanned(_ code: String) {
        let reference = self.reference
        guard let queued = store.pickingScreenScan(reference, code: code) else { return }
        Task {
            GoodsOutScanFeedback.show(await queued.value, reference: reference, toasts: toasts)
        }
    }

    private func allowsNotPicked(_ note: GoodsOutDeliveryNote) -> Bool {
        note.remote?.settings.allowPickerSetNotPicked ?? true
    }

    private func finish(_ note: GoodsOutDeliveryNote) {
        switch note.fastPickingFinish {
        case .chooseBay:
            activeSheet = .pickedBay(setsPicked: true)
        case .confirm(let key):
            guard OfflineWork.shared.isOnline else {
                router.open(GoodsOutRoute.onlineOnly(reference: note.reference))
                return
            }
            activeSheet = .confirm(key)
        case .openNote:
            openNote(note.reference)
        }
    }

    private func openNote(_ reference: String) {
        router.replace(with: GoodsOutRoute.deliveryNote(reference: reference))
    }

    private func pickAction(_ note: GoodsOutDeliveryNote, _ line: GoodsOutLine) -> GoodsOutSwipeAction {
        GoodsOutSwipeAction(id: "pick-\(line.id)", title: line.pickedSwipeTitle, icon: .check, background: AikuColor.success) {
            pickAll(note, line)
        }
    }

    private func partialAction(_ line: GoodsOutLine) -> GoodsOutSwipeAction {
        GoodsOutSwipeAction(id: "partial-\(line.id)", title: "Partial", icon: .filter, background: AikuColor.primary, foreground: AikuColor.onPrimary) {
            activeSheet = .itemActions(line: line.id)
        }
    }

    private func notPickedAction(_ note: GoodsOutDeliveryNote, _ line: GoodsOutLine) -> GoodsOutSwipeAction {
        GoodsOutSwipeAction(id: "notPicked-\(line.id)", title: "Not picked", icon: .warning, background: AikuColor.warn) {
            notPicked(note, line)
        }
    }

    private func pickAll(_ note: GoodsOutDeliveryNote, _ line: GoodsOutLine) {
        guard let lineID = line.apiID else { return }
        sendInBackground(.pickAll(line: lineID, locationOrgStockID: line.defaultStockLocation?.locationOrgStockID), line: line, change: .pickAll, on: note.reference)
    }

    private func sendInBackground(_ action: GoodsOutNoteAction, line: GoodsOutLine, change: GoodsOutQuickLineChange, on reference: String) {
        open = nil
        Task {
            let outcome = await store.quickLine(action, line: line.id, change: change, on: reference) { warning in
                toasts.show("\(line.sko): \(warning)", tone: .warn)
            }
            switch outcome {
            case .failed(let message) where !message.isEmpty:
                toasts.show("\(line.sko): \(message)", tone: .danger)
            case .nothingChanged(let message?):
                toasts.show(message, tone: .warn, sticky: false)
            default:
                break
            }
        }
    }

    private func notPicked(_ note: GoodsOutDeliveryNote, _ line: GoodsOutLine) {
        guard let lineID = line.apiID else { return }
        sendInBackground(.notPicked(line: lineID, quantity: nil, reason: .outOfStock, note: nil), line: line, change: .notPicked(.outOfStock), on: note.reference)
    }
}

struct GoodsOutFastPickRow: View {
    let line: GoodsOutLine
    var isSending = false
    let onMore: () -> Void

    private var statusColor: Color {
        switch line.status {
        case .toPick: AikuColor.text3
        case .partlyPicked: AikuColor.ink
        case .picked: AikuColor.success
        case .notPicked, .waiting: AikuColor.warn
        }
    }

    private var barColor: Color {
        switch line.status {
        case .toPick, .partlyPicked: AikuColor.borderStrong
        case .picked: AikuColor.success
        case .notPicked, .waiting: AikuColor.warn
        }
    }

    private var isProblem: Bool {
        switch line.status {
        case .notPicked, .waiting: true
        default: false
        }
    }

    var body: some View {
        HStack(spacing: 12) {
            Capsule()
                .fill(barColor)
                .frame(width: 6)
                .frame(maxHeight: .infinity)
            ProductThumb(size: 48, label: L10n.format("Product photo of %@", line.sko), url: line.imageURL)
            VStack(alignment: .leading, spacing: 3) {
                HStack(spacing: 8) {
                    Text(line.pickLocation)
                        .font(.aiku(13, .bold))
                        .foregroundStyle(AikuColor.ink)
                        .padding(.horizontal, 6)
                        .padding(.vertical, 2)
                        .background(AikuColor.soft, in: RoundedRectangle(cornerRadius: 6))
                    Text(line.sko)
                        .font(.aiku(15, .bold))
                        .foregroundStyle(AikuColor.text)
                        .lineLimit(1)
                        .minimumScaleFactor(0.8)
                }
                Text(line.name)
                    .font(.aiku(13))
                    .foregroundStyle(AikuColor.text3)
                    .fixedSize(horizontal: false, vertical: true)
                Text(line.swipeStatusText)
                    .font(.aiku(12, .semibold))
                    .foregroundStyle(statusColor)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            Text(verbatim: "×\(line.requiredText)")
                .font(.aiku(20, .bold))
                .foregroundStyle(AikuColor.text)
                .monospacedDigit()
            if isSending {
                ProgressView()
                    .frame(width: 44, height: 44)
                    .accessibilityLabel("Saving \(line.sko)")
            } else {
                IconButton(.more, label: L10n.format("More for %@", line.sko), tint: AikuColor.text3, action: onMore)
            }
        }
        .padding(.leading, 14)
        .padding(.trailing, 6)
        .padding(.vertical, 10)
        .frame(minHeight: 72)
        .background(isProblem ? AikuColor.warnSoft : AikuColor.surface)
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
        .accessibilityLabel("\(line.pickLocation), \(line.sko), \(line.name), \(line.swipeStatusText), quantity \(line.required)")
    }
}
