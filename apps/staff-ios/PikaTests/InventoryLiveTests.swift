import Foundation
import Testing
@testable import Pika

private func decode<T: Decodable>(_ type: T.Type, _ json: String) throws -> T {
    let decoder = JSONDecoder()
    decoder.keyDecodingStrategy = .convertFromSnakeCase
    return try decoder.decode(T.self, from: Data(json.utf8))
}

private actor Calls {
    var audits: [[MobileOrgStockAuditCount]] = []
    var moves: [(Int, [MobileOrgStockMoveTarget])] = []
    var requestIDs: [String] = []
    var consumes: [(Int, MobileOrgStockConsumeBody)] = []
    var added: [MobileOrgStockAddLocationBody] = []
    var removed: [[Int]] = []
    var queries: [MobileOrgStocksQuery] = []
    var flows: [String?] = []

    func audit(_ counts: [MobileOrgStockAuditCount], _ requestID: String) {
        audits.append(counts)
        requestIDs.append(requestID)
    }

    func move(_ link: Int, _ targets: [MobileOrgStockMoveTarget], _ requestID: String) {
        moves.append((link, targets))
        requestIDs.append(requestID)
    }
    func consume(_ link: Int, _ body: MobileOrgStockConsumeBody) { consumes.append((link, body)) }
    func add(_ body: MobileOrgStockAddLocationBody) { added.append(body) }
    func remove(_ ids: [Int]) { removed.append(ids) }
    func query(_ query: MobileOrgStocksQuery) { queries.append(query) }
    func flow(_ flow: String?) { flows.append(flow) }
}

@MainActor
struct InventoryLiveTests {
    nonisolated private static let detailJSON = #"""
    {"id":74495,"code":"RDEO-04","name":"Patchouli Reed Diffuser","state":"active","state_label":"Active","family":{"id":5048,"code":"RDEO","name":"Essential Oil Reed Diffusers"},"barcode":"505579657613","unit_barcode":"5055796576135","packed_in":1,"is_on_demand":true,"note_to_pickers":" ","note_to_packers":"wrap twice","currency_code":"GBP","stock_value":103.6,"quantity_in_locations":100.5,"quantity_in_locations_label":"100.5","quantity_reserved":3,"quantity_reserved_label":"3","quantity_to_be_picked":0,"quantity_to_be_picked_label":"0","cover":{"days":30,"out_at":"2026-12-04T00:00:00+00:00","daily_usage":1.32},"locations":[{"location_org_stock_id":43286,"type":"picking","quantity":40.5,"quantity_label":"40.5","min_stock":12,"max_stock":48,"replenishment_stock":null,"is_default_wholesale":true,"is_default_dropshipping":true,"audited_at":"2024-05-28T12:49:28+00:00","location":{"id":24108,"code":"8v5","status":"operational","allow_stocks":true,"area":null}},{"location_org_stock_id":157741,"type":"storing","quantity":60,"quantity_label":"60","replenishment_stock":24,"audited_at":null,"location":{"id":45559,"code":"C-01","status":"operational","allow_stocks":true}}],"can":{"edit_stocks":false,"edit_locations":true}}
    """#

    nonisolated private static func detail() throws -> MobileOrgStockDetail {
        try decode(MobileOrgStockDetail.self, detailJSON)
    }

    nonisolated private static func written(_ message: String?) throws -> MobileOrgStockWriteResult {
        MobileOrgStockWriteResult(data: try detail(), result: .init(status: "done", message: message))
    }

    @Test func dashboardShowsTheWebFigures() async throws {
        let remote = try decode(MobileInventoryDashboard.self, #"{"currency_code":"GBP","stock_value":412345.6,"number_locations":1736,"number_empty_locations":546,"utilisation":0.6854838709677419,"number_current_org_stocks":6979,"number_abnormalities":2,"low_stock_audits":443,"replenishments_wholesale":4,"replenishments_dropshipping":1,"below_minimum_stock":0,"number_with_minimum_stock":1,"negative_stocks":144,"wrong_weights":1,"without_products":1652}"#)
        let feed = InventoryDashboardFeed(service: InventoryService(dashboard: { _ in remote }))

        await feed.load(warehouseID: 4)

        let summary = try #require(feed.summary)
        #expect(feed.loadedWarehouseID == 4)
        #expect(summary.currentSkos == 6979)
        #expect(summary.replenishmentsLabel == "Replenishments · dropshipping 1")
        #expect(summary.belowMinimumLabel == "Below minimum stock · of 1 SKO with a minimum")
        #expect(summary.stockValueLabel == "£412,346")
        #expect(summary.utilisationLine == "Location utilisation 69% · 1,190 of 1,736 locations used")
    }

    @Test func dashboardOfflineSaysItNeedsInternet() async {
        let feed = InventoryDashboardFeed(service: InventoryService(dashboard: { _ in throw APIError.offline }))

        await feed.load(warehouseID: 4)

        #expect(feed.summary == nil)
        #expect(feed.loadError?.message == "You need an internet connection to do this. Check the connection and try again.")
    }

    @Test func skoListSendsBucketFamilySortAndSearch() throws {
        var filter = InventoryLiveSkoFilter()
        filter.familyID = 27
        filter.sort = .stockValue
        let query = filter.query(scope: .abnormalities, search: " rose ")
        let items = Set(query.queryItems)

        #expect(items.contains(URLQueryItem(name: "bucket", value: "abnormality")))
        #expect(items.contains(URLQueryItem(name: "family_id", value: "27")))
        #expect(items.contains(URLQueryItem(name: "sort", value: "-stock_value")))
        #expect(items.contains(URLQueryItem(name: "q", value: "rose")))
        #expect(InventoryLiveSkoFilter().query(scope: .current, search: "").queryItems.contains { $0.name == "sort" } == false)
        #expect(filter.summary == "1 filter · sorted by stock value")
    }

    @Test func skoListFeedMapsRowsAndCounts() async throws {
        let page = try decode(MobileOrgStocksPage.self, #"{"data":[{"id":1,"code":"EO-01","name":"Lavender","state":"active","state_label":"Active","quantity_available":12.5,"quantity_available_label":"12.5","number_locations":2},{"id":2,"code":"EO-02","name":"Rose","state":"discontinuing","state_label":"Discontinuing","quantity_available":-3,"quantity_available_label":"-3","number_locations":1}],"meta":{"current_page":1,"last_page":3,"per_page":50,"total":120},"counts":{"current":6979,"discontinued":12,"abnormality":2,"all":7000},"currency_code":"GBP"}"#)
        let calls = Calls()
        let feed = InventorySkoListFeed(service: InventoryService(orgStocks: { _, query in
            await calls.query(query)
            return page
        }))
        let request = InventorySkoListRequest(warehouseID: 4, scope: .current, search: "eo", filter: InventoryLiveSkoFilter())

        await feed.reload(request)

        #expect(feed.items.map(\.reference) == ["EO-01", "EO-02"])
        #expect(feed.items[0].subtitle == "Lavender · 2 locations")
        #expect(feed.items[0].chip == nil)
        #expect(feed.items[0].quantityText == "12.5")
        #expect(feed.items[1].chip == Chip("Discontinuing", .warn))
        #expect(feed.items[1].subtitle == "Rose · 1 location")
        #expect(feed.counts.map { InventorySkoScope.discontinued.count(in: $0) } == 12)
        #expect(feed.hasMorePages)
        #expect(await calls.queries.first?.search == "eo")
    }

    @Test func negativeStockShowsOneRowPerSkoLocation() async throws {
        let page = try decode(MobileOrgStocksPage.self, #"{"data":[{"id":7,"code":"EO-07","name":"Mint","state":"active","state_label":"Active","quantity_available":-5,"quantity_available_label":"-5","number_locations":2,"location_org_stock_id":70,"location":{"id":1,"code":"A-01"},"location_quantity":-3.5},{"id":7,"code":"EO-07","name":"Mint","state":"active","state_label":"Active","quantity_available":-5,"quantity_available_label":"-5","number_locations":2,"location_org_stock_id":71,"location":{"id":2,"code":"B-02"},"location_quantity":"2"}],"meta":{"current_page":1,"last_page":1,"per_page":50,"total":2}}"#)
        let feed = InventorySkoListFeed(service: InventoryService(orgStocks: { _, _ in page }))

        await feed.reload(InventorySkoListRequest(warehouseID: 4, scope: .negative, search: "", filter: InventoryLiveSkoFilter()))

        #expect(feed.items.count == 2)
        #expect(Set(feed.items.map(\.id)).count == 2)
        #expect(feed.items.map(\.skoID) == [7, 7])
        #expect(feed.items[0].subtitle == "Mint")
        #expect(feed.items[0].quantityText == "-5")
        #expect(feed.items[0].location == InventorySkoListLocation(locationOrgStockID: 70, code: "A-01", quantityText: "−3.5", isNegative: true))
        #expect(feed.items[1].location == InventorySkoListLocation(locationOrgStockID: 71, code: "B-02", quantityText: "2", isNegative: false))
    }

    @Test func twoLocationsOfOneSkoStayTwoRowsAcrossPages() async throws {
        let row = #"{"id":7,"code":"EO-07","name":"Mint","state":"active","location_org_stock_id":%d,"location":{"id":%d,"code":"L-%d"},"location_quantity":-1}"#
        func page(_ number: Int, _ links: [Int]) throws -> MobileOrgStocksPage {
            let rows = links.map { String(format: row, $0, $0, $0) }.joined(separator: ",")
            return try decode(MobileOrgStocksPage.self, #"{"data":[\#(rows)],"meta":{"current_page":\#(number),"last_page":2,"per_page":1,"total":2}}"#)
        }
        let first = try page(1, [70])
        let second = try page(2, [70, 71])
        let feed = InventorySkoListFeed(service: InventoryService(orgStocks: { _, query in
            query.page == 1 ? first : second
        }))

        await feed.reload(InventorySkoListRequest(warehouseID: 4, scope: .negative, search: "", filter: InventoryLiveSkoFilter()))
        await feed.loadNextPage()

        #expect(feed.items.map { $0.location?.code } == ["L-70", "L-71"])
    }

    @Test func locationQuantitiesReadLikeAndroidWithoutGroupingAndTwoDecimals() {
        func line(_ quantity: Double) -> String? {
            InventoryLive.listLocation(MobileOrgStockRow(id: 1, code: "X", state: "active", locationOrgStockId: 9, location: .init(id: 1, code: "A"), locationQuantity: OptionalFlexibleDouble(quantity)))?.quantityText
        }

        #expect(line(-35907) == "−35907")
        #expect(line(-5536.714) == "−5536.71")
        #expect(line(-13.52) == "−13.52")
        #expect(line(1684) == "1684")
    }

    @Test func rowsWithoutALocationKeepTheLocationCount() throws {
        let item = InventoryLive.listItem(MobileOrgStockRow(id: 3, code: "X-1", name: "Odd", state: "active", numberLocations: 2), scope: .current)

        #expect(item.location == nil)
        #expect(item.subtitle == "Odd · 2 locations")
        #expect(item.id == InventorySkoListKey(skoID: 3, locationOrgStockID: nil))
    }

    @Test func abnormalitiesShowLastSeenWithoutStock() throws {
        let row = MobileOrgStockRow(id: 3, code: "X-1", name: "Odd", state: "abnormality", stateLabel: "Abnormality", lastSeenAt: "2026-11-02T10:00:00+00:00")
        let item = InventoryLive.listItem(row, scope: .abnormalities)

        #expect(item.chip == Chip("Abnormality", .danger))
        #expect(item.quantityText == nil)
        #expect(item.subtitle == "Odd · Last seen 02 Nov")
    }

    @Test func skoDetailMapsLocationsLabelsAndRights() throws {
        let sko = InventoryLive.sko(try Self.detail(), canEditStocks: true)

        #expect(sko.reference == "RDEO-04")
        #expect(sko.live?.id == 74495)
        #expect(sko.live?.stockLabel == "100.5")
        #expect(sko.live?.canEditStocks == false)
        #expect(sko.live?.familyTitle == "RDEO · Essential Oil Reed Diffusers")
        #expect(sko.pickerNote == nil)
        #expect(sko.packerNote == "wrap twice")
        #expect(sko.coverLabel == "30 days")
        #expect(sko.listChip == Chip("Active", .success))
        let picking = try #require(sko.location("8v5"))
        #expect(picking.quantity == 40.5)
        #expect(picking.quantityText == "40.5")
        #expect(picking.chip == Chip("Picking · Wholesale · Dropshipping", .info))
        #expect(picking.lastAudited == "28 May 2024")
        #expect(picking.auditedText() == "Last audited 28 May 2024")
        #expect(picking.footerLines() == ["Default for Wholesale · Dropshipping", "min 12 · max 48"])
        #expect(picking.unitsInTotalText(packedIn: sko.packedIn) == nil)
        let storing = try #require(sko.location("C-01"))
        #expect(storing.auditedText() == "Never audited")
        #expect(storing.footerLines() == ["replenish 24"])
        #expect(storing.chip == Chip("Storing", .neutral))
        #expect(sko.live?.stockQuantity == 100.5)
        #expect(sko.packedIn == 1)
        #expect(sko.unitsInTotalText() == nil)
    }

    @Test func skoFeedOpensAReferenceThroughTheList() async throws {
        let detail = try Self.detail()
        let page = MobileOrgStocksPage(data: [
            MobileOrgStockRow(id: 1, code: "RDEO-040", state: "active"),
            MobileOrgStockRow(id: 74495, code: "rdeo-04", state: "active"),
        ], meta: .init(currentPage: 1, lastPage: 1, perPage: 20, total: 2))
        let calls = Calls()
        let feed = InventorySkoFeed(warehouseID: 4, target: .reference("RDEO-04"), canEditStocks: true, service: InventoryService(
            orgStocks: { _, query in
                await calls.query(query)
                return page
            },
            orgStock: { _, id in
                #expect(id == 74495)
                return detail
            }
        ))

        await feed.load()

        #expect(feed.orgStockID == 74495)
        #expect(feed.sko?.reference == "RDEO-04")
        #expect(await calls.queries.first?.bucket == "all")
    }

    @Test func unknownReferenceIsNotFound() async {
        let feed = InventorySkoFeed(warehouseID: 4, target: .reference("NOPE"), canEditStocks: true, service: InventoryService(
            orgStocks: { _, _ in MobileOrgStocksPage(data: [], meta: .init(currentPage: 1, lastPage: 1, perPage: 20, total: 0)) }
        ))

        await feed.load()

        #expect(feed.isNotFound)
        #expect(feed.sko == nil)
    }

    @Test func auditSendsExactStockForUnchangedCountsAndReasonsForChanges() async throws {
        let detail = try Self.detail()
        let result = try Self.written("Stock count saved.")
        let calls = Calls()
        let feed = InventorySkoFeed(warehouseID: 4, target: .id(74495), canEditStocks: true, service: InventoryService(
            orgStock: { _, _ in detail },
            audit: { _, _, counts, requestID, _ in
                await calls.audit(counts, requestID)
                return result
            }
        ))
        await feed.load()

        let message = try await feed.audit(counted: ["8v5": 40.5, "C-01": 58], reasons: ["C-01": "damaged"])

        #expect(message == "Stock count saved.")
        #expect(await calls.audits.first == [
            MobileOrgStockAuditCount(locationOrgStockId: 43286, quantity: 40.5, seenQuantity: 40.5),
            MobileOrgStockAuditCount(locationOrgStockId: 157741, quantity: 58, reason: "damaged", seenQuantity: 60),
        ])
        #expect(UUID(uuidString: await calls.requestIDs.first ?? "") != nil)
    }

    @Test func auditingOneLocationLeavesTheOthersUnaudited() async throws {
        let detail = try Self.detail()
        let result = try Self.written("Stock count saved.")
        let calls = Calls()
        let feed = InventorySkoFeed(warehouseID: 4, target: .id(74495), canEditStocks: true, service: InventoryService(
            orgStock: { _, _ in detail },
            audit: { _, _, counts, requestID, _ in
                await calls.audit(counts, requestID)
                return result
            }
        ))
        await feed.load()

        _ = try await feed.audit(counted: ["C-01": 58], reasons: ["C-01": "damaged"])

        #expect(await calls.audits.first == [
            MobileOrgStockAuditCount(locationOrgStockId: 157741, quantity: 58, reason: "damaged", seenQuantity: 60),
        ])
    }

    @Test func aCountIsSentWithTheStockSeenWhenCountingNotWithALaterReload() throws {
        let sko = InventoryLive.sko(try Self.detail(), canEditStocks: true)

        let counts = InventoryLive.auditCounts(for: sko, counted: ["8v5": 38, "C-01": 60], reasons: ["8v5": "damaged", "C-01": "count_gain"], seen: [
            "8v5": InventoryLocationLink(linkID: 43286, locationID: 24108, exactQuantity: 38, quantityLabel: "38"),
            "C-01": InventoryLocationLink(linkID: 157741, locationID: 45559, exactQuantity: 55, quantityLabel: "55"),
        ])

        #expect(counts == [
            MobileOrgStockAuditCount(locationOrgStockId: 43286, quantity: 38, seenQuantity: 38),
            MobileOrgStockAuditCount(locationOrgStockId: 157741, quantity: 60, reason: "count_gain", seenQuantity: 55),
        ])
    }

    @Test func aRefusedCountShowsTheServersSentenceAndReloadsTheStock() async throws {
        let detail = try Self.detail()
        let changed = try decode(MobileOrgStockDetail.self, Self.detailJSON.replacingOccurrences(of: #""quantity":60,"quantity_label":"60""#, with: #""quantity":55,"quantity_label":"55""#))
        let calls = Calls()
        let refusal = APIError.validation(message: "The stock changed while you were counting.", code: nil)
        let feed = InventorySkoFeed(warehouseID: 4, target: .id(74495), canEditStocks: true, service: InventoryService(
            orgStock: { _, _ in await calls.audits.isEmpty ? detail : changed },
            audit: { _, _, counts, requestID, _ in
                await calls.audit(counts, requestID)
                throw refusal
            }
        ))
        await feed.load()

        await #expect(throws: refusal) {
            try await feed.audit(counted: ["C-01": 58], reasons: ["C-01": "damaged"])
        }
        #expect(feed.reloadsAfterRefusal == 1)
        #expect(feed.sko?.location("C-01")?.quantity == 55)
        #expect(InventoryLive.message(for: refusal) == "The stock changed while you were counting.")
    }

    @Test func anUnusualCountAsksFirstAndIsSentAgainAsConfirmed() async throws {
        let detail = try Self.detail()
        let result = try Self.written("Stock count saved.")
        let warning = APIError.validation(message: "This is far more than usual.", code: nil, fields: ["count_warning": ["This is far more than usual."]])
        let feed = InventorySkoFeed(warehouseID: 4, target: .id(74495), canEditStocks: true, service: InventoryService(
            orgStock: { _, _ in detail },
            audit: { _, _, _, _, isWarningConfirmed in
                guard isWarningConfirmed else { throw warning }
                return result
            }
        ))
        await feed.load()

        await #expect(throws: warning) {
            try await feed.audit(counted: ["C-01": 5_800], reasons: ["C-01": "count_gain"])
        }
        #expect(warning.countWarning == "This is far more than usual.")
        #expect(feed.reloadsAfterRefusal == 0)
        #expect(try await feed.audit(counted: ["C-01": 5_800], reasons: ["C-01": "count_gain"], isWarningConfirmed: true) == "Stock count saved.")
    }

    @Test func aMoveToSeveralLocationsNeverTakesMoreThanTheSourceHas() {
        let source = 2.916667

        #expect(InventoryMoveSplit.fitted([InventoryMoveTarget(code: "A", quantity: 2), InventoryMoveTarget(code: "B", quantity: 5)], inSource: source) == [
            InventoryMoveTarget(code: "A", quantity: 2), InventoryMoveTarget(code: "B", quantity: 0.916667),
        ])
        #expect(InventoryMoveSplit.exact([InventoryMoveTarget(code: "A", quantity: 1.333333), InventoryMoveTarget(code: "B", quantity: 1.583333)], inSource: source, packedIn: 12) == [
            InventoryMoveTarget(code: "A", quantity: 1.333333), InventoryMoveTarget(code: "B", quantity: 1.583334),
        ])
        #expect(InventoryMoveSplit.exact([InventoryMoveTarget(code: "A", quantity: 0.33)], inSource: source, packedIn: 3) == [InventoryMoveTarget(code: "A", quantity: 0.333333)])
        #expect(InventoryMoveSplit.exact([], inSource: source, packedIn: 12).isEmpty)
    }

    @Test func aMoveToSeveralLocationsIsOneRequest() async throws {
        let detail = try decode(MobileOrgStockDetail.self, Self.detailJSON.replacingOccurrences(of: #"],"can":"#, with: #",{"location_org_stock_id":99,"type":"storing","quantity":0,"location":{"id":7,"code":"D-02","status":"operational","allow_stocks":true}}],"can":"#))
        let calls = Calls()
        let feed = InventorySkoFeed(warehouseID: 4, target: .id(74495), canEditStocks: true, service: InventoryService(
            orgStock: { _, _ in detail },
            move: { link, targets, requestID in
                await calls.move(link, targets, requestID)
                return try Self.written(nil)
            }
        ))
        await feed.load()

        _ = try await feed.move(from: "8v5", targets: [InventoryMoveTarget(code: "C-01", quantity: 5), InventoryMoveTarget(code: "D-02", quantity: 2)])

        #expect(await calls.moves.count == 1)
        #expect(await calls.moves.first?.0 == 43286)
        #expect(await calls.moves.first?.1 == [
            MobileOrgStockMoveTarget(locationOrgStockId: 157741, quantity: 5),
            MobileOrgStockMoveTarget(locationOrgStockId: 99, quantity: 2),
        ])
    }

    @Test func fractionsOfAnSkoAreCountedMovedAndConsumedExactly() async throws {
        let detail = try Self.detail()
        let calls = Calls()
        let feed = InventorySkoFeed(warehouseID: 4, target: .id(74495), canEditStocks: true, service: InventoryService(
            orgStock: { _, _ in detail },
            audit: { _, _, counts, requestID, _ in
                await calls.audit(counts, requestID)
                return try Self.written("Stock count saved.")
            },
            move: { link, targets, requestID in
                await calls.move(link, targets, requestID)
                return try Self.written(nil)
            },
            consume: { link, body in
                await calls.consume(link, body)
                return try Self.written(nil)
            }
        ))
        await feed.load()

        _ = try await feed.audit(counted: ["8v5": 39.5], reasons: ["8v5": "damaged"])
        _ = try await feed.move(from: "8v5", targets: [InventoryMoveTarget(code: "C-01", quantity: 40.5)])
        _ = try await feed.consume(location: "8v5", quantity: 0.5, note: "")

        #expect(await calls.audits.first == [MobileOrgStockAuditCount(locationOrgStockId: 43286, quantity: 39.5, reason: "damaged", seenQuantity: 40.5)])
        #expect(await calls.moves.first?.1 == [MobileOrgStockMoveTarget(locationOrgStockId: 157741, quantity: 40.5)])
        #expect(await calls.consumes.first?.1 == MobileOrgStockConsumeBody(quantity: 0.5, note: nil))
    }

    @MainActor
    @Test func steppingAFractionStaysExactAndNeverLeavesTheRange() {
        var value = 13.7
        for _ in 0..<13 {
            value = DecimalQuantityStepper.clean(min(13.7, max(0, value - 1)))
        }
        #expect(value == 0.7)
        #expect(DecimalQuantityStepper.clean(13.7 - 13) == 0.7)
        #expect(DecimalQuantityStepper.clean(min(13.7, max(0, 13.7 + 1))) == 13.7)
    }

    @MainActor
    @Test func anUntouchedFractionOrNegativeCountIsNoChange() throws {
        let sko = InventoryLive.sko(try Self.detail(), canEditStocks: true)
        let draft = InventoryAuditDraft(sko: sko)
        #expect(draft.changedLocations(in: sko).isEmpty)
        #expect(StockConfirmText.auditLine("8v5", wasText: "40 ¹⁄₂", counted: 40.5, was: 40.5, packedIn: nil) == "8v5: 40 ¹⁄₂, no change")
    }

    @Test func stockEditsUseTheLocationLinks() async throws {
        let detail = try Self.detail()
        let calls = Calls()
        let feed = InventorySkoFeed(warehouseID: 4, target: .id(74495), canEditStocks: true, service: InventoryService(
            orgStock: { _, _ in detail },
            move: { link, targets, requestID in
                await calls.move(link, targets, requestID)
                return try Self.written("Moved 5 from 8v5.")
            },
            consume: { link, body in
                await calls.consume(link, body)
                return try Self.written(nil)
            },
            addLocation: { _, _, body in
                await calls.add(body)
                return try Self.written("Added to A-01 as the picking location; 8v5 is now storing.")
            },
            removeLocations: { _, _, ids in
                await calls.remove(ids)
                return try Self.written(nil)
            }
        ))
        await feed.load()

        #expect(try await feed.move(from: "8v5", targets: [InventoryMoveTarget(code: "C-01", quantity: 5)]) == "Moved 5 from 8v5.")
        #expect(try await feed.consume(location: "C-01", quantity: 2, note: "  ") == "Consumption recorded")
        let option = InventoryLocationOption(code: "A-01", detail: "empty", locationID: 900)
        #expect(try await feed.addLocation(option, type: .picking) == "Added to A-01 as the picking location; 8v5 is now storing.")
        #expect(try await feed.removeLocations(["C-01", "8v5"]) == "2 locations removed")

        #expect(await calls.moves.first?.0 == 43286)
        #expect(UUID(uuidString: await calls.requestIDs.first ?? "") != nil)
        #expect(await calls.moves.first?.1 == [MobileOrgStockMoveTarget(locationOrgStockId: 157741, quantity: 5)])
        #expect(await calls.consumes.first?.0 == 157741)
        #expect(await calls.consumes.first?.1 == MobileOrgStockConsumeBody(quantity: 2, note: nil))
        #expect(await calls.added == [MobileOrgStockAddLocationBody(locationId: 900, type: "picking")])
        #expect(await calls.removed == [[43286, 157741]])
    }

    @Test func refusedEditShowsTheServerMessage() async throws {
        let detail = try Self.detail()
        let feed = InventorySkoFeed(warehouseID: 4, target: .id(74495), canEditStocks: true, service: InventoryService(
            orgStock: { _, _ in detail },
            addLocation: { _, _, _ in throw APIError.validation(message: "This location is not operational.", code: nil) }
        ))
        await feed.load()

        await #expect(throws: APIError.self) {
            try await feed.addLocation(InventoryLocationOption(code: "Z", detail: "", locationID: 1), type: .storing)
        }
        #expect(InventoryLive.message(for: APIError.validation(message: "This location is not operational.", code: nil)) == "This location is not operational.")
        await #expect(throws: InventoryStockError.locationAlreadyAssigned("C-01")) {
            try await feed.addLocation(InventoryLocationOption(code: "C-01", detail: "", locationID: 45559), type: .storing)
        }
    }

    @Test func reasonsKeepTheirKeysAndTheWebOrder() throws {
        let data = Data(#"{"data":{"increase":{"supplier_over":"Supplier Over","count_gain":"Count Gain (Stock Found)","recount":"Recount Correction"},"decrease":{"lost":"Lost","count_short":"Count Shortage"},"transfer":{"transfer":"Transfer"}}}"#.utf8)
        let reasons = try MobileStockMovementReasons.decode(from: data)

        #expect(reasons.increase.map(\.value) == ["count_gain", "recount", "supplier_over"])
        #expect(reasons.decrease.map(\.value) == ["count_short", "lost"])
        #expect(InventoryLive.reasonChoices(reasons, change: -2).map(\.title) == ["Count Shortage", "Lost"])
        #expect(InventoryLive.reasonChoices(reasons, change: 0).isEmpty)
    }

    @Test func reasonsLoadedOnOneSkoStillWorkOfflineOnAnotherAsOnAndroid() async throws {
        let reasons = MobileStockMovementReasons(
            increase: [MobileStockMovementReasonOption(value: "count_gain", label: "Count Gain")],
            decrease: [MobileStockMovementReasonOption(value: "count_short", label: "Count Shortage")]
        )
        let memory = StockMovementReasonsMemory()
        let online = InventorySkoFeed(warehouseID: 4, target: .id(1), canEditStocks: true, service: InventoryService(reasons: { reasons }), reasonsMemory: memory)
        let offline = InventorySkoFeed(warehouseID: 4, target: .id(2), canEditStocks: true, service: InventoryService(reasons: { throw APIError.offline }), reasonsMemory: memory)

        await online.loadReasons()
        await offline.loadReasons()

        #expect(memory.reasons == reasons)
        #expect(offline.reasons == reasons)
        #expect(offline.reasonsError == nil)
        #expect(offline.reasonChoices(change: 1).map(\.title) == ["Count Gain"])
    }

    @Test func withoutReasonsLoadedOnceAnOfflineAuditStillAsksForAConnection() async throws {
        let feed = InventorySkoFeed(warehouseID: 4, target: .id(2), canEditStocks: true, service: InventoryService(reasons: { throw APIError.offline }), reasonsMemory: StockMovementReasonsMemory())

        await feed.loadReasons()

        #expect(feed.reasons == nil)
        #expect(feed.reasonsError != nil)
    }

    @Test func theSkoPageShowsItsFiveMostRecentMovements() async throws {
        let detail = try Self.detail()
        let rows = (1...7).map { #"{"id":\#($0),"type":"audit","type_label":"Audit","flow":"audit","quantity":-2,"location":{"id":1,"code":"8v5"}}"# }.joined(separator: ",")
        let page = try decode(MobileOrgStockMovementsPage.self, #"{"data":[\#(rows)],"meta":{"current_page":1,"last_page":2,"per_page":5,"total":7}}"#)
        let feed = InventorySkoFeed(warehouseID: 4, target: .id(74495), canEditStocks: true, service: InventoryService(
            orgStock: { _, _ in detail },
            recentMovements: { _, _ in page }
        ))

        await feed.load()

        #expect(feed.recentMovements?.count == 5)
        #expect(feed.recentMovements?.first?.title == "8v5")
    }

    @Test func movementsFilterByFlowAndReadAsRows() async throws {
        let page = try decode(MobileOrgStockMovementsPage.self, #"{"data":[{"id":9,"date":"2026-11-16T10:22:00+00:00","type":"audit","type_label":"Audit","flow":"audit","quantity":-2,"quantity_label":"-2","running_quantity_org_stock":98,"location":{"id":1,"code":"8v5"},"reason":"damaged","reason_label":"Damaged","note":null,"parent_reference":null,"user":{"id":3,"name":"Jo K."}}],"meta":{"current_page":1,"last_page":1,"per_page":50,"total":1}}"#)
        let calls = Calls()
        let feed = InventoryMovementsFeed(warehouseID: 4, target: .id(74495), skoCode: "RDEO-04", service: InventoryService(movements: { _, _, flow, _ in
            await calls.flow(flow)
            return page
        }))

        await feed.reload(.audit)

        #expect(await calls.flows == ["audit"])
        let row = try #require(feed.items.first)
        #expect(row.title == "8v5")
        #expect(row.chip == Chip("Audit −2", .warn))
        #expect(row.subtitle.hasPrefix("Damaged · Jo K. · 16 Nov"))
        #expect(row.subtitle.hasSuffix("running 98"))
        #expect(InventoryHistoryFilter.all.flow == nil)
    }

    @Test func locationSearchSkipsLocationsTheSkoIsAlreadyIn() async throws {
        let detail = try Self.detail()
        let locations = try decode([MobileLocation].self, #"[{"id":45559,"code":"C-01","status":"operational","area":null,"allow_stocks":true,"allow_fulfilment":false,"allow_dropshipping":false,"is_goods_out":false,"keep_empty_org_stocks":false,"max_weight":null,"max_volume":null,"number_org_stock_slots":1,"number_empty_stock_slots":0,"number_pallets":0,"stock_value":0,"audited_at":null},{"id":7,"code":"C-02","status":"operational","area":{"id":1,"code":"C","name":"Bulk"},"allow_stocks":true,"allow_fulfilment":false,"allow_dropshipping":false,"is_goods_out":false,"keep_empty_org_stocks":false,"max_weight":null,"max_volume":null,"number_org_stock_slots":0,"number_empty_stock_slots":0,"number_pallets":0,"stock_value":0,"audited_at":null},{"id":8,"code":"C-03","status":"operational","area":null,"allow_stocks":false,"allow_fulfilment":false,"allow_dropshipping":false,"is_goods_out":false,"keep_empty_org_stocks":false,"max_weight":null,"max_volume":null,"number_org_stock_slots":0,"number_empty_stock_slots":0,"number_pallets":0,"stock_value":0,"audited_at":null}]"#)
        let feed = InventorySkoFeed(warehouseID: 4, target: .id(74495), canEditStocks: true, service: InventoryService(
            orgStock: { _, _ in detail },
            findLocations: { _, _ in locations }
        ))
        await feed.load()

        let options = try await feed.locationOptions(search: "C-0")

        #expect(options == [InventoryLocationOption(code: "C-02", detail: "Area Bulk · empty", locationID: 7)])
        #expect(try await feed.locationOptions(search: " ").isEmpty)
    }

    @Test func aScanOnTheSkoListOpensTheSkoAikuFinds() async {
        let feed = InventorySkoListFeed(service: InventoryService(scan: { _, code in
            MobileScanResult(code: code, type: "sko", sko: MobileScannedSko(id: 74495, code: "RDEO-04"))
        }))

        #expect(await feed.lookUpScan(" 505579657613 ", warehouseID: 4) == .open(id: 74495))
        #expect(feed.lookingUpCode == nil)
    }

    @Test func aScanOnTheSkoListWithNoSkoShowsNoMatch() async {
        let location = InventorySkoListFeed(service: InventoryService(scan: { _, code in
            MobileScanResult(code: code, type: "location", location: MobileScannedLocation(id: 3, code: "B-01"))
        }))
        let unknown = InventorySkoListFeed(service: InventoryService(scan: { _, _ in throw APIError.http(statusCode: 404) }))
        let offline = InventorySkoListFeed(service: InventoryService(scan: { _, _ in throw APIError.offline }))

        #expect(await location.lookUpScan("B-01", warehouseID: 4) == .noMatch(code: "B-01"))
        #expect(await unknown.lookUpScan("5060000000000", warehouseID: 4) == .noMatch(code: "5060000000000"))
        #expect(await offline.lookUpScan("5060", warehouseID: 4) == .failed(code: "5060", message: "Couldn’t look up 5060 · no connection"))
    }

    @Test func aScannedLocationIsPickedToAddUnlessTheSkoIsAlreadyThere() async throws {
        let detail = try Self.detail()
        let feed = InventorySkoFeed(warehouseID: 4, target: .id(74495), canEditStocks: true, service: InventoryService(
            orgStock: { _, _ in detail },
            scan: { _, code in
                code == "c-01"
                    ? MobileScanResult(code: code, type: "location", location: MobileScannedLocation(id: 45559, code: "C-01"))
                    : MobileScanResult(code: code, type: "location", location: MobileScannedLocation(id: 900, code: "D-01"))
            }
        ))
        await feed.load()

        #expect(await feed.scannedLocationOption("d-01") == .found(InventoryLocationOption(code: "D-01", detail: "", locationID: 900)))
        #expect(await feed.scannedLocationOption("c-01") == .failed(message: "C-01 is already a location of this SKO."))
    }
}
