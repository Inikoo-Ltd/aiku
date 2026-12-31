import Foundation
import Testing
@testable import Pika

private actor AuditCalls {
    var counts: [[MobileOrgStockAuditCount]] = []
    var reasonAttempts = 0

    func record(_ sent: [MobileOrgStockAuditCount]) {
        counts.append(sent)
    }

    func nextReasonAttempt() -> Int {
        reasonAttempts += 1
        return reasonAttempts
    }
}

@MainActor
struct InventoryParityTests {
    nonisolated private static let detailJSON = #"""
    {"id":74495,"code":"RDEO-04","name":"Patchouli Reed Diffuser","state":"active","packed_in":1,"quantity_in_locations":100,"locations":[{"location_org_stock_id":43286,"type":"picking","quantity":40,"location":{"id":24108,"code":"8v5"}},{"location_org_stock_id":157741,"type":"storing","quantity":60,"location":{"id":45559,"code":"C-01"}}]}
    """#

    nonisolated private static func detail() throws -> MobileOrgStockDetail {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        return try decoder.decode(MobileOrgStockDetail.self, from: Data(detailJSON.utf8))
    }

    private var rose: InventorySko {
        InventoryFixtures.skos.first { $0.reference == "SKO-00733" }!
    }

    @Test func theAuditNoteIsSentWithEveryCountAsOnAndroid() async throws {
        let detail = try Self.detail()
        let calls = AuditCalls()
        let feed = InventorySkoFeed(warehouseID: 4, target: .id(74495), canEditStocks: true, service: InventoryService(
            orgStock: { _, _ in detail },
            audit: { _, _, counts, _, _ in
                await calls.record(counts)
                return MobileOrgStockWriteResult(data: detail)
            }
        ))
        await feed.load()

        _ = try await feed.audit(counted: ["8v5": 40, "C-01": 58], reasons: ["C-01": "damaged"], note: "  Broken box ")

        #expect(await calls.counts.first == [
            MobileOrgStockAuditCount(locationOrgStockId: 43286, quantity: 40, note: "Broken box", seenQuantity: 40.5),
            MobileOrgStockAuditCount(locationOrgStockId: 157741, quantity: 58, reason: "damaged", note: "Broken box", seenQuantity: 60),
        ])
    }

    @Test func anEmptyAuditNoteIsLeftOut() {
        let counts = InventoryLive.auditCounts(for: rose, counted: [:], reasons: [:], note: "   ")

        #expect(counts.allSatisfy { $0.note == nil })
    }

    @Test func theConsumptionConfirmSaysHowMuchComesOutOfWhere() {
        #expect(StockConfirmText.consumeSummary(quantity: 2, skoReference: "RDEO-04", location: "8v5", packedIn: nil) == "2 of RDEO-04 will be taken out of 8v5.")
    }

    @Test func moveNeedsTwoLocationsAndConsumeOneAsOnAndroid() {
        var one = rose
        one.locations = [rose.locations[1]]
        var none = rose
        none.locations = []

        #expect(rose.offersMove)
        #expect(rose.offersConsume)
        #expect(!one.offersMove)
        #expect(one.offersConsume)
        #expect(!none.offersMove)
        #expect(!none.offersConsume)
    }

    @Test func theFilterRowNamesTheFamilyOrCountsTheFilters() {
        var family = InventoryLiveSkoFilter()
        family.familyID = 27
        family.familyCode = "RDEO"
        family.stockStatus = "low"
        family.sort = .name
        var filters = InventoryLiveSkoFilter()
        filters.stockStatus = "low"
        filters.locationType = "picking"

        #expect(InventoryLiveSkoFilter().activeParts.isEmpty)
        #expect(family.activeParts == ["RDEO", "sorted"])
        #expect(filters.activeParts == ["2 filters"])
    }

    @Test func theAbnormalitiesBucketIsSearchedToo() {
        let request = InventorySkoListRequest(warehouseID: 4, scope: .abnormalities, search: "rose", filter: InventoryLiveSkoFilter())

        #expect(request.query(page: 1, perPage: 50).search == "rose")
    }

    @Test func reasonsThatFailedToLoadCanBeTriedAgain() async {
        let calls = AuditCalls()
        let reasons = MobileStockMovementReasons(increase: [MobileStockMovementReasonOption(value: "count_gain", label: "Count Gain")], decrease: [])
        let feed = InventorySkoFeed(warehouseID: 4, target: .id(1), canEditStocks: true, service: InventoryService(reasons: {
            if await calls.nextReasonAttempt() == 1 {
                throw APIError.offline
            }
            return reasons
        }), reasonsMemory: StockMovementReasonsMemory())

        await feed.loadReasons()
        #expect(feed.reasonsError != nil)

        await feed.loadReasons()
        #expect(feed.reasonsError == nil)
        #expect(feed.reasonChoices(change: 1).map(\.title) == ["Count Gain"])
    }
}
