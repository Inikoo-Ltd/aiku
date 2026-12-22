import SwiftUI

struct GoodsOutAskCRMView: View {
    let reference: String
    var deliveryNoteID: Int?
    private let store = GoodsOutStore.shared

    init(reference: String, deliveryNoteID: Int? = nil) {
        self.reference = reference
        self.deliveryNoteID = deliveryNoteID
    }

    var body: some View {
        if let deliveryNoteID {
            AskCrmSendView(kind: .deliveryNote, contextID: deliveryNoteID, reference: reference)
        } else if store.isRemote {
            AppScreen(title: "Ask CRM", kicker: L10n.format("Delivery note %@", reference)) {
                EmptyState(icon: .deliveryNote, title: "Delivery note not found", message: "It may have been removed.")
            }
        } else {
            GoodsOutNoWarehouseScreen(title: "Ask CRM")
        }
    }
}
