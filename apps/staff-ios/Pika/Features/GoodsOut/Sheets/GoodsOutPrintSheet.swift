import SwiftUI

struct GoodsOutPrintSheet: View {
    let note: GoodsOutDeliveryNote
    let close: () -> Void

    var body: some View {
        GoodsOutDocumentsSheet(note: note, close: close)
    }
}

struct GoodsOutDocumentsSheet: View {
    let note: GoodsOutDeliveryNote
    let close: () -> Void
    @State private var opener = GoodsOutDocumentOpener()

    var body: some View {
        SheetScaffold(title: "Documents", subtitle: L10n.format("Delivery note %@", note.reference)) {
            Card {
                ForEach(Array(note.documents.enumerated()), id: \.element) { index, document in
                    if index > 0 {
                        RowDivider()
                    }
                    GoodsOutDocumentRow(document: document, reference: note.reference, opener: opener)
                }
            }
            HelperText("Each PDF opens in the phone’s viewer, where you can print or share it.")
        } footer: {
            AikuButton("Close", kind: .tertiary, action: close)
        }
        .goodsOutDocumentPreview(opener)
    }
}
