import SwiftUI

struct GoodsOutUndoPickingSheet: View {
    @Environment(ToastCenter.self) private var toasts
    let note: GoodsOutDeliveryNote
    let line: GoodsOutLine
    let picking: GoodsOutLinePicking
    let present: (GoodsOutNoteSheet) -> Void
    let close: () -> Void
    private let store = GoodsOutStore.shared

    var body: some View {
        SheetScaffold(title: "Undo this pick?", subtitle: [line.sko, picking.text].filter { !$0.isEmpty }.joined(separator: " · ")) {
            HelperText(picking.isNotPicked
                ? "The quantity goes back to be picked."
                : "The quantity goes back to be picked, and its stock goes back to the location.")
        } footer: {
            AikuButton("Undo", look: GoodsOutActionKey.stepBack, isLoading: store.isWorking(on: note.reference)) {
                guard let lineID = line.apiID else { return }
                GoodsOutRun.action(.undoPicking(line: lineID, pickingID: picking.id), on: note.reference, fallback: L10n.format("%@ is back to pick", line.sko), toasts: toasts) {
                    close()
                }
            }
            .accessibilityIdentifier("goodsOut.confirmUndoPicking")
            AikuButton("Back", kind: .tertiary) {
                present(.itemActions(line: line.id))
            }
        }
    }
}
