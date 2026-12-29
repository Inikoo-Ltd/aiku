import Foundation
import Testing
@testable import Pika

private actor ScanCalls {
    private(set) var sent: [GoodsOutNoteAction] = []
    private(set) var mostAtOnce = 0
    private var inFlight = 0
    private var connectionLossesLeft: Int

    init(connectionLosses: Int = 0) {
        connectionLossesLeft = connectionLosses
    }

    func start(_ action: GoodsOutNoteAction) throws {
        sent.append(action)
        if connectionLossesLeft > 0 {
            connectionLossesLeft -= 1
            throw APIError.offline
        }
        inFlight += 1
        mostAtOnce = max(mostAtOnce, inFlight)
    }

    func finish() {
        inFlight -= 1
    }
}

private func decodeScan<T: Decodable>(_ type: T.Type, _ json: String) throws -> T {
    let decoder = JSONDecoder()
    decoder.keyDecodingStrategy = .convertFromSnakeCase
    return try decoder.decode(T.self, from: Data(json.utf8))
}

private let scanNoteJSON = """
{"id": 501, "reference": "AR501", "state": "handling", "allow_actions": true,
 "settings": {"allow_scan_to_pick": true},
 "lines": [
   {"id": 11, "quantity_required": 2, "quantity_picked": 0, "quantity_to_pick": 2, "barcodes": ["5001"], "org_stock": {"code": "SKO-1"}},
   {"id": 12, "quantity_required": 1, "quantity_picked": 0, "quantity_to_pick": 1, "barcodes": ["5002"], "org_stock": {"code": "SKO-2"}}
 ]}
"""

private func scanResponse(status: String, message: String?) -> String {
    let messageJSON = message.map { "\"\($0)\"" } ?? "null"
    return #"{"data": \#(scanNoteJSON), "result": {"status": "\#(status)", "message": \#(messageJSON), "warning": null, "item": {"id": 11, "code": "SKO-1", "quantity_to_pick": 1}}}"#
}

private func scanService(calls: ScanCalls, delay: Duration, status: String, message: String?, refusal: APIError?) -> GoodsOutService {
    let answer: @Sendable (GoodsOutNoteAction) async throws -> GoodsOutActionResponseDTO = { action in
        try await calls.start(action)
        try await Task.sleep(for: delay)
        await calls.finish()
        if let refusal {
            throw refusal
        }
        return try decodeScan(GoodsOutActionResponseDTO.self, scanResponse(status: status, message: message))
    }
    return GoodsOutService(
        deliveryNotes: { _, _ in throw APIError.offline },
        counts: { _, _ in throw APIError.offline },
        deliveryNote: { _ in try decodeScan(GoodsOutDeliveryNoteDTO.self, scanNoteJSON) },
        perform: { _, action in try await answer(action) },
        trolleys: { _ in [] },
        pickedBays: { _ in [] },
        pickers: { _ in [] },
        dispatchPersonnel: { _, _ in [] },
        write: { _, action in try await answer(action) }
    )
}

@MainActor
private func scanStore(calls: ScanCalls, delay: Duration = .zero, status: String = "picked", message: String? = nil, refusal: APIError? = nil) throws -> GoodsOutStore {
    let store = GoodsOutStore(service: scanService(calls: calls, delay: delay, status: status, message: message, refusal: refusal), now: { GoodsOutDateFormat.date(day: 11, hour: 10, minute: 0) })
    store.configure(
        userID: 7,
        warehouse: try decodeScan(MobileWarehouse.self, #"{"id": 4, "code": "PAR", "name": "Paris", "organisation": {"id": 1, "name": "AW"}, "can": {"view_locations": true, "edit_locations": false, "view_goods_out": true, "pick_and_pack": true, "supervise_goods_out": false}}"#),
        currentUser: "Artha"
    )
    store.store(try decodeScan(GoodsOutDeliveryNoteDTO.self, scanNoteJSON))
    return store
}

private func isPicked(_ outcome: GoodsOutScanOutcome) -> Bool {
    if case .picked = outcome { return true }
    return false
}

@MainActor
struct GoodsOutScanQueueTests {
    @Test("A scan names no line, picks one and carries its own request id")
    func scanRequestBodies() throws {
        let pick = Endpoint.goodsOutNoteAction(noteID: 501, .scanPick(barcode: "5001", clientRequestID: "request-1"))
        #expect(pick.path == "mobile/delivery-notes/501/scan-pick")
        #expect(String(decoding: try #require(pick.body), as: UTF8.self) == #"{"barcode":"5001","client_request_id":"request-1","quantity":1}"#)

        let pack = Endpoint.goodsOutNoteAction(noteID: 501, .scanPack(barcode: "5001", clientRequestID: "request-2"))
        #expect(pack.path == "mobile/delivery-notes/501/scan-pack")
        #expect(String(decoding: try #require(pack.body), as: UTF8.self) == #"{"barcode":"5001","client_request_id":"request-2","quantity":1}"#)

        #expect(GoodsOutNoteAction.scanPick(barcode: "5001").clientRequestID != GoodsOutNoteAction.scanPick(barcode: "5001").clientRequestID)
        #expect(GoodsOutNoteAction.scanPick(barcode: "5001").retriesOnceWhenUnreachable)
        #expect(GoodsOutNoteAction.scanPack(barcode: "5001").retriesOnceWhenUnreachable)
        #expect(GoodsOutNoteAction.addShipment(shipperID: 1, tracking: nil).retriesOnceWhenUnreachable)
        #expect(!GoodsOutNoteAction.dispatch.retriesOnceWhenUnreachable)
        #expect(!GoodsOutNoteAction.setNote(.warehouse, text: "Fragile").retriesOnceWhenUnreachable)
    }

    @Test("Scans that arrive while one is being sent are all sent, one at a time, in the order they were scanned")
    func fastScansQueue() async throws {
        let calls = ScanCalls()
        let store = try scanStore(calls: calls, delay: .milliseconds(100))

        let first = store.queueScanToPick("AR501", code: "5001")
        let second = store.queueScanToPick("AR501", code: "5002")
        let third = store.queueScanToPick("AR501", code: " 5001 ")
        #expect(store.queuedScanCount(on: "AR501") == 3)

        let outcomes = await [first.value.outcome, second.value.outcome, third.value.outcome]
        #expect(outcomes.allSatisfy(isPicked))

        let sent = await calls.sent
        #expect(sent.map(\.path) == ["scan-pick", "scan-pick", "scan-pick"])
        #expect(sent.map { $0.body?["barcode"] } == [.string("5001"), .string("5002"), .string("5001")])
        #expect(sent.allSatisfy { $0.body?["delivery_note_item_id"] == nil })
        #expect(Set(sent.compactMap(\.clientRequestID)).count == 3)
        #expect(await calls.mostAtOnce == 1)
        #expect(store.queuedScanCount(on: "AR501") == 0)
    }

    @Test("Scans to pack queue the same way")
    func fastPackScansQueue() async throws {
        let calls = ScanCalls()
        let store = try scanStore(calls: calls, delay: .milliseconds(50), status: "packed")

        let first = store.queueScanToPack("AR501", barcode: "5001")
        let second = store.queueScanToPack("AR501", barcode: "5002")

        #expect(await first.value == .packed(code: "SKO-1", message: nil, lineDone: false))
        #expect(await second.value == .packed(code: "SKO-1", message: nil, lineDone: false))
        let sent = await calls.sent
        #expect(sent.map { $0.body?["barcode"] } == [.string("5001"), .string("5002")])
        #expect(sent.allSatisfy { $0.body?["delivery_note_item_id"] == nil && $0.clientRequestID != nil })
        #expect(await calls.mostAtOnce == 1)
    }

    @Test("A scan that loses its connection is sent once more with the same request id")
    func scanRetriedOnce() async throws {
        let calls = ScanCalls(connectionLosses: 1)
        let store = try scanStore(calls: calls)

        let reply = await store.scanToPick("AR501", code: "5001")

        #expect(reply.outcome == .picked(sko: "SKO-1", left: 1))
        let sent = await calls.sent
        #expect(sent.count == 2)
        #expect(sent[0].clientRequestID != nil)
        #expect(sent[0].clientRequestID == sent[1].clientRequestID)
    }

    @Test("A scan that still cannot reach Aiku says so and is not sent a third time")
    func scanGivesUpAfterOneRetry() async throws {
        let calls = ScanCalls(connectionLosses: 5)
        let store = try scanStore(calls: calls)

        let reply = await store.scanToPick("AR501", code: "5001")

        #expect(reply.outcome == .failed(code: "5001"))
        #expect(reply.message == GoodsOutMapper.message(for: APIError.offline))
        #expect(await calls.sent.count == 2)
        #expect(store.scanMisses == 0)
    }

    @Test("A refusal from Aiku shows its own message, not 'not on this delivery note'")
    func refusalKeepsItsMessage() async throws {
        let store = try scanStore(calls: ScanCalls(), refusal: .rejected(message: "Scan to pick is not enabled for this organisation.", statusCode: 403))

        let reply = await store.scanToPick("AR501", code: "5001")

        #expect(reply.outcome == .failed(code: "5001"))
        #expect(reply.message == "Scan to pick is not enabled for this organisation.")
    }

    @Test("Add shipment that loses its connection is sent once more with the same request id; other writes are not")
    func addShipmentRetriedOnce() async throws {
        let calls = ScanCalls(connectionLosses: 1)
        let store = try scanStore(calls: calls, status: "done")

        let result = await store.write(GoodsOutShipmentRequest.add(shipperID: 38, tracking: nil, overrideLock: false).action, on: "AR501")

        #expect(result.isDone)
        let sent = await calls.sent
        #expect(sent.map(\.path) == ["shipments", "shipments"])
        #expect(sent[0].clientRequestID != nil)
        #expect(sent[0].clientRequestID == sent[1].clientRequestID)

        let noteCalls = ScanCalls(connectionLosses: 1)
        let noteStore = try scanStore(calls: noteCalls, status: "done")
        _ = await noteStore.write(.setNote(.warehouse, text: "Fragile"), on: "AR501")
        #expect(await noteCalls.sent.count == 1)
    }

    @Test("Offline, a scan matches any line on the note by its barcode, skipping lines already picked")
    func offlineScanMatchesAnyLine() throws {
        let note = try decodeScan(GoodsOutDeliveryNoteDTO.self, """
        {"id": 501, "reference": "AR501", "state": "handling", "lines": [
          {"id": 11, "quantity_to_pick": 0, "barcodes": ["5001"], "org_stock": {"code": "SKO-1"}},
          {"id": 12, "quantity_to_pick": 2, "barcodes": ["5002"], "org_stock": {"code": "SKO-2", "barcode": "ABC-9"}},
          {"id": 13, "quantity_to_pick": 1, "barcodes": ["5001"], "org_stock": {"code": "SKO-1"}},
          {"id": 14, "quantity_to_pick": 1, "barcodes": ["5003"], "in_picking_session": true, "org_stock": {"code": "SKO-3"}},
          {"id": 15, "quantity_to_pick": 0, "barcodes": ["5004"], "org_stock": {"code": "SKO-4"}}
        ]}
        """)
        let lines = try #require(note.lines)

        #expect(GoodsOutOfflineScan.match("5002", in: note) == .line(lines[1]))
        #expect(GoodsOutOfflineScan.match(" abc-9 ", in: note) == .line(lines[1]))
        #expect(GoodsOutOfflineScan.match("5001", in: note) == .line(lines[2]))
        #expect(GoodsOutOfflineScan.match("5003", in: note) == .onlineOnly)
        #expect(GoodsOutOfflineScan.match("5004", in: note) == .nothingLeft(sko: "SKO-4"))
        #expect(GoodsOutOfflineScan.match("9999", in: note) == .notOnNote)
    }

    @Test("A retried scan that Aiku already applied answers nothing changed and shows as done, not as a refusal")
    func replayedScanIsNothingChanged() async throws {
        let calls = ScanCalls(connectionLosses: 1)
        let store = try scanStore(calls: calls, status: "nothing_changed", message: "Already done.")

        let reply = await store.scanToPick("AR501", code: "5001")

        #expect(reply.outcome == .nothingChanged(code: "SKO-1"))
        #expect(reply.message == "Already done.")
        #expect(store.scanMisses == 0)
        let sent = await calls.sent
        #expect(sent.count == 2)
        #expect(sent[0].clientRequestID == sent[1].clientRequestID)
        let entry = GoodsOutScanLogEntry(code: "5001", time: .now, outcome: reply.outcome, message: reply.message)
        #expect(entry.chip == Chip("Nothing changed", .info))

        let packStore = try scanStore(calls: ScanCalls(), status: "nothing_changed", message: "Already done.")
        #expect(await packStore.scanToPack("AR501", barcode: "5001") == .nothingChanged(message: "Already done."))
        #expect(packStore.scanMisses == 0)
    }

    @Test("Add shipment that Aiku already made answers nothing changed and counts as done")
    func replayedShipmentIsNothingChanged() async throws {
        let calls = ScanCalls(connectionLosses: 1)
        let store = try scanStore(calls: calls, status: "nothing_changed", message: "Already done.")

        let result = await store.write(GoodsOutShipmentRequest.add(shipperID: 38, tracking: nil, overrideLock: false).action, on: "AR501")

        #expect(result.outcome == .nothingChanged(message: "Already done."))
        #expect(result.failureMessage == nil)
        #expect(await calls.sent.count == 2)
    }

    @Test("Offline, a scan to pack matches a line with something left to pack and is queued as a pack of one with its own request id")
    func offlineScanToPackPlansAPack() throws {
        let note = try decodeScan(GoodsOutDeliveryNoteDTO.self, """
        {"id": 501, "reference": "AR501", "state": "packing", "allow_actions": true, "lines": [
          {"id": 11, "quantity_to_pack": 0, "barcodes": ["5001"], "org_stock": {"code": "SKO-1"}},
          {"id": 12, "quantity_to_pack": 3, "barcodes": ["5001"], "org_stock": {"code": "SKO-1"}},
          {"id": 13, "quantity_to_pack": 0.5, "barcodes": ["5002"], "org_stock": {"code": "SKO-2"}},
          {"id": 14, "quantity_to_pack": 1, "barcodes": ["5003"], "in_picking_session": true, "org_stock": {"code": "SKO-3"}},
          {"id": 15, "quantity_to_pack": 0, "quantity_to_pick": 2, "barcodes": ["5004"], "org_stock": {"code": "SKO-4"}}
        ]}
        """)
        let lines = try #require(note.lines)

        #expect(GoodsOutOfflineScan.match("5001", in: note, packing: true) == .line(lines[1]))
        #expect(GoodsOutOfflineScan.match("5003", in: note, packing: true) == .onlineOnly)
        #expect(GoodsOutOfflineScan.match("5004", in: note, packing: true) == .nothingLeft(sko: "SKO-4"))
        #expect(GoodsOutOfflineScan.match("5004", in: note) == .line(lines[4]))
        #expect(GoodsOutOfflineScan.match("9999", in: note, packing: true) == .notOnNote)

        let pack = try #require(GoodsOutOfflineScan.packOne(lines[1]))
        #expect(pack.path == "lines/12/pack")
        #expect(pack.body?["quantity"] == .int(1))
        let requestID = try #require(pack.clientRequestID)
        let work = try #require(GoodsOutLineWork(pack))
        #expect(work.clientRequestID == requestID)
        let plan = GoodsOutOfflinePlanner.plan(note: note, work: work, queued: [])
        guard case .queue(let operation, let payload, let replaces) = plan else {
            Issue.record("Expected a queued pack, got \(plan)")
            return
        }
        #expect(operation == .pack)
        #expect(replaces == nil)
        #expect(payload["delivery_note_id"] == .int(501))
        #expect(payload["delivery_note_item_id"] == .int(12))
        #expect(payload["quantity"] == .number(1))
        #expect(payload["client_request_id"] == .string(requestID))

        #expect(GoodsOutOfflineScan.packOne(lines[2])?.body?["quantity"] == .double(0.5))
        #expect(GoodsOutOfflineScan.packOne(lines[0]) == nil)
        #expect(GoodsOutOfflineScan.packOne(lines[1])?.clientRequestID != requestID)
    }

    @Test("Offline, a scan to pack is not queued while the note is not being packed")
    func offlineScanToPackNeedsPacking() throws {
        let note = try decodeScan(GoodsOutDeliveryNoteDTO.self, """
        {"id": 501, "reference": "AR501", "state": "handling", "allow_actions": true, "lines": [
          {"id": 12, "quantity_to_pack": 3, "barcodes": ["5001"], "org_stock": {"code": "SKO-1"}}
        ]}
        """)
        let line = try #require(note.lines?.first)
        let pack = try #require(GoodsOutOfflineScan.packOne(line))
        let work = try #require(GoodsOutLineWork(pack))

        #expect(GoodsOutOfflinePlanner.plan(note: note, work: work, queued: []) == .onlineOnly)
    }

    @Test("Without a warehouse a hardware scan on the picking screen is ignored, never simulated")
    func noWarehouseScanIsIgnored() throws {
        let remote = GoodsOutMapper.note(from: try decodeScan(GoodsOutDeliveryNoteDTO.self, scanNoteJSON), currentUserID: 7, currentUser: "Artha", now: .now)
        #expect(remote.pickingScanRoute(canScanToPick: true) == .scanToPick)

        let local = try #require(GoodsOutFixtures.notes.first { $0.state == .picking })
        #expect(local.pickingScanRoute(canScanToPick: true) == .ignored)

        let store = GoodsOutStore()
        #expect(store.pickingScreenScan("AR501", code: "5001") == nil)
    }
}
