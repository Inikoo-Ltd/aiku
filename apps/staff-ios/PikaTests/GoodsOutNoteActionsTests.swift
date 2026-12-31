import Foundation
import Testing
@testable import Pika

private func decodeNote<T: Decodable>(_ type: T.Type, _ json: String) throws -> T {
    let decoder = JSONDecoder()
    decoder.keyDecodingStrategy = .convertFromSnakeCase
    return try decoder.decode(T.self, from: Data(json.utf8))
}

private func noteJSON(
    state: String,
    actions: String,
    canHandle: Bool = true,
    flags: String = "",
    type: String = "order",
    shop: String = "b2b"
) -> String {
    """
    {
      "id": 800, "reference": "AR800", "type": "\(type)", "state": "\(state)", "state_label": "State",
      "shop": {"id": 1, "name": "AW", "type": "\(shop)"}, "channel": "\(shop)",
      \(flags)
      "picker": {"id": 9, "name": "Kim"},
      "is_editable": true, "can_handle": \(canHandle), "allow_actions": \(canHandle),
      "available_actions": \(actions),
      "settings": {"allow_scan_to_pick": true, "allow_scan_to_pack": true},
      "lines": [
        {"id": 31, "quantity_required": 2, "quantity_picked": 0, "quantity_to_pick": 2, "barcodes": ["6001"], "org_stock": {"code": "SKO-31"}}
      ]
    }
    """
}

@MainActor
private func note(
    state: String,
    actions: String,
    canHandle: Bool = true,
    flags: String = "",
    type: String = "order",
    shop: String = "b2b"
) throws -> GoodsOutDeliveryNote {
    let dto = try decodeNote(GoodsOutDeliveryNoteDTO.self, noteJSON(state: state, actions: actions, canHandle: canHandle, flags: flags, type: type, shop: shop))
    return GoodsOutMapper.note(from: dto, currentUserID: 7, currentUser: "Artha", now: Date())
}

private let waitingActions = #"""
[{"key": "resume_picking", "label": "Resume picking"},
 {"key": "take_over", "label": "Unlock to pick"},
 {"key": "auto_finish_waiting", "label": "Auto Finish Waiting"},
 {"key": "back_to_picking", "label": "Back to picking"},
 {"key": "change_trolley", "label": "Change trolley"},
 {"key": "change_picked_bay", "label": "Change bay"}]
"""#

private actor PickingScanCalls {
    private(set) var sent: [GoodsOutNoteAction] = []

    func record(_ action: GoodsOutNoteAction) {
        sent.append(action)
    }
}

@MainActor
private func pickingStore(calls: PickingScanCalls, pickAndPack: Bool = true) throws -> GoodsOutStore {
    let json = noteJSON(state: "handling", actions: "[]")
    let answer = #"{"data": \#(json), "result": {"status": "picked", "message": null, "warning": null, "item": {"id": 31, "code": "SKO-31", "quantity_to_pick": 1}}}"#
    let service = GoodsOutService(
        deliveryNotes: { _, _ in throw APIError.offline },
        counts: { _, _ in throw APIError.offline },
        deliveryNote: { _ in try decodeNote(GoodsOutDeliveryNoteDTO.self, json) },
        perform: { _, action in
            await calls.record(action)
            return try decodeNote(GoodsOutActionResponseDTO.self, answer)
        },
        trolleys: { _ in [] },
        pickedBays: { _ in [] },
        pickers: { _ in [] },
        dispatchPersonnel: { _, _ in [] }
    )
    let store = GoodsOutStore(service: service, now: { GoodsOutDateFormat.date(day: 11, hour: 10, minute: 0) })
    store.configure(
        userID: 7,
        warehouse: try decodeNote(MobileWarehouse.self, #"{"id": 4, "code": "PAR", "name": "Paris", "organisation": {"id": 1, "name": "AW"}, "can": {"view_locations": true, "edit_locations": false, "view_goods_out": true, "pick_and_pack": \#(pickAndPack), "supervise_goods_out": false}}"#),
        currentUser: "Artha"
    )
    store.store(try decodeNote(GoodsOutDeliveryNoteDTO.self, json))
    return store
}

@MainActor
struct GoodsOutNoteActionsTests {
    @Test("Every footer action the API sends shows, take over included while waiting, in Android's order")
    func waitingFooterFollowsAvailableActions() throws {
        let waiting = try note(state: "handling_blocked", actions: waitingActions, canHandle: false)
        #expect(waiting.state == .waiting)
        #expect(waiting.remoteFooterActions.map(\.key) == ["resume_picking", "take_over", "auto_finish_waiting", "back_to_picking"])
        #expect(waiting.remoteFooterItems.first == .button(GoodsOutAvailableAction(key: "resume_picking", label: "Resume picking"), isPrimary: true))
        #expect(waiting.remoteFooterItems.dropFirst().allSatisfy { item in
            if case .button(_, let isPrimary) = item { return !isPrimary }
            return false
        })
        #expect(waiting.allows(.changeTrolley))
    }

    @Test("A disabled footer action is a notice and the next one becomes the main button")
    func disabledFooterActionIsANotice() throws {
        let waiting = try note(state: "handling_blocked", actions: #"[{"key": "take_over", "label": "Unlock to pick", "disabled_reason": "Busy"}, {"key": "back_to_picking", "label": "Back to picking"}]"#)
        #expect(waiting.remoteFooterItems == [
            .notice(GoodsOutAvailableAction(key: "take_over", label: "Unlock to pick", disabledReason: "Busy")),
            .button(GoodsOutAvailableAction(key: "back_to_picking", label: "Back to picking"), isPrimary: true)
        ])
    }

    @Test("Take over stays out of the footer once the note is packed")
    func takeOverHiddenWhenPacked() throws {
        let packed = try note(state: "packed", actions: #"[{"key": "take_over", "label": "Unlock to pack"}, {"key": "finalise", "label": "Finalise"}]"#)
        #expect(packed.remoteFooterActions.map(\.key) == ["finalise"])
        let packing = try note(state: "packing", actions: #"[{"key": "take_over", "label": "Unlock to pack"}]"#)
        #expect(packing.remoteFooterActions.map(\.key) == ["take_over"])
    }

    @Test("Each footer action opens its sheet, its confirmation, its screen or runs, and nothing runs offline")
    func footerSteps() throws {
        let waiting = try note(state: "handling_blocked", actions: waitingActions, canHandle: false)
        func step(_ key: String, isOnline: Bool = true) -> GoodsOutFooterStep {
            waiting.footerStep(for: GoodsOutAvailableAction(key: key, label: key), isOnline: isOnline)
        }
        #expect(step("take_over") == .confirm(.takeOver))
        #expect(step("auto_finish_waiting") == .confirm(.autoFinishWaiting))
        #expect(step("set_as_packed") == .confirm(.setAsPacked))
        #expect(step("put_back_incomplete_sets") == .confirm(.putBackIncompleteSets))
        #expect(step("back_to_picking") == .sheet(.unblock))
        #expect(step("resume_picking") == .run(.resumePicking))
        #expect(step("set_as_picked") == .sheet(.pickedBay(setsPicked: true)))
        #expect(step("change_trolley") == .sheet(.trolley(startsPicking: false)))
        #expect(step("start_picking") == .sheet(.trolley(startsPicking: true)))
        #expect(step("undo_packing") == .sheet(.undo(.packing)))
        #expect(step("unpack") == .sheet(.undo(.unpack)))
        #expect(step("add_shipment") == .open(.addShipment(reference: "AR800")))
        #expect(step("get_external_shipment") == .open(.externalShipment(reference: "AR800")))
        #expect(step("something_new") == .unsupported)
        #expect(step("take_over", isOnline: false) == .needsConnection)
        #expect(waiting.footerStep(for: GoodsOutAvailableAction(key: "take_over", label: "Unlock", disabledReason: "Busy"), isOnline: false) == .blocked("Busy"))

        let dropshipping = try note(state: "unassigned", actions: #"[{"key": "start_picking", "label": "Start picking"}]"#, shop: "dropshipping")
        #expect(dropshipping.footerStep(for: GoodsOutAvailableAction(key: "start_picking", label: "Start picking"), isOnline: true) == .run(.startPicking))
    }

    @Test("Start packing asks for the bench only when the warehouse has benches")
    func startPackingAsksForTheBench() throws {
        let start = GoodsOutAvailableAction(key: "start_packing", label: "Start packing")
        let actions = #"[{"key": "start_packing", "label": "Start packing"}]"#
        let withoutBenches = try note(state: "picked", actions: actions)
        #expect(withoutBenches.footerStep(for: start, isOnline: true) == .run(.startPacking))

        let withBenches = try note(state: "picked", actions: actions, flags: #""packing_benches": [{"id": 4, "code": "B1"}],"#)
        #expect(withBenches.remote?.packingBenches == [GoodsOutPackingBench(id: 4, code: "B1")])
        #expect(withBenches.footerStep(for: start, isOnline: true) == .sheet(.packingBench))
        #expect(withBenches.footerStep(for: start, isOnline: false) == .needsConnection)
    }

    @Test("A waiting line can be undone only when the server says so")
    func undoWaitingFlag() throws {
        let json = noteJSON(state: "handling_blocked", actions: "[]")
        let older = GoodsOutMapper.note(from: try decodeNote(GoodsOutDeliveryNoteDTO.self, json), currentUserID: 7, currentUser: "Artha", now: Date())
        #expect(older.lines.first?.canUndoWaiting == false)

        let flagged = json.replacingOccurrences(of: #""quantity_to_pick": 2,"#, with: #""quantity_to_pick": 0, "quantity_waiting_warehouse": 2, "can_undo_waiting": true,"#)
        let waiting = GoodsOutMapper.note(from: try decodeNote(GoodsOutDeliveryNoteDTO.self, flagged), currentUserID: 7, currentUser: "Artha", now: Date())
        #expect(waiting.lines.first?.canUndoWaiting == true)
        #expect(waiting.lines.first?.waitingWarehouseText == "Waiting · warehouse · 2")
    }

    @Test("The chosen packing bench shows with the people and equipment")
    func packingBenchRow() throws {
        let packing = try note(state: "packing", actions: "[]", flags: #""packing_bench": {"id": 4, "code": "B1"},"#)
        let row = try #require(packing.peopleRows(currentUserID: 7).last)
        #expect(row.kind == .packingBench)
        #expect(row.title == "B1")
        #expect(row.subtitle == "Packing bench")
        let withoutBench = try note(state: "packing", actions: "[]")
        #expect(!withoutBench.peopleRows(currentUserID: 7).map(\.kind).contains(.packingBench))
    }

    @Test("Take over, set as packed, put back incomplete sets, auto finish waiting and the undo steps ask first")
    func confirmations() throws {
        let asking: [GoodsOutActionKey] = [.takeOver, .setAsPacked, .putBackIncompleteSets, .autoFinishWaiting, .undoSetAsPicked, .undoPacking, .unpack, .backToPicking, .finalise, .dispatch, .finaliseAndDispatch, .cancel]
        for key in asking {
            #expect(key.needsConfirmation, "\(key.rawValue)")
        }
        let direct: [GoodsOutActionKey] = [.startPicking, .resumePicking, .startPacking, .setAsPicked, .addShipment, .getExternalShipment, .changeTrolley]
        for key in direct {
            #expect(!key.needsConfirmation, "\(key.rawValue)")
        }

        let waiting = try note(state: "handling_blocked", actions: waitingActions, canHandle: false)
        let takeOver = try #require(waiting.confirmText(for: .takeOver))
        #expect(takeOver.title == "Take over AR800?")
        #expect(takeOver.subtitle == "Picked by Kim")
        #expect(takeOver.hint.contains("Kim stays the picker"))
        let finish = try #require(waiting.confirmText(for: .autoFinishWaiting))
        #expect(finish.subtitle == "Delivery note AR800")

        let packing = try note(state: "packing", actions: #"[{"key": "set_as_packed", "label": "Set as packed"}]"#)
        #expect(packing.confirmText(for: .setAsPacked)?.title == "Set AR800 as packed?")
        #expect(packing.confirmText(for: .setAsPacked)?.hint.hasPrefix("Lines not packed yet") == true)
        #expect(packing.confirmText(for: .startPacking) == nil)
        let pickedInSession = try note(state: "picked", actions: #"[{"key": "set_as_packed", "label": "Set as packed"}]"#)
        #expect(pickedInSession.confirmText(for: .setAsPacked)?.hint.hasPrefix("Lines not packed yet") == true)
        let dropshippingNote = try note(state: "handling", actions: #"[{"key": "set_as_packed", "label": "Set as packed"}]"#, shop: "dropshipping")
        #expect(dropshippingNote.confirmText(for: .setAsPacked)?.hint.hasPrefix("Dropshipping notes") == true)

        let putBack = try note(state: "handling_blocked", actions: #"[{"key": "put_back_incomplete_sets", "label": "Put back set parts"}]"#)
        let putBackText = try #require(putBack.confirmText(for: .putBackIncompleteSets))
        #expect(putBackText.title == "Put the set parts back?")
        #expect(putBackText.subtitle == "Delivery note AR800")
        #expect(putBackText.hint.hasPrefix("Each part goes back on its shelf"))
    }

    @Test("Fast picking asks before it sets as packed or puts set parts back, as the delivery note does")
    func fastPickingFinishConfirms() throws {
        let packedNext = try note(state: "handling", actions: #"[{"key": "set_as_packed", "label": "Set as packed"}]"#, shop: "dropshipping")
        #expect(packedNext.fastPickingFinish == .confirm(.setAsPacked))
        #expect(GoodsOutActionKey.setAsPacked.needsConfirmation)

        let incompleteSet = try note(state: "handling", actions: #"[{"key": "put_back_incomplete_sets", "label": "Put back set parts"}, {"key": "set_as_packed", "label": "Set as packed"}]"#)
        #expect(incompleteSet.fastPickingFinish == .confirm(.putBackIncompleteSets))

        let bayNext = try note(state: "handling", actions: #"[{"key": "set_as_picked", "label": "Set as picked"}, {"key": "set_as_packed", "label": "Set as packed"}]"#)
        #expect(bayNext.fastPickingFinish == .chooseBay)

        let nothing = try note(state: "handling", actions: "[]")
        #expect(nothing.fastPickingFinish == .openNote)
    }

    @Test("A note handled by someone else says who has it when it can be taken over")
    func takeOverNotice() throws {
        let waiting = try note(state: "handling_blocked", actions: waitingActions, canHandle: false)
        #expect(waiting.takeOverNotice?.title == "Picked by Kim")
        let mine = try note(state: "handling_blocked", actions: #"[{"key": "back_to_picking", "label": "Back to picking"}]"#)
        #expect(mine.takeOverNotice == nil)
    }

    @Test("Cash on delivery, priority, replacement, export and extra packing show as flags")
    func flags() throws {
        let flagged = try note(
            state: "handling",
            actions: "[]",
            flags: #""is_premium_dispatch": true, "is_cash_on_delivery": true, "has_extra_packing": true, "is_export": true, "is_shipping_by_external": true, "has_gift_message": true, "customer": {"name": "Jo", "is_vip": true},"#,
            type: "replacement"
        )
        #expect(flagged.flagChips == [
            Chip("Priority", .orange),
            Chip("VIP", .lime),
            Chip("Replacement", .orange),
            Chip("Shipped by the channel"),
            Chip("Export"),
            Chip("Extra packing", .warn),
            Chip("Gift message"),
            Chip("Cash on delivery", .warn)
        ])

        let premium = try note(state: "handling", actions: "[]", flags: #""is_premium_dispatch": true,"#)
        #expect(premium.flagChips == [Chip("Priority", .orange)])

        let plain = try note(state: "handling", actions: "[]")
        #expect(plain.flagChips.isEmpty)
    }

    @Test("A hardware scan on the picking screen goes to scan to pick only when the note can be scanned")
    func pickingScanRoute() throws {
        let picking = try note(state: "handling", actions: "[]")
        #expect(picking.pickingScanRoute(canScanToPick: true) == .scanToPick)
        #expect(picking.pickingScanRoute(canScanToPick: false) == .ignored)
        let someoneElses = try note(state: "handling", actions: "[]", canHandle: false)
        #expect(someoneElses.pickingScanRoute(canScanToPick: true) == .ignored)
        let dropshipping = try note(state: "handling", actions: "[]", shop: "dropshipping")
        #expect(dropshipping.pickingScanRoute(canScanToPick: true) == .ignored)
        let waiting = try note(state: "handling_blocked", actions: "[]")
        #expect(waiting.pickingScanRoute(canScanToPick: true) == .ignored)
    }

    @Test("A hardware scan on the picking screen is sent as scan-pick through the scan queue")
    func pickingScanSendsScanPick() async throws {
        let calls = PickingScanCalls()
        let store = try pickingStore(calls: calls)
        let queued = try #require(store.pickingScreenScan("AR800", code: " 6001 "))
        let reply = await queued.value
        #expect(reply.outcome == .picked(sko: "SKO-31", left: 1))
        let sent = await calls.sent
        #expect(sent.count == 1)
        #expect(sent.first?.path == "scan-pick")
        #expect(sent.first?.body?["barcode"] == .string("6001"))
        #expect(sent.first?.body?["delivery_note_item_id"] == nil)

        let blocked = try pickingStore(calls: PickingScanCalls(), pickAndPack: false)
        #expect(blocked.pickingScreenScan("AR800", code: "6001") == nil)
    }

    @Test("Offline, an action that cannot be saved on the phone opens Needs a connection")
    func onlineOnlyDecision() {
        #expect(GoodsOutOnlineOnly.opensScreen(isOnline: false, method: .post, queued: nil))
        #expect(GoodsOutOnlineOnly.opensScreen(isOnline: false, method: .post, queued: .failed(message: GoodsOutOnlineOnly.refusal)))
        #expect(!GoodsOutOnlineOnly.opensScreen(isOnline: false, method: .post, queued: .done(message: "Saved on this phone. It syncs when you are back online.")))
        #expect(!GoodsOutOnlineOnly.opensScreen(isOnline: false, method: .post, queued: .failed(message: "Earlier offline work on this needs you first")))
        #expect(!GoodsOutOnlineOnly.opensScreen(isOnline: false, method: .get, queued: nil))
        #expect(!GoodsOutOnlineOnly.opensScreen(isOnline: true, method: .post, queued: nil))
    }
}
