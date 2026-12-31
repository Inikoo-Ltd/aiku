import SwiftUI

struct GoodsOutPeopleRow: Identifiable, Hashable, Sendable {
    enum Kind: String, Hashable, Sendable {
        case picker
        case packer
        case trolley
        case pickedBay
        case packingBench
    }

    let kind: Kind
    let title: String
    let subtitle: String
    var chip: String?
    var change: GoodsOutAvailableAction?
    var unlock: GoodsOutAvailableAction?

    var id: String { kind.rawValue }
}

extension GoodsOutDeliveryNote {
    private func enabledAction(_ key: GoodsOutActionKey) -> GoodsOutAvailableAction? {
        guard let action = action(key), action.disabledReason == nil else { return nil }
        return action
    }

    @MainActor
    func peopleRows(currentUserID: Int?) -> [GoodsOutPeopleRow] {
        guard isRemote else { return [] }
        let isPickingStage = state == .picking || state == .waiting
        let pickerName = picker.map { pickerID != nil && pickerID == currentUserID ? L10n.format("%@ (you)", $0) : $0 }
        let packerName = packer.map { packingDetails?.packerID != nil && packingDetails?.packerID == currentUserID ? L10n.format("%@ (you)", $0) : $0 }
        let pickerAction = enabledAction(.assignPicker) ?? enabledAction(.changePicker) ?? enabledAction(.removePicker)
        let packerAction = enabledAction(.changePacker)
        let takeOver = enabledAction(.takeOver)
        let unlocked = remote?.isTakenOver == true ? L10n.text("Unlocked for you") : nil
        let trolleyAction = enabledAction(.changeTrolley)
        let bayAction = enabledAction(.changePickedBay)
        var rows: [GoodsOutPeopleRow] = []
        if pickerName != nil || isPickingStage || pickerAction != nil {
            rows.append(GoodsOutPeopleRow(
                kind: .picker,
                title: pickerName ?? L10n.text("No picker yet"),
                subtitle: L10n.text("Picker"),
                chip: isPackingStage ? nil : unlocked,
                change: pickerAction,
                unlock: isPackingStage ? nil : takeOver
            ))
        }
        if packerName != nil || packerAction != nil || state == .picked || isPackingStage {
            rows.append(GoodsOutPeopleRow(
                kind: .packer,
                title: packerName ?? pickerName.map { L10n.format("Same as picker · %@", $0) } ?? L10n.text("No packer yet"),
                subtitle: L10n.text("Packer"),
                chip: isPackingStage ? unlocked : nil,
                change: packerAction,
                unlock: isPackingStage ? takeOver : nil
            ))
        }
        if trolley != nil || trolleyAction != nil {
            rows.append(GoodsOutPeopleRow(kind: .trolley, title: trolley ?? L10n.text("No trolley"), subtitle: L10n.text("Picking into"), change: trolleyAction))
        }
        if pickedBay != nil || bayAction != nil {
            rows.append(GoodsOutPeopleRow(
                kind: .pickedBay,
                title: pickedBay ?? L10n.text("No bay"),
                subtitle: state == .picked ? L10n.text("Picked goods are waiting here for packing") : L10n.text("Picked bay"),
                change: bayAction
            ))
        }
        if let bench = remote?.packingBenchCode {
            rows.append(GoodsOutPeopleRow(kind: .packingBench, title: bench, subtitle: L10n.text("Packing bench")))
        }
        return rows
    }
}

struct GoodsOutPeopleAndEquipment: View {
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    let note: GoodsOutDeliveryNote
    let present: (GoodsOutNoteSheet) -> Void
    private let store = GoodsOutStore.shared

    var body: some View {
        let rows = note.peopleRows(currentUserID: store.userID)
        if !rows.isEmpty {
            Card {
                ForEach(Array(rows.enumerated()), id: \.element.id) { index, row in
                    if index > 0 {
                        RowDivider()
                    }
                    ListRow(row.title, subtitle: row.subtitle, icon: icon(row.kind), chips: row.chip.map { [Chip($0, .warn)] } ?? []) {
                        HStack(spacing: 14) {
                            if let unlock = row.unlock {
                                LinkButton("Unlock", size: 14) { run(unlock) }
                                    .frame(minHeight: 44)
                                    .accessibilityIdentifier("goodsOut.people.unlock")
                            }
                            if let change = row.change {
                                LinkButton("Change", size: 14) { run(change) }
                                    .frame(minHeight: 44)
                                    .accessibilityIdentifier("goodsOut.people.\(row.kind.rawValue)")
                            }
                        }
                    }
                }
            }
        }
    }

    private func icon(_ kind: GoodsOutPeopleRow.Kind) -> AppIcon {
        switch kind {
        case .picker, .packer: .person
        case .trolley: .trolley
        case .pickedBay: .warehouse
        case .packingBench: .camera
        }
    }

    private func run(_ action: GoodsOutAvailableAction) {
        switch note.footerStep(for: action, isOnline: OfflineWork.shared.isOnline) {
        case .needsConnection:
            router.open(GoodsOutRoute.onlineOnly(reference: note.reference))
        case .sheet(let sheet):
            present(sheet)
        case .confirm(let key):
            present(.confirm(key))
        case .run(let key):
            GoodsOutFooterRun.run(key, on: note.reference, router: router, toasts: toasts)
        case .open(let route):
            router.open(route)
        case .blocked, .unsupported:
            break
        }
    }
}
