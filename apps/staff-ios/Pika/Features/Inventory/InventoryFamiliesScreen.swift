import SwiftUI

struct InventoryFamiliesScreen: View {
    @Environment(AppRouter.self) private var router
    @Environment(Session.self) private var session
    @State private var state: InventoryFamilyState = .active
    @State private var search = ""
    @FocusState private var isSearchFocused: Bool
    @Environment(\.apiClient) private var apiClient
    @State private var warehouseStore = WarehouseStore.shared
    @State private var feed = InventoryFamiliesFeed.shared

    private var request: InventoryFamiliesRequest? {
        warehouseStore.selected.map { InventoryFamiliesRequest(warehouseID: $0.id, state: state, search: search.trimmingCharacters(in: .whitespacesAndNewlines)) }
    }

    var body: some View {
        AppScreen(title: "SKO families", kicker: L10n.format("Inventory · %@", session.warehouseLabel)) {
            ModuleTabs(.inventory, current: .skoFamilies)
        } content: {
            if request == nil {
                InventoryNoWarehouseState()
            } else {
                familiesContent
            }
        }
        .task(id: request) {
            guard let request else { return }
            if feed.loadedRequest != nil {
                try? await Task.sleep(for: .milliseconds(300))
                guard !Task.isCancelled else { return }
            }
            await feed.reload(request, apiClient: apiClient)
        }
        .screenRefreshable {
            guard let request else { return }
            await feed.reload(request, apiClient: apiClient)
        }
        .reloadOnReturnToApp {
            guard let request else { return }
            await feed.reload(request, apiClient: apiClient)
        }
    }

    @ViewBuilder
    private var familiesContent: some View {
        let families = feed.families
        InventoryScopeChips(
            options: InventoryFamilyState.allCases,
            selection: state,
            title: \.title,
            count: { option in
                feed.counts[option]
            },
            onSelect: { state = $0 }
        )
        InventorySearchField(text: $search, placeholder: "Code or name", isFocused: $isSearchFocused)
        if let message = feed.loadError {
            InlineAlert(title: "Couldn’t load SKO families", problem: message)
        }
        if families.isEmpty, feed.isLoading || feed.loadedRequest != request {
            ProgressView()
                .frame(maxWidth: .infinity, minHeight: 88)
                .accessibilityLabel("Loading SKO families")
        } else if families.isEmpty {
            EmptyState(
                icon: .skoFamilies,
                title: search.isEmpty ? state.emptyTitle : L10n.format("No families match “%@”", search),
                message: search.isEmpty ? nil : "Try a different code or name."
            )
        } else {
            CardList(families) { family in
                ListRow(family.title, subtitle: family.subtitle, icon: .sko, iconTone: .info) {
                    router.open(InventoryRoute.family(code: family.code))
                }
                .accessibilityIdentifier("inventory.family.\(family.code)")
            }
            if feed.hasMorePages {
                LocationsLoadMoreRow(isLoading: feed.isLoadingMore, page: feed.currentPage) {
                    await feed.loadNextPage(apiClient: apiClient)
                }
            }
        }
    }
}

struct InventoryFamilyDetailScreen: View {
    let code: String
    @State private var warehouseStore = WarehouseStore.shared
    @State private var feed = InventoryFamiliesFeed.shared
    @State private var isLooking = true
    @Environment(\.apiClient) private var apiClient

    var body: some View {
        if let warehouse = warehouseStore.selected {
            if let family = feed.family(code: code), let familyID = family.remoteID {
                InventoryRemoteFamilyDetail(family: family, feed: InventoryFamilySkosFeed(warehouseID: warehouse.id, familyID: familyID))
            } else {
                AppScreen(title: code, kicker: "Stock family") {
                    if isLooking {
                        SkeletonRow()
                    } else {
                        EmptyState(icon: .skoFamilies, title: "Family not found", message: "Open it again from SKO families.")
                    }
                }
                .task(id: code) {
                    await lookUp(warehouseID: warehouse.id)
                }
            }
        } else {
            AppScreen(title: code, kicker: "Stock family") {
                InventoryNoWarehouseState()
            }
        }
    }

    private func lookUp(warehouseID: Int) async {
        guard feed.family(code: code) == nil else { return }
        isLooking = true
        for state in InventoryFamilyState.allCases where feed.family(code: code) == nil {
            await feed.reload(InventoryFamiliesRequest(warehouseID: warehouseID, state: state, search: code), apiClient: apiClient)
        }
        isLooking = false
    }
}

private struct InventoryRemoteFamilyDetail: View {
    let family: InventoryFamily
    @State var feed: InventoryFamilySkosFeed
    @Environment(AppRouter.self) private var router
    @Environment(\.apiClient) private var apiClient

    var body: some View {
        let summary = feed.summary
        AppScreen(title: family.title, kicker: L10n.format("Stock family · %@", L10n.text(family.state.title))) {
            StatGrid(columns: 2) {
                StatTile((summary?.numberCurrentOrgStocks ?? family.skoCount).grouped, label: "SKOs")
                StatTile(summary.map { InventoryMoney.label($0.stockValue, currencyCode: $0.currencyCode) } ?? family.stockValueLabel, label: "Stock value")
            }
            if let summary {
                InventoryFamilyStatusSections(skoStatus: summary.skoStatusItems, quantityStatus: summary.quantityStatusItems)
            }
            SectionHeading("SKOs", detail: feed.total?.grouped)
            if let message = feed.loadError {
                InlineAlert(title: "Couldn’t load SKOs", problem: message)
            }
            if feed.skos.isEmpty {
                if feed.isLoading || feed.total == nil {
                    ProgressView()
                        .frame(maxWidth: .infinity, minHeight: 88)
                        .accessibilityLabel("Loading SKOs")
                } else {
                    EmptyState(icon: .sko, title: "No current SKOs in this family")
                }
            } else {
                CardList(feed.skos) { sko in
                    InventorySkoRow(
                        reference: sko.code,
                        chip: sko.stateChip,
                        subtitle: [sko.name ?? "", sko.stockValue.flatMap(\.value).map { L10n.format("stock value %@", InventoryMoney.label($0, currencyCode: summary?.currencyCode)) } ?? ""]
                            .filter { !$0.isEmpty }
                            .joined(separator: " · "),
                        quantityText: sko.quantityText
                    ) {
                        router.open(InventoryRoute.skoID(id: sko.id))
                    }
                }
                if feed.hasMorePages {
                    LocationsLoadMoreRow(isLoading: feed.isLoadingMore, page: feed.currentPage) {
                        await feed.loadNextPage(apiClient: apiClient)
                    }
                }
            }
        }
        .task {
            await feed.reload(apiClient: apiClient)
        }
        .screenRefreshable {
            await feed.reload(apiClient: apiClient)
        }
        .reloadOnReturnToApp {
            await feed.reload(apiClient: apiClient)
        }
    }
}
