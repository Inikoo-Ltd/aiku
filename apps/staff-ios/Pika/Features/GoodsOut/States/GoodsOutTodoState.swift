import SwiftUI

struct GoodsOutTodoStateView: View {
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    let note: GoodsOutDeliveryNote
    let present: (GoodsOutNoteSheet) -> Void

    var body: some View {
        GoodsOutStateStepper(state: note.state)
        GoodsOutPeopleAndEquipment(note: note, present: present)
        GoodsOutNoteDetails(note: note, present: present)
        GoodsOutSectionTitle(title: "Items by location")
        GoodsOutLinesCard(lines: note.linesInPickRoute)
    }
}
