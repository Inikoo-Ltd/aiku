import SwiftUI

struct DispatchManualPickSheet: View {
    let line: MobilePickListLine
    let onReadOnly: (Int) -> Void
    let close: () -> Void
    @State private var reference: String?
    @State private var shown: GoodsOutNoteSheet?
    private let store = GoodsOutStore.shared

    var body: some View {
        Group {
            if let reference, let note = store.note(reference), let noteLine = note.line(apiID: line.deliveryNoteItemId), note.canWorkLines {
                GoodsOutNoteSheetView(
                    sheet: shown ?? .itemActions(line: noteLine.id),
                    reference: reference,
                    present: { shown = $0 },
                    close: close
                )
            } else if let problem = store.noteError(id: line.deliveryNoteId) {
                SheetScaffold(title: L10n.format("Delivery note %@", line.deliveryNoteReference ?? "#\(line.deliveryNoteId)")) {
                    GoodsOutLoadProblem(title: L10n.format("Couldn’t load %@", line.deliveryNoteReference ?? "#\(line.deliveryNoteId)"), problem: problem) {
                        Task { await load() }
                    }
                } footer: {
                    AikuButton("Close", kind: .tertiary, action: close)
                }
            } else {
                SheetScaffold(title: L10n.format("Delivery note %@", line.deliveryNoteReference ?? "#\(line.deliveryNoteId)")) {
                    GoodsOutSkeletonCard(rows: 3)
                } footer: {
                    AikuButton("Close", kind: .tertiary, action: close)
                }
            }
        }
        .loadsGoodsOut { await load() }
    }

    private func load() async {
        guard let note = await store.loadNote(id: line.deliveryNoteId) else { return }
        reference = note.reference
        if !note.canWorkLines || note.line(apiID: line.deliveryNoteItemId) == nil {
            onReadOnly(line.deliveryNoteId)
        }
    }
}
