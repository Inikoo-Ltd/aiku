import Foundation
import Testing
@testable import Pika

@MainActor
struct FulfilmentReturnsAPITests {
    private final class RecordingTransport: HTTPTransport, @unchecked Sendable {
        let responses: [String: String]
        let refusals: [String: String]
        private let lock = NSLock()
        private var recorded: [URLRequest] = []
        private var statuses: [String: (Int, String)] = [:]
        private var held: Set<String> = []
        private var waiting: [CheckedContinuation<Void, Never>] = []

        init(responses: [String: String], refusals: [String: String] = [:]) {
            self.responses = responses
            self.refusals = refusals
        }

        var requests: [URLRequest] {
            lock.withLock { recorded }
        }

        func fail(_ path: String, status: Int, body: String = "{}") {
            lock.withLock { statuses[path] = (status, body) }
        }

        func heal(_ path: String) {
            lock.withLock { statuses[path] = nil }
        }

        func hold(_ path: String) {
            lock.withLock { _ = held.insert(path) }
        }

        func release() {
            let resumed = lock.withLock {
                held.removeAll()
                defer { waiting.removeAll() }
                return waiting
            }
            resumed.forEach { $0.resume() }
        }

        func data(for request: URLRequest) async throws -> (Data, URLResponse) {
            let path = request.url!.path.replacingOccurrences(of: "/app/api/", with: "")
            let (isHeld, status) = lock.withLock {
                recorded.append(request)
                return (held.contains(path), statuses[path])
            }
            if isHeld {
                await withCheckedContinuation { continuation in
                    let stillHeld = lock.withLock {
                        guard held.contains(path) else { return false }
                        waiting.append(continuation)
                        return true
                    }
                    if !stillHeld {
                        continuation.resume()
                    }
                }
            }
            if let (status, failure) = status {
                return (Data(failure.utf8), HTTPURLResponse(url: request.url!, statusCode: status, httpVersion: nil, headerFields: nil)!)
            }
            if let refusal = refusals[path] {
                return (Data(refusal.utf8), HTTPURLResponse(url: request.url!, statusCode: 422, httpVersion: nil, headerFields: nil)!)
            }
            guard let body = responses[path] else {
                return (Data(), HTTPURLResponse(url: request.url!, statusCode: 404, httpVersion: nil, headerFields: nil)!)
            }
            return (Data(body.utf8), HTTPURLResponse(url: request.url!, statusCode: 200, httpVersion: nil, headerFields: nil)!)
        }
    }

    private static let itemsReturn = #"{"id":6385,"reference":"412170-awf-r1591","customer_reference":"PO-1","type":"stored_item","type_group":"items","type_label":"Stored items","platform":{"code":"shopify","name":"Shopify"},"state":"picking","state_label":"Picking","customer":{"id":7,"name":"Acme"},"is_collection":false,"collection_notes":null,"customer_notes":"Fragile","public_notes":null,"internal_notes":null,"picker":{"id":291,"name":"Andi"},"packer":null,"estimated_delivery_date":"2026-11-20","in_picking_session":false,"timeline":[{"state":"confirmed","label":"Confirmed","at":"2026-11-17T08:00:00+00:00"}],"counts":{"lines":1,"picked":0,"not_picked":0,"to_pick":1,"waiting_customer_service":0},"pallets":[],"stored_items":[{"stored_item":{"id":55,"reference":"SI-55","name":"Soap","barcode":"5055"},"quantity_ordered":10,"quantity_picked":2,"quantity_not_picked":0,"quantity_to_pick":8,"lines":[{"line_id":900,"pallet":{"id":49928,"reference":"P-1","customer_reference":"BX-1"},"location":{"id":7,"code":"4W11"},"quantity_ordered":10,"quantity_picked":2,"quantity_not_picked":0,"quantity_to_pick":8,"quantity_on_pallet":5,"state":"picking","state_label":"Picking","waiting_customer_service":false,"available_actions":[{"key":"pick","label":"Pick"},{"key":"not_picked","label":"Not picked"},{"key":"undo","label":"Undo"}]}],"other_pallets":[{"pallet_stored_item_id":77,"pallet":{"id":50000,"reference":"P-2","customer_reference":null},"location":{"id":8,"code":"4W12"},"quantity_available":6}]}],"inserts":{"total":0,"unprinted":0},"shipments":[],"parcels":[],"shipment_required":true,"dispatch_blocked":null,"can_scan":true,"available_actions":[]}"#

    private static let palletsReturn = #"{"id":6381,"reference":"000137-awf-r426","type":"pallet","type_group":"pallets","type_label":"Pallets","state":"picked","state_label":"Picked","is_collection":false,"in_picking_session":false,"counts":{"lines":2,"picked":1,"not_picked":1,"to_pick":0,"waiting_customer_service":1},"pallets":[{"line_id":10,"line_state":"picked","line_state_label":"Picked","waiting_customer_service":false,"pallet":{"id":1,"reference":"P-10","type":"pallet","type_label":"Pallet"},"location":null,"stored_items":[{"reference":"SI-1","name":"Soap","quantity":4}],"available_actions":[]},{"line_id":11,"line_state":"not_picked","line_state_label":"Not picked","waiting_customer_service":true,"pallet":{"id":2,"reference":"P-11"},"location":{"id":3,"code":"1A1"},"stored_items":[],"available_actions":[{"key":"undo","label":"Undo"}]}],"stored_items":[],"inserts":{"total":2,"unprinted":1},"shipments":[{"id":31,"shipper":"DPD","shipper_code":"dpd","tracking":"TRK1","trackings":["TRK1"],"tracking_urls":["https://track.example/TRK1"],"is_printable":true,"label":{"kind":"download","url":"https://app.aiku.test/x"},"can_delete":true}],"parcels":[{"weight":2.5,"dimensions":[30,20,10]}],"shipment_required":true,"dispatch_blocked":"Print the customer inserts first.","can_scan":false,"available_actions":[{"key":"add_shipment","label":"Add shipment"}]}"#

    private static func write(_ detail: String, status: String = "done", message: String = "Done", lineID: String = "null") -> String {
        #"{"data":"# + detail + #","result":{"status":""# + status + #"","message":""# + message + #"","line_id":"# + lineID + "}}"
    }

    private static let base = "mobile/warehouses/1/pallet-returns"

    private static let responses: [String: String] = [
        base: #"{"data":[{"id":6385,"reference":"412170-awf-r1591","customer_reference":null,"type":"stored_item","type_group":"items","type_label":"Stored items","platform":{"code":"shopify","name":"Shopify"},"state":"confirmed","state_label":"Confirmed","customer":{"id":7,"name":"Acme"},"number_pallets":1,"number_items":3,"date":"2026-11-17T08:00:00+00:00","picker":null,"is_collection":false}],"meta":{"current_page":1,"last_page":2,"per_page":50,"total":60},"counts":{"confirmed":40,"picking":3,"picked":2,"dispatched":900,"cancel":5,"active":45,"types":{"pallets":10,"items":35}}}"#,
        "\(base)/6385": #"{"data":"# + itemsReturn + "}",
        "\(base)/6381": #"{"data":"# + palletsReturn + "}",
        "\(base)/6385/start-picking": write(itemsReturn),
        "\(base)/6385/finish-picking": write(itemsReturn),
        "\(base)/6385/dispatch": write(itemsReturn),
        "\(base)/6385/lines/900/pick": write(itemsReturn, message: "Picked 3 × SI-55."),
        "\(base)/6385/lines/900/not-picked": write(itemsReturn),
        "\(base)/6385/lines/900/undo": write(itemsReturn),
        "\(base)/6385/pallet-stored-items/77/pick": write(itemsReturn),
        "\(base)/6385/scan": write(itemsReturn, status: "picked", message: "SI-55 picked", lineID: "900"),
        "\(base)/6381/parcels": write(palletsReturn),
        "\(base)/6381/leaving": write(palletsReturn, message: "This return will be shipped."),
        "\(base)/6381/addresses": #"{"data":[{"id":11,"lines":["1 High St","Bath"],"is_default_delivery":true,"is_selected":false},{"id":12,"lines":["2 Low St"],"is_default_delivery":false,"is_selected":true}]}"#,
        "\(base)/6381/shipments": write(palletsReturn, message: "Shipment added."),
        "\(base)/6381/shipments/31": write(palletsReturn),
        "\(base)/6381/shipments/31/print-label": write(palletsReturn, message: "Label sent to the printer."),
        "\(base)/6381/inserts/print": write(palletsReturn, message: "Inserts sent to the printer."),
        "\(base)/6381/shippers": #"{"data":[{"id":4,"code":"dpd","name":"DPD","trade_as":null,"api_shipper":"dpd","type":"api","needs_tracking":false,"is_locked_out":false},{"id":5,"code":"own","name":"Own van","trade_as":null,"api_shipper":null,"type":"manual","needs_tracking":false,"is_locked_out":false}],"directive":{"locked_shipper_id":null,"preferred_shipper_id":null,"locked_by":null,"can_override_lock":false,"tracking_channel":null}}"#,
        "\(base)/6381/shipments/31/label": "%PDF-1.4 label",
    ]

    private func client(refusals: [String: String] = [:]) -> (RecordingTransport, APIClient) {
        let transport = RecordingTransport(responses: Self.responses, refusals: refusals)
        let client = APIClient(
            configuration: AppConfiguration(apiBaseURL: URL(string: "https://app.aiku.test/app/api")!, mobileAppKey: "key"),
            transport: transport,
            tokenProvider: { "1|tok" }
        )
        return (transport, client)
    }

    private func body(_ request: URLRequest?) throws -> [String: Any] {
        let data = try #require(request?.httpBody)
        return try #require(try JSONSerialization.jsonObject(with: data) as? [String: Any])
    }

    private func live(
        _ id: Int,
        refusals: [String: String] = [:],
        makeRequestID: @escaping @Sendable () -> String = { "11111111-1111-4111-8111-111111111111" }
    ) async -> (PalletReturnLive, RecordingTransport) {
        let (transport, client) = client(refusals: refusals)
        let live = PalletReturnLive(warehouseID: 1, returnID: id, apiClient: client, makeRequestID: makeRequestID)
        await live.load()
        return (live, transport)
    }

    @Test func listSendsStateTypeAndSearchAndKeepsCounts() async throws {
        let (transport, client) = client()
        let feed = PalletReturnsFeed()
        feed.state = .confirmed
        feed.type = .items
        feed.search = " acme "

        await feed.reload(warehouseID: 1, apiClient: client)

        let items = transport.requests.first?.url.flatMap { URLComponents(url: $0, resolvingAgainstBaseURL: false)?.queryItems } ?? []
        #expect(items.contains(URLQueryItem(name: "state", value: "confirmed")))
        #expect(items.contains(URLQueryItem(name: "type", value: "items")))
        #expect(items.contains(URLQueryItem(name: "q", value: "acme")))
        #expect(PalletReturnStateFilter.active.count(in: feed.counts) == 45)
        #expect(PalletReturnTypeFilter.all.count(in: feed.counts) == 45)
        let row = try #require(feed.rows.first)
        #expect(row.customer?.name == "Acme")
        #expect(PalletReturnText.rowDetails(row) == ["Stored items", "from Shopify", "3 item lines"])
        #expect(PalletReturnText.rowDate(row, in: TimeZone(identifier: "UTC")!) == "17 Nov 2026")
        #expect(PalletReturnText.rowChip(row) == Chip("Confirmed", .neutral))
        #expect(feed.hasMorePages)
    }

    @Test func aFailedNextPageKeepsTheListAndRetriesThatPage() async throws {
        let (transport, client) = client()
        let feed = PalletReturnsFeed()
        await feed.reload(warehouseID: 1, apiClient: client)
        transport.fail(Self.base, status: 500)

        await feed.loadNextPage(apiClient: client)

        #expect(feed.nextPageError != nil)
        #expect(feed.loadError == nil)
        #expect(feed.rows.count == 1)
        #expect(feed.currentPage == 1)

        transport.heal(Self.base)
        await feed.loadNextPage(apiClient: client)

        let pages: [String] = transport.requests.compactMap { request in
            guard let url = request.url else { return nil }
            let items = URLComponents(url: url, resolvingAgainstBaseURL: false)?.queryItems ?? []
            return items.first(where: { $0.name == "page" })?.value
        }
        #expect(pages == ["1", "2", "2"])
        #expect(feed.nextPageError == nil)
        #expect(feed.loadError == nil)
    }

    @Test func reloadingTheListClearsANextPageProblem() async {
        let (transport, client) = client()
        let feed = PalletReturnsFeed()
        await feed.reload(warehouseID: 1, apiClient: client)
        transport.fail(Self.base, status: 500)
        await feed.loadNextPage(apiClient: client)
        transport.heal(Self.base)

        await feed.reload(warehouseID: 1, apiClient: client)

        #expect(feed.nextPageError == nil)
    }

    @Test func itemsReturnKnowsWhatCanBePickedAndFromWhere() async throws {
        let (live, _) = await live(6385)
        let detail = try #require(live.detail)
        let item = try #require(detail.storedItems.first)
        let line = try #require(item.lines.first)

        #expect(detail.isItems)
        #expect(detail.canScan)
        #expect(line.maxPick == 5)
        #expect(line.shortfall == 3)
        #expect(item.canPickFromOtherPallet)
        #expect(item.shortLine?.lineId == 900)
        #expect(PalletGroup.grouping(detail.storedItems).first?.locationCode == "4W11")
        #expect(PalletReturnText.itemLineTone(line) == .warn)
    }

    @Test func pickingAnAmountOrAllSendsTheRightBodyWithARequestID() async throws {
        let (live, transport) = await live(6385)

        #expect(await live.pickItem(900, quantity: 3))
        let amount = try body(transport.requests.last)
        #expect(amount["quantity"] as? Int == 3)
        #expect(amount["all"] == nil)
        #expect(amount["quantity_picked_seen"] as? Int == 2)
        #expect(amount["client_request_id"] as? String == "11111111-1111-4111-8111-111111111111")

        #expect(await live.pickItem(900, quantity: nil))
        let all = try body(transport.requests.last)
        #expect(all["all"] as? Bool == true)
        #expect(all["quantity"] == nil)
        #expect(all["quantity_picked_seen"] == nil)
        #expect(live.event == .done("Picked 3 × SI-55.", .success))
    }

    @Test func notPickedUndoAndOtherPalletHitTheirEndpoints() async throws {
        let (live, transport) = await live(6385)

        #expect(await live.notPicked(900, quantity: 2))
        let notPicked = try body(transport.requests.last)
        #expect(notPicked["quantity"] as? Int == 2)
        #expect(notPicked["quantity_not_picked_seen"] as? Int == 0)
        #expect(await live.undo(900))
        #expect(await live.pickFromOtherPallet(77, quantity: 3, fromLineID: 900))
        let other = try body(transport.requests.last)
        #expect(other["quantity"] as? Int == 3)
        #expect(other["from_line_id"] as? Int == 900)

        let paths = transport.requests.filter { $0.httpMethod == "POST" }.map { $0.url?.path ?? "" }
        #expect(paths == [
            "/app/api/\(Self.base)/6385/lines/900/not-picked",
            "/app/api/\(Self.base)/6385/lines/900/undo",
            "/app/api/\(Self.base)/6385/pallet-stored-items/77/pick"
        ])
    }

    @Test func aLineThatChangedMeanwhileShowsAikusSentenceAndReloads() async throws {
        let message = "This line changed meanwhile. Check the quantities and try again."
        let refusal = #"{"message":"This line changed meanwhile. Check the quantities and try again.","errors":{"quantity":["This line changed meanwhile. Check the quantities and try again."]}}"#
        let (live, transport) = await live(6385, refusals: [Self.pickPath: refusal])

        #expect(await live.pickItem(900, quantity: 3) == false)

        #expect(live.sheetError == message)
        #expect(live.event == .done(message, .danger))
        #expect(live.unsure == nil)
        #expect(transport.requests.last?.httpMethod == "GET")
        #expect(transport.requests.last?.url?.path.hasSuffix("/pallet-returns/6385") == true)
    }

    @Test func aNotPickedWithoutAnAnswerIsReadAgain() async throws {
        let (live, transport) = await live(6385)
        let path = "\(Self.base)/6385/lines/900/not-picked"
        transport.fail(path, status: 502)

        #expect(await live.notPicked(900, quantity: 2) == false)
        #expect(live.sheetError != nil)

        let saved = Self.itemsReturn.replacingOccurrences(of: #""quantity_not_picked":0"#, with: #""quantity_not_picked":2"#)
        transport.fail("\(Self.base)/6385", status: 200, body: #"{"data":"# + saved + "}")
        #expect(await live.notPicked(900, quantity: 2))

        #expect(live.sheetError == nil)
        #expect(live.event == .done("SI-55 set as not picked", .info))
        #expect(live.detail?.itemLine(900)?.1.quantityNotPicked == 2)
    }

    @Test func returnStateWritesHitTheirEndpoints() async {
        let (live, transport) = await live(6385)

        #expect(await live.startPicking())
        #expect(await live.finishPicking())
        #expect(await live.dispatch())

        let paths = transport.requests.filter { $0.httpMethod == "POST" }.map { $0.url?.path.components(separatedBy: "/").last ?? "" }
        #expect(paths == ["start-picking", "finish-picking", "dispatch"])
    }

    @Test func scanningGoesToTheServerWithOneAndARequestID() async throws {
        let (live, transport) = await live(6385)

        await live.scan(" 5055 ")

        let sent = try body(transport.requests.last { $0.url?.path.hasSuffix("/scan") == true })
        #expect(sent["barcode"] as? String == "5055")
        #expect(sent["quantity"] as? Int == 1)
        #expect(sent["client_request_id"] as? String == "11111111-1111-4111-8111-111111111111")
        #expect(live.event == .done("SI-55 picked", .success))
    }

    @Test func scanningWithoutScanToPickMatchesTheLineLocally() async {
        let (live, transport) = await live(6381)

        await live.scan("p-11")

        #expect(live.event == .lineFound(11))
        #expect(!transport.requests.contains { $0.url?.path.hasSuffix("/scan") == true })
    }

    private static let pickPath = "\(base)/6385/lines/900/pick"
    private static let scanPath = "\(base)/6385/scan"

    private func requestIDs(_ transport: RecordingTransport, endingWith suffix: String) throws -> [String?] {
        try transport.requests.filter { $0.url?.path.hasSuffix(suffix) == true }.map { try body($0)["client_request_id"] as? String }
    }

    @Test func anUnansweredPickIsResentWithTheSameRequestID() async throws {
        let ids = RequestIDSequence()
        let (live, transport) = await live(6385, makeRequestID: { ids.next() })
        transport.fail(Self.pickPath, status: 502)

        #expect(await live.pickItem(900, quantity: 3) == false)
        #expect(live.unsure == .pickItem(lineID: 900, quantity: 3, requestID: RequestIDSequence.id(1), quantityPickedSeen: 2))
        #expect(PalletReturnText.unsureMessage(try #require(live.unsure)) == "The pick didn’t get an answer. Try again; it is not picked twice.")
        #expect(!live.isWorking)

        #expect(await live.pickItem(900, quantity: 1) == false)
        #expect(try requestIDs(transport, endingWith: "/lines/900/pick").count == 1)

        transport.heal(Self.pickPath)
        #expect(await live.pickItem(900, quantity: 3))

        #expect(try requestIDs(transport, endingWith: "/lines/900/pick") == [RequestIDSequence.id(1), RequestIDSequence.id(1)])
        #expect(live.unsure == nil)
        #expect(live.event == .done("Picked 3 × SI-55.", .success))
    }

    @Test func anUnansweredPickFromAnotherPalletIsResentWithTheSameRequestID() async throws {
        let ids = RequestIDSequence()
        let (live, transport) = await live(6385, makeRequestID: { ids.next() })
        let path = "\(Self.base)/6385/pallet-stored-items/77/pick"
        transport.fail(path, status: 504)

        #expect(await live.pickFromOtherPallet(77, quantity: 2, fromLineID: 900) == false)
        #expect(PalletReturnText.unsureMessage(try #require(live.unsure)) == "The pick from another pallet didn’t get an answer. Try again; it is not picked twice.")

        transport.heal(path)
        await live.retryUnsure()

        #expect(try requestIDs(transport, endingWith: "/pallet-stored-items/77/pick") == [RequestIDSequence.id(1), RequestIDSequence.id(1)])
        #expect(live.unsure == nil)
    }

    @Test func anUnansweredScanIsSentAgainOnceByTheSameScan() async throws {
        let ids = RequestIDSequence()
        let (live, transport) = await live(6385, makeRequestID: { ids.next() })
        transport.fail(Self.scanPath, status: 502)

        await live.scan("5055")
        #expect(live.unsure == .scan(barcode: "5055", requestID: RequestIDSequence.id(1)))
        #expect(live.queuedScans == 1)

        transport.heal(Self.scanPath)
        await live.scan("5055")

        #expect(try requestIDs(transport, endingWith: "/scan") == [RequestIDSequence.id(1), RequestIDSequence.id(1)])
        #expect(live.unsure == nil)
        #expect(live.queuedScans == 0)
    }

    @Test func anUnansweredStateChangeIsNotLeftUnsure() async {
        let (live, transport) = await live(6385)
        transport.fail("\(Self.base)/6385/finish-picking", status: 502)

        #expect(await live.finishPicking() == false)

        #expect(live.unsure == nil)
        guard case .done(_, let tone) = live.event else {
            Issue.record("Expected a refusal toast, got \(String(describing: live.event))")
            return
        }
        #expect(tone == .danger)
    }

    @Test func aScanDuringAPickWaitsUntilThePickIsAnswered() async throws {
        let (live, transport) = await live(6385)
        transport.hold(Self.pickPath)

        async let picked = live.pickItem(900, quantity: 3)
        await waitUntil { transport.requests.contains { $0.url?.path.hasSuffix("/lines/900/pick") == true } }
        await live.scan("5055")

        #expect(live.queuedScans == 1)
        #expect(!transport.requests.contains { $0.url?.path.hasSuffix("/scan") == true })

        transport.release()
        #expect(await picked)

        let order = transport.requests.compactMap(\.url?.path).filter { $0.hasSuffix("/pick") || $0.hasSuffix("/scan") }
        #expect(order.map { $0.hasSuffix("/scan") ? "scan" : "pick" } == ["pick", "scan"])
        #expect(live.queuedScans == 0)
        #expect(!live.isWorking)
    }

    @Test func pickedReturnShowsWhyDispatchIsBlocked() async throws {
        let (live, _) = await live(6381)
        let detail = try #require(live.detail)

        #expect(detail.action("dispatch") == nil)
        #expect(detail.dispatchBlocked == "Print the customer inserts first.")
        #expect(detail.inserts.unprinted == 1)
        #expect(detail.pallets[1].waitingCustomerService)
        #expect(detail.shipments.first?.trackingURL(0)?.absoluteString == "https://track.example/TRK1")
        #expect(detail.parcels.first?.dimensions == [30, 20, 10])
    }

    @Test func apiShipmentSavesChangedParcelsFirst() async throws {
        let (live, transport) = await live(6381)

        let parcels = [MobileReturnParcelBody(weightKg: 3, dimensionsCm: [40, 30, 20])]
        #expect(await live.createShipment(shipperID: 4, tracking: nil, parcels: parcels))

        let posts = transport.requests.filter { $0.httpMethod == "POST" }
        #expect(posts.map { $0.url?.path.components(separatedBy: "/").last ?? "" } == ["parcels", "shipments"])
        let sentParcels = try #require(try body(posts[0])["parcels"] as? [[String: Any]])
        #expect(sentParcels.first?["weight_kg"] as? Double == 3)
        #expect(sentParcels.first?["dimensions_cm"] as? [Double] == [40, 30, 20])
        #expect(try body(posts[1])["shipper_id"] as? Int == 4)
        #expect(live.event == .done("Shipment added.", .success))
    }

    @Test func manualShipmentSendsTheTrackingOnly() async throws {
        let (live, transport) = await live(6381)

        #expect(await live.createShipment(shipperID: 5, tracking: "  VAN-1 ", parcels: nil))

        let sent = try body(transport.requests.last)
        #expect(sent["shipper_id"] as? Int == 5)
        #expect(sent["tracking"] as? String == "VAN-1")
        #expect(!transport.requests.contains { $0.url?.path.hasSuffix("/parcels") == true })
    }

    @Test func shippersSplitIntoAPIAndManual() async {
        let (live, _) = await live(6381)

        await live.loadShippers()

        #expect(live.shippers.apiShippers.map(\.name) == ["DPD"])
        #expect(live.shippers.manualShippers.map(\.name) == ["Own van"])
    }

    @Test func shipmentDeletePrintAndInserts() async {
        let (live, transport) = await live(6381)

        #expect(await live.deleteShipment(31))
        #expect(transport.requests.last?.httpMethod == "DELETE")
        #expect(await live.printLabel(31))
        #expect(transport.requests.last?.url?.path.hasSuffix("/shipments/31/print-label") == true)
        #expect(live.event == .done("Label sent to the printer.", .success))
        #expect(await live.printInserts())
        #expect(transport.requests.last?.url?.path.hasSuffix("/inserts/print") == true)
        #expect(live.event == .done("Inserts sent to the printer.", .success))
    }

    @Test func printRefusedByTheServerShowsItsReason() async {
        let refusal = #"{"message":"Set a preferred printer on the web first.","errors":{"printer":["Set a preferred printer on the web first."]}}"#
        let (live, _) = await live(6381, refusals: ["\(Self.base)/6381/shipments/31/print-label": refusal])

        #expect(await live.printLabel(31) == false)
        #expect(live.event == .done("Set a preferred printer on the web first.", .danger))
        #expect(live.working == nil)
    }

    @Test func printButtonsFollowWhatTheServerSends() async throws {
        let (pallets, _) = await live(6381)
        let detail = try #require(pallets.detail)
        #expect(detail.inserts.unprinted == 1)
        #expect(detail.action("print_inserts") == nil)
        #expect(detail.shipments.first?.isPrintable == true)

        let (items, _) = await live(6385)
        #expect(items.detail?.shipments.isEmpty == true)
        #expect(items.detail?.action("print_inserts") == nil)
    }

    @Test func labelIsSavedAsAPDF() async throws {
        let (live, _) = await live(6381)
        let shipment = try #require(live.detail?.shipments.first)

        let result = await live.downloadLabel(shipment)

        let url = try result.get()
        #expect(url.lastPathComponent == "000137-awf-r426-label-31.pdf")
    }

    @Test func parcelDraftChecksLikeAndroid() {
        var draft = ReturnParcelDraft()
        #expect(draft.problem == "Enter the weight.")
        draft.weight = "2,5"
        #expect(draft.problem == "Enter the length, width and height.")
        draft.length = "30"
        draft.width = "20"
        draft.height = "1001"
        #expect(draft.problem == "Each side must be above 0 and at most 1000 cm.")
        draft.height = "10"
        #expect(draft.body == MobileReturnParcelBody(weightKg: 2.5, dimensionsCm: [30, 20, 10]))
    }

    @Test func aRefusedShipmentKeepsTheServerErrorsPerField() async {
        let (live, transport) = await live(6381)
        transport.fail("\(Self.base)/6381/shipments", status: 422, body: #"{"message":"The tracking must not be greater than 1000 characters.","errors":{"tracking":["The tracking must not be greater than 1000 characters."]}}"#)

        #expect(await live.createShipment(shipperID: 5, tracking: "TRK", parcels: nil) == false)

        let errors = ReturnShipmentErrors(live.fieldErrors)
        #expect(errors.tracking == "The tracking must not be greater than 1000 characters.")
        #expect(errors.coversTheProblem)
    }

    @Test func aRefusalWithoutFieldsIsShownAsItsOwnProblem() async {
        let (live, transport) = await live(6381)
        transport.fail("\(Self.base)/6381/shipments", status: 403, body: #"{"message":"You can’t add shipments."}"#)

        #expect(await live.createShipment(shipperID: 5, tracking: nil, parcels: nil) == false)

        #expect(!ReturnShipmentErrors(live.fieldErrors).coversTheProblem)
        #expect(live.sheetError == "You can’t add shipments.")
    }

    @Test func shipmentErrorsLandOnTheirFieldOrParcelLikeAndroid() {
        let errors = ReturnShipmentErrors([
            "shipper_id": ["Choose an active shipper of this organisation that can ship pallet returns."],
            "parcels": ["At most 50 parcels."],
            "parcels.1.weight_kg": ["The weight must be at most 1000 kg."],
            "parcels.0.dimensions_cm.2": ["Each side must be at most 1000 cm."],
        ])

        #expect(errors.shipper == ["Choose an active shipper of this organisation that can ship pallet returns."])
        #expect(errors.tracking == nil)
        #expect(errors.parcelGeneral == ["At most 50 parcels."])
        #expect(errors.parcelRows == [0: ["Each side must be at most 1000 cm."], 1: ["The weight must be at most 1000 kg."]])
        #expect(!ReturnShipmentErrors([:]).coversTheProblem)
    }

    @Test func returnActionsWithADisabledReasonAreHiddenLikeAndroid() throws {
        let json = Self.palletsReturn.replacingOccurrences(
            of: #""available_actions":[{"key":"add_shipment","label":"Add shipment"}]}"#,
            with: #""available_actions":[{"key":"add_shipment","label":"Add shipment"},{"key":"dispatch","label":"Dispatch","disabled_reason":"Print the customer inserts first."}]}"#
        )
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        let detail = try decoder.decode(MobilePalletReturnDetail.self, from: Data(json.utf8))

        #expect(detail.availableActions.count == 2)
        #expect(detail.action("add_shipment") != nil)
        #expect(detail.action("dispatch") == nil)
    }

    @Test func aReturnWithABoxNobodyWeighedOpensAndItsWeightIsLeftToFillIn() throws {
        let json = Self.palletsReturn.replacingOccurrences(of: #""weight":2.5"#, with: #""weight":null"#)
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        let parcel = try #require(try decoder.decode(MobilePalletReturnDetail.self, from: Data(json.utf8)).parcels.first)

        #expect(parcel == MobileReturnParcel(weight: nil, dimensions: [30, 20, 10]))
        let draft = ReturnParcelDraft.from(parcel)
        #expect(draft.weight == "")
        #expect(draft.problem == "Enter the weight.")
    }

    private func returnLeaving(_ leaving: String, isCollection: Bool = false) throws -> MobilePalletReturnDetail {
        let json = Self.palletsReturn
            .replacingOccurrences(of: #""is_collection":false"#, with: #""is_collection":\#(isCollection),"leaving":\#(leaving)"#)
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        return try decoder.decode(MobilePalletReturnDetail.self, from: Data(json.utf8))
    }

    @Test func aReturnSaysHowItLeaves() throws {
        let shipped = try returnLeaving(#"{"delivery_address":["1 High St","Bath"],"can_set_collection":true,"can_set_shipment":true}"#)
        #expect(PalletReturnText.leaving(shipped) == "1 High St, Bath")
        #expect(shipped.howItLeaves.canChange)

        let noAddress = try returnLeaving(#"{"delivery_address":null,"can_set_collection":false,"can_set_shipment":false}"#)
        #expect(PalletReturnText.leaving(noAddress) == "To be shipped, no address yet")
        #expect(noAddress.howItLeaves.canChange == false)

        let collected = try returnLeaving(#"{"delivery_address":null,"can_set_collection":false,"can_set_shipment":true}"#, isCollection: true)
        #expect(PalletReturnText.leaving(collected) == "Customer collects")
    }

    @Test func theLeavingChoiceStartsOnTheSelectedAddress() async throws {
        let (live, _) = await live(6381)
        await live.loadAddresses()
        let detail = try #require(live.detail)
        var choice = ReturnLeavingChoice(isCollection: false)

        #expect(live.addresses.map(\.id) == [11, 12])
        #expect(PalletReturnText.addressDetail(live.addresses[0]) == "Bath · Default delivery address")
        #expect(PalletReturnText.addressDetail(live.addresses[1]) == nil)
        #expect(choice.addressID(in: live.addresses) == 12)
        #expect(choice.isChanged(from: detail, addresses: live.addresses) == false)
        choice.chosenAddressID = 11
        #expect(choice.isChanged(from: detail, addresses: live.addresses))
        choice.isCollection = true
        #expect(choice.isChanged(from: detail, addresses: []))
        #expect(choice.isComplete([]))
        #expect(ReturnLeavingChoice(isCollection: false).isComplete([]) == false)
    }

    @Test func changingHowAReturnLeavesSendsAnAddressOnlyWhenItIsShipped() async throws {
        let (live, transport) = await live(6381)

        #expect(await live.setLeaving(collection: false, addressID: 11))
        let shipped = try body(transport.requests.last)
        #expect(transport.requests.last?.url?.path.hasSuffix("/6381/leaving") == true)
        #expect(shipped["collection"] as? Bool == false)
        #expect(shipped["address_id"] as? Int == 11)

        #expect(await live.setLeaving(collection: true, addressID: 11))
        let collected = try body(transport.requests.last)
        #expect(collected["collection"] as? Bool == true)
        #expect(collected["address_id"] == nil)
    }

    @Test func aScanThatPicksNothingVibratesButAMissingAnswerDoesNotLikeAndroid() async {
        let (live, transport) = await live(6385, makeRequestID: { UUID().uuidString.lowercased() })

        await live.scan("5055")
        #expect(live.scanMisses == 0)

        transport.fail(Self.scanPath, status: 200, body: Self.write(Self.itemsReturn, status: "not_found", message: "999 isn’t on this return"))
        await live.scan("999")
        #expect(live.scanMisses == 1)
        #expect(live.event == .done("999 isn’t on this return", .warn))

        transport.fail(Self.scanPath, status: 200, body: Self.write(Self.itemsReturn, status: "already_picked", message: "SI-55 is already picked"))
        await live.scan("5055")
        #expect(live.scanMisses == 2)

        transport.fail(Self.scanPath, status: 502)
        await live.scan("5055")
        #expect(live.scanMisses == 2)
        #expect(live.unsure != nil)
    }

    @Test func aCodeNotOnAReturnWithoutScanToPickVibratesLikeAndroid() async {
        let (live, _) = await live(6381)

        await live.scan("p-11")
        #expect(live.scanMisses == 0)

        await live.scan("nothing-here")
        #expect(live.scanMisses == 1)
        #expect(live.event == .done("nothing-here isn’t on this return", .info))
    }
}
