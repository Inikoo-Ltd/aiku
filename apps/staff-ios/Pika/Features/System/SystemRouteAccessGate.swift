import SwiftUI

struct SystemRouteAccessGate<Content: View>: View {
    let requirement: RouteRequirement
    @ViewBuilder let content: Content
    @Environment(Session.self) private var session
    private let warehouseStore = WarehouseStore.shared

    var body: some View {
        if requirement.isMet(abilities: warehouseStore.selected?.can, modules: session.visibleModules) {
            content
        } else {
            SystemNoAccessView(
                module: requirement.module,
                warehouse: warehouseStore.selected?.name ?? "",
                permission: requirement.missingPermission
            )
        }
    }
}
