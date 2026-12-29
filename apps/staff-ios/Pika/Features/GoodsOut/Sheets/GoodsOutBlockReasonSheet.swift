import SwiftUI

struct GoodsOutBlockReasonSheet: View {
    @Environment(ToastCenter.self) private var toasts
    let note: GoodsOutDeliveryNote
    let line: GoodsOutLine
    let present: (GoodsOutNoteSheet) -> Void
    let close: () -> Void
    private let store = GoodsOutStore.shared
    @State private var reason: GoodsOutWaitingReason
    @State private var text = ""
    @State private var quantity: Int

    init(note: GoodsOutDeliveryNote, line: GoodsOutLine, initialReason: GoodsOutWaitingReason, present: @escaping (GoodsOutNoteSheet) -> Void, close: @escaping () -> Void) {
        self.note = note
        self.line = line
        self.present = present
        self.close = close
        _reason = State(initialValue: initialReason)
        _text = State(initialValue: line.waitingNote ?? "")
        _quantity = State(initialValue: max(1, line.remaining))
    }

    private var choosesQuantity: Bool { note.isRemote && !line.showsFractions && line.remaining > 1 }

    var body: some View {
        SheetScaffold(title: L10n.format("Set %@ as waiting", line.sko), subtitle: line.notFoundText(on: note.reference)) {
            ForEach(GoodsOutWaitingReason.allCases, id: \.self) { option in
                RadioCard(option.title, subtitle: option.detail, isSelected: reason == option) {
                    reason = option
                }
            }
            if choosesQuantity {
                FieldLabel("How many are waiting")
                QuantityStepper(value: $quantity, range: 1...max(1, line.remaining))
            }
            AikuTextArea("Note", text: $text, placeholder: L10n.text("Location empty, check overstock"))
            HelperText("When picking finishes with waiting lines, the delivery note moves to Waiting.")
        } footer: {
            AikuButton("Set as waiting", icon: .pause, isLoading: store.isWorking(on: note.reference)) {
                if note.isRemote {
                    let chosen = choosesQuantity ? Double(min(quantity, line.remaining)) : nil
                    guard let action = line.waitingAction(kind: reason == .warehouse ? .warehouse : .crm, note: text, quantity: chosen) else { return }
                    GoodsOutRun.action(action, on: note.reference, fallback: waitingMessage, toasts: toasts) { close() }
                    return
                }
                let previous = store.setWaiting(note.reference, line: line.id, reason: reason, note: text)
                close()
                GoodsOutFeedback.done(waitingMessage, tone: .warn, previous: previous, toasts: toasts)
            }
            .accessibilityIdentifier("goodsOut.setWaiting")
            AikuButton("Cancel", kind: .tertiary) {
                present(.itemActions(line: line.id))
            }
        }
    }

    private var waitingMessage: String {
        switch reason {
        case .warehouse: L10n.format("%@ set as waiting · warehouse", line.sko)
        case .customerService: L10n.format("%@ set as waiting · cs", line.sko)
        }
    }
}
