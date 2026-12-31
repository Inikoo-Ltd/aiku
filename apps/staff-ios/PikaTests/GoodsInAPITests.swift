import Foundation
import Testing
@testable import Pika

@MainActor
struct GoodsInAPITests {
    private final class RecordingTransport: HTTPTransport, @unchecked Sendable {
        let responses: [String: String]
        private let lock = NSLock()
        private var recorded: [URLRequest] = []
        private var statuses: [String: Int] = [:]
        private var bodies: [String: String] = [:]

        init(responses: [String: String]) {
            self.responses = responses
        }

        var requests: [URLRequest] {
            lock.withLock { recorded }
        }

        func fail(_ path: String, status: Int, body: String = "{}") {
            lock.withLock {
                statuses[path] = status
                bodies[path] = body
            }
        }

        func heal(_ path: String) {
            lock.withLock {
                statuses[path] = nil
                bodies[path] = nil
            }
        }

        func data(for request: URLRequest) async throws -> (Data, URLResponse) {
            let path = request.url!.path.replacingOccurrences(of: "/app/api/", with: "")
            let failure: (Int, String)? = lock.withLock {
                recorded.append(request)
                return statuses[path].map { ($0, bodies[path] ?? "{}") }
            }
            if let failure {
                return (Data(failure.1.utf8), HTTPURLResponse(url: request.url!, statusCode: failure.0, httpVersion: nil, headerFields: nil)!)
            }
            guard let body = responses[path] else {
                return (Data(), HTTPURLResponse(url: request.url!, statusCode: 404, httpVersion: nil, headerFields: nil)!)
            }
            return (Data(body.utf8), HTTPURLResponse(url: request.url!, statusCode: 200, httpVersion: nil, headerFields: nil)!)
        }
    }

    private static let detail = #"{"id":36604,"reference":"AR27075","agent_reference":null,"state":"received","state_label":"Received","supplier":{"type":"OrgPartner","code":"Aroma","name":"AW Aromatics Ltd"},"source":"partners","dispatched_at":"2026-11-11T10:30:02+00:00","received_at":"2026-11-12T08:00:00+00:00","estimated_receiving_date":null,"delivery":{"type":null,"type_label":"Pallet","container_size":null,"incoterm":null,"port_of_export":null,"port_of_import":null,"shipper_reference":null,"tracking_number":"TRK1","container_number":null,"shipping_agent":null},"purchase_orders":[{"id":5,"reference":"PO-1"}],"summary":{"number_items":1},"items":[{"id":177817,"state":"received","state_label":"Received","supplier_product":null,"purchase_order_reference":null,"is_new_org_stock":false,"sko":{"id":39361,"code":"ABB-07a","name":"Stress Buster Potion Bath Ball","packed_in":8,"barcode":"5055796547838","image_url":null},"sko_expected":33,"sko_expected_label":"33","sko_checked":null,"sko_checked_label":null,"sko_placed":0,"sko_placed_label":"0","sko_to_place":0,"sko_to_place_label":"0","has_picking_location":true,"locations":[{"location_org_stock_id":77204,"location":{"id":7799,"code":"67A6"},"type":"picking","quantity":2.75,"quantity_label":"2 6/8","is_default_wholesale":true,"is_default_dropshipping":true}],"placements":[]}],"checklist":{"sections":[{"key":"arrival","title":"Arrival","subtitle":null,"checks":[{"key":"seal","label":"Seal intact","detail":"Check the seal","severity":"high","result":null,"checked_by":null,"checked_at":null}]}],"total":1,"checked":0,"failed":0,"incident_types":[]},"available_actions":[{"key":"check","label":"Check"},{"key":"place","label":"Place"}]}"#

    private static let returnDetail = #"{"id":635,"reference":"GB591132-r2","type":"cancellation","type_label":"Cancellation","state":"received","state_label":"Received","customer":{"name":"Thimble and Wick"},"order":{"reference":"GB591132"},"delivery_note":null,"handler":null,"timeline":[],"items":[{"id":6427,"state":"unassigned","is_handled":false,"sko":{"id":85405,"code":"GemTG-20","name":"Gemstone Dome","packed_in":1,"barcode":null,"image_url":null},"expected":1,"expected_label":"1","returned":0,"returned_label":"0","damaged":0,"damaged_label":"0","not_returned":0,"not_returned_label":"0","remaining":1,"remaining_label":"1","puts":[],"locations":[{"location_org_stock_id":157240,"location":{"id":1594,"code":"27A12"},"type":"picking","quantity":9,"quantity_label":"9"}]}],"available_actions":[{"key":"start","label":"Start"}]}"#

    private static let responses: [String: String] = [
        "mobile/warehouses/1/goods-in-hub": #"{"data":[{"key":"stock_deliveries","label":"Stock Deliveries","arriving":1,"received":2,"checked":0,"booking_in":1,"booked_in_7d":4,"placed_7d":0},{"key":"returns","label":"Returns","arriving":null,"received":14,"checked":null,"booking_in":21,"booked_in_7d":null,"placed_7d":null}]}"#,
        "mobile/warehouses/1/stock-deliveries": #"{"data":[{"id":36604,"reference":"AR27075","agent_reference":null,"supplier":{"type":"OrgPartner","code":"Aroma","name":"AW Aromatics Ltd"},"source":"partners","state":"dispatched","state_label":"Dispatched","dispatched_at":"2026-11-11T10:30:02+00:00","received_at":null,"estimated_receiving_date":null,"number_items":39,"number_checked":0,"number_placed":0}],"meta":{"current_page":1,"last_page":6,"per_page":50,"total":12},"counts":{"dispatched":8,"received":2,"checked":1,"booking_in":1,"booked_in":3,"placed":11739,"not_received":1,"cancelled":282,"active":12}}"#,
        "mobile/warehouses/1/stock-deliveries/36604": #"{"data":"# + detail + "}",
        "mobile/warehouses/1/stock-deliveries/36604/items/177817/check": #"{"data":"# + detail + #","result":{"status":"done","message":"Checked"}}"#,
        "mobile/warehouses/1/stock-deliveries/36604/items/177817/place": #"{"data":"# + detail + #","result":{"status":"done","message":"Placed"}}"#,
        "mobile/warehouses/1/stock-deliveries/36604/items/177817/place-all": #"{"data":"# + detail + #","result":{"status":"done","message":"Placed"}}"#,
        "mobile/warehouses/1/stock-deliveries/36604/check-all": #"{"data":"# + detail + #","result":{"status":"done","message":"1 item checked as expected."}}"#,
        "mobile/warehouses/1/stock-deliveries/36604/cancel": #"{"data":"# + detail.replacingOccurrences(of: #""state":"received","state_label":"Received","supplier":{"type""#, with: #""state":"cancelled","state_label":"Cancelled","supplier":{"type""#) + #","result":{"status":"done","message":"Stock delivery cancelled."}}"#,
        "mobile/warehouses/1/stock-deliveries/36604/close": #"{"data":"# + detail + #","result":{"status":"done","message":"Delivery note closed. It is booked in and its costing has started."}}"#,
        "mobile/warehouses/1/stock-deliveries/36604/feedback": #"{"data":"# + detail.replacingOccurrences(of: #""id":36604,"#, with: #""id":36604,"feedback":{"is_sent":true,"rating":4},"#) + #","result":{"status":"done","message":"Feedback sent."}}"#,
        "mobile/warehouses/1/stock-deliveries/36604/checklist": #"{"data":"# + detail + #","result":{"status":"done","message":"Check failed"}}"#,
        "mobile/warehouses/1/stock-deliveries/36604/placements/71": #"{"data":"# + detail + #","result":{"status":"done","message":"Undone: Placed."}}"#,
        "mobile/warehouses/1/stock-deliveries/36604/addable-items": #"{"data":[{"id":901,"field":"org_supplier_product_id","code":"SUP-9","name":"Lavender oil","sko":{"id":4242,"code":"LAV-01","name":"Lavender Oil 10ml","packed_in":"6"}},{"id":902,"field":"org_supplier_product_id","code":"LAV-02","name":null,"sko":{"id":4243,"code":"LAV-02"}}]}"#,
        "mobile/warehouses/1/stock-deliveries/36604/items": #"{"data":"# + detail + #","result":{"status":"done","message":"LAV-01 added as an extra item."}}"#,
        "mobile/warehouses/1/scan": #"{"data":{"code":"5099","type":"sko","sko":{"id":4242,"code":"LAV-01"}}}"#,
        "mobile/warehouses/1/returns/635/puts/91": #"{"data":"# + returnDetail + #","result":{"status":"done","message":"Undone: Returned."}}"#,
        "mobile/warehouses/1/returns": #"{"data":[{"id":635,"reference":"GB591132-r2","type":"cancellation","type_label":"Cancellation","state":"received","state_label":"Received","created_at":"2026-10-23T07:44:16+00:00","customer":{"name":"Thimble and Wick"},"delivery_note":null,"number_items":2,"number_handled":0,"handler":null}],"meta":{"current_page":1,"last_page":1,"per_page":150,"total":1},"counts":{"received":14,"returning":21,"returned":99,"done":112,"cancelled":15,"all":261}}"#,
        "mobile/warehouses/1/returns/635": #"{"data":"# + returnDetail + "}",
        "mobile/warehouses/1/returns/635/return-all": #"{"data":"# + returnDetail + #","result":{"status":"nothing_changed","message":"Nothing changed."}}"#,
        "mobile/warehouses/1/returns/635/start": #"{"data":"# + returnDetail.replacingOccurrences(of: #""state":"received""#, with: #""state":"returning""#) + #","result":{"status":"done","message":"Started"}}"#,
        "mobile/warehouses/1/returns/635/items/6427/returned": #"{"data":"# + returnDetail + #","result":{"status":"done","message":"Returned"}}"#,
    ]

    private func setUp() -> (GoodsInService, RecordingTransport) {
        let transport = RecordingTransport(responses: Self.responses)
        let client = APIClient(
            configuration: AppConfiguration(apiBaseURL: URL(string: "https://app.aiku.test/app/api")!, mobileAppKey: "key"),
            transport: transport,
            tokenProvider: { "1|tok" }
        )
        return (.live(client), transport)
    }

    private func loadedDelivery() async -> (GoodsInDeliveryFeed, RecordingTransport) {
        let (service, transport) = setUp()
        let feed = GoodsInDeliveryFeed(warehouseID: 1, deliveryID: 36604, service: service)
        await feed.load()
        return (feed, transport)
    }

    private func loadedReturn() async -> (GoodsInReturnFeed, RecordingTransport) {
        let (service, transport) = setUp()
        let feed = GoodsInReturnFeed(warehouseID: 1, returnID: 635, service: service)
        await feed.load()
        return (feed, transport)
    }

    private func body(_ request: URLRequest?) throws -> [String: Any] {
        let data = try #require(request?.httpBody)
        return try #require(try JSONSerialization.jsonObject(with: data) as? [String: Any])
    }

    private func last(_ transport: RecordingTransport, _ suffix: String) -> URLRequest? {
        transport.requests.last { $0.url?.path.hasSuffix(suffix) == true }
    }

    @Test func hubKeepsNullFiguresHiddenAndOpensTheListItCounts() async throws {
        let (service, _) = setUp()
        let feed = GoodsInBacklogFeed(warehouseID: 1, service: service)
        await feed.load()
        let rows = try #require(feed.rows)

        #expect(rows.map(\.key) == ["stock_deliveries", "returns"])
        #expect(rows[0].counts.map(\.figure) == [.arriving, .received, .checked, .bookingIn, .bookedInWeek, .placedWeek])
        #expect(rows[1].counts.map(\.figure) == [.received, .bookingIn])
        #expect(rows[0].source == .suppliers)
        #expect(GoodsInHubFigure.arriving.deliveryState == .dispatched)
        #expect(GoodsInHubFigure.bookedInWeek.deliveryState == .bookedIn)
        #expect(GoodsInHubFigure.bookingIn.returnState == .returning)
        #expect(GoodsInHubFigure.checked.returnState == nil)
    }

    @Test func hubRowsFollowTheWarehouseRights() async throws {
        let (service, _) = setUp()
        let feed = GoodsInBacklogFeed(warehouseID: 1, service: service)
        await feed.load()
        let rows = try #require(feed.rows)
        let returnsOnly = MobileWarehouse.Abilities(viewLocations: false, editLocations: false, viewReturns: true)

        #expect(rows.filter { $0.isVisible(returnsOnly) }.map(\.key) == ["returns"])
    }

    @Test func listAsksForTheChosenStateAndKeepsTheCounts() async throws {
        let (service, transport) = setUp()
        let feed = GoodsInDeliveriesFeed(warehouseID: 1, filter: GoodsInDeliveryFilter(state: .dispatched, source: .partners), service: service)

        await feed.start()

        let query = URLComponents(url: try #require(transport.requests.last?.url), resolvingAgainstBaseURL: false)?.queryItems ?? []
        #expect(query.contains(URLQueryItem(name: "state", value: "dispatched")))
        #expect(query.contains(URLQueryItem(name: "source", value: "partners")))
        #expect(feed.list.rows.map(\.reference) == ["AR27075"])
        #expect(feed.list.total == 12)
        #expect(feed.list.canLoadMore)
        #expect(feed.counts?.count("placed") == 11739)
        let shown = GoodsInListRow.delivery(feed.list.rows[0], in: TimeZone(identifier: "UTC")!)
        #expect(shown.party == "AW Aromatics Ltd")
        #expect(shown.details == ["39 items"])
        #expect(shown.date == "11 Nov 2026")
        #expect(shown.dateCaption == nil)
        #expect(shown.badges == [Chip("Dispatched", GoodsInText.deliveryTone("dispatched"))])
    }

    @Test func theFilterSheetShowsHowManyDeliveriesItWouldList() async throws {
        let (service, _) = setUp()
        let feed = GoodsInDeliveriesFeed(warehouseID: 1, filter: GoodsInDeliveryFilter(state: .dispatched), service: service)
        await feed.start()

        #expect(feed.total(for: feed.filter) == 12)

        var draft = feed.filter
        draft.source = .agents
        feed.previewTotal(draft)
        for _ in 0..<40 where feed.total(for: draft) == nil {
            try await Task.sleep(for: .milliseconds(25))
        }
        #expect(feed.total(for: draft) == 12)
    }

    @Test func detailDecodesItemsChecklistLocationsAndActions() async throws {
        let (feed, _) = await loadedDelivery()
        let delivery = try #require(feed.delivery)
        let item = try #require(delivery.item(177817))

        #expect(item.code == "ABB-07a")
        #expect(item.needsCheck)
        #expect(item.locations.first?.location.code == "67A6")
        #expect(item.locations.first?.quantityLabel == "2 6/8")
        #expect(delivery.checklist?.check("seal")?.label == "Seal intact")
        #expect(delivery.views == [.check, .place, .done, .checklist])
        #expect(delivery.defaultView == .check)
        #expect(delivery.canCheck && delivery.canPlace)
        #expect(!delivery.canRecordChecks)
    }

    @Test func checkingWaitsForAikuAndShowsItsMessage() async throws {
        let (feed, transport) = await loadedDelivery()

        await feed.check(itemID: 177817, skoQuantity: 30)

        let request = last(transport, "/items/177817/check")
        #expect(request?.httpMethod == "POST")
        #expect(try body(request)["sko_quantity"] as? Int == 30)
        #expect(feed.event == .done(message: "Checked", isNothingChanged: false, wasRaised: false))
        #expect(feed.delivery?.item(177817)?.skoChecked == nil)
        #expect(!feed.isWorking)
    }

    @Test func aRefusedCheckChangesNothingAndSaysWhy() async throws {
        let (feed, transport) = await loadedDelivery()
        transport.fail("mobile/warehouses/1/stock-deliveries/36604/items/177817/check", status: 422, body: #"{"message":"The quantity is too big.","errors":{"sko_quantity":["The quantity is too big."]}}"#)

        await feed.check(itemID: 177817, skoQuantity: 3000)
        await feed.confirm(try #require(feed.surplusToConfirm))

        #expect(feed.event == .refused(message: "The quantity is too big."))
        #expect(feed.writeErrors["sko_quantity"] == "The quantity is too big.")
        #expect(feed.delivery?.item(177817)?.skoChecked == nil)
    }

    @Test func aCountAboveWhatWasSentWaitsForTheConfirmation() async throws {
        let (feed, transport) = await loadedDelivery()

        await feed.check(itemID: 177817, skoQuantity: 35)

        #expect(last(transport, "/items/177817/check") == nil)
        #expect(feed.surplusToConfirm == GoodsInSurplus(itemID: 177817, code: "ABB-07a", skoQuantity: 35, total: 35, extra: 2))
        #expect(feed.event == nil)
        #expect(!feed.isWorking)
    }

    @Test func aConfirmedSurplusIsSentAsExtraStock() async throws {
        let (feed, transport) = await loadedDelivery()
        await feed.check(itemID: 177817, skoQuantity: 35)

        await feed.confirm(try #require(feed.surplusToConfirm))

        let sent = try body(last(transport, "/items/177817/check"))
        #expect(sent["sko_quantity"] as? Int == 35)
        #expect(sent["confirm_surplus"] as? Bool == true)
        #expect(feed.surplusToConfirm == nil)
        #expect(feed.lastWrite == .check(itemID: 177817, skoQuantity: 35, confirmSurplus: true))
        #expect(feed.event == .done(message: "Checked", isNothingChanged: false, wasRaised: false))
    }

    @Test func aCountWithinWhatWasSentIsSentWithoutConfirmation() async throws {
        let (feed, transport) = await loadedDelivery()

        await feed.check(itemID: 177817, skoQuantity: 33)

        let sent = try body(last(transport, "/items/177817/check"))
        #expect(sent["sko_quantity"] as? Int == 33)
        #expect(sent["confirm_surplus"] == nil)
        #expect(feed.surplusToConfirm == nil)
    }

    @Test func whenAikuAsksForTheConfirmationItsMessageIsShown() async throws {
        let (feed, transport) = await loadedDelivery()
        transport.fail("mobile/warehouses/1/stock-deliveries/36604/items/177817/check", status: 422, body: #"{"message":"ABB-07a: eso hace 33, 1 más.","errors":{"confirm_surplus":["ABB-07a: eso hace 33, 1 más."]}}"#)

        await feed.check(itemID: 177817, skoQuantity: 33)

        #expect(feed.surplusToConfirm?.serverMessage == "ABB-07a: eso hace 33, 1 más.")
        #expect(feed.surplusToConfirm?.skoQuantity == 33)
        #expect(feed.event == nil)
        #expect(feed.writeErrors.isEmpty)
    }

    @Test func closingSendsTheAcknowledgementAndShowsAikusMessage() async throws {
        let (feed, transport) = await loadedDelivery()

        await feed.close(acknowledgeExceptions: true)

        let request = last(transport, "/stock-deliveries/36604/close")
        #expect(request?.httpMethod == "POST")
        #expect(try body(request)["acknowledge_exceptions"] as? Bool == true)
        #expect(feed.lastWrite == .close(acknowledgeExceptions: true))
        #expect(feed.event == .done(message: "Delivery note closed. It is booked in and its costing has started.", isNothingChanged: false, wasRaised: false))
    }

    @Test func feedbackIsSentAsAFormWithItsPhotos() async throws {
        let (feed, transport) = await loadedDelivery()
        let photo = UploadFile(name: "box.jpg", mimeType: "image/jpeg", data: Data("jpeg".utf8))

        await feed.sendFeedback(GoodsInFeedbackBody(rating: 4, topics: ["packing", "labels"], comment: "Two boxes were wet", photos: [photo]))

        let request = try #require(last(transport, "/stock-deliveries/36604/feedback"))
        let sent = String(decoding: try #require(request.httpBody), as: UTF8.self)
        #expect(request.httpMethod == "POST")
        #expect(request.value(forHTTPHeaderField: "Content-Type")?.hasPrefix("multipart/form-data; boundary=") == true)
        #expect(sent.contains("name=\"rating\"\r\n\r\n4\r\n"))
        #expect(sent.contains("name=\"topics[]\"\r\n\r\npacking\r\n") && sent.contains("name=\"topics[]\"\r\n\r\nlabels\r\n"))
        #expect(sent.contains("name=\"comment\"\r\n\r\nTwo boxes were wet\r\n"))
        #expect(sent.contains("name=\"photos[]\"; filename=\"box.jpg\""))
        #expect(feed.event == .done(message: "Feedback sent.", isNothingChanged: false, wasRaised: false))
        #expect(feed.delivery?.feedback?.isSent == true)
        #expect(feed.lastWrite == nil)
    }

    @Test func refusedFeedbackShowsAikusReasonAtTheField() async throws {
        let (feed, transport) = await loadedDelivery()
        transport.fail("mobile/warehouses/1/stock-deliveries/36604/feedback", status: 422, body: #"{"message":"The comment is too long.","errors":{"comment":["The comment is too long."]}}"#)

        await feed.sendFeedback(GoodsInFeedbackBody(rating: 4, topics: [], comment: "Long"))

        #expect(feed.event == .refused(message: "The comment is too long."))
        #expect(feed.writeErrors["comment"] == "The comment is too long.")
        #expect(!feed.isWorking)
    }

    @Test func closingWithoutCheckingTheLinesShowsAikusRefusal() async throws {
        let (feed, transport) = await loadedDelivery()
        transport.fail("mobile/warehouses/1/stock-deliveries/36604/close", status: 422, body: #"{"message":"Confirm the lines not received, short or over before closing","errors":{"acknowledge_exceptions":["Confirm the lines not received, short or over before closing"]}}"#)

        await feed.close(acknowledgeExceptions: false)

        #expect(feed.event == .refused(message: "Confirm the lines not received, short or over before closing"))
        #expect(feed.writeErrors["acknowledge_exceptions"] == "Confirm the lines not received, short or over before closing")
    }

    @Test func cancellingShowsTheCancelledDelivery() async throws {
        let (feed, transport) = await loadedDelivery()

        await feed.cancel()

        #expect(transport.requests.last?.httpMethod == "POST")
        #expect(transport.requests.last?.url?.path.hasSuffix("/stock-deliveries/36604/cancel") == true)
        #expect(feed.delivery?.state == GoodsInDeliveryStateKey.cancelled)
        #expect(feed.lastWrite == .cancel)
    }

    @Test func aServerErrorIsReportedNotHidden() async throws {
        let (feed, transport) = await loadedDelivery()
        transport.fail("mobile/warehouses/1/stock-deliveries/36604/check-all", status: 500)

        await feed.checkAll()

        #expect(feed.event == .refused(message: GoodsInText.server))
        #expect(feed.delivery?.items.allSatisfy { $0.skoChecked == nil } == true)
    }

    @Test func placingInAKnownLocationSendsItsLinkAndARequestID() async throws {
        let (feed, transport) = await loadedDelivery()

        await feed.place(itemID: 177817, quantity: 10, target: .link(locationOrgStockID: 77204, code: "67A6"), setAsPickingLocation: false)

        let sent = try body(last(transport, "/items/177817/place"))
        #expect(sent["quantity"] as? Int == 10)
        #expect(sent["location_org_stock_id"] as? Int == 77204)
        #expect(sent["location_id"] == nil)
        #expect(sent["set_as_picking_location"] as? Bool == false)
        #expect(UUID(uuidString: sent["client_request_id"] as? String ?? "") != nil)
    }

    @Test func placingInAnotherLocationSendsTheLocationAndPlaceAllSendsNoQuantity() async throws {
        let (feed, transport) = await loadedDelivery()

        await feed.placeAll(itemID: 177817, target: .location(locationID: 1594, code: "27A12"), setAsPickingLocation: true)

        let sent = try body(last(transport, "/items/177817/place-all"))
        #expect(sent["quantity"] == nil)
        #expect(sent["location_id"] as? Int == 1594)
        #expect(sent["set_as_picking_location"] as? Bool == true)
    }

    @Test func anUnsurePlacementIsRetriedWithTheSameRequestID() async throws {
        let (feed, transport) = await loadedDelivery()
        let path = "mobile/warehouses/1/stock-deliveries/36604/items/177817/place"
        transport.fail(path, status: 502)

        await feed.place(itemID: 177817, quantity: 4, target: .link(locationOrgStockID: 77204, code: "67A6"), setAsPickingLocation: false)
        let first = try body(last(transport, "/items/177817/place"))["client_request_id"] as? String
        #expect(feed.unsurePlacement != nil)

        transport.heal(path)
        await feed.retryPlacement()
        let second = try body(last(transport, "/items/177817/place"))["client_request_id"] as? String

        #expect(first != nil)
        #expect(first == second)
        #expect(feed.unsurePlacement == nil)
    }

    @Test func aRefusedPlacementIsNotUnsure() async throws {
        let (feed, transport) = await loadedDelivery()
        transport.fail("mobile/warehouses/1/stock-deliveries/36604/items/177817/place", status: 403, body: #"{"message":"You can’t place here."}"#)

        await feed.place(itemID: 177817, quantity: 4, target: .link(locationOrgStockID: 77204, code: "67A6"), setAsPickingLocation: false)

        #expect(feed.unsurePlacement == nil)
        #expect(feed.event == .refused(message: "You can’t place here."))
    }

    @Test func failedCheckSendsTheNoteIncidentTypeAndQuantity() async throws {
        let (feed, transport) = await loadedDelivery()

        await feed.recordCheck(key: "seal", result: .failed, body: "  Broken  ", incidentType: "damaged", incidentQuantity: 2)

        let sent = try body(last(transport, "/checklist"))
        #expect(sent["key"] as? String == "seal")
        #expect(sent["result"] as? String == "failed")
        #expect(sent["body"] as? String == "Broken")
        #expect(sent["incident_type"] as? String == "damaged")
        #expect(sent["incident_quantity"] as? Int == 2)
    }

    @Test func passedCheckSendsNoIncident() async throws {
        let (feed, transport) = await loadedDelivery()

        await feed.recordCheck(key: "seal", result: .passed, body: "", incidentType: "damaged", incidentQuantity: 2)

        let sent = try body(last(transport, "/checklist"))
        #expect(sent["result"] as? String == "passed")
        #expect(sent["body"] is NSNull)
        #expect(sent["incident_type"] is NSNull)
        #expect(sent["incident_quantity"] is NSNull)
    }

    @Test func aScannedBarcodeOpensItsLine() async throws {
        let (feed, _) = await loadedDelivery()

        await feed.scanLine("5055796547838")
        #expect(feed.scanOutcome == .line(itemID: 177817))

        await feed.scanLine("abb-07A")
        #expect(feed.scanOutcome == .line(itemID: 177817))
    }

    @Test func anSkoNotOnTheDeliveryIsOfferedAsAnExtraItem() async throws {
        let (feed, _) = await loadedDelivery()

        await feed.scanLine("5099")

        #expect(feed.scanOutcome == .notOnDelivery(code: "5099", skoID: 4242))
    }

    @Test func addableItemsAskForTheSearchOrTheScannedSko() async throws {
        let (feed, transport) = await loadedDelivery()

        await feed.loadAddable(search: " lav ", orgStockID: nil)
        let searched = try #require(last(transport, "/addable-items")?.url)
        #expect(URLComponents(url: searched, resolvingAgainstBaseURL: false)?.queryItems == [URLQueryItem(name: "q", value: "lav")])
        #expect(feed.addable.items.map(\.id) == [901, 902])
        #expect(feed.addable.items[0].codes == ["SUP-9", "LAV-01"])
        #expect(feed.addable.items[0].sko?.packedIn == 6)
        #expect(feed.addable.items[1].codes == ["LAV-02"])
        #expect(feed.addable.items[1].displayName == nil)

        await feed.loadAddable(search: nil, orgStockID: 4242)
        let scanned = try #require(last(transport, "/addable-items")?.url)
        #expect(URLComponents(url: scanned, resolvingAgainstBaseURL: false)?.queryItems == [URLQueryItem(name: "org_stock_id", value: "4242")])
    }

    @Test func addingAnExtraItemSendsTheProductAndTheSkosThatCame() async throws {
        let (feed, transport) = await loadedDelivery()

        await feed.addItem(itemID: 901, skoQuantity: 3)

        let request = last(transport, "/stock-deliveries/36604/items")
        #expect(request?.httpMethod == "POST")
        let sent = try body(request)
        #expect(sent["item_id"] as? Int == 901)
        #expect(sent["sko_quantity"] as? Int == 3)
        #expect(feed.event == .done(message: "LAV-01 added as an extra item.", isNothingChanged: false, wasRaised: false))
    }

    @Test func aProblemLoadingAddableItemsIsShown() async throws {
        let (feed, transport) = await loadedDelivery()
        transport.fail("mobile/warehouses/1/stock-deliveries/36604/addable-items", status: 422, body: #"{"message":"Items can only be added while the delivery is being booked in"}"#)

        await feed.loadAddable(search: nil, orgStockID: nil)

        #expect(feed.addable.items.isEmpty)
        #expect(feed.addable.problem?.message == "Items can only be added while the delivery is being booked in")
        #expect(!feed.addable.isLoading)
    }

    @Test func scannedStockDeliveryOpensItsScreen() throws {
        let json = #"{"code":"AEU10106","type":"stock_delivery","sko":null,"location":null,"delivery_note":null,"stock_delivery":{"id":36573,"reference":"AEU10106","state":"checked","state_label":"Checked"}}"#
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        let result = try decoder.decode(MobileScanResult.self, from: Data(json.utf8))

        let target = try #require(ShellScanCatalog.target(from: result))

        #expect(target.kind == .stockDelivery)
        #expect(target.link == .goodsIn(.stockDelivery(id: 36573, reference: "AEU10106")))
    }

    @Test func startingAReturnWaitsForAiku() async throws {
        let (feed, transport) = await loadedReturn()

        await feed.start()

        #expect(last(transport, "/returns/635/start")?.httpMethod == "POST")
        #expect(feed.goodsReturn?.state == "returning")
        #expect(feed.event == .done(message: "Started", isNothingChanged: false, wasRaised: false))
    }

    @Test func backToStockSendsTheQuantityAndTheChosenLocation() async throws {
        let (feed, transport) = await loadedReturn()

        await feed.backToStock(itemID: 6427, quantity: 1, locationOrgStockID: 157240)

        let sent = try body(last(transport, "/items/6427/returned"))
        #expect(sent["quantity"] as? Int == 1)
        #expect(sent["location_org_stock_id"] as? Int == 157240)
        #expect(UUID(uuidString: sent["client_request_id"] as? String ?? "") != nil)
        #expect(transport.requests.contains { $0.url?.path.hasSuffix("/start") == true } == false)
    }

    @Test func undoingAReturnPutDeletesItOnTheServer() async throws {
        let (feed, transport) = await loadedReturn()

        await feed.undo(putID: 91)

        #expect(last(transport, "/returns/635/puts/91")?.httpMethod == "DELETE")
        #expect(feed.event == .done(message: "Undone: Returned.", isNothingChanged: false, wasRaised: false))
    }

    @Test func returningAllItemsShowsAikusAnswer() async throws {
        let (feed, transport) = await loadedReturn()

        await feed.returnAll()

        #expect(last(transport, "/returns/635/return-all")?.httpMethod == "POST")
        #expect(feed.lastWrite == .returnAll)
        #expect(feed.event == .done(message: "Nothing changed.", isNothingChanged: true, wasRaised: false))
    }

    @Test func undoingAPlacementDeletesItOnTheServer() async throws {
        let (feed, transport) = await loadedDelivery()

        await feed.undoPlacement(71)

        #expect(last(transport, "/stock-deliveries/36604/placements/71")?.httpMethod == "DELETE")
        #expect(last(transport, "/stock-deliveries/36604/placements/71")?.httpBody == nil)
        #expect(feed.event == .done(message: "Undone: Placed.", isNothingChanged: false, wasRaised: false))
    }

    @Test func aPlacementAlreadyUndoneReloadsTheDelivery() async throws {
        let (feed, transport) = await loadedDelivery()

        await feed.undoPlacement(72)

        #expect(transport.requests.last?.httpMethod == "GET")
        #expect(transport.requests.last?.url?.path.hasSuffix("/stock-deliveries/36604") == true)
        #expect(feed.event == .refused(message: GoodsInText.notFound))
    }

    @Test func returnsListAsksForTheChosenState() async throws {
        let (service, transport) = setUp()
        let feed = GoodsInReturnsFeed(warehouseID: 1, state: .toProcess, service: service)

        await feed.start()

        let query = URLComponents(url: try #require(transport.requests.last?.url), resolvingAgainstBaseURL: false)?.queryItems ?? []
        #expect(query.contains(URLQueryItem(name: "state", value: "to_process")))
        #expect(feed.list.rows.map(\.reference) == ["GB591132-r2"])
        #expect(feed.counts?.count("returning") == 21)
        let shown = GoodsInListRow.goodsReturn(feed.list.rows[0], in: TimeZone(identifier: "UTC")!)
        #expect(shown.party == "Thimble and Wick")
        #expect(shown.details == ["Cancellation", "2 items"])
        #expect(shown.date == "23 Oct 2026")
        #expect(shown.dateCaption == nil)
    }
}
