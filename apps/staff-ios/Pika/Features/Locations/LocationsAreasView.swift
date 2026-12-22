import SwiftUI

struct LocationsAreasView: View {
    @Environment(AppRouter.self) private var router
    @Environment(Session.self) private var session
    @State private var store = LocationsStore.shared
    @Environment(\.apiClient) private var apiClient
    @Environment(ToastCenter.self) private var toasts
    @State private var isScanning = false

    var body: some View {
        @Bindable var store = store
        let areas = store.warehouse.areas(matching: store.areaQuery)
        AppScreen(title: "Areas", kicker: L10n.format("Locations · %@", session.warehouseLabel)) {
            ModuleTabs(.locations, current: .areas)
        } content: {
            LocationsLoadErrorBanner(store: store)
            SearchField(text: $store.areaQuery, placeholder: "Code or name", onScan: { isScanning = true })
            if let code = store.lookingUpCode {
                InlineAlert(tone: .info, title: L10n.format("Looking up %@…", code))
            }
            if areas.isEmpty {
                EmptyState(icon: .search, title: "No areas found", message: "Try another code or name.")
            } else {
                CardList(areas) { area in
                    ListRow(area.title, subtitle: area.subtitle, icon: .warehouse) {
                        router.open(LocationsRoute.area(code: area.code))
                    }
                    .accessibilityIdentifier("locations.area.\(area.code)")
                }
            }
        }
        .loadsRemoteLocations(into: store)
        .screenRefreshable { await store.refreshWarehouse(apiClient: apiClient) }
        .reloadOnReturnToApp { await store.refreshWarehouse(apiClient: apiClient) }
        .hardwareScanner(isEnabled: !isScanning) { code in
            lookUp(code)
        }
        .fullScreenCover(isPresented: $isScanning) {
            StockScanCover(
                kicker: L10n.format("Locations · %@", session.warehouseLabel),
                title: "Scan location",
                hint: "Point at the location label",
                onClose: { isScanning = false }
            ) { code in
                isScanning = false
                lookUp(code)
            }
        }
    }

    private func lookUp(_ code: String) {
        Task {
            LocationsScanResult.show(await store.lookUpScan(code, apiClient: apiClient), router: router, toasts: toasts)
        }
    }
}
