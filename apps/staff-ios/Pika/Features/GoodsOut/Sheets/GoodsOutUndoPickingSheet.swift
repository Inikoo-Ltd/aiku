import SwiftUI

struct GoodsOutUndoWaitingSheet: View {
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    let note: GoodsOutDeliveryNote
    let line: GoodsOutLine
    let present: (GoodsOutNoteSheet) -> Void
    let close: () -> Void
    private let store = GoodsOutStore.shared

    var body: some View {
        SheetScaffold(
            title: "Are you sure want to undo quantity waiting for warehouse?",
            subtitle: [line.sko, line.waitingWarehouseText].joined(separator: " · ")
        ) {
            HelperText("Other people may on the progress to picking this item, you need to tell the others about this action")
        } footer: {
            AikuButton("Yes, undo waiting", look: GoodsOutActionKey.stepBack, isLoading: store.isWorking(on: note.reference)) {
                undo()
            }
            .accessibilityIdentifier("goodsOut.confirmUndoWaiting")
            AikuButton("Back", kind: .tertiary) {
                if note.canWorkLines {
                    present(.itemActions(line: line.id))
                } else {
                    close()
                }
            }
        }
    }

    private func undo() {
        guard let lineID = line.apiID else { return }
        guard OfflineWork.shared.isOnline else {
            close()
            router.open(GoodsOutRoute.onlineOnly(reference: note.reference))
            return
        }
        GoodsOutRun.action(.undoWaiting(line: lineID), on: note.reference, fallback: L10n.format("%@ is back to pick", line.sko), toasts: toasts) {
            close()
        }
    }
}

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
