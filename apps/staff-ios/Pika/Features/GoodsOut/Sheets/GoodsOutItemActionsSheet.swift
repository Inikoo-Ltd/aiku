import SwiftUI

struct GoodsOutItemActionsSheet: View {
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    let note: GoodsOutDeliveryNote
    let line: GoodsOutLine
    let present: (GoodsOutNoteSheet) -> Void
    let close: () -> Void
    private let store = GoodsOutStore.shared
    @State private var reason: GoodsOutNotPickedReason = .outOfStock
    @State private var amount = 1
    @State private var isChoosingNotPicked = false
    @State private var notPickedNote = ""

    private var canEdit: Bool { note.canWorkLines }
    private var settings: GoodsOutPickingSettings? { note.remote?.settings }
    private var allowsNotPicked: Bool { settings?.allowPickerSetNotPicked ?? true }
    private var allowsWaiting: Bool { settings?.allowWaiting ?? true }
    private var canPickElsewhere: Bool {
        guard note.isRemote else { return true }
        return line.stockLocations.count > 1
    }
    private var isWorking: Bool { store.isWorking(on: note.reference) }
    private var mostToPick: Int { max(1, min(line.remaining - 1, line.wholePickLimit(at: line.defaultStockLocation))) }

    var body: some View {
        SheetScaffold(title: line.pickedTitle, subtitle: "\(line.pickLocation) · \(line.name)") {
            HStack(spacing: 12) {
                ProductThumb(size: 56, label: L10n.format("Product photo of %@", line.sko), url: line.imageURL)
                VStack(alignment: .leading, spacing: 6) {
                    if let chip = line.apiID == nil ? line.status.chip : line.remoteChip {
                        StatusChip(chip, style: .pill)
                    }
                    if store.rights.canViewInventory || store.rights.canViewLocations {
                        openLinks
                    }
                }
                .frame(maxWidth: .infinity, alignment: .leading)
            }
            if let pickerNote = line.noteToPickers {
                InlineAlert(tone: .info, title: "Note to pickers", message: pickerNote)
            }
            if canEdit, line.remaining > 0 {
                pickSection
                if allowsNotPicked {
                    notPickedSection
                }
                if allowsWaiting {
                    waitingSection
                }
            }
            if canEdit, !note.isRemote, line.hasPicked || line.outcome != nil {
                AikuButton("Clear this line", icon: .undo, kind: .tertiary, isLoading: isWorking) {
                    clearLine()
                }
            }
            if line.canUndoWaiting {
                Card {
                    ListRow(line.waitingWarehouseText, icon: .pause, iconTone: .warn) {
                        LinkButton("Undo", size: 14) {
                            present(.undoWaiting(line: line.id))
                        }
                        .frame(minHeight: 44)
                        .accessibilityIdentifier("goodsOut.undoWaiting")
                    }
                }
            }
            if !line.pickings.isEmpty {
                pickingsSection
            }
        } footer: {
            AikuButton("Close", kind: .tertiary, action: close)
        }
    }

    private var openLinks: some View {
                HStack(spacing: 16) {
                    if store.rights.canViewInventory {
                        LinkButton(L10n.format("Open %@", line.sko), size: 13) {
                            close()
                            router.open(InventoryRoute.sko(reference: line.sko))
                        }
                    }
                    if store.rights.canViewLocations {
                        LinkButton(L10n.format("Open %@", line.pickLocation), size: 13) {
                            close()
                            router.open(LocationsRoute.location(code: line.pickLocation))
                        }
                    }
                }
    }

    @ViewBuilder
    private var pickingsSection: some View {
        SheetSectionLabel("Picks on this line")
        Card {
            ForEach(Array(line.pickings.enumerated()), id: \.element.id) { index, picking in
                if index > 0 {
                    RowDivider()
                }
                ListRow(picking.text, subtitle: picking.detail, icon: picking.isNotPicked ? .warning : .check, iconTone: picking.isNotPicked ? .danger : .success) {
                    if canEdit {
                        LinkButton("Undo", size: 14) {
                            present(.undoPicking(line: line.id, pickingID: picking.id))
                        }
                        .frame(minHeight: 44)
                    }
                }
            }
        }
    }

    @ViewBuilder
    private var pickSection: some View {
        AikuButton(line.pickAllTitle, icon: .check, isLoading: isWorking) {
            if let lineID = line.apiID {
                GoodsOutRun.action(.pickAll(line: lineID, locationOrgStockID: line.defaultStockLocation?.locationOrgStockID), on: note.reference, fallback: line.pickedAllToast, toasts: toasts) { close() }
            } else {
                let previous = store.pickAll(note.reference, line: line.id)
                close()
                GoodsOutFeedback.done(line.pickedAllToast, previous: previous, toasts: toasts)
            }
        }
        .accessibilityIdentifier("goodsOut.pickAll")
        if canPickElsewhere {
            AikuButton("Pick from another location", icon: .locations, kind: .tertiary) {
                present(.pickLocation(line: line.id))
            }
        }
        if line.remaining > 1 {
            HStack(spacing: 8) {
                QuantityStepper(value: $amount, range: 1...mostToPick)
                AikuButton(L10n.format("Pick %lld", min(amount, mostToPick)), kind: .tertiary, size: .regular, fullWidth: false) {
                    pick(min(amount, mostToPick))
                }
            }
        }
    }

    @ViewBuilder
    private var notPickedSection: some View {
        if isChoosingNotPicked {
            notPickedReasons
        } else {
            AikuButton("Not picked", kind: .danger) {
                isChoosingNotPicked = true
            }
            .accessibilityIdentifier("goodsOut.notPicked")
        }
    }

    @ViewBuilder
    private var notPickedReasons: some View {
        SheetSectionLabel("Not picked · reason")
        ForEach(GoodsOutNotPickedReason.allCases, id: \.self) { option in
            RadioCard(option.title, isSelected: reason == option) {
                reason = option
            }
        }
        if note.isRemote {
            AikuTextField("Note (optional)", text: $notPickedNote)
        }
        AikuButton(line.notPickedTitle, look: AikuButtonLook(.dangerStrong, icon: .xCircle), isLoading: isWorking) {
            if let lineID = line.apiID {
                let action = GoodsOutNoteAction.notPicked(line: lineID, quantity: nil, reason: GoodsOutMapper.reasonKey(reason), note: notPickedNote)
                GoodsOutRun.action(action, on: note.reference, fallback: notPickedMessage, toasts: toasts) { close() }
            } else {
                let previous = store.markNotPicked(note.reference, line: line.id, reason: reason)
                close()
                GoodsOutFeedback.done(notPickedMessage, tone: .warn, previous: previous, toasts: toasts)
            }
        }
        .accessibilityIdentifier("goodsOut.markNotPicked")
    }

    @ViewBuilder
    private var waitingSection: some View {
        SheetSectionLabel("Can’t finish this line now?")
        HStack(spacing: 8) {
            AikuButton("Set as waiting", icon: .pause, kind: .tertiary) {
                present(.blockReason(line: line.id, reason: .warehouse))
            }
            AikuButton("Pass to CS", kind: .tertiary) {
                present(.blockReason(line: line.id, reason: .customerService))
            }
        }
    }

    private func pick(_ quantity: Int) {
        guard line.apiID != nil else {
            let previous = store.pick(note.reference, line: line.id, quantity: quantity)
            close()
            GoodsOutFeedback.done(L10n.format("%@ picked ×%lld", line.sko, quantity), previous: previous, toasts: toasts)
            return
        }
        guard let action = line.defaultStockLocation.flatMap({ line.pickAction(adding: Double(quantity), from: $0) }) else {
            toasts.show(L10n.format("No location of %@ holds stock", line.sko), tone: .warn)
            return
        }
        GoodsOutRun.action(action, on: note.reference, fallback: L10n.format("%@ picked ×%lld", line.sko, quantity), toasts: toasts) { close() }
    }

    private var notPickedMessage: String {
        switch reason {
        case .outOfStock: L10n.format("%@ not picked · out of stock", line.sko)
        case .cancelledByCustomer: L10n.format("%@ not picked · cancelled by customer", line.sko)
        case .cancelledByWarehouse: L10n.format("%@ not picked · cancelled by warehouse", line.sko)
        case .notApplicable: L10n.format("%@ not picked · not applicable", line.sko)
        }
    }

    private func clearLine() {
        guard let lineID = line.apiID else {
            let previous = store.resetLine(note.reference, line: line.id)
            close()
            GoodsOutFeedback.done(L10n.format("%@ is back to pick", line.sko), tone: .info, previous: previous, toasts: toasts)
            return
        }
        let actions = line.pickings.reversed().map { GoodsOutNoteAction.undoPicking(line: lineID, pickingID: $0.id) }
        GoodsOutRun.run(actions, on: note.reference, fallback: L10n.format("%@ is back to pick", line.sko), toasts: toasts) { close() }
    }
}
