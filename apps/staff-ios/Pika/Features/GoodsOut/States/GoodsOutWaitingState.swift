import SwiftUI

struct GoodsOutWaitingStateView: View {
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    let note: GoodsOutDeliveryNote
    let present: (GoodsOutNoteSheet) -> Void
    private let store = GoodsOutStore.shared

    var body: some View {
        GoodsOutStateStepper(state: note.state)
        if note.isRemote {
            GoodsOutPeopleAndEquipment(note: note, present: present)
            GoodsOutNoteDetails(note: note, present: present)
        }
        let waiting = note.waitingLines
        if !waiting.isEmpty {
            GoodsOutSectionTitle(title: "Waiting lines")
            GoodsOutLinesCard(lines: waiting, detail: { line in
                let progress = line.progressText
                guard let waitingNote = line.waitingNote, !waitingNote.isEmpty else { return progress }
                return "\(progress) · “\(waitingNote)”"
            }, onTap: { line in
                present(.undoWaiting(line: line.id))
            }, canTap: { $0.canUndoWaiting })
        }
        let others = note.linesByLocation.filter { !$0.isWaiting }
        if !others.isEmpty {
            GoodsOutSectionTitle(title: "Picked")
            GoodsOutLinesCard(lines: others, detail: { $0.name }, onTap: { line in
                present(.undoWaiting(line: line.id))
            }, canTap: { $0.canUndoWaiting })
        }
        if !note.isRemote {
        Card {
            ListRow("Ask CRM", subtitle: askCRMSubtitle, icon: .chat) {
                GoodsOutMoreActions.perform(.askCRM, note: note, router: router, toasts: toasts)
            }
            RowDivider()
            ListRow("Auto finish waiting", subtitle: "Check if all items are picked and finish waiting", icon: .check) {
                if let previous = store.autoFinishWaiting(note.reference) {
                    GoodsOutFeedback.done(L10n.format("Nothing is waiting any more · %@ set as picked", note.reference), previous: previous, toasts: toasts)
                } else {
                    let count = note.waitingLines.count
                    toasts.show(L10n.format("%lld lines are still waiting", count), tone: .warn)
                }
            }
        }
        }
        HelperText("Only dispatching supervisors and org admins can send it back to picking. Resume picking (“nothing is waiting on this delivery note any more, carry on picking it”) appears once nothing is waiting.")
    }

    private var askCRMSubtitle: String {
        if let line = note.waitingLines.first(where: { if case .waiting(.customerService) = $0.status { return true } else { return false } }) {
            return L10n.format("Messages about %@", line.sko)
        }
        return "Chat with customer services about this note"
    }
}
