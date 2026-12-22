import SwiftUI

struct InventorySkoListScreen: View {
    @Environment(AppRouter.self) private var router
    @Environment(Session.self) private var session
    @Environment(ToastCenter.self) private var toasts
    @State private var scope: InventorySkoScope
    @State private var search = ""
    @State private var isFiltering = false
    @State private var isScanning = false
    @State private var lookupMessage: String?
    @FocusState private var isSearchFocused: Bool
    @State private var warehouseStore = WarehouseStore.shared
    @State private var feed = InventorySkoListFeed()

    init(scope: InventorySkoScope = .current) {
        _scope = State(initialValue: scope)
    }

    private var warehouse: MobileWarehouse? { warehouseStore.selected }

    private var request: InventorySkoListRequest? {
        warehouse.map {
            InventorySkoListRequest(warehouseID: $0.id, scope: scope, search: search.trimmingCharacters(in: .whitespacesAndNewlines), filter: feed.filter)
        }
    }

    var body: some View {
        AppScreen(
            title: scope.listTitle,
            kicker: isAbnormalities ? "SKOs · Abnormalities" : L10n.format("Inventory · %@", session.warehouseLabel)
        ) {
            ModuleTabs(.inventory, current: .skos)
        } content: {
            if warehouse == nil {
                InventoryNoWarehouseState()
            } else {
                listContent
            }
        }
        .screenRefreshable {
            guard let request else { return }
            await feed.reload(request)
        }
        .reloadOnReturnToApp {
            guard let request else { return }
            await feed.reload(request)
        }
        .task(id: request) {
            guard let request else { return }
            if feed.loadedRequest != nil {
                try? await Task.sleep(for: .milliseconds(300))
                guard !Task.isCancelled else { return }
            }
            await feed.reload(request)
        }
        .onChange(of: search) {
            lookupMessage = nil
        }
        .aikuSheet(isPresented: $isFiltering) {
            if let warehouse {
                InventoryLiveFilterSheet(
                    initial: feed.filter,
                    families: feed.familyOptions,
                    options: feed.filterOptions,
                    resultCount: { filter in
                        await feed.total(for: InventorySkoListRequest(warehouseID: warehouse.id, scope: scope, search: search, filter: filter))
                    },
                    onApply: { filter in
                        feed.filter = filter
                        isFiltering = false
                    }
                )
                .task {
                    await feed.loadFamilyOptions(warehouseID: warehouse.id)
                }
            }
        }
        .hardwareScanner(isEnabled: warehouse != nil && !isFiltering && !isScanning) { code in
            lookUpScanned(code)
        }
        .fullScreenCover(isPresented: $isScanning) {
            StockScanCover(
                kicker: L10n.format("SKOs · %@", session.warehouseLabel),
                title: "Scan SKO",
                hint: "Point at the SKO barcode",
                onClose: { isScanning = false }
            ) { code in
                isScanning = false
                lookUpScanned(code)
            }
        }
    }

    @ViewBuilder
    private var listContent: some View {
        InventoryScopeChips(
            options: InventorySkoScope.chipScopes,
            selection: scope,
            title: \.title,
            count: { option in
                guard option != .all else { return nil }
                return feed.counts.map { option.count(in: $0) }.flatMap(nonZero)
            },
            onSelect: { scope = $0 }
        )
        if !isAbnormalities {
            SearchWithFilter(filterCount: feed.filter.activeCount, onFilter: { isFiltering = true }) {
                InventorySearchField(
                    text: $search,
                    placeholder: "Code, name or supplier product code",
                    isFocused: $isSearchFocused,
                    onScan: { isScanning = true },
                    onSubmit: { lookUpTypedCode() }
                )
            }
        }
        if let code = feed.lookingUpCode {
            InlineAlert(tone: .info, title: L10n.format("Looking up %@…", code))
        }
        if let lookupMessage {
            InlineAlert(tone: .warn, title: lookupMessage) { EmptyView() }
        }
        liveList
        HelperText(isAbnormalities
            ? "SKOs in the Abnormality state. Negative stocks are listed from the inventory dashboard."
            : "Stock is in SKOs (stock keeping outers). The figure on the right is the stock available.")
    }

    @ViewBuilder
    private var liveList: some View {
        if let message = feed.loadError {
            InventoryLoadAlert(title: "Couldn’t load the SKOs", problem: message) {
                Task {
                    if let request { await feed.reload(request) }
                }
            }
        }
        if feed.items.isEmpty || feed.loadedRequest != request {
            if feed.isLoading || (feed.loadedRequest != request && feed.loadError == nil) {
                InventorySkeletonCard()
            } else if feed.loadError == nil {
                emptyState(filterCount: feed.filter.activeCount) {
                    feed.filter = InventoryLiveSkoFilter()
                }
            }
        } else {
            CardList(feed.items) { item in
                InventorySkoRow(reference: item.reference, chip: item.chip, subtitle: item.subtitle, quantityText: item.quantityText, location: item.location, imageURL: item.imageURL) {
                    open(item)
                }
            }
            if feed.hasMorePages {
                LocationsLoadMoreRow(isLoading: feed.isLoadingMore, page: feed.currentPage) {
                    await feed.loadNextPage()
                }
            }
        }
    }

    private var isAbnormalities: Bool { scope == .abnormalities }

    private func open(_ item: InventorySkoListItem) {
        if let location = item.location, warehouse?.can.viewLocations == true {
            router.open(LocationsRoute.skoInLocation(sko: item.reference, location: location.code))
        } else {
            router.open(InventoryRoute.skoID(id: item.skoID))
        }
    }

    @ViewBuilder
    private func emptyState(filterCount: Int, reset: @escaping () -> Void) -> some View {
        if !search.isEmpty, !isAbnormalities {
            EmptyState(icon: .search, title: L10n.format("No SKOs match “%@”", search), message: "Try a code, name or supplier product code.")
        } else if filterCount > 0 {
            EmptyState(icon: .filter, title: "No SKOs match the filters", actionTitle: "Reset filters", action: reset)
        } else {
            EmptyState(icon: .sko, title: scope.emptyTitle)
        }
    }

    private func lookUpScanned(_ code: String) {
        guard let warehouse else { return }
        Task {
            showScan(await feed.lookUpScan(code, warehouseID: warehouse.id))
        }
    }

    private func showScan(_ outcome: InventorySkoScanOutcome?) {
        switch outcome {
        case .open(let id):
            router.open(InventoryRoute.skoID(id: id))
        case .noMatch(let code):
            ScanFeedback.shared.rejected()
            toasts.show(L10n.format("No SKO for %@", code), tone: .info)
        case .failed(_, let message):
            toasts.show(message, tone: .danger)
        case nil:
            break
        }
    }

    private func lookUpTypedCode() {
        guard let warehouse else { return }
        let code = search.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !code.isEmpty else { return }
        Task {
            if let id = await feed.skoID(scanned: code, warehouseID: warehouse.id) {
                router.open(InventoryRoute.skoID(id: id))
            } else if feed.items.count == 1, let only = feed.items.first {
                router.open(InventoryRoute.skoID(id: only.skoID))
            } else if feed.items.isEmpty {
                lookupMessage = L10n.format("No SKO for %@", code)
            }
        }
    }

    private func nonZero(_ value: Int) -> Int? {
        value > 0 ? value : nil
    }
}
