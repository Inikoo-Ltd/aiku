import Foundation

@MainActor
struct PikaPushOpener {
    let router: AppRouter
    let toasts: ToastCenter
    let session: Session
    let warehouseStore: WarehouseStore
    let apiClient: APIClient
    let push: PikaPushCenter

    func open(_ message: PikaPushMessage) {
        switch message.destination(currentWarehouseID: warehouseStore.selectedID, warehouses: warehouseStore.warehouses) {
        case .record(let target, let warehouse):
            if let warehouse {
                warehouseStore.select(warehouse.id)
                session.apply(warehouse: warehouse.name, code: warehouse.code, organisation: warehouse.organisation.name)
                toasts.show(InboxFormat.switchedText(warehouse), tone: .info)
            }
            router.openInboxRecord(target)
        case .inbox:
            router.select(.inbox)
        }
        guard let notificationID = message.notificationID else { return }
        Task { await markRead(notificationID) }
    }

    private func markRead(_ notificationID: String) async {
        let inbox = ShellInboxStore.shared
        if inbox.notifications.contains(where: { $0.id == notificationID }) {
            guard await inbox.markRead(notificationID) else { return }
        } else {
            guard await push.markRead(notificationID) else { return }
        }
        await WorkBadgesStore.shared.refresh(warehouseID: warehouseStore.selectedID, apiClient: apiClient)
        if warehouseStore.selectedID == nil {
            await inbox.refreshUnread()
        }
    }
}
