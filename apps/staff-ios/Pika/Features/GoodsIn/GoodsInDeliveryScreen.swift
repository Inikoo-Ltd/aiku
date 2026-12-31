import SwiftUI

enum GoodsInDeliverySheet: Identifiable, Hashable {
    case check(itemID: Int)
    case chooseLine(code: String, itemIDs: [Int])
    case checklistResult(key: String)
    case more
    case addExtra(scanned: GoodsInScannedExtra?)
    case close
    case feedback(MobileStockDeliveryFeedback)

    var id: String {
        switch self {
        case .check(let itemID): "check-\(itemID)"
        case .chooseLine(let code, _): "choose-\(code)"
        case .checklistResult(let key): "checklist-\(key)"
        case .more: "more"
        case .addExtra(let scanned): "add-extra-\(scanned?.code ?? "")"
        case .close: "close"
        case .feedback: "feedback"
        }
    }
}

struct GoodsInDeliveryScreen: View {
    let reference: String
    let feed: GoodsInDeliveryFeed

    var body: some View {
        Group {
            if let delivery = feed.delivery {
                GoodsInDeliveryContent(feed: feed, delivery: delivery)
            } else {
                GoodsInLoadingScreen(
                    title: reference,
                    kicker: "Stock delivery",
                    failedTitle: L10n.format("%@ could not be loaded", reference),
                    problem: feed.loadError,
                    retry: { Task { await feed.load() } }
                )
                .screenRefreshable { await feed.load() }
            }
        }
        .onAppear {
            Task { await feed.load() }
        }
        .reloadOnReturnToApp { await feed.load() }
        .liveReload(on: LiveChannelName.record(.stockDelivery, loadedID: feed.delivery?.id), events: LiveEventName.record) {
            await feed.load()
        }
    }
}

private struct GoodsInDeliveryContent: View {
    let feed: GoodsInDeliveryFeed
    let delivery: MobileStockDelivery
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    @State private var sheet: GoodsInDeliverySheet?
    @State private var sheetProblem: String?
    @State private var isConfirmingCheckAll = false
    @State private var isConfirmingReceive = false
    @State private var confirmingUnreceive: MobileGoodsInAction?
    @State private var confirmingCancel: MobileGoodsInAction?
    @State private var undoingPlacement: MobileGoodsInPlacement?

    private var view: GoodsInDeliveryView? { feed.view }
    private var unreceive: MobileGoodsInAction? { delivery.availableActions.action(GoodsInActionKey.unreceive) }
    private var cancel: MobileGoodsInAction? { delivery.availableActions.action(GoodsInActionKey.cancel) }
    private var addItem: MobileGoodsInAction? { delivery.availableActions.action(GoodsInActionKey.addItem) }

    var body: some View {
        screen
            .screenRefreshable { await feed.load() }
            .hardwareScanner(isEnabled: delivery.scansLines(in: view) && sheet == nil) { code in
                Task { await feed.scanLine(code) }
            }
            .goodsInEvents(
                feed.event,
                onHandled: { feed.event = nil },
                onSheetProblem: sheet == nil ? nil : { sheetProblem = $0 },
                doneText: doneText,
                onDone: closeSheet
            )
            .onChange(of: feed.scanOutcome) { _, outcome in
                handle(outcome)
            }
            .onChange(of: [feed.shouldOfferClose, sheet == nil], initial: true) { _, _ in
                guard feed.shouldOfferClose, sheet == nil else { return }
                feed.closeOffered()
                open(.close)
            }
            .onChange(of: delivery.closeAction == nil) { _, isGone in
                guard isGone, sheet == .close else { return }
                if let sheetProblem {
                    toasts.show(sheetProblem, tone: .info)
                }
                closeSheet()
            }
            .goodsInUndoPlacementConfirm($undoingPlacement) { placement in
                Task { await feed.undoPlacement(placement.id) }
            }
            .aikuSheet(item: $sheet) { current in
                sheetContent(current)
            }
            .aikuConfirm(
                L10n.format("Mark %@ as received?", delivery.reference),
                isPresented: $isConfirmingReceive,
                message: "Do this when the goods are in the warehouse. Checking can start after it.",
                confirmTitle: receiveTitle
            ) {
                Task { await feed.receive() }
            }
            .aikuConfirm(
                "Check all items?",
                isPresented: $isConfirmingCheckAll,
                message: "Every item not checked yet is checked as its expected quantity.",
                confirmTitle: "Check all items"
            ) {
                Task { await feed.checkAll() }
            }
            .aikuConfirm(
                L10n.format("Unmark %@ as received?", delivery.reference),
                isPresented: Binding(get: { confirmingUnreceive != nil }, set: { if !$0 { confirmingUnreceive = nil } }),
                message: "It goes back to dispatched. Only goods-in supervisors can do this.",
                confirmTitle: confirmingUnreceive.map { $0.label.isEmpty ? "Unmark as received" : $0.label } ?? "Unmark as received",
                isDestructive: true
            ) {
                Task { await feed.unreceive() }
            }
            .aikuConfirm(
                L10n.format("Cancel %@?", delivery.reference),
                isPresented: Binding(get: { confirmingCancel != nil }, set: { if !$0 { confirmingCancel = nil } }),
                message: cancelExplanation,
                confirmTitle: confirmingCancel.map(cancelTitle) ?? "Cancel stock delivery",
                isDestructive: true
            ) {
                Task { await feed.cancel() }
            }
    }

    private var receiveTitle: String {
        let label = delivery.availableActions.action(GoodsInActionKey.receive)?.label ?? ""
        return label.isEmpty ? "Mark as received" : label
    }

    private let cancelExplanation = "The delivery and all its items are cancelled. Only possible while nothing is placed. Aiku records that you cancelled it."

    private func cancelTitle(_ action: MobileGoodsInAction) -> String {
        action.label.isEmpty ? "Cancel stock delivery" : action.label
    }

    private var kicker: String {
        let supplier = delivery.supplier?.label ?? ""
        return L10n.format("Stock delivery · %@", supplier.isEmpty ? delivery.stateLabel : supplier)
    }

    private var headerActions: [HeaderAction] {
        guard unreceive != nil || addItem != nil || cancel != nil else { return [] }
        return [HeaderAction(.more, label: "More actions") { open(.more) }]
    }

    @ViewBuilder
    private var screen: some View {
        if let footer = footerKind {
            AppScreen(title: delivery.reference, kicker: kicker, actions: headerActions) {
                content
            } footer: {
                footerView(footer)
                if delivery.offersSoftNextDelivery(in: view) {
                    AikuButton("Next stock delivery", icon: .next, kind: .secondary) {
                        router.switchSection(to: GoodsInRoute.stockDeliveries, isSameScreen: \.isStockDeliveryList)
                    }
                    .accessibilityIdentifier("goodsIn.nextStockDelivery.soft")
                }
            }
        } else {
            AppScreen(title: delivery.reference, kicker: kicker, actions: headerActions) {
                content
            }
        }
    }

    @ViewBuilder
    private var content: some View {
        if let problem = feed.loadError {
            GoodsOutLoadProblem(title: "The stock delivery could not be refreshed", problem: problem) {
                Task { await feed.load() }
            }
        }
        OfflineRecordNotices(queue: feed.offlineQueue, operations: [.placeStockDeliveryItem], copyAt: feed.copyAt) { entry in
            GoodsInOfflineText.summary(entry, delivery: delivery)
        }
        GoodsInDeliveryStatus(delivery: delivery)
        GoodsInOrdererCard(delivery: delivery)
        GoodsInDeliveryInfoCard(delivery: delivery)
        GoodsInSummaryCard(delivery: delivery)
        feedbackSection
        GoodsInViewTabs(options: delivery.views.map { ($0, label(for: $0)) }, active: view) { feed.chosenView = $0 }
        if let code = feed.lookingUpCode {
            InlineAlert(tone: .info, title: L10n.format("Looking up %@…", code))
        }
        switch view {
        case .items:
            GoodsInArrivingItems(delivery: delivery)
        case .check:
            GoodsInCheckItems(
                delivery: delivery,
                onScan: { router.open(GoodsInRoute.checkScan(deliveryID: delivery.id, reference: delivery.reference)) },
                onOpen: { open(.check(itemID: $0.id)) },
                onUndo: { undoingPlacement = $0 }
            )
        case .place:
            GoodsInPlaceItems(delivery: delivery, onOpen: openPlace, onUndo: { undoingPlacement = $0 })
        case .done:
            GoodsInDoneItems(delivery: delivery, onUndo: { undoingPlacement = $0 })
        case .checklist:
            if let checklist = delivery.checklist {
                GoodsInChecklistView(
                    delivery: delivery,
                    checklist: checklist,
                    onOpenCheck: delivery.canRecordChecks ? { open(.checklistResult(key: $0)) } : nil
                )
            }
        case nil:
            EmptyView()
        }
    }

    @ViewBuilder
    private var feedbackSection: some View {
        if let feedback = delivery.feedback {
            if feedback.isSent {
                GoodsInSentFeedbackCard(feedback: feedback)
            } else {
                Card {
                    GoodsInActionLinkRow(
                        icon: .star,
                        title: "Give delivery feedback",
                        subtitle: feedback.recipientLine ?? "How did it arrive?",
                        tone: .primary,
                        identifier: "goodsIn.feedback.open",
                        action: {
                            feed.clearWriteErrors()
                            open(.feedback(feedback))
                        }
                    )
                }
            }
        }
    }

    private func label(for view: GoodsInDeliveryView) -> String {
        switch view {
        case .items: "Items"
        case .check: L10n.format("To check %lld", delivery.items.filter(\.needsCheck).count)
        case .place: L10n.format("To place %lld", delivery.items.filter(\.canBePlaced).count)
        case .done: "Done"
        case .checklist: "Checklist"
        }
    }

    private enum FooterKind {
        case disabled(MobileGoodsInAction, fallback: String)
        case receive(MobileGoodsInAction)
        case checkAll(MobileGoodsInAction)
        case place(MobileGoodsInAction, next: MobileStockDeliveryItem)
        case close(MobileGoodsInAction)
        case nextDelivery
    }

    private var footerKind: FooterKind? {
        let workFooter = workFooterKind
        guard let close = delivery.closeAction else { return workFooter }
        switch workFooter {
        case nil, .nextDelivery?:
            return close.isDisabled ? .disabled(close, fallback: "Close delivery note") : .close(close)
        default:
            return workFooter
        }
    }

    private var workFooterKind: FooterKind? {
        switch view {
        case .items:
            guard let receive = delivery.availableActions.action(GoodsInActionKey.receive) else { return nil }
            return receive.isDisabled ? .disabled(receive, fallback: "Mark as received") : .receive(receive)
        case .check:
            guard let check = delivery.availableActions.action(GoodsInActionKey.check), delivery.items.contains(where: { !$0.isDone && $0.skoChecked == nil }) else { return nil }
            return check.isDisabled ? .disabled(check, fallback: "Check all items") : .checkAll(check)
        case .place:
            guard let place = delivery.availableActions.action(GoodsInActionKey.place), let next = delivery.nextToPlace else { return nil }
            return place.isDisabled ? .disabled(place, fallback: "Place") : .place(place, next: next)
        case .done:
            return .nextDelivery
        default:
            return nil
        }
    }

    @ViewBuilder
    private func footerView(_ kind: FooterKind) -> some View {
        switch kind {
        case let .disabled(action, fallback):
            GoodsInDisabledNotice(action: action, fallbackTitle: fallback)
        case .receive(let action):
            AikuButton(
                action.label.isEmpty ? "Mark as received" : action.label,
                look: GoodsInActionKey.look(for: action.key),
                isLoading: feed.working == .receive
            ) {
                isConfirmingReceive = true
            }
            .accessibilityIdentifier("goodsIn.markAsReceived")
        case .checkAll(let action):
            AikuButton("Check all items", look: GoodsInActionKey.look(for: action.key), isLoading: feed.working == .checkAll) {
                isConfirmingCheckAll = true
            }
            .accessibilityIdentifier("goodsIn.checkAll")
        case let .place(action, next):
            AikuButton(L10n.format("Place %@", next.code), look: GoodsInActionKey.look(for: action.key)) {
                openPlace(next)
            }
            .accessibilityIdentifier("goodsIn.placeNext")
        case .close(let action):
            AikuButton(action.label.isEmpty ? "Close delivery note" : action.label, look: GoodsInActionKey.look(for: action.key), isLoading: isClosing) {
                open(.close)
            }
            .accessibilityIdentifier("goodsIn.close")
        case .nextDelivery:
            AikuButton("Next stock delivery", icon: .next) {
                router.switchSection(to: GoodsInRoute.stockDeliveries, isSameScreen: \.isStockDeliveryList)
            }
            .accessibilityIdentifier("goodsIn.nextStockDelivery")
        }
    }

    @ViewBuilder
    private func sheetContent(_ current: GoodsInDeliverySheet) -> some View {
        switch current {
        case .check(let itemID):
            if let item = delivery.item(itemID) {
                GoodsInCheckedQuantitySheet(
                    item: item,
                    isWorking: feed.isWorking,
                    problem: sheetProblem ?? feed.writeErrors.values.first,
                    onSave: { quantity in Task { await feed.check(itemID: item.id, skoQuantity: quantity) } },
                    onNotReceived: { Task { await feed.notReceived(itemID: item.id) } },
                    onRestNotReceived: { Task { await feed.restNotReceived(itemID: item.id) } },
                    onDismiss: closeSheet
                )
                .goodsInSurplusConfirm(feed)
            }
        case let .chooseLine(code, itemIDs):
            GoodsInChooseLineSheet(code: code, items: itemIDs.compactMap(delivery.item)) { item in
                sheet = nil
                Task { @MainActor in
                    try? await Task.sleep(for: .milliseconds(350))
                    openLine(item.id)
                }
            }
        case .checklistResult(let key):
            if let checklist = delivery.checklist, let check = checklist.check(key) {
                GoodsInCheckResultSheet(
                    check: check,
                    checklist: checklist,
                    isWorking: feed.isWorking,
                    problem: sheetProblem,
                    errors: feed.writeErrors,
                    onSave: { result, note, incidentType, quantity in
                        Task { await feed.recordCheck(key: check.key, result: result, body: note, incidentType: incidentType, incidentQuantity: quantity) }
                    },
                    onDismiss: closeSheet
                )
            }
        case .more:
            SheetScaffold(title: L10n.format("%@ · more", delivery.reference)) {
                if let unreceive {
                    Card {
                        GoodsInActionLinkRow(
                            icon: .undo,
                            title: unreceive.label.isEmpty ? "Unmark as received" : unreceive.label,
                            subtitle: unreceive.disabledReason ?? "It goes back to dispatched. Only goods-in supervisors can do this.",
                            tone: .caution,
                            identifier: "goodsIn.unreceive",
                            action: unreceive.isDisabled ? nil : {
                                sheet = nil
                                Task { @MainActor in
                                    try? await Task.sleep(for: .milliseconds(350))
                                    confirmingUnreceive = unreceive
                                }
                            }
                        )
                    }
                }
                if let addItem {
                    Card {
                        GoodsInActionLinkRow(
                            icon: .plus,
                            title: addItem.label.isEmpty ? "Add extra item" : addItem.label,
                            subtitle: addItem.disabledReason ?? "A product that came but is on none of the purchase orders of this delivery",
                            tone: .primary,
                            identifier: "goodsIn.addExtra",
                            action: addItem.isDisabled ? nil : {
                                sheet = nil
                                Task { @MainActor in
                                    try? await Task.sleep(for: .milliseconds(350))
                                    open(.addExtra(scanned: nil))
                                }
                            }
                        )
                    }
                }
                if let cancel {
                    Card {
                        GoodsInActionLinkRow(
                            icon: .xCircle,
                            title: cancelTitle(cancel),
                            subtitle: cancel.disabledReason ?? cancelExplanation,
                            tone: .danger,
                            identifier: "goodsIn.cancel",
                            action: cancel.isDisabled ? nil : {
                                sheet = nil
                                Task { @MainActor in
                                    try? await Task.sleep(for: .milliseconds(350))
                                    confirmingCancel = cancel
                                }
                            }
                        )
                    }
                }
            }
        case .addExtra(let scanned):
            GoodsInAddExtraItemSheet(
                delivery: delivery,
                scanned: scanned,
                addable: feed.addable,
                isWorking: feed.working.map(\.isAddItem) ?? false,
                problem: sheetProblem ?? feed.writeErrors.values.first,
                onSearch: { search, orgStockID in await feed.loadAddable(search: search, orgStockID: orgStockID) },
                onAdd: { itemID, quantity in Task { await feed.addItem(itemID: itemID, skoQuantity: quantity) } },
                onDismiss: closeSheet
            )
        case .close:
            if let close = delivery.closeAction {
                GoodsInCloseDeliverySheet(
                    delivery: delivery,
                    action: close,
                    isWorking: isClosing,
                    problem: sheetProblem ?? feed.writeErrors.values.first,
                    onClose: { acknowledged in Task { await feed.close(acknowledgeExceptions: acknowledged) } }
                )
            }
        case .feedback(let feedback):
            GoodsInFeedbackSheet(
                feedback: feedback,
                isWorking: feed.isWorking,
                problem: sheetProblem,
                errors: feed.writeErrors,
                onSend: { answer in Task { await feed.sendFeedback(answer) } },
                onDismiss: closeSheet
            )
        }
    }

    private var isClosing: Bool {
        if case .close = feed.working { return true }
        return false
    }

    private func open(_ next: GoodsInDeliverySheet) {
        sheetProblem = nil
        sheet = next
    }

    private func closeSheet() {
        sheet = nil
        sheetProblem = nil
        feed.clearWriteErrors()
    }

    private func openPlace(_ item: MobileStockDeliveryItem) {
        router.open(GoodsInRoute.placeItem(deliveryID: delivery.id, itemID: item.id, reference: delivery.reference, skoCode: item.code))
    }

    private func openLine(_ itemID: Int) {
        guard let item = delivery.item(itemID) else { return }
        if view == .place {
            if item.canBePlaced, delivery.canPlace { openPlace(item) }
        } else if delivery.canCheck {
            open(.check(itemID: itemID))
        }
    }

    private func handle(_ outcome: GoodsInLineScanOutcome?) {
        guard let outcome else { return }
        switch outcome {
        case .line(let itemID):
            openLine(itemID)
        case let .choose(code, itemIDs):
            open(.chooseLine(code: code, itemIDs: itemIDs))
        case let .notOnDelivery(code, skoID):
            ScanFeedback.shared.rejected()
            if let skoID, delivery.canAddItems {
                open(.addExtra(scanned: GoodsInScannedExtra(code: code, skoID: skoID)))
            } else {
                toasts.show(L10n.format("%@ is not on %@", code, delivery.reference), tone: .info)
            }
        case .failed(_, let message):
            toasts.show(message, tone: .danger)
        }
        feed.scanOutcome = nil
    }

    private func doneText() -> String? {
        guard let write = feed.lastWrite else { return nil }
        let current = feed.delivery ?? delivery
        switch write {
        case .receive:
            return L10n.format("%@ marked as received", current.reference)
        case .unreceive:
            return L10n.format("%@ is back to dispatched", current.reference)
        case .cancel:
            return L10n.format("%@ cancelled", current.reference)
        case .checkAll:
            return L10n.format("Every item of %@ checked", current.reference)
        case let .check(itemID, sent, _):
            let item = current.item(itemID)
            let code = item?.code ?? ""
            if item?.wasRaised(above: sent) == true {
                return L10n.format("%@ raised to %@: that much is already placed", code, GoodsInText.quantity(item?.skoChecked ?? 0, label: item?.skoCheckedLabel))
            }
            return sent == 0 ? L10n.format("%@ set as not received", code) : L10n.format("%@ · %@ checked", code, GoodsInText.number(sent))
        case .recordCheck(_, let result, _, _, _):
            return result == .passed ? "Check passed" : "Check recorded as failed"
        case .restNotReceived(let itemID):
            return L10n.format("%@ · rest set as not received", current.item(itemID)?.code ?? "")
        case .undoPlacement:
            return L10n.text("Undone")
        case .place, .placeAll, .addItem, .close, .feedback:
            return nil
        }
    }
}

private struct GoodsInDeliveryStatus: View {
    let delivery: MobileStockDelivery

    var body: some View {
        if let stage = delivery.stage {
            GoodsInStageStepper(stage: stage, isComplete: delivery.state == GoodsInDeliveryStateKey.placed)
        } else if delivery.state == GoodsInDeliveryStateKey.notReceived {
            InlineAlert(tone: .danger, title: delivery.stateLabel.isEmpty ? "Not received" : delivery.stateLabel, message: "Nothing on this stock delivery arrived.")
        } else if delivery.state == GoodsInDeliveryStateKey.cancelled {
            InlineAlert(tone: .danger, title: delivery.stateLabel.isEmpty ? "Cancelled" : delivery.stateLabel, message: "This stock delivery was cancelled.")
        }
    }
}

private struct GoodsInOrdererCard: View {
    let delivery: MobileStockDelivery

    var body: some View {
        if !rows.isEmpty {
            GoodsOutDetailCard(title: "Orderer", rows: rows)
        }
    }

    private var rows: [GoodsOutDetailRow] {
        var rows: [GoodsOutDetailRow] = []
        if let supplier = delivery.supplier {
            let text = [supplier.name, supplier.code].compactMap { $0?.trimmingCharacters(in: .whitespaces) }.filter { !$0.isEmpty }.joined(separator: GoodsInText.separator)
            if !text.isEmpty { rows.append(GoodsOutDetailRow(icon: .person, text: text)) }
        }
        if let agent = delivery.agentReference?.trimmingCharacters(in: .whitespaces), !agent.isEmpty {
            rows.append(GoodsOutDetailRow(icon: .document, text: L10n.format("Agent reference %@", agent)))
        }
        let orders = delivery.purchaseOrders.map(\.reference).filter { !$0.isEmpty }
        if !orders.isEmpty {
            rows.append(GoodsOutDetailRow(icon: .document, text: L10n.format("Purchase orders %@", orders.joined(separator: ", "))))
        }
        if let dispatched = GoodsInText.date(delivery.dispatchedAt) {
            rows.append(GoodsOutDetailRow(icon: .shipment, text: L10n.format("Dispatched %@", dispatched)))
        }
        if let expected = GoodsInText.date(delivery.estimatedReceivingDate) {
            rows.append(GoodsOutDetailRow(icon: .history, text: L10n.format("Estimated receiving %@", expected)))
        }
        if let received = GoodsInText.date(delivery.receivedAt) {
            rows.append(GoodsOutDetailRow(icon: .check, text: L10n.format("Received %@", received)))
        }
        return rows
    }
}

private struct GoodsInDeliveryInfoCard: View {
    let delivery: MobileStockDelivery

    var body: some View {
        if let info = delivery.delivery {
            let fields = [
                info.typeText.map { GoodsInField("Type", $0) },
                info.containerSize?.value.map { GoodsInField("Container size", $0) },
                info.incoterm?.value.map { GoodsInField("Incoterm", $0) },
                info.portOfExport?.value.map { GoodsInField("Port of export", $0) },
                info.portOfImport?.value.map { GoodsInField("Port of import", $0) },
                info.containerNumber?.value.map { GoodsInField("Container number", $0) },
                info.shipperReference?.value.map { GoodsInField("Shipper reference", $0) },
                info.trackingNumber?.value.map { GoodsInField("Tracking number", $0) },
                info.shippingAgent?.value.map { GoodsInField("Shipping agent", $0) },
            ].compactMap { $0 }
            if !fields.isEmpty {
                GoodsInFieldGrid(title: "Delivery", fields: fields)
            }
        }
    }
}

private struct GoodsInSummaryCard: View {
    let delivery: MobileStockDelivery

    var body: some View {
        let summary = delivery.summary
        let isInGoodsIn = !delivery.isBeforeReceiving
        var fields = [GoodsInField("Items", summary.numberItems.grouped)]
        if isInGoodsIn {
            fields.append(GoodsInField("Received / checked", L10n.format("%lld of %lld", summary.numberChecked, summary.numberItems)))
            fields.append(GoodsInField("Placed", summary.numberPlaced.grouped))
        }
        fields.append(GoodsInField("New SKOs", summary.numberNewOrgStocks.grouped))
        if isInGoodsIn {
            if summary.numberNotReceived > 0 {
                fields.append(GoodsInField("Not received", summary.numberNotReceived.grouped))
            }
            fields.append(GoodsInField("Under delivered", summary.underDelivered.grouped))
            fields.append(GoodsInField("Over delivered", summary.overDelivered.grouped))
        }
        return GoodsInFieldGrid(title: "Items", fields: fields)
    }
}

private struct GoodsInArrivingItems: View {
    let delivery: MobileStockDelivery

    var body: some View {
        GoodsOutSectionTitle(title: "Items", detail: L10n.format("%lld items", delivery.items.count))
        GoodsInCardList(items: delivery.items) { item in
            GoodsInItemRow(
                code: item.code,
                subtitle: [item.name, item.purchaseOrderReference ?? ""].filter { !$0.isEmpty }.joined(separator: GoodsInText.separator),
                chip: item.isNewOrgStock ? Chip("New SKO", .info) : nil,
                done: GoodsInText.quantity(item.skoExpected, label: item.skoExpectedLabel),
                imageURL: item.sko?.imageUrl
            )
        }
        GoodsInHelper("Mark it as received when it arrives at goods in. Checking starts after that.")
    }
}

private struct GoodsInCheckItems: View {
    let delivery: MobileStockDelivery
    let onScan: () -> Void
    let onOpen: (MobileStockDeliveryItem) -> Void
    let onUndo: (MobileGoodsInPlacement) -> Void

    var body: some View {
        let items = delivery.items(for: .check)
        let checkedCount = items.filter { $0.skoChecked != nil }.count
        if delivery.canCheck, items.contains(where: \.needsCheck) {
            GoodsInScanPrompt(title: "Scan to check", message: "Scan an SKO barcode to open its line", identifier: "goodsIn.scanToCheck", action: onScan)
        }
        GoodsOutSectionTitle(title: "To check", detail: L10n.format("%lld of %lld checked", checkedCount, items.count))
        if items.isEmpty {
            GoodsInHelper("Nothing left to check.")
        }
        GoodsInCardList(items: items) { item in
            let look = item.checkLook
            GoodsInItemRow(
                code: item.code,
                subtitle: look.subtitle,
                chip: look.chip,
                done: GoodsInText.quantity(item.skoChecked ?? 0, label: item.skoCheckedLabel),
                required: GoodsInText.quantity(item.skoExpected, label: item.skoExpectedLabel),
                quantityTone: look.chip?.tone,
                imageURL: item.sko?.imageUrl,
                action: delivery.canCheck ? { onOpen(item) } : nil
            )
            GoodsInPlacementUndoRows(delivery: delivery, item: item, onUndo: onUndo)
        }
        GoodsInHelper("Tap an item to set its checked quantity in SKOs. Checking an item as 0 marks it Not received. Checked items can be placed straight away.")
    }
}

private struct GoodsInPlaceItems: View {
    let delivery: MobileStockDelivery
    let onOpen: (MobileStockDeliveryItem) -> Void
    let onUndo: (MobileGoodsInPlacement) -> Void

    var body: some View {
        let items = delivery.items(for: .place)
        let placedCount = items.filter { !$0.canBePlaced }.count
        GoodsOutSectionTitle(title: "Place checked items", detail: L10n.format("%lld of %lld placed", placedCount, items.count))
        if items.isEmpty {
            GoodsInHelper("Nothing has been checked yet, so there is nothing to place.")
        }
        GoodsInCardList(items: items) { item in
            GoodsInItemRow(
                code: item.code,
                subtitle: subtitle(item),
                chip: chip(item),
                done: GoodsInText.quantity(item.skoPlaced, label: item.skoPlacedLabel),
                required: GoodsInText.quantity(item.skoChecked ?? 0, label: item.skoCheckedLabel),
                quantityTone: item.canBePlaced ? nil : .success,
                imageURL: item.sko?.imageUrl,
                action: delivery.canPlace && item.canBePlaced ? { onOpen(item) } : nil
            )
            GoodsInPlacementUndoRows(delivery: delivery, item: item, onUndo: onUndo)
        }
        GoodsInHelper("Place each checked item. You can only place what was checked. When every item is placed the delivery becomes Booked in by itself.")
    }

    private func chip(_ item: MobileStockDeliveryItem) -> Chip? {
        if !item.canBePlaced { return Chip("Placed", .success) }
        if !item.hasPickingLocation { return Chip("No picking location yet", .warn) }
        return nil
    }

    private func subtitle(_ item: MobileStockDeliveryItem) -> String {
        let placedIn = Array(NSOrderedSet(array: item.placements.compactMap { $0.location?.code }.filter { !$0.isEmpty })).compactMap { $0 as? String }.joined(separator: ", ")
        if !item.canBePlaced, !placedIn.isEmpty { return L10n.format("%@ · in %@", item.name, placedIn) }
        if let picking = item.pickingLocationCode { return L10n.format("%@ · picking location %@", item.name, picking) }
        return item.name
    }
}

private struct GoodsInDoneItems: View {
    let delivery: MobileStockDelivery
    let onUndo: (MobileGoodsInPlacement) -> Void

    var body: some View {
        let items = delivery.items(for: .done)
        if items.isEmpty {
            GoodsInHelper("Nothing is done yet.")
        }
        GoodsInCardList(items: items) { item in
            let placements = item.placements.map { L10n.format("%@ in %@", GoodsInText.quantity($0.quantity, label: $0.quantityLabel), $0.location?.code ?? "") }.joined(separator: GoodsInText.separator)
            let look = item.doneLook
            GoodsInItemRow(
                code: item.code,
                subtitle: placements.isEmpty ? item.name : placements,
                chip: look.chip,
                done: GoodsInText.quantity(item.skoPlaced, label: item.skoPlacedLabel),
                required: look.required,
                quantityTone: look.quantityTone,
                imageURL: item.sko?.imageUrl
            )
            GoodsInPlacementUndoRows(delivery: delivery, item: item, onUndo: onUndo)
        }
        if delivery.state == GoodsInDeliveryStateKey.bookedIn || delivery.state == GoodsInDeliveryStateKey.placed {
            GoodsInHelper("All items placed, so the delivery is Booked in by itself.")
        }
    }
}

private struct GoodsInPlacementUndoRows: View {
    let delivery: MobileStockDelivery
    let item: MobileStockDeliveryItem
    let onUndo: (MobileGoodsInPlacement) -> Void

    var body: some View {
        let placements = delivery.undoablePlacements(of: item)
        if !placements.isEmpty {
            VStack(alignment: .leading, spacing: 0) {
                ForEach(placements, id: \.id) { placement in
                    GoodsInUndoableRow(
                        text: L10n.format("%@ in %@", GoodsInText.quantity(placement.quantity, label: placement.quantityLabel), placement.location?.code ?? ""),
                        identifier: "goodsIn.placement.undo.\(placement.id)",
                        onUndo: { onUndo(placement) }
                    )
                }
            }
            .padding(.horizontal, 14)
        }
    }
}

private struct GoodsInUndoPlacementConfirm: ViewModifier {
    @Binding var placement: MobileGoodsInPlacement?
    let onConfirm: (MobileGoodsInPlacement) -> Void

    func body(content: Content) -> some View {
        let undoing = placement
        content.aikuConfirm(
            "Undo this?",
            isPresented: Binding(get: { placement != nil }, set: { if !$0 { placement = nil } }),
            message: undoing.map { L10n.format("%@ is taken back out of %@ and has to be placed again.", GoodsInText.quantity($0.quantity, label: $0.quantityLabel), $0.location?.code ?? "") } ?? "",
            confirmTitle: "Undo"
        ) {
            if let undoing { onConfirm(undoing) }
        }
    }
}

private extension View {
    func goodsInUndoPlacementConfirm(_ placement: Binding<MobileGoodsInPlacement?>, onConfirm: @escaping (MobileGoodsInPlacement) -> Void) -> some View {
        modifier(GoodsInUndoPlacementConfirm(placement: placement, onConfirm: onConfirm))
    }
}

extension MobileStockDeliveryItem: Identifiable {}

struct GoodsInChooseLineSheet: View {
    let code: String
    let items: [MobileStockDeliveryItem]
    let onChoose: (MobileStockDeliveryItem) -> Void

    var body: some View {
        SheetScaffold(title: "Choose the line", subtitle: L10n.format("%@ is on %lld lines", code, items.count)) {
            ForEach(items) { item in
                GoodsInChoiceRow(
                    title: item.code,
                    subtitle: [
                        item.purchaseOrderReference.flatMap { $0.isEmpty ? nil : $0 },
                        item.expectedLine,
                        item.skoChecked.map { L10n.format("%@ checked", GoodsInText.quantity($0, label: item.skoCheckedLabel)) },
                    ].compactMap { $0 }.joined(separator: GoodsInText.separator),
                    isSelected: false,
                    identifier: "goodsIn.chooseLine.\(item.id)"
                ) {
                    onChoose(item)
                }
            }
        }
    }
}

struct GoodsInCheckedQuantitySheet: View {
    let item: MobileStockDeliveryItem
    let isWorking: Bool
    let problem: String?
    let onSave: (Double) -> Void
    let onNotReceived: () -> Void
    let onRestNotReceived: () -> Void
    let onDismiss: () -> Void
    @State private var checked: Double
    @State private var confirming: GoodsInCheckConfirm?

    init(
        item: MobileStockDeliveryItem,
        isWorking: Bool,
        problem: String?,
        onSave: @escaping (Double) -> Void,
        onNotReceived: @escaping () -> Void,
        onRestNotReceived: @escaping () -> Void,
        onDismiss: @escaping () -> Void
    ) {
        self.item = item
        self.isWorking = isWorking
        self.problem = problem
        self.onSave = onSave
        self.onNotReceived = onNotReceived
        self.onRestNotReceived = onRestNotReceived
        self.onDismiss = onDismiss
        _checked = State(initialValue: item.countStart)
    }

    var body: some View {
        let total = item.checkedTotal(count: checked)
        let difference = GoodsInDifference.of(checked: total, expected: item.skoExpected, packedIn: item.sko?.packedIn)
        SheetScaffold(title: L10n.format("%@ · checked quantity", item.code), subtitle: item.skoPlaced > 0 ? item.putAwayLine : item.expectedLine) {
            SheetSectionLabel(item.skoPlaced > 0 ? "Counted now (SKOs)" : "Checked (SKOs)")
            GoodsInQuantityStepper(value: checked, minimum: 0, packedIn: item.sko?.packedIn) { checked = $0 }
            Card {
                ListRow("Difference", subtitle: difference.description) {
                    StatusChip(difference.chip)
                }
            }
            .accessibilityIdentifier("goodsIn.check.difference")
            GoodsInHelper("Count in SKOs (outers). Purchasing resolves differences: recount, unit error, supplier claim or surplus accepted.")
        } footer: {
            GoodsInSheetProblem(problem: problem)
            AikuButton(L10n.format("Save %@ checked", GoodsInText.quantity(total, label: StockFraction.label(total, packedIn: item.sko?.packedIn))), icon: .check, isLoading: isWorking) {
                if total == 0, item.skoExpected > 0 {
                    confirming = .notReceived
                } else {
                    onSave(total)
                }
            }
            .accessibilityIdentifier("goodsIn.check.save")
            AikuButton(L10n.format("Check all %@", GoodsInText.quantity(item.skoExpected, label: item.skoExpectedLabel)), icon: .checkDouble, kind: .secondary) {
                onSave(item.skoExpected)
            }
            .disabled(isWorking)
            .accessibilityIdentifier("goodsIn.check.all")
            if item.skoPlaced == 0 {
                AikuButton("Check as 0 · not received", kind: .danger) {
                    confirming = .notReceived
                }
                .disabled(isWorking)
                .accessibilityIdentifier("goodsIn.check.zero")
            }
            if item.canSetRestNotReceived {
                AikuButton("Rest not received", kind: .danger) {
                    confirming = .restNotReceived
                }
                .disabled(isWorking)
                .accessibilityIdentifier("goodsIn.check.restNotReceived")
            }
        }
        .aikuConfirm(
            L10n.format("Set %@ as not received?", item.code),
            isPresented: Binding(get: { confirming != nil }, set: { if !$0 { confirming = nil } }),
            message: confirming == .restNotReceived ? item.putAwayLine : item.expectedLine,
            confirmTitle: confirming == .restNotReceived ? "Rest not received" : "Not received",
            isDestructive: true
        ) { [confirming] in
            if confirming == .restNotReceived { onRestNotReceived() } else { onNotReceived() }
        }
    }
}

private enum GoodsInCheckConfirm {
    case notReceived
    case restNotReceived
}
