import SwiftUI

struct GoodsOutPackingBenchSheet: View {
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    let note: GoodsOutDeliveryNote
    let close: () -> Void
    private let store = GoodsOutStore.shared
    @State private var chosenID: Int?
    @State private var problem: String?

    var body: some View {
        SheetScaffold(title: "Which bench are you packing on?", subtitle: L10n.format("Delivery note %@", note.reference)) {
            ForEach(note.remote?.packingBenches ?? []) { bench in
                RadioCard(bench.code, isSelected: chosenID == bench.id) {
                    choose(bench)
                }
                .disabled(store.isWorking(on: note.reference))
                .accessibilityIdentifier("goodsOut.packingBench.\(bench.id)")
            }
            if let problem {
                InlineAlert(tone: .danger, title: problem)
            }
        } footer: {
            AikuButton("Cancel", kind: .tertiary, action: close)
        }
    }

    private func choose(_ bench: GoodsOutPackingBench) {
        guard chosenID == nil else { return }
        guard OfflineWork.shared.isOnline else {
            close()
            router.open(GoodsOutRoute.onlineOnly(reference: note.reference))
            return
        }
        let reference = note.reference
        chosenID = bench.id
        problem = nil
        Task {
            let result = await store.write(.startPacking(packingBenchID: bench.id), on: reference)
            if GoodsOutWriteFeedback.show(result, fallback: L10n.format("Packing started for %@", reference), toasts: toasts, showsFailure: false) {
                close()
                return
            }
            problem = result.fieldErrors["packing_bench_id"] ?? result.failureMessage
            chosenID = nil
            if !result.fieldErrors.isEmpty {
                await store.loadNote(reference: reference)
            }
        }
    }
}
