import SwiftUI

struct GoodsOutNoteOverview: View {
    let note: GoodsOutDeliveryNote
    var onQuickAction: ((GoodsOutQuickAction) -> Void)?
    var onEditAddress: (() -> Void)?
    var onEditNote: ((GoodsOutNoteField) -> Void)?
    var editAddressTitle: String?

    var body: some View {
        GoodsOutChannelChips(channel: note.channel, platform: note.platform)
        if let onQuickAction {
            GoodsOutQuickActions(onSelect: onQuickAction)
        }
        GoodsOutNotesSection(note: note, onEdit: onEditNote)
        GoodsOutTimeline(note: note)
        GoodsOutOrderCards(note: note, onEditAddress: onEditAddress, editAddressTitle: editAddressTitle)
    }
}

struct GoodsOutNoteDetails: View {
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    let note: GoodsOutDeliveryNote
    let present: (GoodsOutNoteSheet) -> Void

    private var isBeforeDispatch: Bool { note.state != .dispatched && note.state != .cancelled }

    private var editAddress: GoodsOutAvailableAction? {
        guard note.isRemote else { return nil }
        guard let action = note.action(.editDeliveryAddress), action.disabledReason == nil else { return nil }
        return action
    }

    var body: some View {
        GoodsOutNoteOverview(
            note: note,
            onQuickAction: quickAction,
            onEditAddress: onEditAddress,
            onEditNote: { present(.editNote($0)) },
            editAddressTitle: editAddress.map { $0.label.isEmpty ? L10n.text("Edit address") : $0.label }
        )
    }

    private var quickAction: ((GoodsOutQuickAction) -> Void)? {
        guard isBeforeDispatch else { return nil }
        return { action in
            GoodsOutMoreActions.perform(.quick(action), note: note, router: router, toasts: toasts, present: present)
        }
    }

    private var onEditAddress: (() -> Void)? {
        if note.isRemote {
            guard editAddress != nil else { return nil }
            return { present(.editAddress) }
        }
        return { GoodsOutMoreActions.perform(.editAddress, note: note, router: router, toasts: toasts, present: present) }
    }
}
