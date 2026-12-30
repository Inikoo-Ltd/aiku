import Foundation
import Testing
@testable import Pika

@MainActor
struct GoodsOutParityTests {
    private func remoteNote(state: GoodsOutDeliveryNoteState = .picking, actions: [GoodsOutAvailableAction] = [], configure: (inout GoodsOutRemoteDetails) -> Void = { _ in }) -> GoodsOutDeliveryNote {
        var note = GoodsOutFixtures.notes[0]
        note.state = state
        var remote = GoodsOutRemoteDetails()
        remote.isDetailed = true
        remote.actions = actions
        configure(&remote)
        note.remote = remote
        return note
    }

    private func item(id: Int = 11, toPick: Double? = nil, toPack: Double? = nil) -> GoodsOutActionItemDTO {
        GoodsOutActionItemDTO(
            id: id,
            code: "SKO-1",
            name: "Candle",
            quantityRequired: 3,
            quantityPicked: 1,
            quantityToPick: toPick,
            quantityToPickLabel: nil,
            locationCode: "A-01",
            locationOrgStockId: 91,
            quantityPacked: 0,
            quantityToPack: toPack,
            quantityToPackLabel: nil
        )
    }

    @Test func queuedIsItsOwnBucket() {
        let queued = GoodsOutDeliveryNoteState(apiState: "queued")
        #expect(queued == .queued)
        #expect(queued?.apiBucket == "queued")
        #expect(queued?.title == "In session")
        #expect(queued?.isToDoStage == true)
        #expect(GoodsOutDeliveryNoteState(apiState: "unassigned") == .todo)
        #expect(GoodsOutDeliveryNoteState.listTabs.prefix(3) == [.todo, .queued, .picking])
        #expect(GoodsOutDeliveryNoteState.backlogColumns.contains(.queued))
    }

    @Test func backlogRowsKeepQueuedApartAndUseTheWarehouseTotal() {
        let counts = GoodsOutMapper.stateCounts(["unassigned": 7, "queued": 1, "handling": 2, "dispatched": 99])
        #expect(counts[.todo] == 7)
        #expect(counts[.queued] == 1)
        #expect(counts[.dispatched] == nil)
        #expect(GoodsOutBacklogRow(channel: .wholesale, counts: counts, inWarehouse: 40).total == 40)
        #expect(GoodsOutBacklogRow(channel: .wholesale, counts: counts).total == 10)
    }

    @Test func listScanOpensOnlyADeliveryNote() {
        let note = MobileScanResult(code: "AR1", type: "delivery_note", deliveryNote: MobileScannedDeliveryNote(id: 5, reference: "AR1"))
        #expect(GoodsOutListScanOutcome.of(note, code: "AR1") == .open(id: 5, reference: "AR1"))
        let sko = MobileScanResult(code: "123", type: "sko", sko: MobileScannedSko(id: 1, code: "SKO-1"))
        #expect(GoodsOutListScanOutcome.of(sko, code: "123") == .noDeliveryNote(code: "123"))
    }

    @Test func scanTargetFollowsAndroidRules() {
        let current = GoodsOutScanTarget(lineID: 1, barcode: "B")
        #expect(GoodsOutScanTarget.after(current, status: "not_found", item: nil, barcode: "X", isPacking: false) == current)
        #expect(GoodsOutScanTarget.after(current, status: "wrong_state", item: nil, barcode: "X", isPacking: false) == current)
        let picked = GoodsOutScanTarget.after(current, status: "picked", item: item(toPick: 2), barcode: "X", isPacking: false)
        #expect(picked == GoodsOutScanTarget(lineID: 11, barcode: "X", locationCode: "A-01", locationOrgStockID: 91))
        #expect(GoodsOutScanTarget.after(current, status: "picked", item: item(toPick: 0), barcode: "X", isPacking: false) == nil)
        let packed = GoodsOutScanTarget.after(nil, status: "packed", item: item(toPack: 1), barcode: "X", isPacking: true)
        #expect(packed == GoodsOutScanTarget(lineID: 11, barcode: "X", isPacking: true))
    }

    @Test func waitingSendsTheChosenQuantity() {
        var line = GoodsOutLine(sko: "SKO-1", name: "Candle", location: "A-01", required: 5)
        line.apiID = 4
        line.quantityToPick = 5
        line.quantityWaitingWarehouse = 1
        let action = line.waitingAction(kind: .warehouse, note: nil, quantity: 2)
        #expect(action?.body?["quantity"] == .int(3))
        let all = line.waitingAction(kind: .crm, note: nil)
        #expect(all?.body?["quantity"] == .int(5))
    }

    @Test func lineRowShowsPickingsAndNotices() {
        var line = GoodsOutLine(sko: "SKO-1", name: "Candle", location: "A-01", required: 5)
        line.pickings = [
            GoodsOutLinePicking(id: 1, locationCode: "A-01-02", quantity: 3),
            GoodsOutLinePicking(id: 2, quantity: 2, isNotPicked: true, reasonLabel: "Out of stock")
        ]
        line.noteToPickers = "Fragile"
        line.unNumbers = "UN1266"
        line.isIndivisibleSet = true
        #expect(line.pickingTexts(showsBoxes: false) == ["3 picked from A-01-02", "2 not picked · Out of stock"])
        #expect(line.noticeTexts == ["Note for pickers: Fragile", "UN number: UN1266", "Indivisible set"])
    }

    @Test func waitingChipShowsTheWaitingQuantity() {
        var line = GoodsOutLine(sko: "SKO-1", name: "Candle", location: "A-01", required: 5)
        line.apiID = 1
        line.quantityWaitingWarehouse = 2
        #expect(line.remoteChip == Chip("Waiting · warehouse · 2", .warn))
        line.quantityWaitingWarehouseLabel = "½"
        #expect(line.remoteChip == Chip("Waiting · warehouse · ½", .warn))
    }

    @Test func moreSheetGroupsActionsLikeAndroid() {
        let note = remoteNote(actions: [
            GoodsOutAvailableAction(key: "cancel", label: "Cancel"),
            GoodsOutAvailableAction(key: "change_trolley", label: "Change trolley"),
            GoodsOutAvailableAction(key: "undo_packing", label: "Undo packing", disabledReason: "Not now"),
            GoodsOutAvailableAction(key: "change_picker", label: "Change picker")
        ])
        let groups = GoodsOutMoreGroup.groups(for: note)
        #expect(groups.map(\.title) == ["Picker", "Trolley and bay", "Undo", "Supervisor"])
        #expect(groups.last?.isBeforeTalk == false)
        #expect(groups[2].actions.first?.disabledReason == "Not now")
    }

    @Test func peopleRowsOfferChangeAndUnlock() {
        var note = remoteNote(actions: [
            GoodsOutAvailableAction(key: "change_picker", label: "Change picker"),
            GoodsOutAvailableAction(key: "take_over", label: "Take over"),
            GoodsOutAvailableAction(key: "change_trolley", label: "Change trolley", disabledReason: "No")
        ])
        note.picker = "Kim"
        note.pickerID = 8
        note.trolley = "T-03"
        let rows = note.peopleRows(currentUserID: 7)
        #expect(rows.map(\.kind) == [.picker, .trolley])
        #expect(rows[0].title == "Kim")
        #expect(rows[0].change?.key == "change_picker")
        #expect(rows[0].unlock?.key == "take_over")
        #expect(rows[1].change == nil)
    }

    @Test func viewOnlyReasonsFollowAndroid() {
        #expect(GoodsOutViewOnly.reason(isEditable: false, hasHandler: true) == "You can see this delivery note but not work on it.")
        #expect(GoodsOutViewOnly.reason(isEditable: true, hasHandler: false) == "Nobody is working on this delivery note yet.")
        #expect(GoodsOutViewOnly.reason(isEditable: true, hasHandler: true) == "Only the picker or packer of this delivery note can work on it.")
    }

    @Test func inPickingSessionWarningNamesThePicker() {
        var note = remoteNote(state: .queued) { remote in
            remote.warning = "Server text"
            remote.inPickingSession = true
        }
        note.picker = "Kim"
        note.pickerID = 8
        #expect(note.warning(forUserID: 7) == .inPickingSession(picker: "Kim"))
        #expect(note.warning(forUserID: 8) == nil)
        note.remote?.inPickingSession = false
        #expect(note.warning(forUserID: 7) == .text("Server text"))
    }

    @Test func sessionLocationIsPickedByHandWhenEveryOrderIsDropshipping() {
        let entry = MobilePickListEntry(key: "A", lines: [
            MobilePickListLine(deliveryNoteItemId: 1, deliveryNoteId: 10),
            MobilePickListLine(deliveryNoteItemId: 2, deliveryNoteId: 11)
        ])
        #expect(PickingSessionHandPicking.isPickedByHandOnly(entry, dropshippingByNote: [10: true, 11: true]))
        #expect(!PickingSessionHandPicking.isPickedByHandOnly(entry, dropshippingByNote: [10: true]))
        #expect(!PickingSessionHandPicking.isPickedByHandOnly(entry, dropshippingByNote: [10: true, 11: false]))
        #expect(!PickingSessionHandPicking.isPickedByHandOnly(nil, dropshippingByNote: [:]))
    }

    @Test func filterPreviewShowsOnlyTheTotalOfTheShownDraft() {
        let query = GoodsOutListQuery(tab: .queued)
        #expect(GoodsOutFilterPreview.total(for: query, previewed: query, total: 4) == 4)
        #expect(GoodsOutFilterPreview.total(for: query, previewed: GoodsOutListQuery(), total: 4) == nil)
    }

    @Test func remoteFastPickingKeepsTheServerOrder() {
        let note = remoteNote()
        #expect(note.linesInPickRoute.map(\.id) == note.lines.map(\.id))
    }

    @Test func sessionSelectionStartsWithTheLongPressedNote() {
        let store = GoodsOutStore(notes: GoodsOutFixtures.notes)
        store.beginSessionSelection(with: "AR24816")
        #expect(store.isSelectingForSession)
        #expect(store.selectedForSession == ["AR24816"])
        store.clearSessionSelection()
        #expect(!store.isSelectingForSession)
        #expect(store.selectedForSession.isEmpty)
    }
}
