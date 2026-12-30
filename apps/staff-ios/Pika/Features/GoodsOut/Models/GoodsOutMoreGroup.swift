import Foundation

struct GoodsOutMoreGroup: Identifiable, Hashable, Sendable {
    let title: String
    let actions: [GoodsOutAvailableAction]
    var isBeforeTalk = true

    var id: String { title }

    static let pickerKeys: [GoodsOutActionKey] = [.assignPicker, .removePicker, .changePicker]
    static let packerKeys: [GoodsOutActionKey] = [.changePacker]
    static let equipmentKeys: [GoodsOutActionKey] = [.changeTrolley, .changePickedBay]
    static let undoKeys: [GoodsOutActionKey] = [.undoSetAsPicked, .undoPacking, .unpack]
    static let supervisorKeys: [GoodsOutActionKey] = [.cancel]

    static func groups(for note: GoodsOutDeliveryNote) -> [GoodsOutMoreGroup] {
        let actions = note.remote?.actions ?? []
        func pick(_ keys: [GoodsOutActionKey]) -> [GoodsOutAvailableAction] {
            let wanted = Set(keys.map(\.rawValue))
            return actions.filter { wanted.contains($0.key) }
        }
        return [
            GoodsOutMoreGroup(title: "Picker", actions: pick(pickerKeys)),
            GoodsOutMoreGroup(title: "Packer", actions: pick(packerKeys)),
            GoodsOutMoreGroup(title: "Trolley and bay", actions: pick(equipmentKeys)),
            GoodsOutMoreGroup(title: "Undo", actions: pick(undoKeys)),
            GoodsOutMoreGroup(title: "Supervisor", actions: pick(supervisorKeys), isBeforeTalk: false)
        ].filter { !$0.actions.isEmpty }
    }

    static func caption(_ key: GoodsOutActionKey) -> String {
        switch key {
        case .removePicker: "Back to To do"
        case .changePacker: "Give the packing to someone else"
        case .changeTrolley: "Move the goods to another trolley"
        case .changePickedBay: "Leave the picked goods in another bay"
        case .undoSetAsPicked: "Go back to picking"
        case .undoPacking: "Go back to picked"
        case .unpack: "Go back to packing"
        case .cancel: "Dispatching supervisor, org admin, or order/CRM edit rights"
        default: "Give it to someone else"
        }
    }

    static func icon(_ key: GoodsOutActionKey) -> AppIcon {
        switch key {
        case .changeTrolley: .trolley
        case .changePickedBay: .warehouse
        case .removePicker: .personRemove
        case .undoSetAsPicked, .undoPacking, .unpack: .undo
        case .cancel: .close
        default: .person
        }
    }

    static func tone(for key: GoodsOutActionKey?) -> Tone {
        switch key {
        case .removePicker?, .undoSetAsPicked?, .undoPacking?, .unpack?: .warn
        case .cancel?: .danger
        default: .info
        }
    }
}
