import SwiftUI

struct LocationsAreaDetailView: View {
    let code: String
    @Environment(AppRouter.self) private var router
    @State private var store = LocationsStore.shared
    @Environment(\.apiClient) private var apiClient

    var body: some View {
        areaContent
            .loadsRemoteLocations(into: store)
            .task(id: "\(code)|\(store.warehouse.area(code: code)?.remoteID ?? 0)") {
                await store.loadArea(code: code, apiClient: apiClient)
            }
            .screenRefreshable { await reload() }
            .reloadOnReturnToApp { await reload() }
    }

    private func reload() async {
        await store.refreshWarehouse(apiClient: apiClient)
        await store.loadArea(code: code, apiClient: apiClient)
    }

    @ViewBuilder
    private var areaContent: some View {
        if let area = store.warehouse.area(code: code) {
            let locations = store.areaLocations(code: area.code)
            AppScreen(title: area.title, kicker: L10n.format("Warehouse area · code %@", area.code)) {
                LocationsLoadErrorBanner(store: store)
                StatGrid(columns: 3) {
                    StatTile(area.locationCount.locationsGrouped, label: "Locations")
                    StatTile(area.emptyCount.locationsGrouped, label: "Empty", tone: .warn)
                    StatTile(area.pickingOrder.map { "\($0)" } ?? "–", label: "Picking order")
                }
                SectionHeading("Locations", detail: locations == nil ? nil : store.areaTotal?.locationsGrouped)
                if let locations {
                    if locations.isEmpty {
                        EmptyState(icon: .locations, title: "No locations in this area")
                    } else {
                        LocationsLocationList(locations: locations) { location in
                            router.open(LocationsRoute.location(code: location.code))
                        }
                        if store.hasMoreAreaPages {
                            LocationsLoadMoreRow(isLoading: store.isLoadingAreaMore, page: store.areaPage) {
                                await store.loadMoreArea(apiClient: apiClient)
                            }
                        }
                    }
                } else {
                    SkeletonRow()
                    SkeletonRow()
                }
            }
        } else if store.warehouse.areas.isEmpty, store.isLoadingList, store.loadError == nil {
            AppScreen(title: code, kicker: L10n.format("Warehouse area · code %@", code)) {
                SkeletonRow()
                SkeletonRow()
            }
        } else {
            AppScreen(title: code, kicker: L10n.format("Warehouse area · code %@", code)) {
                LocationsLoadErrorBanner(store: store)
                if store.loadError == nil {
                    EmptyState(icon: .areas, title: "Area not found")
                }
            }
        }
    }
}
