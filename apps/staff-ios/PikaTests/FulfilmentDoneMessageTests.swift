import Foundation
import Testing
@testable import Pika

@MainActor
struct FulfilmentDoneMessageTests {
    private func decode<Value: Decodable>(_ type: Value.Type, _ json: String) throws -> Value {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        return try decoder.decode(type, from: Data(json.utf8))
    }

    @Test func palletDeliveryWritesAreNamedAsOnAndroid() throws {
        let delivery = try decode(MobilePalletDeliveryDetail.self, #"{"id":392,"reference":"D-34","state":"booking_in","counts":{"pallets":1,"boxes":0,"oversizes":0,"total":1,"booked_in":1,"not_received":0},"pallets":[{"id":7,"reference":"P-7","state":"booked_in","location":{"id":77,"code":"F-01"}}]}"#)

        #expect(PalletDeliveryLive.doneMessage(.receive, delivery: delivery) == "D-34 marked as received")
        #expect(PalletDeliveryLive.doneMessage(.startBooking, delivery: delivery) == "Booking in started for D-34")
        #expect(PalletDeliveryLive.doneMessage(.finishBooking, delivery: delivery) == "D-34 set as booked in")
        #expect(PalletDeliveryLive.doneMessage(.bookIn(palletID: 7, body: MobilePalletBookInBody(locationId: 77, locationCode: nil)), delivery: delivery) == "P-7 booked in at F-01")
        #expect(PalletDeliveryLive.doneMessage(.notReceived(palletID: 7), delivery: delivery) == "P-7 set as not received")
        #expect(PalletDeliveryLive.doneMessage(.undoNotReceived(palletID: 7), delivery: delivery) == "P-7 set back to received")
        #expect(PalletDeliveryLive.doneMessage(.notReceivedRemaining, delivery: delivery) == nil)
    }

    @Test func storedPalletWritesAreNamedAsOnAndroid() throws {
        let pallet = try decode(MobileStoredPallet.self, #"{"id":1,"reference":"P-1","state":"storing","location":{"id":8,"code":"4W12"}}"#)

        #expect(StoredPalletLive.doneMessage(.move(MobilePalletBookInBody(locationId: 8, locationCode: nil)), pallet: pallet) == "P-1 moved to 4W12")
        #expect(StoredPalletLive.doneMessage(.incident(MobilePalletIncidentBody(state: "lost", message: nil)), pallet: pallet) == "P-1 set as lost")
        #expect(StoredPalletLive.doneMessage(.incident(MobilePalletIncidentBody(state: "damaged", message: nil)), pallet: pallet) == "P-1 set as damaged")
        #expect(StoredPalletLive.doneMessage(.backToStoring, pallet: pallet) == "P-1 is back in storage")
    }

    @Test func palletReturnWritesAreNamedAsOnAndroid() throws {
        let palletReturn = try decode(MobilePalletReturnDetail.self, #"{"id":6,"reference":"R-6","type_group":"pallets","state":"picking","is_collection":false,"in_picking_session":false,"counts":{"lines":2,"picked":0,"not_picked":0,"to_pick":2,"waiting_customer_service":0},"pallets":[{"line_id":10,"line_state":"picking","waiting_customer_service":false,"pallet":{"id":1,"reference":"P-10"},"stored_items":[],"available_actions":[]}],"stored_items":[{"stored_item":{"id":55,"reference":"SI-55"},"quantity_ordered":5,"quantity_picked":0,"quantity_not_picked":0,"quantity_to_pick":5,"lines":[{"line_id":900,"quantity_ordered":5,"quantity_picked":0,"quantity_not_picked":0,"quantity_to_pick":5,"quantity_on_pallet":5,"waiting_customer_service":false,"available_actions":[]}],"other_pallets":[]}],"inserts":{"total":0,"unprinted":0},"shipments":[],"parcels":[],"shipment_required":false,"can_scan":true,"available_actions":[]}"#)

        #expect(PalletReturnLive.doneMessage(.startPicking, palletReturn: palletReturn) == "Picking started for R-6")
        #expect(PalletReturnLive.doneMessage(.finishPicking, palletReturn: palletReturn) == "R-6 set as picked")
        #expect(PalletReturnLive.doneMessage(.pickPallet(lineID: 10, requestID: "x"), palletReturn: palletReturn) == "P-10 picked")
        #expect(PalletReturnLive.doneMessage(.pickItem(lineID: 900, quantity: 3, requestID: "x"), palletReturn: palletReturn) == "3 × SI-55 picked")
        #expect(PalletReturnLive.doneMessage(.notPicked(lineID: 10, quantity: nil), palletReturn: palletReturn) == "P-10 set as not picked")
        #expect(PalletReturnLive.doneMessage(.undo(lineID: 900), palletReturn: palletReturn) == "Pick of SI-55 undone")
        #expect(PalletReturnLive.doneMessage(.setLeaving(collection: true, addressID: nil), palletReturn: palletReturn) == "R-6: the customer collects it")
        #expect(PalletReturnLive.doneMessage(.setLeaving(collection: false, addressID: 4), palletReturn: palletReturn) == "R-6 will be shipped")
        #expect(PalletReturnLive.doneMessage(.addShipment(shipperID: 1, tracking: nil), palletReturn: palletReturn) == "Shipment added")
        #expect(PalletReturnLive.doneMessage(.scan(barcode: "x", requestID: "y"), palletReturn: palletReturn) == nil)
    }
}
