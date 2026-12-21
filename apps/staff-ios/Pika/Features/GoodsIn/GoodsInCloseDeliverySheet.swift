import SwiftUI

struct GoodsInCloseDeliverySheet: View {
    let delivery: MobileStockDelivery
    let action: MobileGoodsInAction
    let isWorking: Bool
    let problem: String?
    let onClose: (_ acknowledgeExceptions: Bool) -> Void
    @State private var hasCheckedLines = false

    private var title: String { action.label.isEmpty ? "Close delivery note" : action.label }
    private var exceptions: [MobileStockDelivery.CloseException] { delivery.closeExceptions }

    var body: some View {
        SheetScaffold(title: title, subtitle: delivery.reference) {
            if exceptions.isEmpty {
                InlineAlert(tone: .success, title: "Every line was received as sent.")
                    .accessibilityIdentifier("goodsIn.close.allAsSent")
            } else {
                GoodsInHelper("These lines differ from what was sent. Check them before closing.")
                Card {
                    ForEach(Array(exceptions.enumerated()), id: \.offset) { index, line in
                        if index > 0 {
                            RowDivider()
                        }
                        ListRow(line.code ?? "", subtitle: Self.quantities(line), chips: line.issue.isEmpty ? [] : [Chip(line.issue, line.isOver ? .orange : .danger)])
                    }
                }
                .accessibilityIdentifier("goodsIn.close.exceptions")
                CheckboxRow("I have checked these lines", isOn: $hasCheckedLines)
                    .accessibilityIdentifier("goodsIn.close.checked")
            }
            GoodsInHelper("Closing books the delivery in and starts its costing.")
        } footer: {
            GoodsInSheetProblem(problem: problem)
            AikuButton(title, look: GoodsInActionKey.look(for: GoodsInActionKey.close), isLoading: isWorking) {
                onClose(!exceptions.isEmpty && hasCheckedLines)
            }
            .disabled(!exceptions.isEmpty && !hasCheckedLines)
            .accessibilityIdentifier("goodsIn.close.confirm")
        }
    }

    @MainActor
    static func quantities(_ line: MobileStockDelivery.CloseException) -> String {
        [
            L10n.format("Expected %@", GoodsInText.number(line.expected)),
            L10n.format("Received %@", GoodsInText.number(line.received)),
        ].joined(separator: " · ")
    }
}
