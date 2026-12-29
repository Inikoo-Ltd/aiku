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
                GoodsInHelper("Every line was received as sent.")
                    .accessibilityIdentifier("goodsIn.close.allAsSent")
            } else {
                GoodsInHelper("These lines differ from what was sent. Check them before closing.")
                    .accessibilityIdentifier("goodsIn.close.differences")
                Card {
                    ForEach(Array(exceptions.enumerated()), id: \.offset) { index, line in
                        if index > 0 {
                            RowDivider()
                        }
                        exceptionRow(line)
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

    private func exceptionRow(_ line: MobileStockDelivery.CloseException) -> some View {
        let item = line.code.flatMap(delivery.item(skoCode:))
        return GoodsInItemRow(
            code: line.code ?? "",
            subtitle: item?.name ?? "",
            chip: line.issue.isEmpty ? nil : Chip(line.issue, line.tone),
            done: GoodsInText.number(line.received),
            required: GoodsInText.number(line.expected),
            quantityTone: line.tone,
            imageURL: item?.sko?.imageUrl,
            identifier: "goodsIn.close.exception.\(line.code ?? "")"
        )
    }
}
