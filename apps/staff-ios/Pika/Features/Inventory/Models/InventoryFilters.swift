import Foundation

enum InventorySkoScope: String, CaseIterable, Codable, Hashable, Sendable {
    case current
    case discontinued
    case abnormalities
    case all
    case belowMinimum
    case negative

    static let chipScopes: [InventorySkoScope] = [.current, .discontinued, .abnormalities, .all]

    var title: String {
        switch self {
        case .current: "Current"
        case .discontinued: "Discontinued"
        case .abnormalities: "Abnormalities"
        case .all: "All"
        case .belowMinimum: "Below minimum"
        case .negative: "Negative stock"
        }
    }

    var listTitle: String {
        switch self {
        case .abnormalities: "Abnormalities"
        case .belowMinimum: "SKOs below minimum"
        case .negative: "SKOs with negative stock"
        case .current, .discontinued, .all: "SKOs"
        }
    }

    var emptyTitle: String {
        switch self {
        case .abnormalities: "No abnormalities"
        case .belowMinimum: "No SKOs below minimum"
        case .negative: "No SKOs with negative stock"
        case .current: "No current SKOs"
        case .discontinued: "No discontinued SKOs"
        case .all: "No all SKOs"
        }
    }

    var bucket: String {
        switch self {
        case .current: "current"
        case .discontinued: "discontinued"
        case .abnormalities: "abnormality"
        case .all: "all"
        case .belowMinimum: "below_minimum"
        case .negative: "negative"
        }
    }

    func count(in counts: MobileOrgStocksPage.Counts) -> Int {
        switch self {
        case .current: counts.current
        case .discontinued: counts.discontinued
        case .abnormalities: counts.abnormality
        case .all: counts.all
        case .belowMinimum: counts.belowMinimum ?? 0
        case .negative: counts.negative ?? 0
        }
    }

    func includes(_ sko: InventorySko) -> Bool {
        switch self {
        case .current: sko.state != .discontinued && sko.state != .abnormality
        case .discontinued: sko.state == .discontinued
        case .abnormalities: sko.isAbnormal
        case .all: true
        case .belowMinimum: [.low, .critical, .outOfStock].contains(sko.status)
        case .negative: sko.hasNegativeStock
        }
    }
}

enum InventorySkoSort: String, CaseIterable, Hashable, Sendable {
    case reference
    case name
    case stockLowFirst
    case stockValue
    case family

    var title: String {
        switch self {
        case .reference: "Reference"
        case .name: "Name"
        case .stockLowFirst: "Stock (low first)"
        case .stockValue: "Stock value"
        case .family: "Family"
        }
    }

    @MainActor
    private var sortedByText: String {
        switch self {
        case .reference: L10n.text("sorted by reference")
        case .name: L10n.text("sorted by name")
        case .stockLowFirst: L10n.text("sorted by stock (low first)")
        case .stockValue: L10n.text("sorted by stock value")
        case .family: L10n.text("sorted by family")
        }
    }

    @MainActor
    func summary(activeFilters: Int) -> String {
        let filters = activeFilters == 0 ? L10n.text("No filters") : L10n.format("%lld filters", activeFilters)
        return [filters, sortedByText].joined(separator: " · ")
    }

    var remoteValue: String? {
        switch self {
        case .reference: nil
        case .name: "name"
        case .stockLowFirst: "quantity_available"
        case .stockValue: "-stock_value"
        case .family: "family_code"
        }
    }
}

struct InventoryLiveSkoFilter: Hashable, Sendable {
    var familyID: Int?
    var familyCode: String?
    var stockStatus: String?
    var locationType: String?
    var sort: InventorySkoSort = .reference

    var activeCount: Int {
        [familyID != nil, stockStatus != nil, locationType != nil].filter { $0 }.count
    }

    @MainActor
    var summary: String {
        sort.summary(activeFilters: activeCount)
    }

    var isFiltered: Bool {
        activeCount > 0 || sort != .reference
    }

    @MainActor
    var activeParts: [String] {
        guard isFiltered else { return [] }
        let family = familyID == nil ? nil : familyCode
        let filters = family == nil && activeCount > 0 ? L10n.format("%lld filters", activeCount) : nil
        return [family, filters, sort != .reference ? L10n.text("sorted") : nil].compactMap { $0 }
    }

    func query(scope: InventorySkoScope, search: String, page: Int = 1, perPage: Int = 50) -> MobileOrgStocksQuery {
        MobileOrgStocksQuery(
            bucket: scope.bucket,
            familyID: familyID,
            search: search.trimmingCharacters(in: .whitespacesAndNewlines),
            sort: sort.remoteValue,
            stockStatus: stockStatus,
            locationType: locationType,
            page: page,
            perPage: perPage
        )
    }
}

struct InventorySkoFilter: Hashable, Sendable {
    var states: Set<InventorySkoState> = []
    var statuses: Set<InventoryStockStatus> = []
    var familyCodes: Set<String> = []
    var areas: Set<InventoryArea> = []
    var locationTypes: Set<InventoryLocationType> = []
    var sort: InventorySkoSort = .reference

    var activeCount: Int {
        states.count + statuses.count + familyCodes.count + areas.count + locationTypes.count
    }

    @MainActor
    var summary: String {
        sort.summary(activeFilters: activeCount)
    }

    func matches(_ sko: InventorySko) -> Bool {
        if !states.isEmpty, !states.contains(sko.state) { return false }
        if !statuses.isEmpty, !statuses.contains(sko.status) { return false }
        if !familyCodes.isEmpty {
            guard let family = sko.familyCode, familyCodes.contains(family) else { return false }
        }
        if !areas.isEmpty, !sko.locations.contains(where: { $0.area.map(areas.contains) ?? false }) { return false }
        if !locationTypes.isEmpty, !sko.locations.contains(where: { locationTypes.contains($0.type) }) { return false }
        return true
    }

    static func toggled<Element: Hashable>(_ set: Set<Element>, _ element: Element) -> Set<Element> {
        var copy = set
        if copy.contains(element) {
            copy.remove(element)
        } else {
            copy.insert(element)
        }
        return copy
    }
}

enum InventorySkoQuery {
    static func matchesSearch(_ sko: InventorySko, _ search: String) -> Bool {
        let query = search.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !query.isEmpty else { return true }
        return sko.reference.localizedCaseInsensitiveContains(query)
            || sko.name.localizedCaseInsensitiveContains(query)
            || (sko.supplierCode?.localizedCaseInsensitiveContains(query) ?? false)
    }

    static func results(
        _ skos: [InventorySko],
        scope: InventorySkoScope = .all,
        filter: InventorySkoFilter = InventorySkoFilter(),
        search: String = "",
        familyNames: [String: String] = [:]
    ) -> [InventorySko] {
        let matching = skos.filter { scope.includes($0) && filter.matches($0) && matchesSearch($0, search) }
        return sorted(matching, by: filter.sort, familyNames: familyNames)
    }

    static func sorted(_ skos: [InventorySko], by sort: InventorySkoSort, familyNames: [String: String] = [:]) -> [InventorySko] {
        switch sort {
        case .reference:
            return skos.sorted { $0.reference.localizedStandardCompare($1.reference) == .orderedAscending }
        case .name:
            return skos.sorted { $0.name.localizedCaseInsensitiveCompare($1.name) == .orderedAscending }
        case .stockLowFirst:
            return skos.sorted { ($0.stock, $0.reference) < ($1.stock, $1.reference) }
        case .stockValue:
            return skos.sorted { $0.stockValue == $1.stockValue ? $0.reference < $1.reference : $0.stockValue > $1.stockValue }
        case .family:
            return skos.sorted {
                let lhs = $0.familyCode.flatMap { familyNames[$0] } ?? "~"
                let rhs = $1.familyCode.flatMap { familyNames[$0] } ?? "~"
                return lhs == rhs ? $0.reference < $1.reference : lhs < rhs
            }
        }
    }
}
