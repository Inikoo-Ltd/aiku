import SwiftUI

@MainActor
enum GoodsOutWriteFeedback {
    @discardableResult
    static func show(_ result: GoodsOutWriteResult, fallback: String, toasts: ToastCenter, showsFailure: Bool = true) -> Bool {
        if !showsFailure, !result.isDone, case .failed = result.outcome { return false }
        let shown = GoodsOutRemoteFeedback.show(result.outcome, fallback: fallback, toasts: toasts)
        if shown, let warning = result.warning {
            toasts.show(warning, tone: .warn)
        }
        return shown
    }

    static func run(
        _ action: GoodsOutNoteAction,
        on reference: String,
        fallback: String,
        toasts: ToastCenter,
        onDone: @escaping @MainActor (GoodsOutWriteResult) -> Void = { _ in }
    ) {
        Task {
            let result = await GoodsOutStore.shared.write(action, on: reference)
            if show(result, fallback: fallback, toasts: toasts) {
                onDone(result)
            }
        }
    }
}

struct GoodsOutRemoteFooter: View {
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    let note: GoodsOutDeliveryNote
    let present: (GoodsOutNoteSheet) -> Void
    @State private var confirming: GoodsOutAvailableAction?
    private let store = GoodsOutStore.shared

    var body: some View {
        let items = note.remoteFooterItems
        Group {
            if items.isEmpty {
                let status = note.remoteFooterStatus
                GoodsOutFooterStatus(title: status.title, detail: status.detail.isEmpty ? nil : status.detail)
            } else {
                ForEach(items, id: \.self) { item in
                    switch item {
                    case .notice(let action):
                        GoodsOutFooterStatus(title: action.label, detail: action.disabledReason)
                    case .button(let action, let isPrimary):
                        AikuButton(
                            action.label,
                            look: GoodsOutActionKey.look(for: action.key).inFooter(isFirst: isPrimary),
                            isLoading: isPrimary && store.isWorking(on: note.reference)
                        ) {
                            handle(action)
                        }
                        .accessibilityIdentifier("goodsOut.footer.\(action.key)")
                    }
                }
            }
        }
        .aikuConfirm(
            confirming.map { L10n.format("%@?", $0.label) } ?? "",
            isPresented: Binding(get: { confirming != nil }, set: { if !$0 { confirming = nil } }),
            message: confirming.map(effect) ?? "",
            confirmTitle: confirming?.label ?? ""
        ) {
            if let action = confirming, let key = GoodsOutActionKey(rawValue: action.key) {
                confirming = nil
                run(key)
            }
        }
    }

    private func effect(_ action: GoodsOutAvailableAction) -> String {
        switch GoodsOutActionKey(rawValue: action.key) {
        case .finalise: "The order is invoiced and the customer is emailed."
        case .dispatch: note.isCollection ? "The customer has picked it up." : "The customer is told it has shipped."
        case .finaliseAndDispatch: "The order is invoiced and the customer is told it has shipped."
        default: ""
        }
    }

    private func handle(_ action: GoodsOutAvailableAction) {
        switch note.footerStep(for: action, isOnline: OfflineWork.shared.isOnline) {
        case .blocked, .unsupported:
            toasts.show(L10n.format("%@ isn’t available in the app yet", action.label), tone: .warn)
        case .needsConnection:
            router.open(GoodsOutRoute.onlineOnly(reference: note.reference))
        case .run(let key):
            run(key)
        case .sheet(let sheet):
            present(sheet)
        case .open(let route):
            router.open(route)
        case .confirm(let key):
            switch key {
            case .finalise, .dispatch, .finaliseAndDispatch:
                confirming = action
            default:
                present(.confirm(key))
            }
        }
    }

    private func run(_ key: GoodsOutActionKey) {
        GoodsOutFooterRun.run(key, on: note.reference, router: router, toasts: toasts)
    }
}

@MainActor
enum GoodsOutFooterRun {
    static func run(_ key: GoodsOutActionKey, on reference: String, router: AppRouter, toasts: ToastCenter, onDone: @escaping @MainActor () -> Void = {}) {
        let store = GoodsOutStore.shared
        switch key {
        case .startPicking, .resumePicking:
            GoodsOutRun.action(.startPicking(trolleyID: nil), on: reference, fallback: key == .resumePicking ? "Picking resumed" : "Picking started", toasts: toasts, onDone: onDone)
        case .putBackIncompleteSets:
            GoodsOutRun.action(.putBackIncompleteSets, on: reference, fallback: "Set parts handled", toasts: toasts, onDone: onDone)
        case .autoFinishWaiting:
            GoodsOutRun.action(.autoFinishWaiting, on: reference, fallback: L10n.format("%@ set as picked", reference), toasts: toasts, onDone: onDone)
        case .startPacking:
            GoodsOutWriteFeedback.run(.startPacking, on: reference, fallback: L10n.format("Packing started for %@", reference), toasts: toasts) { _ in onDone() }
        case .setAsPacked:
            GoodsOutWriteFeedback.run(.setAsPacked, on: reference, fallback: L10n.format("%@ set as packed", reference), toasts: toasts) { _ in
                onDone()
                if let packed = store.note(reference), packed.state == .packed, packed.shipments.isEmpty, packed.allows(.addShipment) {
                    router.open(GoodsOutRoute.addShipment(reference: reference))
                }
            }
        case .getExternalShipment:
            GoodsOutWriteFeedback.run(.externalShipment, on: reference, fallback: "Shipment added", toasts: toasts) { _ in onDone() }
        case .finalise:
            GoodsOutWriteFeedback.run(.finalise, on: reference, fallback: "Delivery note finalised", toasts: toasts) { _ in onDone() }
        case .dispatch:
            GoodsOutWriteFeedback.run(.dispatch, on: reference, fallback: "Delivery note dispatched", toasts: toasts) { _ in onDone() }
        case .finaliseAndDispatch:
            GoodsOutWriteFeedback.run(.finaliseAndDispatch, on: reference, fallback: "Delivery note dispatched", toasts: toasts) { _ in onDone() }
        case .takeOver:
            GoodsOutWriteFeedback.run(.takeOver, on: reference, fallback: L10n.format("You can work on %@ now", reference), toasts: toasts) { _ in onDone() }
        default:
            toasts.show(L10n.format("%@ isn’t available in the app yet", key.rawValue), tone: .warn)
        }
    }
}

struct GoodsOutInsertsBlock: View {
    let note: GoodsOutDeliveryNote
    let opener: GoodsOutDocumentOpener
    @Environment(ToastCenter.self) private var toasts
    private let store = GoodsOutStore.shared

    private var details: GoodsOutNotePackingDetails? { note.packingDetails }

    var body: some View {
        if let details, details.showsInserts, !note.leaflets.isEmpty || details.packagingName != nil {
            GoodsOutSectionTitle(title: "Inserts", detail: details.insertsLabel)
            Card {
                if let packaging = details.packagingName {
                    ListRow(packaging, subtitle: "Packaging", icon: .sko, iconTone: .neutral)
                }
                ForEach(Array(note.leaflets.enumerated()), id: \.element.id) { index, leaflet in
                    if index > 0 || details.packagingName != nil {
                        RowDivider()
                    }
                    leafletRow(leaflet, canOpen: leaflet.canOpenPdf && details.isEditable)
                }
            }
            if details.canPrintAllInserts, details.isEditable {
                AikuButton("Print every insert", icon: .printer, kind: .secondary, isLoading: store.isWorking(on: note.reference)) {
                    GoodsOutWriteFeedback.run(.printInserts, on: note.reference, fallback: "Inserts sent to the printer", toasts: toasts)
                }
                .accessibilityIdentifier("goodsOut.printInserts")
            }
        }
    }

    private func leafletRow(_ leaflet: GoodsOutLeaflet, canOpen: Bool) -> some View {
        let document = leaflet.apiID.map(GoodsOutDocument.insert)
        return ListRow(
            leaflet.title,
            subtitle: leaflet.copiesText,
            chips: [leaflet.chip],
            action: canOpen ? { document.map { opener.open($0, of: note.reference, toasts: toasts) } } : nil
        ) {
            IconTile(.printer, tone: leaflet.isPrinted ? .success : .warn)
        } trailing: {
            if canOpen, let document {
                GoodsOutLinkLabel(opener.isOpening(document) ? "Opening…" : "Open PDF")
            }
        }
    }
}

struct GoodsOutBoxPackingListBlock: View {
    let note: GoodsOutDeliveryNote
    let opener: GoodsOutDocumentOpener
    @Environment(ToastCenter.self) private var toasts

    var body: some View {
        if let details = note.packingDetails, details.hasBoxPackingList {
            if let missing = details.missingBoxesMessage, note.state != .finalised, note.state != .dispatched {
                InlineAlert(tone: .warn, icon: .warning, title: missing)
            }
            AikuButton(opener.isOpening(.packingList) ? "Opening…" : "Packing list PDF", icon: .document, kind: .secondary, isLoading: opener.isOpening(.packingList)) {
                opener.open(.packingList, of: note.reference, toasts: toasts)
            }
        }
    }
}

struct GoodsOutRemoteShipmentsBlock: View {
    let note: GoodsOutDeliveryNote
    let opener: GoodsOutDocumentOpener
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    @Environment(\.openURL) private var openURL
    @State private var deleting: GoodsOutShipment?
    private let store = GoodsOutStore.shared

    var body: some View {
        if !note.shipments.isEmpty {
            GoodsOutSectionTitle(title: "Shipments")
            Card {
                ForEach(Array(note.shipments.enumerated()), id: \.element.id) { index, shipment in
                    if index > 0 {
                        RowDivider()
                    }
                    shipmentRow(shipment)
                }
            }
            if note.addAnotherShipment != nil {
                AikuButton("Add another shipment", icon: .deliveryNote, kind: .tertiary) {
                    router.open(GoodsOutRoute.addShipment(reference: note.reference))
                }
                .accessibilityIdentifier("goodsOut.addAnotherShipment")
            }
        }
    }

    private func shipmentRow(_ shipment: GoodsOutShipment) -> some View {
        VStack(alignment: .leading, spacing: 4) {
            HStack(spacing: 12) {
                IconTile(.deliveryNote, tone: .success)
                VStack(alignment: .leading, spacing: 2) {
                    Text(shipment.shipper)
                        .font(.aiku(15, .bold))
                        .foregroundStyle(AikuColor.text)
                    if shipment.trackingNumbers.isEmpty {
                        Text("No tracking number")
                            .font(.aiku(13))
                            .foregroundStyle(AikuColor.text3)
                    }
                }
                .frame(maxWidth: .infinity, alignment: .leading)
            }
            ForEach(Array(shipment.trackingNumbers.enumerated()), id: \.offset) { index, tracking in
                if let url = shipment.trackingURL(at: index) {
                    Button {
                        openURL(url)
                    } label: {
                        Text("Tracking \(tracking)")
                            .font(.aiku(14, .semibold))
                            .underline()
                            .foregroundStyle(AikuColor.link)
                            .frame(minHeight: 44)
                    }
                    .buttonStyle(.plain)
                } else {
                    Text("Tracking \(tracking)")
                        .font(.aiku(14))
                        .foregroundStyle(AikuColor.text2)
                        .textSelection(.enabled)
                        .frame(minHeight: 32)
                }
            }
            HStack(spacing: 16) {
                switch shipment.label {
                case .download:
                    let document = GoodsOutDocument.label(shipmentID: shipment.id)
                    action(opener.isOpening(document) ? "Opening…" : "Label PDF") {
                        opener.open(document, of: note.reference, toasts: toasts)
                    }
                case .external(let url):
                    action("Open label") { openURL(url) }
                case .none:
                    EmptyView()
                }
                if note.packingDetails?.canPrintLabels == true, shipment.isPrintable {
                    action("Print label") {
                        GoodsOutWriteFeedback.run(.printLabel(shipment.id), on: note.reference, fallback: "Label sent to the printer", toasts: toasts)
                    }
                }
                if shipment.canDelete {
                    action("Delete", tone: .danger) { deleting = shipment }
                        .accessibilityLabel("Delete the \(shipment.shipper) shipment")
                }
            }
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 10)
        .aikuConfirm(
            L10n.format("Delete the %@ shipment?", deleting?.shipper ?? ""),
            isPresented: Binding(get: { deleting?.id == shipment.id }, set: { if !$0 { deleting = nil } }),
            message: "This can’t be undone. The carrier is not told: if the label was already booked, cancel it with the carrier yourself.",
            confirmTitle: "Delete shipment",
            isDestructive: true
        ) {
            deleting = nil
            GoodsOutWriteFeedback.run(.deleteShipment(shipment.id), on: note.reference, fallback: "Shipment deleted", toasts: toasts)
        }
    }

    private func action(_ title: String, tone: Tone = .info, run: @escaping () -> Void) -> some View {
        Button(action: run) {
            GoodsOutLinkLabel(title, tone: tone)
                .frame(minWidth: 44, minHeight: 44)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }
}

struct GoodsOutRemoteParcelsEditor: View {
    let note: GoodsOutDeliveryNote
    @Environment(ToastCenter.self) private var toasts
    @State private var drafts: [GoodsOutParcelDraft] = []
    @State private var nextID = 0
    @State private var problem: String?
    @State private var loadedFrom: [GoodsOutParcel]?
    private let store = GoodsOutStore.shared

    private var usesBoxes: Bool { note.packingDetails?.hasBoxPackingList == true }

    static func canRemoveParcel(parcelCount: Int) -> Bool { parcelCount > 1 }

    var body: some View {
        GoodsOutSectionTitle(title: L10n.format("Parcels (%lld)", drafts.count), detail: usesBoxes ? "kg · L × W × H cm · boxes" : "kg · L × W × H cm")
        Card {
            ForEach($drafts) { $draft in
                let index = drafts.firstIndex { $0.id == draft.id } ?? 0
                GoodsOutParcelDraftRow(
                    title: L10n.format("Parcel %lld", index + 1),
                    draft: $draft,
                    usesBoxes: usesBoxes,
                    canRemove: Self.canRemoveParcel(parcelCount: drafts.count)
                ) {
                    drafts.removeAll { $0.id == draft.id }
                }
                RowDivider()
            }
            Button {
                drafts.append(newDraft())
            } label: {
                Text(drafts.isEmpty ? "+ Add a parcel" : "+ Add another parcel")
                    .font(.aiku(14, .semibold))
                    .foregroundStyle(AikuColor.link)
                    .frame(maxWidth: .infinity, minHeight: 48)
                    .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityIdentifier("goodsOut.addParcel")
        }
        if let problem {
            InlineAlert(tone: .danger, title: problem)
        }
        if isChanged {
            AikuButton("Save parcels", icon: .check, kind: .secondary, isLoading: store.isWorking(on: note.reference)) {
                save()
            }
            .accessibilityIdentifier("goodsOut.saveParcels")
        }
        Color.clear
            .frame(height: 0)
            .onAppear { load(note.parcels) }
            .onChange(of: note.parcels) { _, parcels in load(parcels) }
            .onChange(of: drafts) { problem = nil }
    }

    private var isChanged: Bool {
        drafts != (loadedFrom ?? []).enumerated().map { GoodsOutParcelDraft(id: $0.offset, parcel: $0.element) }
    }

    private func load(_ parcels: [GoodsOutParcel]) {
        guard loadedFrom != parcels else { return }
        loadedFrom = parcels
        drafts = parcels.enumerated().map { GoodsOutParcelDraft(id: $0.offset, parcel: $0.element) }
        nextID = parcels.count
        if parcels.isEmpty, note.state == .packing || note.action(.setAsPacked) != nil {
            let weight = note.weightKg > 0 ? GoodsOutLinePacking.text(GoodsOutWeight.rounded(max(0.1, note.weightKg))) : ""
            drafts = [GoodsOutParcelDraft(id: 0, weight: weight)]
            nextID = 1
        }
        problem = nil
    }

    private func newDraft() -> GoodsOutParcelDraft {
        defer { nextID += 1 }
        let used = drafts.compactMap { GoodsOutParcelDraft.number($0.weight) }.reduce(0, +)
        let remaining = GoodsOutWeight.rounded(max(0.1, note.weightKg - used))
        return GoodsOutParcelDraft(id: nextID, weight: drafts.isEmpty || note.weightKg > used ? GoodsOutLinePacking.text(remaining) : "")
    }

    private func save() {
        switch GoodsOutParcelDraft.inputs(drafts) {
        case .failure(let failure):
            problem = failure.message
        case .success(let parcels):
            problem = nil
            Task {
                let result = await store.write(.parcels(parcels), on: note.reference)
                if !GoodsOutWriteFeedback.show(result, fallback: "Parcels saved", toasts: toasts, showsFailure: false) {
                    problem = result.fieldErrors.sorted { $0.key < $1.key }.first?.value ?? result.failureMessage
                }
            }
        }
    }
}

private struct GoodsOutParcelDraftRow: View {
    let title: String
    @Binding var draft: GoodsOutParcelDraft
    let usesBoxes: Bool
    let canRemove: Bool
    let remove: () -> Void

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            HStack {
                Text(title)
                    .font(.aiku(15, .bold))
                    .foregroundStyle(AikuColor.text)
                if let problem = draft.sizeProblem ?? draft.weightProblem {
                    Text(problem)
                        .font(.aiku(12, .semibold))
                        .foregroundStyle(AikuColor.warn)
                        .lineLimit(1)
                        .minimumScaleFactor(0.8)
                }
                Spacer(minLength: 8)
                if canRemove {
                    IconButton(.close, label: L10n.format("Remove %@", title), tint: AikuColor.text3, action: remove)
                        .accessibilityIdentifier("goodsOut.removeParcel")
                }
            }
            HStack(spacing: 6) {
                field($draft.weight, placeholder: "kg", label: L10n.format("%@ weight in kilograms", title), keyboard: .decimalPad)
                field($draft.length, placeholder: "L", label: L10n.format("%@ length in centimetres", title), keyboard: .decimalPad)
                field($draft.width, placeholder: "W", label: L10n.format("%@ width in centimetres", title), keyboard: .decimalPad)
                field($draft.height, placeholder: "H", label: L10n.format("%@ height in centimetres", title), keyboard: .decimalPad)
                if usesBoxes {
                    field($draft.boxes, placeholder: "Boxes", label: L10n.format("%@ number of boxes", title), keyboard: .numberPad)
                }
            }
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 10)
    }

    private func field(_ text: Binding<String>, placeholder: String, label: String, keyboard: UIKeyboardType) -> some View {
        TextField("", text: text, prompt: Text(L10n.text(placeholder)).foregroundStyle(AikuColor.faint))
            .font(.aiku(14, .semibold))
            .foregroundStyle(AikuColor.text)
            .multilineTextAlignment(.center)
            .keyboardType(keyboard)
            .monospacedDigit()
            .frame(maxWidth: .infinity, minHeight: 44)
            .background(AikuColor.surface, in: RoundedRectangle(cornerRadius: 8))
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(text.wrappedValue.isEmpty && placeholder != "Boxes" ? AikuColor.warn : AikuColor.borderStrong))
            .accessibilityLabel(label)
    }
}

struct GoodsOutPackScanScreen: View {
    let reference: String
    let close: () -> Void
    @State private var feedback: (text: String, tone: Tone)?
    private let store = GoodsOutStore.shared

    var body: some View {
        DispatchCameraScan(kicker: L10n.format("Delivery note %@", reference), title: L10n.text("Scan to pack"), feedback: feedback, onClose: close, onCode: scan) {
            if let note = store.note(reference), let next = note.nextLineToPack {
                VStack(alignment: .leading, spacing: 4) {
                    Text(next.sko)
                        .font(.aiku(17, .bold))
                        .foregroundStyle(AikuColor.text)
                    Text("\(next.packing?.toPackText ?? String(next.packRemaining)) left to pack · \(note.packedProgress)")
                        .font(.aiku(13))
                        .foregroundStyle(AikuColor.text3)
                }
                .frame(maxWidth: .infinity, alignment: .leading)
            } else {
                Text("Every line is packed")
                    .font(.aiku(15, .semibold))
                    .foregroundStyle(AikuColor.success)
                    .frame(maxWidth: .infinity, alignment: .leading)
            }
            if store.queuedScanCount(on: reference) > 0 {
                Text(L10n.format("%lld queued", store.queuedScanCount(on: reference)))
                    .font(.aiku(13))
                    .foregroundStyle(AikuColor.text3)
                    .frame(maxWidth: .infinity, alignment: .leading)
            }
        }
    }

    private func scan(_ code: String) {
        let queued = store.queueScanToPack(reference, barcode: code)
        Task {
            switch await queued.value {
            case .packed(let sko, let message, let lineDone):
                feedback = (message ?? (lineDone ? L10n.format("%@ · line packed", sko) : "\(sko) +1"), .success)
            case .nothingChanged(let message):
                feedback = (message, .info)
            case .refused(let message):
                feedback = (message, .danger)
            }
        }
    }
}

struct GoodsOutNotInTheAppScreen: View {
    let title: String
    let message: String

    var body: some View {
        AppScreen(title: title, kicker: "Goods out") {
            EmptyState(icon: .info, title: "Not in the app yet", message: message)
        }
    }
}
