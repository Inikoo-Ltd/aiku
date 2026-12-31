import Foundation

struct MobileWarehouse: Codable, Sendable, Equatable {
    struct Organisation: Codable, Sendable, Equatable {
        let id: Int
        let name: String
    }

    struct Abilities: Codable, Sendable, Equatable {
        let viewLocations: Bool
        let editLocations: Bool
        var viewGoodsOut = false
        var pickAndPack = false
        var superviseGoodsOut = false
        var viewInventory = false
        var moveStock = false
        var viewGoodsIn = false
        var bookIn = false
        var superviseGoodsIn = false
        var editProcurement = false
        var placeStockDeliveries = false
        var viewFulfilment = false
        var editFulfilment = false
        var viewReturns = false
        var handleReturns = false
    }

    let id: Int
    let code: String
    let name: String
    let organisation: Organisation
    let can: Abilities
}

extension MobileWarehouse.Abilities {
    private enum CodingKeys: String, CodingKey {
        case viewLocations, editLocations, viewGoodsOut, pickAndPack, superviseGoodsOut, viewInventory, moveStock, viewGoodsIn, bookIn
        case superviseGoodsIn, editProcurement, placeStockDeliveries, viewFulfilment, editFulfilment, viewReturns, handleReturns
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        viewLocations = try container.decode(Bool.self, forKey: .viewLocations)
        editLocations = try container.decode(Bool.self, forKey: .editLocations)
        viewGoodsOut = try container.decodeIfPresent(Bool.self, forKey: .viewGoodsOut) ?? false
        pickAndPack = try container.decodeIfPresent(Bool.self, forKey: .pickAndPack) ?? false
        superviseGoodsOut = try container.decodeIfPresent(Bool.self, forKey: .superviseGoodsOut) ?? false
        viewInventory = try container.decodeIfPresent(Bool.self, forKey: .viewInventory) ?? false
        moveStock = try container.decodeIfPresent(Bool.self, forKey: .moveStock) ?? false
        viewGoodsIn = try container.decodeIfPresent(Bool.self, forKey: .viewGoodsIn) ?? false
        bookIn = try container.decodeIfPresent(Bool.self, forKey: .bookIn) ?? false
        superviseGoodsIn = try container.decodeIfPresent(Bool.self, forKey: .superviseGoodsIn) ?? false
        editProcurement = try container.decodeIfPresent(Bool.self, forKey: .editProcurement) ?? false
        placeStockDeliveries = try container.decodeIfPresent(Bool.self, forKey: .placeStockDeliveries) ?? false
        viewFulfilment = try container.decodeIfPresent(Bool.self, forKey: .viewFulfilment) ?? false
        editFulfilment = try container.decodeIfPresent(Bool.self, forKey: .editFulfilment) ?? false
        viewReturns = try container.decodeIfPresent(Bool.self, forKey: .viewReturns) ?? false
        handleReturns = try container.decodeIfPresent(Bool.self, forKey: .handleReturns) ?? false
    }
}

struct MobileLocationsOverview: Decodable, Sendable, Equatable {
    let numberAreas: Int
    let numberLocations: Int
    let numberLocationsOperational: Int
    let numberLocationsBroken: Int
    let numberLocationsEmpty: Int
    let numberLocationsPartiallyEmpty: Int
    let stockValue: Double
    let emptyLocationsRemoval: MobileEmptyLocationsRemoval?
    var utilisation: Double? = nil
    var currencyCode: String? = nil
}

struct MobileEmptyLocationsRemoval: Decodable, Sendable, Equatable {
    struct Change: Decodable, Sendable, Equatable {
        let by: String?
        let at: String?
    }

    let enabled: Bool
    let canEdit: Bool
    let lastChange: Change?
    let toRemove: Int
    let removedLast7Days: Int
    let maxPerRun: Int
}

struct MobileEmptyLocationSlot: Decodable, Sendable, Equatable {
    let id: Int
    let date: String?
    let code: String
    let name: String?
    let locationCode: String
}

struct MobileEmptyLocationSlotsPage: Decodable, Sendable, Equatable {
    let data: [MobileEmptyLocationSlot]
    let meta: MobileLocationsPage.Meta
}

enum MobileEmptyLocationSlotsKind: Hashable, Sendable {
    case toRemove
    case removed
}

struct MobileEmptyLocationsRemovalBody: Encodable, Sendable {
    let enabled: Bool
}

struct MobileWarehouseArea: Decodable, Sendable, Equatable {
    let id: Int
    let code: String
    let name: String
    let pickingPosition: Double?
    let numberLocations: Int
    let numberEmptyLocations: Int
    let stockValue: Double
}

struct MobileLocation: Decodable, Sendable, Equatable {
    struct Area: Decodable, Sendable, Equatable {
        let id: Int
        let code: String?
        let name: String?
    }

    struct OrgStock: Decodable, Sendable, Equatable {
        let id: Int
        let code: String
        let name: String?
        let locationOrgStockId: Int
        var quantity: FlexibleDouble
        let type: String
        let value: FlexibleDouble?
        let notes: String?
        let defaultWholesalePickingLocation: Bool
        let defaultDropshippingPickingLocation: Bool
        let minStock: OptionalFlexibleDouble?
        let maxStock: OptionalFlexibleDouble?
        let replenishmentStock: OptionalFlexibleDouble?
        var version: Int? = nil
        var quantityLabel: String? = nil
        var packedIn: OptionalFlexibleDouble? = nil
        var imageUrl: String? = nil
        var pickingLocation: MobileOrgStockDetail.LocationReference? = nil
        var pickingDropshippingLocation: MobileOrgStockDetail.LocationReference? = nil
    }

    let id: Int
    let code: String
    let status: String
    let area: Area?
    let allowStocks: Bool
    let allowFulfilment: Bool
    let allowDropshipping: Bool
    let isGoodsOut: Bool
    let keepEmptyOrgStocks: Bool
    let maxWeight: Double?
    let maxVolume: Double?
    let numberOrgStockSlots: Int
    let numberEmptyStockSlots: Int
    let numberPallets: Int
    let stockValue: Double
    let auditedAt: String?
    var orgStocks: [OrgStock]?
    let can: Abilities?
    var pallets: [Pallet]? = nil
    var barcode: String? = nil
    var lastAuditedAt: String? = nil

    struct Pallet: Decodable, Sendable, Equatable {
        let id: Int
        let reference: String
        let customerReference: String?
        let customerName: String?
        let stateLabel: String?
    }

    struct Abilities: Decodable, Sendable, Equatable {
        let editStocks: Bool
        let editLocations: Bool
    }
}

struct MobileLocationMovement: Decodable, Sendable, Equatable {
    let id: Int
    let date: String?
    let type: String
    let typeLabel: String?
    let quantity: OptionalFlexibleDouble?
    let runningQuantity: OptionalFlexibleDouble?
    let reasonLabel: String?
    let note: String?
    let orgStockCode: String?
    let orgStockName: String?
    let userName: String?
}

struct MobileLocationMovementsPage: Decodable, Sendable, Equatable {
    let data: [MobileLocationMovement]
    let meta: MobileLocationsPage.Meta
}

struct MobileLocationAuditCount: Encodable, Sendable, Equatable {
    let locationOrgStockId: Int
    let quantity: Double
    let reason: String
    let note: String?
    var seenQuantity: Double? = nil
}

struct MobileLocationAuditBody: Encodable, Sendable {
    let counts: [MobileLocationAuditCount]
    var clientRequestId: String? = nil
    var confirmCountWarning = false
}

struct MobileMoveAllBody: Encodable, Sendable {
    let locationId: Int
    let removeAfterMove: Bool
    let reason: String
    var clientRequestId: String? = nil
}

struct MobileMovedOrgStock: Encodable, Sendable, Equatable {
    let orgStockId: Int
    let quantity: Double
    let removeAfterMove: Bool
}

struct MobileMoveSomeBody: Encodable, Sendable {
    let locationId: Int
    let orgStocks: [MobileMovedOrgStock]
    let reason: String
    var clientRequestId: String? = nil
}

struct MobileRemoveOrgStocksBody: Encodable, Sendable {
    let orgStockIds: [Int]
}

struct MobileRemovedOrgStocks: Decodable, Sendable {
    let removed: Int
    let data: MobileLocation
}

enum MobileLocationOrgStockLevel: String, CaseIterable, Hashable, Sendable {
    case minStock
    case maxStock
    case replenishmentStock
}

struct MobileLocationOrgStockUpdate: Encodable, Sendable, Equatable {
    var type: String? = nil
    var minStock: Double? = nil
    var maxStock: Double? = nil
    var replenishmentStock: Double? = nil
    var notes: String? = nil
    var setAsPriorityWholesale: Bool? = nil
    var setAsPriorityDropshipping: Bool? = nil
    var clearedLevels: Set<MobileLocationOrgStockLevel> = []

    var isEmpty: Bool {
        self == MobileLocationOrgStockUpdate()
    }

    private enum CodingKeys: String, CodingKey {
        case type, minStock, maxStock, replenishmentStock, notes, setAsPriorityWholesale, setAsPriorityDropshipping
    }

    func encode(to encoder: Encoder) throws {
        var container = encoder.container(keyedBy: CodingKeys.self)
        try container.encodeIfPresent(type, forKey: .type)
        try container.encodeIfPresent(minStock, forKey: .minStock)
        try container.encodeIfPresent(maxStock, forKey: .maxStock)
        try container.encodeIfPresent(replenishmentStock, forKey: .replenishmentStock)
        try container.encodeIfPresent(notes, forKey: .notes)
        try container.encodeIfPresent(setAsPriorityWholesale, forKey: .setAsPriorityWholesale)
        try container.encodeIfPresent(setAsPriorityDropshipping, forKey: .setAsPriorityDropshipping)
        for level in MobileLocationOrgStockLevel.allCases where clearedLevels.contains(level) {
            switch level {
            case .minStock: try container.encodeNil(forKey: .minStock)
            case .maxStock: try container.encodeNil(forKey: .maxStock)
            case .replenishmentStock: try container.encodeNil(forKey: .replenishmentStock)
            }
        }
    }
}

struct MobileLocationOrgStockPickingDefaults: Encodable, Hashable, Sendable {
    var setAsPriorityWholesale: Bool?
    var setAsPriorityDropshipping: Bool?
}

enum MobileStockMovementReason {
    static let transfer = "transfer"
}

struct OptionalFlexibleDouble: Decodable, Sendable, Equatable {
    let value: Double?

    init(_ value: Double?) {
        self.value = value
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.singleValueContainer()
        if container.decodeNil() {
            value = nil
        } else if let number = try? container.decode(Double.self) {
            value = number
        } else if let text = try? container.decode(String.self) {
            value = Double(text.trimmingCharacters(in: .whitespaces))
        } else {
            value = nil
        }
    }
}

struct FlexibleDouble: Decodable, Sendable, Equatable {
    let value: Double

    init(_ value: Double) {
        self.value = value
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.singleValueContainer()
        if let number = try? container.decode(Double.self) {
            value = number
        } else if let text = try? container.decode(String.self), let number = Double(text) {
            value = number
        } else {
            throw DecodingError.dataCorruptedError(in: container, debugDescription: "Not a number")
        }
    }
}

struct FlexibleInt: Decodable, Sendable, Equatable {
    let value: Int

    init(_ value: Int) {
        self.value = value
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.singleValueContainer()
        if let number = try? container.decode(Int.self) {
            value = number
        } else if let number = try? container.decode(Double.self) {
            value = Int(number)
        } else if let text = try? container.decode(String.self), let number = Double(text) {
            value = Int(number)
        } else {
            throw DecodingError.dataCorruptedError(in: container, debugDescription: "Not a number")
        }
    }
}

struct MobileLocationsPage: Decodable, Sendable, Equatable {
    struct Meta: Decodable, Sendable, Equatable {
        let currentPage: Int
        let lastPage: Int
        let perPage: Int
        let total: Int
    }

    let data: [MobileLocation]
    let meta: Meta
}

enum MobileLocationsOccupancy: String, Sendable {
    case empty
    case partiallyEmpty = "partially_empty"
}

struct MobileLocationsQuery: Equatable, Sendable {
    var search = ""
    var areaID: Int?
    var areaIDs: [Int] = []
    var occupancy: MobileLocationsOccupancy?
    var occupancies: [String] = []
    var statuses: [String] = []
    var scopes: [String] = []
    var sort: String?
    var page = 1
    var perPage = 50

    var queryItems: [URLQueryItem] {
        var items = [URLQueryItem(name: "page", value: "\(page)"), URLQueryItem(name: "per_page", value: "\(perPage)")]
        let trimmed = search.trimmingCharacters(in: .whitespacesAndNewlines)
        if !trimmed.isEmpty {
            items.append(URLQueryItem(name: "q", value: trimmed))
        }
        if let areaID {
            items.append(URLQueryItem(name: "area_id", value: "\(areaID)"))
        }
        if let occupancy {
            items.append(URLQueryItem(name: "occupancy", value: occupancy.rawValue))
        }
        items += areaIDs.sorted().map { URLQueryItem(name: "area_ids[]", value: "\($0)") }
        items += occupancies.sorted().map { URLQueryItem(name: "occupancies[]", value: $0) }
        items += statuses.sorted().map { URLQueryItem(name: "statuses[]", value: $0) }
        items += scopes.sorted().map { URLQueryItem(name: "scopes[]", value: $0) }
        if let sort {
            items.append(URLQueryItem(name: "sort", value: sort))
        }
        return items
    }
}

extension Endpoint {
    static let mobileWarehouses = Endpoint(path: "mobile/warehouses")

    static func mobileLocationsOverview(warehouseID: Int) -> Endpoint {
        Endpoint(path: "mobile/warehouses/\(warehouseID)/locations-overview")
    }

    static func mobileWarehouseAreas(warehouseID: Int) -> Endpoint {
        Endpoint(path: "mobile/warehouses/\(warehouseID)/areas")
    }

    static func mobileLocations(warehouseID: Int, query: MobileLocationsQuery) -> Endpoint {
        Endpoint(path: "mobile/warehouses/\(warehouseID)/locations", queryItems: query.queryItems)
    }

    static func mobileLocation(id: Int) -> Endpoint {
        Endpoint(path: "mobile/locations/\(id)")
    }

    static func mobileEmptyLocationSlots(warehouseID: Int, kind: MobileEmptyLocationSlotsKind, search: String, page: Int, perPage: Int) -> Endpoint {
        var items = [URLQueryItem(name: "page", value: "\(page)"), URLQueryItem(name: "per_page", value: "\(perPage)")]
        let trimmed = search.trimmingCharacters(in: .whitespacesAndNewlines)
        if !trimmed.isEmpty {
            items.append(URLQueryItem(name: "q", value: trimmed))
        }
        switch kind {
        case .toRemove:
            return Endpoint(path: "mobile/warehouses/\(warehouseID)/empty-location-org-stocks", queryItems: items)
        case .removed:
            return Endpoint(path: "mobile/warehouses/\(warehouseID)/removed-empty-location-org-stocks", queryItems: items)
        }
    }

    static func mobileLocationStockMovements(id: Int, page: Int, perPage: Int) -> Endpoint {
        Endpoint(path: "mobile/locations/\(id)/stock-movements", queryItems: [
            URLQueryItem(name: "page", value: "\(page)"),
            URLQueryItem(name: "per_page", value: "\(perPage)"),
        ])
    }

    static func mobileLocationAudit(id: Int, counts: [MobileLocationAuditCount], clientRequestID: String? = nil, isWarningConfirmed: Bool = false) -> Endpoint {
        .jsonBody("mobile/locations/\(id)/audit", method: .post, MobileLocationAuditBody(counts: counts, clientRequestId: clientRequestID, confirmCountWarning: isWarningConfirmed))
    }

    static func mobileLocationMoveAll(id: Int, targetID: Int, removeAfterMove: Bool, clientRequestID: String? = nil) -> Endpoint {
        .jsonBody(
            "mobile/locations/\(id)/move-all",
            method: .post,
            MobileMoveAllBody(locationId: targetID, removeAfterMove: removeAfterMove, reason: MobileStockMovementReason.transfer, clientRequestId: clientRequestID)
        )
    }

    static func mobileLocationMoveSome(id: Int, targetID: Int, orgStocks: [MobileMovedOrgStock], clientRequestID: String? = nil) -> Endpoint {
        .jsonBody(
            "mobile/locations/\(id)/move-some",
            method: .post,
            MobileMoveSomeBody(locationId: targetID, orgStocks: orgStocks, reason: MobileStockMovementReason.transfer, clientRequestId: clientRequestID)
        )
    }

    static func mobileLocationRemoveOrgStocks(id: Int, orgStockIDs: [Int]) -> Endpoint {
        .jsonBody("mobile/locations/\(id)/remove-org-stocks", method: .post, MobileRemoveOrgStocksBody(orgStockIds: orgStockIDs))
    }

    static func mobileLocationOrgStockUpdate(linkID: Int, update: MobileLocationOrgStockUpdate) -> Endpoint {
        .jsonBody("mobile/location-org-stocks/\(linkID)", method: .patch, update)
    }

    static func mobileLocationOrgStockPickingDefaults(linkID: Int, defaults: MobileLocationOrgStockPickingDefaults) -> Endpoint {
        .jsonBody("mobile/location-org-stocks/\(linkID)", method: .patch, defaults)
    }

    static func mobileEmptyLocationsRemoval(warehouseID: Int, enabled: Bool) -> Endpoint {
        .jsonBody("mobile/warehouses/\(warehouseID)/empty-locations-removal", method: .patch, MobileEmptyLocationsRemovalBody(enabled: enabled))
    }
}

extension APIClient {
    func fetchWarehouses() async throws -> [MobileWarehouse] {
        try await send(.mobileWarehouses, as: DataEnvelope<[MobileWarehouse]>.self).value
    }

    func fetchLocationsOverview(warehouseID: Int) async throws -> MobileLocationsOverview {
        try await send(.mobileLocationsOverview(warehouseID: warehouseID), as: DataEnvelope<MobileLocationsOverview>.self).value
    }

    func fetchWarehouseAreas(warehouseID: Int) async throws -> [MobileWarehouseArea] {
        try await send(.mobileWarehouseAreas(warehouseID: warehouseID), as: DataEnvelope<[MobileWarehouseArea]>.self).value
    }

    func fetchLocations(warehouseID: Int, query: MobileLocationsQuery) async throws -> MobileLocationsPage {
        try await send(.mobileLocations(warehouseID: warehouseID, query: query), as: MobileLocationsPage.self)
    }

    func fetchLocation(id: Int) async throws -> MobileLocation {
        try await send(.mobileLocation(id: id), as: DataEnvelope<MobileLocation>.self).value
    }

    func fetchEmptyLocationSlots(warehouseID: Int, kind: MobileEmptyLocationSlotsKind, search: String = "", page: Int = 1, perPage: Int = 50) async throws -> MobileEmptyLocationSlotsPage {
        try await send(.mobileEmptyLocationSlots(warehouseID: warehouseID, kind: kind, search: search, page: page, perPage: perPage), as: MobileEmptyLocationSlotsPage.self)
    }

    func fetchLocationStockMovements(id: Int, page: Int = 1, perPage: Int = 50) async throws -> MobileLocationMovementsPage {
        try await send(.mobileLocationStockMovements(id: id, page: page, perPage: perPage), as: MobileLocationMovementsPage.self)
    }

    func auditLocation(id: Int, counts: [MobileLocationAuditCount], clientRequestID: String? = nil, isWarningConfirmed: Bool = false) async throws -> MobileLocation {
        try await send(.mobileLocationAudit(id: id, counts: counts, clientRequestID: clientRequestID, isWarningConfirmed: isWarningConfirmed), as: DataEnvelope<MobileLocation>.self).value
    }

    func moveAllFromLocation(id: Int, targetID: Int, removeAfterMove: Bool, clientRequestID: String? = nil) async throws -> MobileLocation {
        try await send(
            .mobileLocationMoveAll(id: id, targetID: targetID, removeAfterMove: removeAfterMove, clientRequestID: clientRequestID),
            as: DataEnvelope<MobileLocation>.self
        ).value
    }

    func moveSomeFromLocation(id: Int, targetID: Int, orgStocks: [MobileMovedOrgStock], clientRequestID: String? = nil) async throws -> MobileLocation {
        try await send(
            .mobileLocationMoveSome(id: id, targetID: targetID, orgStocks: orgStocks, clientRequestID: clientRequestID),
            as: DataEnvelope<MobileLocation>.self
        ).value
    }

    func removeOrgStocks(fromLocation id: Int, orgStockIDs: [Int]) async throws -> MobileRemovedOrgStocks {
        try await send(.mobileLocationRemoveOrgStocks(id: id, orgStockIDs: orgStockIDs), as: MobileRemovedOrgStocks.self)
    }

    func updateLocationOrgStock(linkID: Int, update: MobileLocationOrgStockUpdate) async throws -> MobileLocation {
        try await send(.mobileLocationOrgStockUpdate(linkID: linkID, update: update), as: DataEnvelope<MobileLocation>.self).value
    }

    func setPickingDefaults(linkID: Int, defaults: MobileLocationOrgStockPickingDefaults) async throws {
        _ = try await send(.mobileLocationOrgStockPickingDefaults(linkID: linkID, defaults: defaults))
    }

    func updateEmptyLocationsRemoval(warehouseID: Int, enabled: Bool) async throws -> MobileEmptyLocationsRemoval {
        try await send(.mobileEmptyLocationsRemoval(warehouseID: warehouseID, enabled: enabled), as: DataEnvelope<MobileEmptyLocationsRemoval>.self).value
    }
}
