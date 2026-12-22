import SwiftUI

struct GoodsOutConfirmActionSheet: View {
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    let note: GoodsOutDeliveryNote
    let key: GoodsOutActionKey
    let close: () -> Void
    var onDone: @MainActor () -> Void = {}
    private let store = GoodsOutStore.shared

    var body: some View {
        if let text = note.confirmText(for: key), let action = note.action(key) {
            SheetScaffold(title: text.title, subtitle: text.subtitle) {
                if key == .putBackIncompleteSets, let set = note.incompleteSet {
                    Card {
                        ForEach(Array(set.parts.enumerated()), id: \.element.id) { index, part in
                            if index > 0 {
                                RowDivider()
                            }
                            GoodsOutSetPartRow(part: part, detail: set.detail(for: part))
                        }
                    }
                }
                HelperText(text.hint)
                if let reason = action.disabledReason {
                    InlineAlert(tone: .warn, title: action.label, message: reason)
                }
            } footer: {
                AikuButton(action.label, look: key.look.forConfirm, isLoading: store.isWorking(on: note.reference)) {
                    guard OfflineWork.shared.isOnline else {
                        close()
                        router.open(GoodsOutRoute.onlineOnly(reference: note.reference))
                        return
                    }
                    GoodsOutFooterRun.run(key, on: note.reference, router: router, toasts: toasts) {
                        close()
                        onDone()
                    }
                }
                .disabled(action.disabledReason != nil)
                .accessibilityIdentifier("goodsOut.confirm.\(key.rawValue)")
                AikuButton("Cancel", kind: .tertiary, action: close)
            }
        } else {
            SheetScaffold(title: note.reference) {
                EmptyView()
            } footer: {
                AikuButton("Close", kind: .tertiary, action: close)
            }
        }
    }
}
