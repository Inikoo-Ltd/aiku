import SwiftUI

struct InventoryStockHistoryScreen: View {
    var target: InventorySkoFeed.Target?
    var skoReference: String?
    @State private var warehouseStore = WarehouseStore.shared

    var body: some View {
        if let warehouse = warehouseStore.selected, let target, let skoReference {
            InventoryLiveStockHistory(
                feed: InventoryMovementsFeed(warehouseID: warehouse.id, target: target, skoCode: skoReference),
                skoReference: skoReference
            )
        } else {
            AppScreen(title: "Stock history", kicker: skoReference.map { L10n.format("SKO · %@", $0) }) {
                InventoryNoWarehouseState()
            }
        }
    }
}

private struct InventoryLiveStockHistory: View {
    @State var feed: InventoryMovementsFeed
    let skoReference: String
    @State private var filter: InventoryHistoryFilter = .all

    var body: some View {
        AppScreen(title: "Stock history", kicker: L10n.format("SKO · %@", skoReference)) {
            InventoryScopeChips(
                options: InventoryHistoryFilter.allCases,
                selection: filter,
                title: \.title,
                count: { _ in nil },
                onSelect: { filter = $0 }
            )
            if let message = feed.loadError {
                InventoryLoadAlert(title: "Couldn’t load the stock movements", problem: message) {
                    Task { await feed.reload(filter) }
                }
            }
            if feed.isNotFound {
                EmptyState(icon: .sko, title: "SKO not found", message: L10n.format("%@ is not an SKO of this warehouse.", skoReference))
            } else if feed.loadedFilter != filter || (feed.isLoading && feed.items.isEmpty) {
                if feed.loadError == nil {
                    InventorySkeletonCard()
                }
            } else if feed.items.isEmpty {
                EmptyState(icon: .history, title: "No stock movements", message: filter == .all ? nil : L10n.format("Nothing in “%@” yet.", L10n.text(filter.title)))
            } else {
                CardList(feed.items) { movement in
                    InventoryMovementRow(movement: movement)
                }
                if feed.hasMorePages {
                    LocationsLoadMoreRow(isLoading: feed.isLoadingMore, page: feed.currentPage) {
                        await feed.loadNextPage()
                    }
                }
            }
            HelperText("Newest first. A transfer shows as two movements: out of one location and into the other.")
        }
        .screenRefreshable {
            await feed.reload(filter)
        }
        .task(id: filter) {
            await feed.reload(filter)
        }
        .reloadOnReturnToApp {
            await feed.reload(filter)
        }
    }
}
