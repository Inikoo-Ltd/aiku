import Foundation

@MainActor
struct PikaAppLinkOpener {
    let router: AppRouter
    let toasts: ToastCenter
    let session: Session
    let warehouseStore: WarehouseStore

    func open(_ link: AppLink) {
        guard case .record(let target) = link else { return }
        if let warehouseID = target.warehouseID, warehouseID != warehouseStore.selectedID,
           let warehouse = warehouseStore.warehouses.first(where: { $0.id == warehouseID }) {
            warehouseStore.select(warehouse.id)
            session.apply(warehouse: warehouse.name, code: warehouse.code, organisation: warehouse.organisation.name)
            toasts.show(InboxFormat.switchedText(warehouse), tone: .info)
        }
        router.openInboxRecord(target)
    }
}
