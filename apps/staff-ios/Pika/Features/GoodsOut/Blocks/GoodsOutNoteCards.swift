import SwiftUI

struct GoodsOutNotesSection: View {
    let note: GoodsOutDeliveryNote
    var onEdit: ((GoodsOutNoteField) -> Void)?

    var body: some View {
        if note.isRemote {
            remoteCards
        } else {
            sampleCards
        }
    }

    @ViewBuilder
    private var sampleCards: some View {
        if note.channel.hasCustomerShippingLabel {
            NoteCard(title: "Shipping label (from customer)", icon: .note, kind: .shippingLabel, text: note.shippingLabelNote)
        }
        if let instructions = note.customerInstructions {
            NoteCard(title: "Customer instructions", icon: .lock, kind: .customer, text: instructions)
        }
        if let warehouseNote = note.warehouseNote {
            NoteCard(title: "Warehouse note (private)", icon: .note, kind: .warehouse, text: warehouseNote)
        }
    }

    @ViewBuilder
    private var remoteCards: some View {
        let canEditShipping = note.packingDetails?.canEdit(.shipping) == true
        let canEditWarehouse = note.packingDetails?.canEdit(.warehouse) == true
        if note.shippingLabelNote != nil || canEditShipping {
            card(NoteCard(title: "Shipping label (from customer)", icon: canEditShipping ? .edit : .lock, kind: .shippingLabel, text: note.shippingLabelNote), field: canEditShipping ? .shipping : nil)
        }
        if let instructions = note.customerInstructions {
            NoteCard(title: "Customer instructions", icon: .lock, kind: .customer, text: instructions)
        }
        if note.warehouseNote != nil || canEditWarehouse {
            card(NoteCard(title: "Warehouse note (private)", icon: canEditWarehouse ? .edit : .lock, kind: .warehouse, text: note.warehouseNote), field: canEditWarehouse ? .warehouse : nil)
        }
    }

    @ViewBuilder
    private func card(_ shown: NoteCard, field: GoodsOutNoteField?) -> some View {
        if let field, let onEdit {
            Button {
                onEdit(field)
            } label: {
                shown
            }
            .buttonStyle(.plain)
            .accessibilityHint(L10n.text("Write a note"))
        } else {
            shown
        }
    }
}
