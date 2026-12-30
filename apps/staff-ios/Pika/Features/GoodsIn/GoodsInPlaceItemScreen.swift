import SwiftUI

extension MobileStockDeliveryItem {
    var preferredChoice: GoodsInPlaceChoice {
        preferredLocation.map { .link(locationOrgStockID: $0.locationOrgStockId) } ?? .another
    }
}

struct GoodsInPlaceItemScreen: View {
    let itemID: Int
    let skoCode: String
    let feed: GoodsInDeliveryFeed
    @State var finder: GoodsInLocationFinder
    @Environment(AppRouter.self) private var router

    var body: some View {
        Group {
            if let delivery = feed.delivery, let item = delivery.item(itemID) {
                GoodsInPlaceItemContent(feed: feed, finder: finder, delivery: delivery, item: item)
            } else if feed.delivery != nil {
                Color.clear.onAppear { router.back() }
            } else {
                GoodsInLoadingScreen(
                    title: L10n.format("Place %@", skoCode),
                    kicker: "Stock delivery",
                    failedTitle: L10n.format("Place %@ could not be loaded", skoCode),
                    problem: feed.loadError,
                    retry: { Task { await feed.load() } }
                )
            }
        }
        .onAppear {
            Task { await feed.load() }
        }
        .reloadOnReturnToApp { await feed.load() }
    }
}

private struct GoodsInFinishing {
    let isAll: Bool
    let linesOff: Int
}

private struct GoodsInPlaceItemContent: View {
    let feed: GoodsInDeliveryFeed
    let finder: GoodsInLocationFinder
    let delivery: MobileStockDelivery
    let item: MobileStockDeliveryItem
    @Environment(AppRouter.self) private var router
    @State private var choice: GoodsInPlaceChoice
    @State private var quantity: Double
    @State private var pickingTick: Bool?
    @State private var finishing: GoodsInFinishing?
    @State private var isLocationMissing = false
    @State private var isChangingPickingLocation = false
    @State private var warehouseStore = WarehouseStore.shared
    @Environment(\.apiClient) private var apiClient

    init(feed: GoodsInDeliveryFeed, finder: GoodsInLocationFinder, delivery: MobileStockDelivery, item: MobileStockDeliveryItem) {
        self.feed = feed
        self.finder = finder
        self.delivery = delivery
        self.item = item
        _choice = State(initialValue: item.preferredChoice)
        _quantity = State(initialValue: item.skoToPlace)
    }

    private var remaining: Double { item.skoToPlace }
    private var setAsPicking: Bool { pickingTick ?? item.placesAsPicking(choice: choice) }
    private var shownQuantity: Double { min(max(quantity, 0), max(remaining, 0)) }
    private var place: MobileGoodsInAction? { delivery.availableActions.action(GoodsInActionKey.place) }

    private var isOnline: Bool { feed.offlineQueue.isOnline }

    private var offersAnotherLocation: Bool { GoodsInPlaceOffline.offersAnotherLocation(isOnline: isOnline) }

    private var target: GoodsInPlaceTarget? {
        GoodsInPlaceOffline.target(choice: choice, locations: item.locations, picked: finder.picked, isOnline: isOnline)
    }

    private var fieldError: String? {
        ["quantity", "location_org_stock_id", "location_id"].lazy.compactMap { feed.writeErrors[$0] }.first
    }

    var body: some View {
        screen
            .onAppear { finder.reset() }
            .hardwareScanner(isEnabled: choice != .another || !offersAnotherLocation) { code in
                scanned(code)
            }
            .goodsInEvents(
                feed.event,
                onHandled: { feed.event = nil },
                doneText: placedText,
                onDone: afterDone
            )
            .aikuConfirm(
                "Finish booking in?",
                isPresented: Binding(get: { finishing != nil }, set: { if !$0 { finishing = nil } }),
                message: L10n.format("This is the last item to put away. Lines over or under delivered: %lld. Is the delivery done?", finishing?.linesOff ?? 0),
                confirmTitle: "Yes, delivery is done"
            ) { [finishing] in
                run(isAll: finishing?.isAll ?? false, isConfirmed: true)
            }
            .aikuSheet(isPresented: $isChangingPickingLocation, onDismiss: { Task { await feed.load() } }) {
                if let sko = item.sko {
                    pickingLocationSheet(sko)
                }
            }
    }

    private var canChangePickingLocation: Bool {
        item.sko != nil && warehouseStore.selected?.can.moveStock == true
    }

    private func pickingLocationSheet(_ sko: MobileGoodsInSko) -> some View {
        let warehouseID = feed.warehouseID
        let canEditStock = canChangePickingLocation
        let client = apiClient
        return SkoPickingLocationSheet(
            code: sko.code,
            name: sko.name,
            imageURL: sko.imageUrl,
            identifierPrefix: "goodsIn.place",
            loadLocations: {
                do {
                    let detail = try await client.fetchOrgStock(warehouseID: warehouseID, id: sko.id)
                    return .success(GoodsOutPickingLocations(detail: detail, warehouseCanEditStock: canEditStock))
                } catch where error.isCancellation {
                    return .failure(GoodsOutProblem(message: ""))
                } catch {
                    return .failure(GoodsOutProblem(message: GoodsInText.problem(error), code: ErrorCode(error)))
                }
            },
            saveLocations: { locations, chosen in
                await locations.send(chosen) { try await client.setPickingDefaults(linkID: $0, defaults: $1) }.outcome
            },
            onClose: { isChangingPickingLocation = false }
        )
    }

    @ViewBuilder
    private var screen: some View {
        let title = L10n.format("Place %@", item.code)
        let kicker = L10n.format("%@ · Booking in", delivery.reference)
        AppScreen(title: title, kicker: kicker) {
            content
        } footer: {
            footer
        }
    }

    @ViewBuilder
    private var footer: some View {
        if let place {
            if place.isDisabled {
                GoodsInDisabledNotice(action: place, fallbackTitle: "Place")
            } else if !item.canBePlaced {
                GoodsOutFooterStatus(title: "Placed")
            } else {
                HStack(spacing: 8) {
                    AikuButton("Place all", icon: .checkDouble, kind: .secondary, isLoading: isWorkingPlaceAll, fullWidth: false) {
                        run(isAll: true)
                    }
                    .disabled(feed.isWorking)
                    .accessibilityIdentifier("goodsIn.place.all")
                    AikuButton(placeTitle, look: GoodsInActionKey.look(for: GoodsInActionKey.place), isLoading: isWorkingPlace) {
                        run(isAll: false)
                    }
                    .disabled(feed.isWorking)
                    .accessibilityIdentifier("goodsIn.place.save")
                }
            }
        } else {
            GoodsOutFooterStatus(title: delivery.stateLabel, detail: "Nothing can be placed on this delivery now.")
        }
    }

    private var placeTitle: String {
        if let target { return L10n.format("Place %@ in %@", GoodsInText.number(shownQuantity), target.code) }
        return L10n.format("Place %@", GoodsInText.number(shownQuantity))
    }

    private var isWorkingPlace: Bool {
        if case .place = feed.working { return true }
        return false
    }

    private var isWorkingPlaceAll: Bool {
        if case .placeAll = feed.working { return true }
        return false
    }

    @ViewBuilder
    private var content: some View {
        if let problem = feed.loadError {
            GoodsOutLoadProblem(title: "The stock delivery could not be refreshed", problem: problem) {
                Task { await feed.load() }
            }
        }
        OfflineRecordNotices(queue: nil, operations: [], copyAt: feed.copyAt) { _ in "" }
        if feed.unsurePlacement != nil {
            InlineAlert(tone: .warn, title: "The placement may not be saved", message: "The connection dropped before aiku answered. Try again: aiku places it only once.") {
                LinkButton("Try again", size: 13) {
                    Task { await feed.retryPlacement() }
                }
                .frame(minHeight: 44, alignment: .leading)
                .accessibilityIdentifier("goodsIn.place.retry")
            }
        }
        itemCard
        GoodsOutSectionTitle(title: "Where does it go?")
        ForEach(item.locations, id: \.locationOrgStockId) { location in
            GoodsInChoiceRow(
                title: location.location.code,
                subtitle: detail(location),
                isSelected: choice == .link(locationOrgStockID: location.locationOrgStockId),
                identifier: "goodsIn.place.location.\(location.location.code)"
            ) {
                isLocationMissing = false
                choice = .link(locationOrgStockID: location.locationOrgStockId)
            }
        }
        if offersAnotherLocation {
            GoodsInChoiceRow(
                title: "Another location",
                subtitle: choice == .another ? (finder.picked?.code ?? "Scan it, or search the location code") : "Scan it, or search the location code",
                isSelected: choice == .another,
                identifier: "goodsIn.place.another"
            ) {
                isLocationMissing = false
                choice = .another
            }
        } else {
            GoodsInHelper("Choosing another location needs a connection.")
                .accessibilityIdentifier("goodsIn.place.anotherOffline")
        }
        if choice == .another, offersAnotherLocation {
            GoodsInLocationPicker(finder: finder) { code in
                if let linked = GoodsInPlaceOffline.linkedLocation(code, in: item.locations) {
                    choice = .link(locationOrgStockID: linked.locationOrgStockId)
                } else {
                    Task { await finder.scan(code) }
                }
            }
        }
        if isLocationMissing {
            Text("Choose a location first.")
                .font(.aiku(13))
                .foregroundStyle(AikuColor.danger)
                .accessibilityIdentifier("goodsIn.place.locationMissing")
        }
        if remaining > 0 {
            GoodsOutSectionTitle(title: "Quantity", detail: L10n.format("up to %@", GoodsInText.quantity(remaining, label: item.skoToPlaceLabel)))
            GoodsInQuantityStepper(value: shownQuantity, minimum: min(PartQuantityStepper.smallest(packedIn: item.sko?.packedIn), remaining), maximum: remaining, packedIn: item.sko?.packedIn) { quantity = $0 }
        }
        if let fieldError {
            Text(fieldError)
                .font(.aiku(13))
                .foregroundStyle(AikuColor.danger)
                .accessibilityIdentifier("goodsIn.place.fieldError")
        }
        if !item.hasPickingLocation {
            setAsPickingRow
            GoodsInHelper("Ticked by default when this would be the SKO’s only location.")
        } else {
            pickingDefaults
        }
        GoodsInHelper("Place part here and the rest in another location by lowering the quantity.")
    }

    private var itemCard: some View {
        HStack(spacing: 12) {
            GoodsInPhoto(code: item.code, imageURL: item.sko?.imageUrl, size: 72)
            VStack(alignment: .leading, spacing: 2) {
                Text(item.code)
                    .font(.aiku(16, .bold))
                    .foregroundStyle(AikuColor.text)
                Text("\(item.name) · \(GoodsInText.quantity(remaining, label: item.skoToPlaceLabel)) to place")
                    .font(.aiku(13))
                    .foregroundStyle(AikuColor.text3)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            if !item.hasPickingLocation {
                StatusChip("No picking location yet", tone: .warn)
            }
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 12)
        .cardSurface()
        .accessibilityElement(children: .combine)
    }

    private var setAsPickingRow: some View {
        Button {
            pickingTick = !setAsPicking
        } label: {
            HStack(spacing: 12) {
                VStack(alignment: .leading, spacing: 2) {
                    Text("Set as picking location")
                        .font(.aiku(15, .semibold))
                        .foregroundStyle(AikuColor.text)
                    Text("This SKO has no picking location yet")
                        .font(.aiku(12))
                        .foregroundStyle(AikuColor.warnInk)
                }
                .frame(maxWidth: .infinity, alignment: .leading)
                Image(systemName: setAsPicking ? "checkmark.square.fill" : "square")
                    .font(.system(size: 22))
                    .foregroundStyle(setAsPicking ? AikuColor.primary : AikuColor.borderStrong)
                    .accessibilityHidden(true)
            }
            .padding(.leading, 14)
            .padding(.trailing, 12)
            .frame(minHeight: 56)
            .background(AikuColor.warnSoft, in: RoundedRectangle(cornerRadius: 10))
            .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(AikuColor.warnBd))
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(setAsPicking ? [.isSelected, .isButton] : .isButton)
        .accessibilityIdentifier("goodsIn.place.setAsPicking")
    }

    @ViewBuilder
    private var pickingDefaults: some View {
        let lines = [
            item.locations.first(where: \.isDefaultWholesale).map { L10n.format("%@ for wholesale", $0.location.code) },
            item.locations.first(where: \.isDefaultDropshipping).map { L10n.format("%@ for dropshipping", $0.location.code) },
        ].compactMap { $0 }
        if !lines.isEmpty {
            Card {
                GoodsInActionLinkRow(
                    icon: .pin,
                    title: "Picking location",
                    subtitle: lines.joined(separator: GoodsInText.separator),
                    tone: .primary,
                    identifier: "goodsIn.place.pickingLocation",
                    action: canChangePickingLocation ? { isChangingPickingLocation = true } : nil
                )
            }
        }
    }

    private func detail(_ location: MobileGoodsInItemLocation) -> String {
        [
            location.type == "picking" ? L10n.text("Picking location") : location.type == "storing" ? L10n.text("Storing") : nil,
            location.isDefaultWholesale ? L10n.text("Wholesale") : nil,
            location.isDefaultDropshipping ? L10n.text("Dropshipping") : nil,
            L10n.format("%@ in location", GoodsInText.quantity(location.quantity, label: location.quantityLabel)),
        ].compactMap { $0 }.joined(separator: GoodsInText.separator)
    }

    private func scanned(_ code: String) {
        isLocationMissing = false
        switch GoodsInPlaceOffline.scanned(code, locations: item.locations, isOnline: isOnline) {
        case .link(let id):
            choice = .link(locationOrgStockID: id)
        case .lookUp(let code):
            choice = .another
            Task { await finder.scan(code) }
        case .rejected:
            ScanFeedback.shared.rejected()
        }
    }

    private func run(isAll: Bool, isConfirmed: Bool = false) {
        guard let target else {
            isLocationMissing = true
            return
        }
        if !isConfirmed, let linesOff = delivery.linesOffWhenFinished(placing: isAll ? remaining : shownQuantity, of: item.id) {
            finishing = GoodsInFinishing(isAll: isAll, linesOff: linesOff)
            return
        }
        let picking = setAsPicking && !item.hasPickingLocation
        Task {
            if isAll {
                await feed.placeAll(itemID: item.id, target: target, setAsPickingLocation: picking)
            } else {
                await feed.place(itemID: item.id, quantity: shownQuantity, target: target, setAsPickingLocation: picking)
            }
        }
    }

    private func placedText() -> String? {
        let current = feed.delivery ?? delivery
        switch feed.lastWrite {
        case let .place(itemID, quantity, target, _, _):
            return L10n.format("%@ of %@ placed in %@", GoodsInText.number(quantity), current.item(itemID)?.code ?? item.code, target.code)
        case let .placeAll(itemID, target, _, _):
            return L10n.format("All of %@ placed in %@", current.item(itemID)?.code ?? item.code, target.code)
        default:
            return nil
        }
    }

    private func afterDone() {
        guard let write = feed.lastWrite, write.isPlacement else { return }
        if let after = feed.delivery?.item(item.id), after.canBePlaced {
            quantity = after.skoToPlace
        } else {
            router.back()
        }
    }
}

struct GoodsInLocationPicker: View {
    let finder: GoodsInLocationFinder
    let onScanned: (String) -> Void
    @State private var query = ""
    @State private var isCameraOn = false

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            SearchField(text: $query, placeholder: "Search or scan a location", onScan: { isCameraOn.toggle() })
                .onChange(of: query) { _, text in
                    if text != finder.query { finder.search(text) }
                }
                .onChange(of: finder.query) { _, text in
                    if text != query { query = text }
                }
                .accessibilityIdentifier("goodsIn.place.search")
            if isCameraOn {
                camera
            }
            if let code = finder.lookingUp {
                InlineAlert(tone: .info, title: L10n.format("Looking up %@…", code))
            }
            if let code = finder.notALocation {
                InlineAlert(tone: .warn, title: L10n.format("%@ is not a location in this warehouse", code))
                    .accessibilityIdentifier("goodsIn.place.notALocation")
            }
            if let problem = finder.problem {
                InlineAlert(tone: .danger, title: problem)
            }
            if finder.isSearching {
                GoodsOutSkeletonCard(rows: 2)
            } else if !finder.results.isEmpty {
                Card {
                    ForEach(Array(finder.results.enumerated()), id: \.element.id) { index, location in
                        if index > 0 {
                            RowDivider()
                        }
                        ListRow(
                            location.code,
                            subtitle: GoodsInLocationFinder.areaText(location.area),
                            chips: finder.picked?.id == location.id ? [Chip("Chosen", .success)] : [],
                            action: { finder.pick(location) }
                        )
                        .accessibilityIdentifier("goodsIn.place.result.\(location.code)")
                    }
                }
            } else if !query.trimmingCharacters(in: .whitespaces).isEmpty, finder.lookingUp == nil, finder.notALocation == nil, finder.problem == nil {
                GoodsInHelper(L10n.format("No location matches “%@”.", query))
            }
        }
        .hardwareScanner { code in onScanned(code) }
    }

    private var camera: some View {
        InlineScanCamera(hint: "Point at the location label") { code in
            isCameraOn = false
            onScanned(code)
        }
        .accessibilityIdentifier("goodsIn.place.camera")
    }
}

struct GoodsInTypeCodeSheet: View {
    let title: String
    let subtitle: String
    let label: String
    let actionTitle: String
    let onSubmit: (String) -> Void
    let onCancel: () -> Void
    @State private var code = ""

    private var trimmed: String { code.trimmingCharacters(in: .whitespacesAndNewlines) }

    var body: some View {
        SheetScaffold(title: title, subtitle: subtitle) {
            AikuTextField(label, text: $code)
                .onSubmit(submit)
                .accessibilityIdentifier("goodsIn.typeCode.field")
        } footer: {
            AikuButton(actionTitle, icon: .search) { submit() }
                .disabled(trimmed.isEmpty)
                .accessibilityIdentifier("goodsIn.typeCode.submit")
            AikuButton("Cancel", kind: .tertiary, action: onCancel)
        }
    }

    private func submit() {
        guard !trimmed.isEmpty else { return }
        onSubmit(trimmed)
    }
}
