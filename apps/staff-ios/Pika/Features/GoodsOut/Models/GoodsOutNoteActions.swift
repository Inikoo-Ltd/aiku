import Foundation

enum GoodsOutFooterStep: Equatable {
    case run(GoodsOutActionKey)
    case sheet(GoodsOutNoteSheet)
    case confirm(GoodsOutActionKey)
    case open(GoodsOutRoute)
    case needsConnection
    case blocked(String)
    case unsupported
}

struct GoodsOutConfirmText: Equatable, Sendable {
    let title: String
    let subtitle: String?
    let hint: String
}

struct GoodsOutHandlerNotice: Equatable, Sendable {
    let title: String
    let detail: String
}

enum GoodsOutPickingScanRoute: Equatable, Sendable {
    case scanToPick
    case ignored
}

enum GoodsOutOnlineOnly {
    static let refusal = "This needs a connection"

    static func opensScreen(isOnline: Bool, method: HTTPMethod, queued: GoodsOutActionOutcome?) -> Bool {
        guard !isOnline, method != .get else { return false }
        switch queued {
        case nil: return true
        case .failed(let message)?: return message == refusal
        default: return false
        }
    }
}

extension GoodsOutActionKey {
    var needsConfirmation: Bool {
        switch self {
        case .takeOver, .setAsPacked, .autoFinishWaiting, .backToPicking, .putBackIncompleteSets,
             .undoSetAsPicked, .undoPacking, .unpack,
             .finalise, .dispatch, .finaliseAndDispatch, .cancel:
            true
        default:
            false
        }
    }

    var undoStep: GoodsOutUndoStep? {
        switch self {
        case .undoSetAsPicked: .setAsPicked
        case .undoPacking: .packing
        case .unpack: .unpack
        default: nil
        }
    }
}

extension GoodsOutDeliveryNote {
    static let footerKeys: [GoodsOutActionKey] = [
        .setAsPacked, .startPacking, .addShipment, .getExternalShipment, .finaliseAndDispatch, .finalise, .dispatch,
        .putBackIncompleteSets, .startPicking, .resumePicking, .takeOver, .setAsPicked, .autoFinishWaiting, .backToPicking
    ]

    func footerStep(for action: GoodsOutAvailableAction, isOnline: Bool) -> GoodsOutFooterStep {
        if let reason = action.disabledReason {
            return .blocked(reason)
        }
        guard let key = GoodsOutActionKey(rawValue: action.key) else { return .unsupported }
        guard isOnline else { return .needsConnection }
        if let step = key.undoStep {
            return .sheet(.undo(step))
        }
        switch key {
        case .startPicking:
            return remote?.isDropshipping == true ? .run(.startPicking) : .sheet(.trolley(startsPicking: true))
        case .resumePicking:
            return .run(key)
        case .startPacking:
            return remote?.packingBenches.isEmpty == false ? .sheet(.packingBench) : .run(.startPacking)
        case .setAsPicked:
            return .sheet(.pickedBay(setsPicked: true))
        case .backToPicking:
            return .sheet(.unblock)
        case .takeOver, .setAsPacked, .autoFinishWaiting, .putBackIncompleteSets, .finalise, .dispatch, .finaliseAndDispatch:
            return .confirm(key)
        case .addShipment:
            return .open(.addShipment(reference: reference))
        case .getExternalShipment:
            return .open(.externalShipment(reference: reference))
        case .changeTrolley:
            return .sheet(.trolley(startsPicking: false))
        case .changePickedBay:
            return .sheet(.pickedBay(setsPicked: false))
        case .assignPicker, .changePicker, .removePicker:
            return .sheet(.picker)
        case .changePacker:
            return .sheet(.packer)
        case .cancel:
            return .sheet(.cancelNote)
        case .editDeliveryAddress:
            return .sheet(.editAddress)
        case .undoSetAsPicked, .undoPacking, .unpack:
            return .unsupported
        }
    }

    var flagChips: [Chip] {
        guard let remote else { return [] }
        var chips: [Chip] = []
        if remote.isPriority || remote.isPremiumDispatch || remote.isReplacement {
            chips.append(Chip("Priority", .orange))
        }
        if remote.isCustomerVip {
            chips.append(Chip("VIP", .lime))
        }
        if remote.isReplacement {
            chips.append(Chip("Replacement", .orange))
        }
        if isCollection {
            chips.append(Chip("Collection", .info))
        }
        if packingDetails?.isShippingByExternal == true {
            chips.append(Chip("Shipped by the channel"))
        }
        if remote.isExport {
            chips.append(Chip("Export"))
        }
        if remote.hasExtraPacking {
            chips.append(Chip("Extra packing", .warn))
        }
        if packingDetails?.hasGiftMessage == true {
            chips.append(Chip("Gift message"))
        }
        if remote.isCashOnDelivery {
            chips.append(Chip("Cash on delivery", .warn))
        }
        return chips
    }

    var isPackingStage: Bool { state == .packing || state == .packed }

    var editsParcelsBeforePacking: Bool { packingDetails?.parcelsEditable == true && action(.setAsPacked) != nil }

    var handlerForTakeOver: String? {
        let name = isPackingStage ? (packer ?? picker) : picker
        guard let name, !name.trimmingCharacters(in: .whitespaces).isEmpty else { return nil }
        return name
    }

    @MainActor
    var takeOverNotice: GoodsOutHandlerNotice? {
        guard isRemote, action(.takeOver) != nil, let handler = handlerForTakeOver else { return nil }
        if isPackingStage {
            return GoodsOutHandlerNotice(
                title: L10n.format("Packed by %@", handler),
                detail: L10n.text("Someone else is packing it. Any warehouse worker can take it over to work on it for an hour; the packer stays the same.")
            )
        }
        return GoodsOutHandlerNotice(
            title: L10n.format("Picked by %@", handler),
            detail: L10n.text("Someone else is picking it. Any warehouse worker can take it over to work on it for an hour; the picker stays the same.")
        )
    }

    @MainActor
    func confirmText(for key: GoodsOutActionKey) -> GoodsOutConfirmText? {
        switch key {
        case .takeOver:
            let handler = handlerForTakeOver
            let subtitle: String
            let hint: String
            switch (handler, isPackingStage) {
            case (let name?, true):
                subtitle = L10n.format("Packed by %@", name)
                hint = L10n.format("Any warehouse worker can take over. %@ stays the packer. You can work on this delivery note for the next hour, and every action you take extends that hour.", name)
            case (let name?, false):
                subtitle = L10n.format("Picked by %@", name)
                hint = L10n.format("Any warehouse worker can take over. %@ stays the picker. You can work on this delivery note for the next hour, and every action you take extends that hour.", name)
            case (nil, true):
                subtitle = L10n.text("No packer yet")
                hint = L10n.text("Any warehouse worker can take over. The packer doesn’t change. You can work on this delivery note for the next hour, and every action you take extends that hour.")
            case (nil, false):
                subtitle = L10n.text("No picker yet")
                hint = L10n.text("Any warehouse worker can take over. The picker doesn’t change. You can work on this delivery note for the next hour, and every action you take extends that hour.")
            }
            return GoodsOutConfirmText(title: L10n.format("Take over %@?", reference), subtitle: subtitle, hint: hint)
        case .setAsPacked:
            return GoodsOutConfirmText(
                title: L10n.format("Set %@ as packed?", reference),
                subtitle: nil,
                hint: state != .packing && remote?.isDropshipping != false
                    ? L10n.text("Dropshipping notes skip the Picked and Packing steps.")
                    : L10n.text("Lines not packed yet are packed in full. Every parcel needs its length, width and height first.")
            )
        case .autoFinishWaiting:
            return GoodsOutConfirmText(
                title: L10n.text("Finish waiting?"),
                subtitle: L10n.format("Delivery note %@", reference),
                hint: L10n.text("aiku checks that every line is picked or not picked. If so, the delivery note is set as picked; otherwise nothing changes.")
            )
        case .putBackIncompleteSets:
            return GoodsOutConfirmText(
                title: L10n.text("Put the set parts back?"),
                subtitle: L10n.format("Delivery note %@", reference),
                hint: L10n.text("Each part goes back on its shelf and is set as not picked, cancelled by the warehouse, because another part of the set wasn’t found.")
            )
        default:
            return nil
        }
    }

    @MainActor
    var externalShippingTitle: String {
        guard let engine = externalEngine else { return L10n.text("Shipped by the platform") }
        return L10n.format("Shipped by %@", engine)
    }

    @MainActor
    var externalShippingDetail: String {
        guard let engine = externalEngine else {
            return L10n.text("The shipment and its label come from the platform. If it isn’t there yet, try again in a moment. Then print the label and finalise as usual.")
        }
        return L10n.format("The shipment and its label come from %@. If it isn’t there yet, try again in a moment. Then print the label and finalise as usual.", engine)
    }

    func pickingScanRoute(canScanToPick allowed: Bool) -> GoodsOutPickingScanRoute {
        guard allowed, isRemote, canScanToPick else { return .ignored }
        return .scanToPick
    }
}

enum GoodsOutNoteWarning: Equatable, Sendable {
    case text(String)
    case inPickingSession(picker: String?)

    @MainActor
    var message: String {
        switch self {
        case .text(let text): text
        case .inPickingSession(let picker?): L10n.format("%@ is picking this delivery note in a picking session.", picker)
        case .inPickingSession(nil): L10n.text("This delivery note is in a picking session and is picked there.")
        }
    }
}

extension GoodsOutDeliveryNote {
    func warning(forUserID userID: Int?) -> GoodsOutNoteWarning? {
        guard let remote, let text = remote.warning else { return nil }
        let waitsForChannelLabel = state == .packed && isShippingByExternal && shipments.isEmpty
        if waitsForChannelLabel || !remote.inPickingSession { return .text(text) }
        let isPickingStage = state.isToDoStage || state == .picking || state == .waiting
        guard isPickingStage, pickerID == nil || pickerID != userID else { return nil }
        return .inPickingSession(picker: picker)
    }
}
