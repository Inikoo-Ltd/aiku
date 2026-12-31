import Foundation

extension GoodsOutLine {
    @MainActor
    func detailText(showsLocationStock: Bool = false) -> String {
        var parts = [pickLocation, name]
        if pickedFrom != nil {
            parts.append(L10n.text("from another location"))
        }
        if showsLocationStock, !isHandled, let stockLabel = stockLocations.first?.stockLabel, !stockLabel.isEmpty {
            parts.append(L10n.format("%@ in location", stockLabel))
        } else if showsLocationStock, !isHandled, let stock = locationStock {
            parts.append(L10n.format("%lld in location", stock))
        }
        return parts.joined(separator: " · ")
    }
}

extension GoodsOutLinePicking {
    var quantityText: String {
        FractionGlyphs.apply(quantityLabel).flatMap(GoodsOutMapper.nonEmpty) ?? GoodsOutLine.decimal(quantity)
    }

    var detail: String? {
        isNotPicked ? reasonLabel.flatMap(GoodsOutMapper.nonEmpty) : nil
    }

    @MainActor
    var text: String {
        if isNotPicked { return L10n.format("%@ not picked", quantityText) }
        if let location = locationCode.flatMap(GoodsOutMapper.nonEmpty) { return L10n.format("%@ picked from %@", quantityText, location) }
        return L10n.format("%@ picked", quantityText)
    }

    @MainActor
    var summary: String {
        [text, detail].compactMap { $0 }.joined(separator: " · ")
    }
}

extension GoodsOutLine {
    @MainActor
    func pickingTexts(showsBoxes: Bool) -> [String] {
        var texts = pickings.map(\.summary)
        if showsBoxes, let boxes = boxesText {
            texts.append(boxes)
        }
        return texts
    }

    @MainActor
    var boxesText: String? {
        let boxes = (packing?.boxes ?? []).map { L10n.format("Box %lld × %@", $0.box, GoodsOutLinePacking.text($0.quantity)) }
        guard !boxes.isEmpty else { return nil }
        return L10n.format("Boxes: %@", boxes.joined(separator: ", "))
    }

    @MainActor
    var noticeTexts: [String] {
        var texts: [String] = []
        if let note = noteToPickers.flatMap(GoodsOutMapper.nonEmpty) {
            texts.append(L10n.format("Note for pickers: %@", note))
        }
        if let note = packing?.noteToPackers.flatMap(GoodsOutMapper.nonEmpty) {
            texts.append(L10n.format("Note for packers: %@", note))
        }
        if let unNumbers {
            texts.append(L10n.format("UN number: %@", unNumbers))
        }
        if let replacementReason {
            texts.append(L10n.format("Replacement: %@", replacementReason))
        }
        if isIndivisibleSet {
            texts.append(L10n.text("Indivisible set"))
        }
        return texts
    }

    @MainActor
    var waitingWarehouseText: String {
        L10n.format("Waiting · warehouse · %@", quantityWaitingWarehouseLabel ?? Self.decimal(quantityWaitingWarehouse))
    }

    @MainActor
    var remoteChip: Chip? {
        if quantityWaitingWarehouse > Self.tolerance {
            return Chip(waitingWarehouseText, .warn)
        }
        if quantityWaitingCrm > Self.tolerance {
            return Chip(L10n.format("Waiting · CS · %@", quantityWaitingCrmLabel ?? Self.decimal(quantityWaitingCrm)), .warn)
        }
        if quantityNotPicked > Self.tolerance, !hasPicked {
            if let reason = pickings.first(where: { $0.isNotPicked && GoodsOutMapper.nonEmpty($0.reasonLabel) != nil })?.reasonLabel {
                return Chip(L10n.format("Not picked · %@", reason), .danger)
            }
            return Chip(L10n.text("Not picked"), .danger)
        }
        if isComplete { return Chip(L10n.text("Picked"), .success) }
        if quantityNotPicked > Self.tolerance {
            return Chip(L10n.format("%@ not picked", quantityNotPickedLabel ?? Self.decimal(quantityNotPicked)), .danger)
        }
        return nil
    }
}
