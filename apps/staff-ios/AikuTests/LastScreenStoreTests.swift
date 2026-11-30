import Foundation
import Testing
@testable import Aiku

@MainActor
struct LastScreenStoreTests {
    private func withDefaults(_ run: (UserDefaults) throws -> Void) throws {
        let suite = "last-screen-tests-\(UUID().uuidString)"
        let defaults = try #require(UserDefaults(suiteName: suite))
        defer { defaults.removePersistentDomain(forName: suite) }
        try run(defaults)
    }

    @Test func theLastListComesBackWithItsFilterAfterARestart() throws {
        try withDefaults { defaults in
            let owner = try #require(LastScreenOwner(userID: 291, warehouseID: 1))
            let filter = GoodsInDeliveryFilter(source: .agents, search: "SD-1", sort: .supplier, dates: ListDateRange(from: Date(timeIntervalSince1970: 1_700_000_000), to: nil))
            let store = LastScreenStore(defaults: defaults)
            store.show(owner)
            store.opened(.goodsOut(.deliveryNotesIn(state: .packed)))
            #expect(store.target(for: .everything) == ResumeTarget(title: "Delivery notes", link: .goodsOut(.deliveryNotesIn(state: .packed))))
            store.opened(.goodsIn(.stockDeliveriesFiltered(filter)))

            let restarted = LastScreenStore(defaults: defaults)
            #expect(restarted.target(for: .everything) == nil)
            restarted.show(owner)
            #expect(restarted.target(for: .everything) == ResumeTarget(title: "Stock deliveries", link: .goodsIn(.stockDeliveriesFiltered(filter))))
        }
    }

    @Test func recordsAndSettingsAreNotResumed() throws {
        try withDefaults { defaults in
            let store = LastScreenStore(defaults: defaults)
            store.opened(.inventory(.skos))
            #expect(store.target(for: .everything) == nil)

            store.show(LastScreenOwner(userID: 291, warehouseID: 1))
            store.opened(.inventory(.skos))
            store.opened(.goodsOut(.deliveryNoteID(id: 5)))
            store.opened(.shell(.profile))
            store.opened(.system(.conflicts))
            store.opened(.tab(.inbox))
            #expect(store.target(for: .everything)?.link == .inventory(.skos))
        }
    }

    @Test func eachUserAndWarehouseKeepsItsOwnScreen() throws {
        try withDefaults { defaults in
            let store = LastScreenStore(defaults: defaults)
            store.show(LastScreenOwner(userID: 291, warehouseID: 1))
            store.opened(.locations(.areas))
            store.show(LastScreenOwner(userID: 291, warehouseID: 2))
            #expect(store.target(for: .everything) == nil)
            store.show(LastScreenOwner(userID: 13, warehouseID: 1))
            #expect(store.target(for: .everything) == nil)
            store.show(LastScreenOwner(userID: 291, warehouseID: 1))
            #expect(store.target(for: .everything)?.title == "Areas")
            #expect(LastScreenOwner(userID: nil, warehouseID: 1) == nil)
            #expect(LastScreenOwner(userID: 291, warehouseID: nil) == nil)
        }
    }

    @Test func aScreenTheUserMayNoLongerOpenIsNotOffered() throws {
        try withDefaults { defaults in
            let store = LastScreenStore(defaults: defaults)
            store.show(LastScreenOwner(userID: 291, warehouseID: 1))
            store.opened(.goodsIn(.returns))
            #expect(store.target(for: ModuleAccess(inventory: true, locations: true, goodsIn: true, returns: false, goodsOut: true, fulfilment: true)) == nil)
            #expect(store.target(for: ModuleAccess(inventory: false, locations: false, goodsIn: false, returns: true, goodsOut: false, fulfilment: false)) != nil)
            store.opened(.clocking(.leave))
            #expect(store.target(for: .nothing)?.title == "Leave")
        }
    }

    @Test func theStartScreenChoiceIsKept() throws {
        try withDefaults { defaults in
            let store = LastScreenStore(defaults: defaults)
            #expect(store.opensOnLastScreen == false)
            store.opensOnLastScreen = true
            #expect(LastScreenStore(defaults: defaults).opensOnLastScreen)
        }
    }
}
