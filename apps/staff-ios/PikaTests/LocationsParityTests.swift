import Foundation
import Testing
@testable import Pika

@MainActor
struct LocationsParityTests {
    private func decode<T: Decodable>(_ type: T.Type, _ json: String) throws -> T {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        return try decoder.decode(T.self, from: Data(json.utf8))
    }

    private func locationJSON(extra: String) -> String {
        #"{"id":7,"code":"A-03-02","status":"operational","area":{"id":3,"code":"A","name":"Picking"},"allow_stocks":true,"allow_fulfilment":false,"allow_dropshipping":false,"is_goods_out":false,"keep_empty_org_stocks":false,"max_weight":null,"max_volume":null,"number_org_stock_slots":0,"number_empty_stock_slots":0,"number_pallets":0,"stock_value":0,"audited_at":null"# + extra + "}"
    }

    @Test func listRowsShowSlotsCapacityAndPalletsFromTheList() {
        let stocked = LocationsLocation(code: "A-01", areaCode: "A", scopes: [.stocks], maxWeightKg: 120, maxVolumeM3: 1.2, remote: LocationsRemoteSummary(id: 1, slotCount: 3, emptySlotCount: 1, palletCount: 2, stockValue: 0))
        let empty = LocationsLocation(code: "A-02", areaCode: "A", scopes: [.stocks], remote: LocationsRemoteSummary(id: 2, slotCount: 0, emptySlotCount: 0, palletCount: 0, stockValue: 0))

        #expect(stocked.listSubtitle == "Area A · 3 slots, 1 empty · Max 120 kg · 1.2 m³ · 2 pallets")
        #expect(empty.listSubtitle == "Area A · empty")
    }

    @Test func theBarcodeShowsOnlyWhenAikuSendsOne() throws {
        let blank = LocationsLocation(remote: try decode(MobileLocation.self, locationJSON(extra: #","barcode":" ","last_audited_at":null"#)))
        let labelled = LocationsLocation(remote: try decode(MobileLocation.self, locationJSON(extra: #","barcode":"LOC-7","last_audited_at":"2026-12-03T12:00:00+00:00""#)))

        #expect(blank.barcode == nil)
        #expect(blank.auditSummary == "Never audited")
        #expect(labelled.barcode == "LOC-7")
        #expect(labelled.auditSummary == "Audited 3 Dec")
    }

    @Test func anSkoKnowsItsPickingLocationsAndDecimalLevels() throws {
        let remote = try decode(MobileLocation.OrgStock.self, #"{"id":5,"code":"SKO-1","name":"Bath bomb","location_org_stock_id":11,"quantity":"30","type":"storing","value":null,"notes":null,"default_wholesale_picking_location":false,"default_dropshipping_picking_location":false,"min_stock":"12.5","max_stock":48,"replenishment_stock":null,"picking_location":{"id":9,"code":"B-01"},"picking_dropshipping_location":{"id":7,"code":"A-03-02"}}"#)
        let slot = LocationsSlot(remote: remote)

        #expect(slot.pickingDetail(for: .wholesale) == "B-01")
        #expect(slot.pickingDetail(for: .dropshipping) == "A-03-02")
        #expect(slot.minStock == 12.5)
        #expect(slot.maxStock == 48)
        #expect(slot.replenishment == nil)
    }

    @Test func levelsTakeDecimalsBlanksAndRefuseTheRest() {
        let settings = LocationsSlotSettings(type: .picking, roles: [], minStock: 1, maxStock: 2, replenishment: 3, note: "")
        let parsed = LocationsLevelText.apply([
            LocationsSlotField.minStock: "12,5",
            LocationsSlotField.maxStock: " ",
            LocationsSlotField.replenishment: "-1",
        ], to: settings)

        #expect(parsed.settings.minStock == 12.5)
        #expect(parsed.settings.maxStock == nil)
        #expect(parsed.invalid == [LocationsSlotField.replenishment])
        #expect(LocationsLevelText.text(12) == "12")
        #expect(LocationsLevelText.text(12.5) == "12.5")
        #expect(LocationsLevelText.text(nil) == "")
    }

    @Test func theFilterRowCountsFiltersAndSaysWhenSorted() {
        var sorted = LocationsFilter()
        sorted.sort = .stockValue
        var filtered = LocationsFilter()
        filtered.areas = ["A", "B"]

        #expect(LocationsFilter.none.activeParts.isEmpty)
        #expect(sorted.activeParts == ["sorted"])
        #expect(filtered.activeParts == ["2 filters"])
    }

    @Test func switchingTheEmptyLocationListStartsItAgain() {
        let feed = LocationsEmptySlotsFeed(kind: .toRemove)

        feed.show(.removedLastWeek)

        #expect(feed.kind == .removedLastWeek)
        #expect(feed.slots.isEmpty)
        #expect(feed.currentPage == 0)
        #expect(LocationsEmptySlotsKind.switchOrder.map(\.switchTitle) == ["To remove", "Removed"])
    }
}
