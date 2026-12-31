import Foundation
import Testing
@testable import Pika

@MainActor
struct GoodsInTests {
    private func item(_ id: Int, state: String = "received", expected: Double = 10, checked: Double? = nil, placed: Double = 0, toPlace: Double = 0) -> MobileStockDeliveryItem {
        MobileStockDeliveryItem(
            id: id,
            state: state,
            sko: MobileGoodsInSko(id: id, code: "SKO-\(id)", name: "Item \(id)", barcode: "50\(id)"),
            skoExpected: expected,
            skoChecked: checked,
            skoPlaced: placed,
            skoToPlace: toPlace
        )
    }

    private func delivery(_ state: String, items: [MobileStockDeliveryItem], actions: [String] = [], checklist: Bool = false) -> MobileStockDelivery {
        MobileStockDelivery(
            id: 1,
            reference: "SD-1",
            state: state,
            items: items,
            checklist: checklist ? MobileStockDeliveryChecklist(sections: []) : nil,
            availableActions: actions.map { MobileGoodsInAction(key: $0) }
        )
    }

    @Test func beforeReceivingOnlyTheItemsTabShows() {
        let arriving = delivery("dispatched", items: [item(1)])

        #expect(arriving.views == [.items])
        #expect(arriving.defaultView == .items)
        #expect(arriving.stage == .dispatched)
    }

    @Test func inGoodsInTheTabsFollowTheStateAsOnAndroid() {
        #expect(delivery("received", items: [item(1)]).views == [.check, .place, .done])
        #expect(delivery("booked_in", items: [item(1)], checklist: true).views == [.check, .done, .checklist])
        #expect(delivery("placed", items: [item(1)]).views == [.done])
        #expect(delivery("not_received", items: [item(1)]).stage == nil)
    }

    @Test func theDefaultTabIsWhereTheWorkIs() {
        #expect(delivery("received", items: [item(1)]).defaultView == .check)
        #expect(delivery("checked", items: [item(1, checked: 10, toPlace: 10)]).defaultView == .place)
        #expect(delivery("booked_in", items: [item(1, state: "placed", checked: 10, placed: 10)]).defaultView == .done)
    }

    @Test func eachTabListsItsItems() {
        let open = item(1)
        let checked = item(2, checked: 5, toPlace: 5)
        let notReceived = item(3, state: "not_received", checked: 0)
        let placed = item(4, state: "placed", checked: 3, placed: 3)
        let sample = delivery("booking_in", items: [open, checked, notReceived, placed])

        #expect(sample.items(for: .check).map(\.id) == [1, 2, 3])
        #expect(sample.items(for: .place).map(\.id) == [2, 4])
        #expect(sample.items(for: .done).map(\.id) == [4])
        #expect(sample.nextToPlace?.id == 2)
    }

    @Test func linesAreScannedByBarcodeOrCode() {
        let items = [item(1), item(2)]

        #expect(items.matching(code: " 501 ").map(\.id) == [1])
        #expect(items.matching(code: "sko-2").map(\.id) == [2])
        #expect(items.matching(code: "").isEmpty)
    }

    @Test func aCheckRaisedAbovePlacedStockIsNoticed() {
        let raised = item(1, checked: 6)

        #expect(raised.wasRaised(above: 4))
        #expect(!raised.wasRaised(above: 6))
    }

    @Test func checkedQuantitiesShowTheirDifference() {
        #expect(GoodsInDifference.of(checked: 0, expected: 4).chip == Chip("Not received −4", .danger))
        #expect(GoodsInDifference.of(checked: 3, expected: 4).chip == Chip("Under −1", .warn))
        #expect(GoodsInDifference.of(checked: 5.5, expected: 4).chip == Chip("Over +\(FractionGlyphs.apply("1 1/2"))", .orange))
        #expect(GoodsInDifference.of(checked: 32.916667, expected: 33, packedIn: 12).chip == Chip("Under −\(FractionGlyphs.apply("1/12"))", .warn))
        #expect(GoodsInDifference.of(checked: 4, expected: 4).description == "Matches the expected quantity")
    }

    @Test func checkedRowsCarryTheirChip() {
        #expect(item(1).checkLook.chip == nil)
        #expect(item(1, checked: 10).checkLook.chip == Chip("Checked", .success))
        #expect(item(1, checked: 4).checkLook.chip == Chip("Checked · under", .warn))
        #expect(item(1, checked: 0).checkLook.chip == Chip("Not received", .danger))
    }

    @Test func extraItemsCanBeAddedOnlyWhenAikuOffersIt() {
        #expect(delivery("booking_in", items: [item(1)], actions: ["add_item"]).canAddItems)
        #expect(!delivery("booking_in", items: [item(1)], actions: ["check"]).canAddItems)
        #expect(GoodsInDeliveryWrite.addItem(itemID: 7, skoQuantity: 2).path == "items")
        #expect(GoodsInDeliveryWrite.addItem(itemID: 7, skoQuantity: 2).body == ["item_id": .int(7), "sko_quantity": .number(2)])
    }

    @Test func actionsComeFromTheServer() {
        let disabled = MobileGoodsInAction(key: "place", label: "Place", disabledReason: "Check it first")
        let sample = MobileStockDelivery(id: 1, reference: "SD-1", state: "received", availableActions: [MobileGoodsInAction(key: "check"), disabled])

        #expect(sample.canCheck)
        #expect(!sample.canPlace)
        #expect(sample.availableActions.action("place")?.isDisabled == true)
    }

    @Test func clearingFiltersKeepsTheStateAndSearch() {
        let filter = GoodsInDeliveryFilter(state: .checked, source: .agents, search: "AR", dispatched: .week, sort: .reference)

        #expect(filter.activeFilterCount == 2)
        #expect(filter.isFiltered)
        #expect(filter.cleared() == GoodsInDeliveryFilter(state: .checked, search: "AR"))
        #expect(!GoodsInDeliveryFilter(sort: .items).cleared().isFiltered)
    }

    @Test func filterQueryUsesAndroidKeys() {
        let items = GoodsInDeliveryFilter(state: .bookingIn, source: .partners, search: " AR ", dispatched: .week, sort: .newest).query(page: 2).queryItems

        #expect(items.contains(URLQueryItem(name: "state", value: "booking_in")))
        #expect(items.contains(URLQueryItem(name: "dispatched", value: "week")))
        #expect(items.contains(URLQueryItem(name: "sort", value: "-date")))
        #expect(items.contains(URLQueryItem(name: "q", value: "AR")))
    }

    @Test func quantitiesUseTheServerLabelOrAtMostTwoDecimals() {
        #expect(GoodsInText.quantity(2.75, label: "2 6/8") == "2\u{202F}⁶⁄₈")
        #expect(GoodsInText.quantity(1234.5) == "1234.5")
        #expect(GoodsInText.number(1.256) == "1.26")
    }

    @Test func datesShowDayAndMonth() {
        let utc = TimeZone(identifier: "UTC")!
        #expect(GoodsInText.date("2026-11-11T10:30:02+00:00", timeZone: utc) == "11 Nov")
        #expect(GoodsInText.date("2026-11-11", timeZone: utc) == "11 Nov 2026")
        #expect(GoodsInText.date(nil) == nil)
    }

    @Test func problemsUseTheServerMessageOrTheAndroidText() {
        #expect(GoodsInText.problem(APIError.offline) == GoodsInText.offline)
        #expect(GoodsInText.problem(APIError.rejected(message: "No")) == "No")
        #expect(GoodsInText.problem(APIError.http(statusCode: 403)) == GoodsInText.forbidden)
        #expect(GoodsInText.problem(APIError.http(statusCode: 500)) == GoodsInText.server)
        #expect(GoodsInText.isUnsure(APIError.offline))
        #expect(GoodsInText.isUnsure(APIError.http(statusCode: 503)))
        #expect(!GoodsInText.isUnsure(APIError.http(statusCode: 422)))
    }

    @Test func stateTonesMatchAndroid() {
        #expect(GoodsInText.deliveryTone("received") == .info)
        #expect(GoodsInText.deliveryTone("booking_in") == .lime)
        #expect(GoodsInText.deliveryTone("placed") == .success)
        #expect(GoodsInText.deliveryTone("cancelled") == .danger)
        #expect(GoodsInText.returnTone("returning") == .info)
        #expect(GoodsInText.returnTone("done") == .success)
    }

    @Test func partlyPlacedLineDecodesLeniently() throws {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        let full = try decoder.decode(MobileStockDeliveryItem.self, from: Data(#"{"id":1,"state":"checked","sko_expected":30,"sko_checked":7,"sko_placed":7,"sko_to_place":0,"sko_outstanding":23,"sko_outstanding_label":"23","is_rest_not_received":true,"can_set_rest_not_received":true}"#.utf8))
        let old = try decoder.decode(MobileStockDeliveryItem.self, from: Data(#"{"id":1,"state":"checked","sko_expected":30,"sko_checked":7,"sko_placed":7,"sko_to_place":0}"#.utf8))

        #expect(full.skoOutstanding == 23 && full.skoOutstandingLabel == "23")
        #expect(full.isRestNotReceived && full.canSetRestNotReceived)
        #expect(old.skoOutstanding == 0 && !old.isRestNotReceived && !old.canSetRestNotReceived)
    }

    @Test func placementsAreUndoneOnlyWhenAikuAllowsIt() throws {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        let items = #""items":[{"id":1,"state":"checked","placements":[{"id":71,"quantity":4,"quantity_label":"4","location":{"id":7,"code":"67A6"}},{"id":72,"quantity":0,"location":null}]},{"id":2,"state":"cancelled","placements":[{"id":73,"quantity":1}]}]"#
        let allowed = try decoder.decode(MobileStockDelivery.self, from: Data((#"{"id":1,"can_undo_placements":true,"# + items + "}").utf8))
        let old = try decoder.decode(MobileStockDelivery.self, from: Data((#"{"id":1,"# + items + "}").utf8))

        #expect(allowed.undoablePlacements(of: allowed.items[0]).map(\.id) == [71])
        #expect(allowed.undoablePlacements(of: allowed.items[1]).isEmpty)
        #expect(old.items[0].placements.count == 2)
        #expect(old.undoablePlacements(of: old.items[0]).isEmpty)
    }

    @Test func feedbackDecodesLeniently() throws {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        let open = try decoder.decode(MobileStockDelivery.self, from: Data(#"{"id":1,"feedback":{"is_sent":false,"sent_at":null,"rating":null,"topics":[],"comment":null,"recipient":{"code":"AG1","name":"Agent One","is_agent":true},"items_noted":2,"ratings":[{"rating":5,"label":"Excellent","default_comment":"All good.","placeholder":null},{"rating":4,"label":"Good","default_comment":null,"placeholder":"What was off?"}],"topic_options":[{"key":"packing","label":"Packing"}],"max_photos":10}}"#.utf8)).feedback
        let sent = try decoder.decode(MobileStockDelivery.self, from: Data(#"{"id":1,"feedback":{"is_sent":true,"rating":4,"topics":["packing","late"],"topic_options":[{"key":"packing","label":"Packing"}]}}"#.utf8)).feedback
        let notAllowed = try decoder.decode(MobileStockDelivery.self, from: Data(#"{"id":1,"feedback":null}"#.utf8))
        let old = try decoder.decode(MobileStockDelivery.self, from: Data(#"{"id":1}"#.utf8))

        #expect(open?.isSent == false && open?.rating == nil)
        #expect(open?.itemsNoted == 2 && open?.maxPhotos == 10)
        #expect(open?.recipient?.isAgent == true && open?.recipientName == "AG1 Agent One")
        #expect(open?.option(for: 5)?.defaultComment == "All good." && open?.option(for: 4)?.placeholder == "What was off?")
        #expect(sent?.isSent == true && sent?.rating == 4)
        #expect(sent?.topicLabels == ["Packing", "late"])
        #expect(notAllowed.feedback == nil && old.feedback == nil)
    }

    private let openFeedback = MobileStockDeliveryFeedback(
        ratings: [
            MobileStockDeliveryFeedback.Rating(rating: 5, label: "Excellent", defaultComment: "All good."),
            MobileStockDeliveryFeedback.Rating(rating: 4, label: "Good"),
        ],
        topicOptions: [MobileStockDeliveryFeedback.Topic(key: "packing", label: "Packing"), MobileStockDeliveryFeedback.Topic(key: "labels", label: "Labels")]
    )

    @Test func fiveStarsSuggestACommentAndFewerTakeItBack() {
        var draft = GoodsInFeedbackDraft()
        #expect(!draft.canSend)

        draft.rate(5, in: openFeedback)
        #expect(draft.comment == "All good." && draft.canSend)
        draft.rate(4, in: openFeedback)
        #expect(draft.comment.isEmpty && !draft.canSend)

        draft.comment = "Two boxes were wet"
        draft.rate(5, in: openFeedback)
        #expect(draft.comment == "Two boxes were wet")
        draft.rate(4, in: openFeedback)
        #expect(draft.comment == "Two boxes were wet" && draft.canSend)
    }

    @Test func feedbackIsSentWithTheTopicsInTheirOwnOrder() {
        var draft = GoodsInFeedbackDraft()
        draft.rate(5, in: openFeedback)
        draft.comment = "  "
        draft.toggle(topic: "labels")
        draft.toggle(topic: "packing")

        #expect(draft.body(for: openFeedback) == GoodsInFeedbackBody(rating: 5, topics: ["packing", "labels"], comment: nil))
    }

    @Test func partlyPlacedLineNeedsAnotherCount() {
        #expect(MobileStockDeliveryItem(id: 1, state: "checked", sko: nil, skoExpected: 30, skoChecked: 7, skoPlaced: 7, skoToPlace: 0, skoOutstanding: 23).needsCheck)
        #expect(!MobileStockDeliveryItem(id: 1, state: "checked", sko: nil, skoExpected: 30, skoChecked: 7, skoPlaced: 0, skoToPlace: 7, skoOutstanding: 23).needsCheck)
        #expect(!MobileStockDeliveryItem(id: 1, state: "checked", sko: nil, skoExpected: 30, skoChecked: 30, skoPlaced: 30).needsCheck)
        #expect(!MobileStockDeliveryItem(id: 1, state: "placed", sko: nil, skoExpected: 30, skoChecked: 7, skoPlaced: 7, skoOutstanding: 23).needsCheck)
    }

    @Test func countsAddUpOnALineWithStockOnAShelf() {
        let partly = MobileStockDeliveryItem(id: 1, state: "checked", sko: nil, skoExpected: 30, skoChecked: 7, skoPlaced: 7, skoToPlace: 0, skoOutstanding: 23)
        let waiting = MobileStockDeliveryItem(id: 1, state: "checked", sko: nil, skoExpected: 30, skoChecked: 12, skoPlaced: 7, skoToPlace: 5, skoOutstanding: 23)
        let fresh = MobileStockDeliveryItem(id: 1, state: "received", sko: nil, skoExpected: 30)

        #expect(partly.countStart == 0)
        #expect(waiting.countStart == 5)
        #expect(fresh.countStart == 30)
        #expect(partly.checkedTotal(count: 10) == 17)
        #expect(fresh.checkedTotal(count: 12) == 12)
    }

    @Test func partsOfAPackedSkoAddUpToWholeOnes() {
        var value = 2.0
        for _ in 0..<3 { value = PartQuantityStepper.stepped(value, by: 1, parts: 3) }

        #expect(value == 3)
        #expect(PartQuantityStepper.stepped(0.3333, by: -1, parts: 3) == 0)
        #expect(PartQuantityStepper.smallest(packedIn: 12) == 0.083333)
        #expect(PartQuantityStepper.smallest(packedIn: 1) == 1)
    }

    @Test func partsOfAPartlyPlacedLineAddUpToTheWholeQuantity() {
        for (packedIn, placed) in [(12.0, 0.0833), (12, 0.1667), (3, 0.3333)] {
            let item = MobileStockDeliveryItem(id: 1, state: "checked", sko: MobileGoodsInSko(id: 1, code: "A", packedIn: packedIn), skoExpected: 1, skoPlaced: placed, skoToPlace: 1 - placed)
            let parts = Int(packedIn)
            let down = PartQuantityStepper.stepped(item.countStart, by: -1, parts: parts)

            #expect(item.checkedTotal(count: PartQuantityStepper.stepped(down, by: 1, parts: parts)) == 1)
        }
    }

    @Test func pickingLocationIsTickedAsOnTheWebsite() {
        let fresh = MobileStockDeliveryItem(id: 1, state: "checked", sko: nil, skoExpected: 5)

        #expect(fresh.placesAsPicking(choice: .another))
        #expect(!fresh.placesAsPicking(choice: .link(locationOrgStockID: 3)))
    }

    @Test func placingTheLastItemAsksWhenLinesAreOverOrUnder() {
        func delivery(_ items: [MobileStockDeliveryItem]) -> MobileStockDelivery {
            MobileStockDelivery(id: 1, reference: "SD-1", state: "booking_in", items: items)
        }
        let short = MobileStockDeliveryItem(id: 1, state: "placed", sko: nil, skoExpected: 10, skoChecked: 8, skoPlaced: 8)
        let last = MobileStockDeliveryItem(id: 2, state: "checked", sko: nil, skoExpected: 5, skoChecked: 5, skoToPlace: 5)
        let exact = MobileStockDeliveryItem(id: 3, state: "placed", sko: nil, skoExpected: 4, skoChecked: 4, skoPlaced: 4)

        #expect(delivery([short, last]).linesOffWhenFinished(placing: 5, of: 2) == 1)
        #expect(delivery([short, last]).linesOffWhenFinished(placing: 3, of: 2) == nil)
        #expect(delivery([exact, last]).linesOffWhenFinished(placing: 5, of: 2) == nil)
        #expect(delivery([short, last, MobileStockDeliveryItem(id: 4, state: "received", sko: nil, skoExpected: 1)]).linesOffWhenFinished(placing: 5, of: 2) == nil)
    }

    @Test func restNotReceivedSendsNoQuantity() {
        let write = GoodsInDeliveryWrite.restNotReceived(itemID: 9)

        #expect(write.path == "items/9/check")
        #expect(write.body == ["rest_not_received": .bool(true)])
        #expect(GoodsInDeliveryWrite.check(itemID: 9, skoQuantity: 17).body == ["sko_quantity": .number(17)])
    }

    @Test func aCountAboveWhatTheDeliverySentAsksFirst() {
        let surplus = item(1, expected: 10).surplus(ifChecked: 12.5)

        #expect(surplus?.itemID == 1)
        #expect(surplus?.code == "SKO-1")
        #expect(surplus?.total == 12.5)
        #expect(surplus?.extra == 2.5)
        #expect(item(1, expected: 10).surplus(ifChecked: 10) == nil)
        #expect(item(1, expected: 10).surplus(ifChecked: 4) == nil)
    }

    @Test func aSurplusAlreadyCountedIsNotAskedAgain() {
        #expect(item(1, expected: 10, checked: 12).surplus(ifChecked: 12) == nil)
        #expect(item(1, expected: 10, checked: 12).surplus(ifChecked: 11) == nil)
        #expect(item(1, expected: 10, checked: 12).surplus(ifChecked: 14)?.extra == 4)
    }

    @Test func stockAlreadyPutAwayCountsTowardsTheSurplus() {
        let putAway = item(1, expected: 10, checked: 10, placed: 10)

        #expect(putAway.surplus(ifChecked: putAway.checkedTotal(count: 6))?.total == 16)
        #expect(putAway.surplus(ifChecked: putAway.checkedTotal(count: 6))?.extra == 6)
        #expect(item(1, expected: 10, checked: 4, placed: 4).surplus(ifChecked: 10) == nil)
    }

    @Test func theSurplusMessageNamesTheLineAndTheExtra() {
        let surplus = GoodsInSurplus(itemID: 1, code: "ABB-07a", skoQuantity: 12, total: 12, extra: 2)

        #expect(surplus.message == "ABB-07a: that makes 12, 2 more than the delivery sent. Is it extra stock that arrived? To move stock to another location use Move stock, not put away again.")
        #expect(GoodsInSurplus(itemID: 1, code: "ABB-07a", skoQuantity: 12, total: 12, extra: 2, serverMessage: "From Aiku").message == "From Aiku")
    }

    @Test func onlyAConfirmedSurplusSendsTheConfirmation() {
        #expect(GoodsInDeliveryWrite.check(itemID: 9, skoQuantity: 12, confirmSurplus: true).body == ["sko_quantity": .number(12), "confirm_surplus": .bool(true)])
        #expect(GoodsInDeliveryWrite.check(itemID: 9, skoQuantity: 12, confirmSurplus: true).path == "items/9/check")
    }

    @Test func closingSendsWhetherTheLinesWereChecked() {
        #expect(GoodsInDeliveryWrite.close(acknowledgeExceptions: true).path == "close")
        #expect(GoodsInDeliveryWrite.close(acknowledgeExceptions: true).body == ["acknowledge_exceptions": .bool(true)])
        #expect(GoodsInDeliveryWrite.close(acknowledgeExceptions: false).body == ["acknowledge_exceptions": .bool(false)])
    }

    @Test func closeIsOfferedOnlyWhenAikuSendsIt() {
        #expect(delivery("booking_in", items: [item(1, state: "placed", checked: 10, placed: 10)], actions: ["close"]).closeAction?.key == "close")
        #expect(delivery("booking_in", items: [item(1, state: "placed", checked: 10, placed: 10)], actions: ["place"]).closeAction == nil)
    }

    @Test func closeExceptionsDecodeLeniently() throws {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        let json = #"{"id":1,"state":"booking_in","close_exceptions":[{"code":"ABB-07a","expected":33,"received":"35.5","issue":"Over delivered"},{"code":null,"expected":4,"received":0,"issue":"Not received"}]}"#
        let decoded = try decoder.decode(MobileStockDelivery.self, from: Data(json.utf8))

        #expect(decoded.closeExceptions == [
            MobileStockDelivery.CloseException(code: "ABB-07a", expected: 33, received: 35.5, issue: "Over delivered"),
            MobileStockDelivery.CloseException(code: nil, expected: 4, received: 0, issue: "Not received"),
        ])
        #expect(decoded.closeExceptions[0].isOver)
        #expect(!decoded.closeExceptions[1].isOver)
        #expect(try decoder.decode(MobileStockDelivery.self, from: Data(#"{"id":1,"state":"booking_in"}"#.utf8)).closeExceptions.isEmpty)
    }

    @Test func closeExceptionLinesAreTintedOrangeOverAndRedUnder() {
        #expect(MobileStockDelivery.CloseException(code: "A", expected: 33, received: 35.5, issue: "Over delivered").tone == .orange)
        #expect(MobileStockDelivery.CloseException(code: "B", expected: 4, received: 0, issue: "Not received").tone == .danger)
    }

    @Test func closeExceptionLinesFindTheirItemBySkoCode() {
        let sample = delivery("booking_in", items: [item(1), item(2)])

        #expect(sample.item(skoCode: "SKO-2")?.id == 2)
        #expect(sample.item(skoCode: "SKO-9") == nil)
    }

    @Test func theDoneTabOffersNextBesideClose() {
        let placed = [item(1, state: "placed", checked: 10, placed: 10)]

        #expect(delivery("booking_in", items: placed, actions: ["close"]).offersSoftNextDelivery(in: .done))
        #expect(!delivery("booking_in", items: placed, actions: ["close"]).offersSoftNextDelivery(in: .check))
        #expect(!delivery("booking_in", items: placed).offersSoftNextDelivery(in: .done))
    }

    @Test func doneRowsFollowAndroid() {
        var full = item(1, state: "placed", expected: 10, checked: 10, placed: 10)
        full.stateLabel = "Placed"
        var short = item(2, state: "placed", expected: 10, checked: 6, placed: 6)
        short.stateLabel = "Placed"
        var cancelled = item(3, state: "cancelled", expected: 10)
        cancelled.stateLabel = "Cancelled"
        var rest = item(4, state: "placed", expected: 10, checked: 10, placed: 6)
        rest.isRestNotReceived = true

        #expect(full.doneLook == GoodsInDoneLook(chip: Chip("Placed", .success), required: "10", quantityTone: .success))
        #expect(short.doneLook == GoodsInDoneLook(chip: Chip("Placed", .warn), required: "10", quantityTone: .warn))
        #expect(cancelled.doneLook.chip == Chip("Cancelled", .danger))
        #expect(rest.doneLook.chip == Chip("Rest not received", .danger))
    }

    @Test func closeIsOfferedByItselfOnce() async {
        let closable = delivery("booking_in", items: [item(1, state: "placed", checked: 10, placed: 10)], actions: ["close"])
        let feed = GoodsInDeliveryFeed(warehouseID: 1, deliveryID: 9001, service: GoodsInService(delivery: { _, _ in closable }))

        #expect(!feed.shouldOfferClose)
        await feed.load()
        #expect(feed.shouldOfferClose)
        feed.closeOffered()
        #expect(!feed.shouldOfferClose)
    }

    @Test func closeIsNotOfferedWithoutTheAction() async {
        let open = delivery("booking_in", items: [item(1, checked: 10, toPlace: 10)], actions: ["place"])
        let feed = GoodsInDeliveryFeed(warehouseID: 1, deliveryID: 9002, service: GoodsInService(delivery: { _, _ in open }))

        await feed.load()
        #expect(!feed.shouldOfferClose)
    }

    private let placeLocations = [
        MobileGoodsInItemLocation(locationOrgStockId: 70, location: MobileGoodsInPlaceRef(id: 7, code: "4W11"), type: "picking"),
        MobileGoodsInItemLocation(locationOrgStockId: 80, location: MobileGoodsInPlaceRef(id: 8, code: "4W12"), type: "storing"),
    ]

    @Test func anotherLocationIsOfferedOnlyOnline() {
        #expect(GoodsInPlaceOffline.offersAnotherLocation(isOnline: true))
        #expect(!GoodsInPlaceOffline.offersAnotherLocation(isOnline: false))
    }

    @Test func aScannedLinkedLocationIsChosenOnlineAndOffline() {
        #expect(GoodsInPlaceOffline.scanned(" 4w12 ", locations: placeLocations, isOnline: true) == .link(locationOrgStockID: 80))
        #expect(GoodsInPlaceOffline.scanned("4W11", locations: placeLocations, isOnline: false) == .link(locationOrgStockID: 70))
    }

    @Test func aScannedUnlinkedLocationIsLookedUpOnlineAndRejectedOffline() {
        #expect(GoodsInPlaceOffline.scanned("9Z99", locations: placeLocations, isOnline: true) == .lookUp(code: "9Z99"))
        #expect(GoodsInPlaceOffline.scanned("9Z99", locations: placeLocations, isOnline: false) == .rejected)
        #expect(GoodsInPlaceOffline.scanned("9Z99", locations: [], isOnline: false) == .rejected)
    }

    @Test func anotherLocationPickedOnlineIsNoTargetOffline() {
        let picked = GoodsInPickedLocation(id: 9, code: "9Z99")
        #expect(GoodsInPlaceOffline.target(choice: .another, locations: placeLocations, picked: picked, isOnline: true) == .location(locationID: 9, code: "9Z99"))
        #expect(GoodsInPlaceOffline.target(choice: .another, locations: placeLocations, picked: picked, isOnline: false) == nil)
        #expect(GoodsInPlaceOffline.target(choice: .another, locations: placeLocations, picked: nil, isOnline: true) == nil)
    }

    @Test func aPickedLocationTheSkoIsAlreadyInPlacesThroughItsLink() {
        let picked = GoodsInPickedLocation(id: 8, code: "4W12")
        #expect(GoodsInPlaceOffline.target(choice: .another, locations: placeLocations, picked: picked, isOnline: true) == .link(locationOrgStockID: 80, code: "4W12"))
    }

    @Test func aLinkedLocationStaysTheTargetOffline() {
        #expect(GoodsInPlaceOffline.target(choice: .link(locationOrgStockID: 70), locations: placeLocations, picked: nil, isOnline: false) == .link(locationOrgStockID: 70, code: "4W11"))
        #expect(GoodsInPlaceOffline.target(choice: .link(locationOrgStockID: 99), locations: placeLocations, picked: nil, isOnline: false) == nil)
    }

    @Test func addExtraButtonKeepsAFractionOfAnSko() {
        #expect(GoodsInAddExtraItemSheet.addTitle(quantity: 3, skoCode: "SOAP-01", packedIn: 6) == "Add 3 SKOs of SOAP-01")
        let fraction = GoodsInAddExtraItemSheet.addTitle(quantity: 100.5, skoCode: "SOAP-01", packedIn: nil)
        #expect(fraction == "Add \(FractionGlyphs.apply("100 1/2")) SKOs of SOAP-01")
    }
}
