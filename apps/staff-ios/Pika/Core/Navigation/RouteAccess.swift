import Foundation

enum RouteAbility: String, Equatable, Sendable {
    case viewLocations = "view_locations"
    case viewInventory = "view_inventory"
    case viewGoodsIn = "view_goods_in"
    case viewReturns = "view_returns"
    case viewGoodsOut = "view_goods_out"
    case pickAndPack = "pick_and_pack"
    case viewFulfilment = "view_fulfilment"

    func isGranted(by abilities: MobileWarehouse.Abilities) -> Bool {
        switch self {
        case .viewLocations: abilities.viewLocations
        case .viewInventory: abilities.viewInventory
        case .viewGoodsIn: abilities.viewGoodsIn
        case .viewReturns: abilities.viewReturns
        case .viewGoodsOut: abilities.viewGoodsOut
        case .pickAndPack: abilities.pickAndPack
        case .viewFulfilment: abilities.viewFulfilment
        }
    }

    func isGranted(by modules: ModuleAccess) -> Bool {
        switch self {
        case .viewLocations: modules.locations
        case .viewInventory: modules.inventory
        case .viewGoodsIn: modules.goodsIn
        case .viewReturns: modules.returns
        case .viewGoodsOut, .pickAndPack: modules.goodsOut
        case .viewFulfilment: modules.fulfilment
        }
    }
}

struct RouteRequirement: Equatable, Sendable {
    let ability: RouteAbility
    let module: String

    var missingPermission: String { ability.rawValue }

    func isMet(abilities: MobileWarehouse.Abilities?, modules: ModuleAccess) -> Bool {
        if let abilities {
            return ability.isGranted(by: abilities)
        }
        return ability.isGranted(by: modules)
    }

    static let locations = RouteRequirement(ability: .viewLocations, module: "Locations")
    static let inventory = RouteRequirement(ability: .viewInventory, module: "Inventory")
    static let goodsIn = RouteRequirement(ability: .viewGoodsIn, module: "Goods in")
    static let returns = RouteRequirement(ability: .viewReturns, module: "Goods in")
    static let goodsOut = RouteRequirement(ability: .viewGoodsOut, module: "Goods out")
    static let pickAndPack = RouteRequirement(ability: .pickAndPack, module: "Goods out")
    static let fulfilment = RouteRequirement(ability: .viewFulfilment, module: "Fulfilment")
}

enum RouteAccess {
    static func requirement(for route: LocationsRoute) -> RouteRequirement {
        .locations
    }

    static func requirement(for route: InventoryRoute) -> RouteRequirement {
        .inventory
    }

    static func requirement(for route: GoodsInRoute) -> RouteRequirement {
        switch route {
        case .backlog, .stockDeliveries, .stockDeliveriesIn, .stockDeliveriesFiltered, .stockDelivery, .checkScan, .placeItem:
            .goodsIn
        case .returns, .returnsIn, .returnDetail:
            .returns
        }
    }

    static func requirement(for route: GoodsOutRoute) -> RouteRequirement {
        switch route {
        case .scanToPick, .addShipment:
            .pickAndPack
        case .backlog, .deliveryNotes, .deliveryNotesIn, .deliveryNote, .deliveryNoteID, .fastPicking, .askCRM, .externalShipment, .onlineOnly:
            .goodsOut
        }
    }

    static func requirement(for route: DispatchRoute) -> RouteRequirement {
        .goodsOut
    }

    static func requirement(for route: FulfilmentRoute) -> RouteRequirement {
        .fulfilment
    }
}
