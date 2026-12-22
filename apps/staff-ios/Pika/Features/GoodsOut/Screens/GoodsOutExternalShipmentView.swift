import SwiftUI

struct GoodsOutExternalShipmentView: View {
    let reference: String
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    @State private var problem: String?
    private let store = GoodsOutStore.shared

    var body: some View {
        Group {
            if !store.isRemote {
                GoodsOutNoWarehouseScreen(title: reference)
            } else if let note = store.note(reference), note.isDetailed {
                AppScreen(title: note.reference, kicker: kicker(note)) {
                    content(note)
                } footer: {
                    footer(note)
                }
                .onChange(of: note.shipments.isEmpty) { _, isEmpty in
                    if !isEmpty {
                        router.back()
                    }
                }
            } else if let error = store.noteError(reference: reference) {
                AppScreen(title: reference, kicker: "Delivery note") {
                    GoodsOutLoadProblem(title: L10n.format("Couldn’t load %@", reference), problem: error) {
                        Task { await store.loadNote(reference: reference) }
                    }
                }
            } else {
                AppScreen(title: reference, kicker: "Delivery note") {
                    GoodsOutSkeletonCard(rows: 2)
                }
            }
        }
        .screenRefreshable {
            guard store.isRemote else { return }
            await store.loadNote(reference: reference)
        }
        .reloadOnReturnToApp {
            guard store.isRemote else { return }
            await store.loadNote(reference: reference)
        }
    }

    private func kicker(_ note: GoodsOutDeliveryNote) -> String {
        var parts = [L10n.text("Delivery note"), note.channel.title]
        if let engine = note.externalEngine {
            parts.append(engine)
        }
        return parts.joined(separator: " · ")
    }

    @ViewBuilder
    private func content(_ note: GoodsOutDeliveryNote) -> some View {
        GoodsOutStateStepper(state: note.state)
        GoodsOutSummaryCard(title: note.externalShippingTitle, detail: note.externalShippingDetail, icon: .deliveryNote)
        if let problem {
            InlineAlert(tone: .danger, title: problem)
        }
        if !note.parcels.isEmpty {
            GoodsOutSectionTitle(title: L10n.format("Parcels (%lld)", note.parcels.count))
            GoodsOutParcelsCard(parcels: note.parcels)
        }
    }

    @ViewBuilder
    private func footer(_ note: GoodsOutDeliveryNote) -> some View {
        if let action = note.action(.getExternalShipment) {
            if let reason = action.disabledReason {
                GoodsOutFooterStatus(title: action.label, detail: reason)
            } else {
                AikuButton(action.label, look: GoodsOutActionKey.getExternalShipment.look, isLoading: store.isWorking(on: note.reference)) {
                    getShipment(note)
                }
                .accessibilityIdentifier("goodsOut.getExternalShipment")
            }
        } else {
            GoodsOutFooterStatus(title: note.externalShippingTitle, detail: note.externalShippingDetail)
        }
    }

    private func getShipment(_ note: GoodsOutDeliveryNote) {
        guard OfflineWork.shared.isOnline else {
            router.open(GoodsOutRoute.onlineOnly(reference: note.reference))
            return
        }
        problem = nil
        Task {
            let result = await store.write(.externalShipment, on: note.reference)
            if !GoodsOutWriteFeedback.show(result, fallback: "Shipment added", toasts: toasts, showsFailure: false) {
                problem = result.failureMessage
            }
        }
    }
}
