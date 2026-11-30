import Foundation
import Observation

struct ResumableScreen: Hashable, Sendable {
    let title: String
    let requirement: ShellAccessRequirement

    init(_ title: String, _ requirement: ShellAccessRequirement) {
        self.title = title
        self.requirement = requirement
    }
}

extension ShellLink {
    var screenName: String {
        String(describing: self).replacing(/Aiku\.\w+\./, with: "")
    }

    var resumable: ResumableScreen? {
        switch self {
        case .shell(.warehouseDashboard): ResumableScreen("Dashboard", .allStaff)
        case .goodsOut(.backlog): ResumableScreen("Goods out", .goodsOut)
        case .goodsOut(.deliveryNotes), .goodsOut(.deliveryNotesIn): ResumableScreen("Delivery notes", .goodsOut)
        case .dispatch(.pickingSessions): ResumableScreen("Picking sessions", .goodsOut)
        case .dispatch(.trolleys): ResumableScreen("Trolleys", .goodsOut)
        case .dispatch(.pickedBays): ResumableScreen("Picked bays", .goodsOut)
        case .goodsIn(.backlog): ResumableScreen("Goods in", .goodsIn)
        case .goodsIn(.stockDeliveries), .goodsIn(.stockDeliveriesIn), .goodsIn(.stockDeliveriesFiltered): ResumableScreen("Stock deliveries", .goodsIn)
        case .goodsIn(.returns), .goodsIn(.returnsIn): ResumableScreen("Returns", .returns)
        case .fulfilment(.deliveries): ResumableScreen("Fulfilment deliveries", .fulfilment)
        case .fulfilment(.returns): ResumableScreen("Fulfilment returns", .fulfilment)
        case .fulfilment(.pallets): ResumableScreen("Stored pallets", .fulfilment)
        case .fulfilment(.storedItems): ResumableScreen("Stored items", .fulfilment)
        case .inventory(.dashboard): ResumableScreen("Inventory", .inventory)
        case .inventory(.families): ResumableScreen("SKO families", .inventory)
        case .inventory(.skos), .inventory(.skosIn): ResumableScreen("SKOs", .inventory)
        case .locations(.warehouse): ResumableScreen("Locations", .locations)
        case .locations(.areas): ResumableScreen("Areas", .locations)
        case .locations(.locations): ResumableScreen("Locations", .locations)
        case .clocking(.clocking): ResumableScreen("Clocking", .allStaff)
        case .clocking(.timesheets): ResumableScreen("Timesheets", .allStaff)
        case .clocking(.leave): ResumableScreen("Leave", .allStaff)
        case .clocking(.adjustments): ResumableScreen("Clocking adjustment", .allStaff)
        case .clocking(.overtime): ResumableScreen("Overtime", .allStaff)
        case .clocking(.calendar): ResumableScreen("Calendar", .allStaff)
        default: nil
        }
    }
}

struct LastScreenOwner: Hashable, Sendable {
    let userID: Int
    let warehouseID: Int

    init?(userID: Int?, warehouseID: Int?) {
        guard let userID, userID > 0, let warehouseID else { return nil }
        self.userID = userID
        self.warehouseID = warehouseID
    }
}

struct ResumeTarget: Hashable, Sendable {
    let title: String
    let link: ShellLink
}

@MainActor
@Observable
final class LastScreenStore {
    static let shared = LastScreenStore()

    private static let opensOnLastScreenKey = "start.opensOnLastScreen"

    private(set) var screenName: String?
    private var lastLink: ShellLink?
    @ObservationIgnored private var owner: LastScreenOwner?
    @ObservationIgnored private let defaults: UserDefaults

    var opensOnLastScreen: Bool {
        didSet { defaults.set(opensOnLastScreen, forKey: Self.opensOnLastScreenKey) }
    }

    init(defaults: UserDefaults = .standard) {
        self.defaults = defaults
        opensOnLastScreen = defaults.bool(forKey: Self.opensOnLastScreenKey)
    }

    func show(_ owner: LastScreenOwner?) {
        self.owner = owner
        lastLink = owner.flatMap { defaults.data(forKey: Self.key($0)) }.flatMap { try? JSONDecoder().decode(ShellLink.self, from: $0) }
    }

    func showed(_ tab: MainTab) {
        screenName = String(describing: tab)
    }

    func opened(_ link: ShellLink) {
        screenName = link.screenName
        guard let owner, link.resumable != nil, link != lastLink, let saved = try? JSONEncoder().encode(link) else { return }
        defaults.set(saved, forKey: Self.key(owner))
        lastLink = link
    }

    func target(for modules: ModuleAccess) -> ResumeTarget? {
        guard let lastLink, let screen = lastLink.resumable, screen.requirement.isMet(by: modules) else { return nil }
        return ResumeTarget(title: screen.title, link: lastLink)
    }

    private static func key(_ owner: LastScreenOwner) -> String {
        "start.lastScreen.\(owner.userID).\(owner.warehouseID)"
    }
}
