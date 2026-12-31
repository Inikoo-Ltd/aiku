package io.aiku.droid.ui.goodsin

import io.aiku.droid.data.api.AddableItem
import io.aiku.droid.data.api.AddableSko
import io.aiku.droid.data.api.CheckResult
import io.aiku.droid.data.api.CloseException
import io.aiku.droid.data.api.DeliveryFeedback
import io.aiku.droid.data.api.FeedbackPhoto
import io.aiku.droid.data.api.FeedbackRating
import io.aiku.droid.data.api.GoodsInActionKey
import io.aiku.droid.data.api.GoodsInChecklist
import io.aiku.droid.data.api.GoodsInErrorKey
import io.aiku.droid.data.api.GoodsInWriteStatus
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.PlaceTarget
import io.aiku.droid.data.api.ScanLookup
import io.aiku.droid.data.api.ScanMatch
import io.aiku.droid.data.api.ScannedSko
import io.aiku.droid.data.api.StockDelivery
import io.aiku.droid.data.api.StockDeliveryOutcome
import io.aiku.droid.data.api.StockDeliveryWrite
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.ui.components.StockDeliveryStage
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.inventory.FakeInventoryApi
import io.aiku.droid.ui.inventory.FakeSessions
import kotlinx.coroutines.CompletableDeferred
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.test.UnconfinedTestDispatcher
import kotlinx.coroutines.test.resetMain
import kotlinx.coroutines.test.setMain
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test

@OptIn(ExperimentalCoroutinesApi::class)
class StockDeliveryViewModelTest {

    private val api = FakeGoodsInApi()
    private var requestIds = 0

    @Before
    fun useTestMainDispatcher() {
        Dispatchers.setMain(UnconfinedTestDispatcher())
    }

    @After
    fun restoreMainDispatcher() {
        Dispatchers.resetMain()
    }

    private fun viewModel(delivery: StockDelivery, handoff: StockDeliveryHandoff = StockDeliveryHandoff()): StockDeliveryViewModel {
        api.delivery = GoodsOutResult.Loaded(delivery)
        return StockDeliveryViewModel(api, FakeInventoryApi(), FakeSessions(), warehouseId = 1, stockDeliveryId = delivery.id, handoff = handoff) {
            requestIds += 1
            "req-$requestIds"
        }.also { it.onStart() }
    }

    private fun answer(delivery: StockDelivery, message: String? = null, status: String = GoodsInWriteStatus.DONE): (StockDeliveryWrite) -> GoodsOutResult<StockDeliveryOutcome> =
        { GoodsOutResult.Loaded(StockDeliveryOutcome(delivery = delivery, status = status, message = message)) }

    @Test
    fun `pulling to refresh reloads the delivery, but not while a write is being saved`() {
        val received = stockDelivery(state = "received", items = listOf(deliveryItem(id = 1)))
        val checked = stockDelivery(state = "checked", items = listOf(deliveryItem(id = 1, checked = 10.0)))
        val delivery = viewModel(received)
        api.delivery = GoodsOutResult.Loaded(checked)

        delivery.refresh()

        assertEquals(checked, delivery.state.value.delivery)
        assertFalse(delivery.state.value.isRefreshing)

        val gate = CompletableDeferred<Unit>()
        api.deliveryWriteGate = gate
        api.delivery = GoodsOutResult.Loaded(received)
        delivery.checkAll()
        delivery.refresh()

        assertEquals(checked, delivery.state.value.delivery)
        assertFalse(delivery.state.value.isRefreshing)
        gate.complete(Unit)
    }

    @Test
    fun `the detail opens on the step that needs work`() {
        val arriving = stockDelivery("dispatched", listOf(deliveryItem(1)), actions = listOf(GoodsInActionKey.RECEIVE))
        val checkingStarted = stockDelivery("checked", listOf(deliveryItem(1, state = "checked", checked = 10.0, toPlace = 10.0), deliveryItem(2)))
        val allChecked = stockDelivery("checked", listOf(deliveryItem(1, state = "checked", checked = 10.0, toPlace = 10.0), deliveryItem(2, state = "not_received", checked = 0.0)))
        val placed = stockDelivery("booking_in", listOf(deliveryItem(1, state = "placed", checked = 10.0, placed = 10.0)))
        val bookedIn = stockDelivery("booked_in", listOf(deliveryItem(1, state = "placed", checked = 10.0, placed = 10.0)))
        val notReceived = stockDelivery("not_received", listOf(deliveryItem(1, state = "not_received", checked = 0.0)))

        assertEquals(DeliveryView.Items, arriving.defaultView())
        assertEquals(DeliveryView.Check, checkingStarted.defaultView())
        assertEquals(DeliveryView.Place, allChecked.defaultView())
        assertEquals(DeliveryView.Done, placed.defaultView())
        assertEquals(DeliveryView.Done, bookedIn.defaultView())
        assertEquals(DeliveryView.Done, notReceived.defaultView())
        assertEquals(listOf(DeliveryView.Items), arriving.views())
        assertEquals(listOf(DeliveryView.Check, DeliveryView.Place, DeliveryView.Done), checkingStarted.views())
        assertEquals(listOf(DeliveryView.Check, DeliveryView.Done, DeliveryView.Checklist), bookedIn.copy(checklist = GoodsInChecklist()).views())
        assertEquals(StockDeliveryStage.Checked, checkingStarted.stage())
        assertNull(notReceived.stage())
    }

    @Test
    fun `the default step follows progress and a chosen tab stays while it exists`() {
        val delivery = viewModel(stockDelivery("received", listOf(deliveryItem(1)), actions = listOf(GoodsInActionKey.CHECK)))

        assertEquals(DeliveryView.Check, delivery.state.value.view)

        delivery.selectView(DeliveryView.Done)
        assertEquals(DeliveryView.Done, delivery.state.value.view)

        delivery.selectView(DeliveryView.Items)
        assertEquals(DeliveryView.Check, delivery.state.value.view)
    }

    @Test
    fun `items group into check, place and done`() {
        val delivery = stockDelivery(
            "booking_in",
            listOf(
                deliveryItem(1, state = "placed", checked = 5.0, placed = 5.0),
                deliveryItem(2, state = "checked", checked = 4.0, placed = 1.0, toPlace = 3.0),
                deliveryItem(3, state = "not_received", checked = 0.0),
                deliveryItem(4),
                deliveryItem(5, state = "cancelled"),
            ),
        )

        assertEquals(listOf(2L, 3L, 4L), delivery.itemsFor(DeliveryView.Check).map { it.id })
        assertEquals(listOf(1L, 2L), delivery.itemsFor(DeliveryView.Place).map { it.id })
        assertEquals(listOf(1L, 5L), delivery.itemsFor(DeliveryView.Done).map { it.id })
        assertEquals(2L, delivery.nextToPlace()?.id)
    }

    @Test
    fun `receiving uses the action and keeps the re-read detail`() {
        val delivery = viewModel(stockDelivery("dispatched", listOf(deliveryItem(1)), actions = listOf(GoodsInActionKey.RECEIVE)))
        val received = stockDelivery("received", listOf(deliveryItem(1)), actions = listOf(GoodsInActionKey.CHECK))
        api.deliveryWriteResults = answer(received)

        delivery.receive()

        assertEquals(listOf<StockDeliveryWrite>(StockDeliveryWrite.Receive), api.deliveryWrites)
        assertEquals("received", delivery.state.value.delivery?.state)
        assertEquals(DeliveryView.Check, delivery.state.value.view)
        assertTrue(delivery.state.value.event is GoodsInEvent.Done)
    }

    @Test
    fun `checking sends the decimal SKO quantity and not received sends 0`() {
        val delivery = viewModel(stockDelivery("received", listOf(deliveryItem(1, expected = 2.5)), actions = listOf(GoodsInActionKey.CHECK)))
        api.deliveryWriteResults = { write ->
            val sent = (write as StockDeliveryWrite.Check).skoQuantity
            GoodsOutResult.Loaded(StockDeliveryOutcome(stockDelivery("checked", listOf(deliveryItem(1, state = "checked", expected = 2.5, checked = sent))), GoodsInWriteStatus.DONE, null))
        }

        delivery.check(itemId = 1, skoQuantity = 2.25)
        val checked = delivery.state.value.event as GoodsInEvent.Done
        delivery.eventHandled()
        delivery.notReceived(itemId = 1)

        assertEquals(listOf(StockDeliveryWrite.Check(1, 2.25), StockDeliveryWrite.Check(1, 0.0)), api.deliveryWrites)
        assertFalse(checked.wasRaised)
        assertEquals(0.0, delivery.state.value.delivery?.item(1)?.skoChecked!!, 0.0)
    }

    private fun closable(exceptions: List<CloseException> = emptyList()): StockDelivery =
        stockDelivery("booking_in", listOf(deliveryItem(1, state = "placed", checked = 10.0, placed = 10.0)), actions = listOf(GoodsInActionKey.CHECK, GoodsInActionKey.PLACE, GoodsInActionKey.CLOSE))
            .copy(closeExceptions = exceptions)

    @Test
    fun `closing is offered once and books the delivery in`() {
        val delivery = viewModel(closable())
        api.deliveryWriteResults = answer(stockDelivery("booked_in", listOf(deliveryItem(1, state = "placed", checked = 10.0, placed = 10.0))), message = "Closed.")

        assertTrue(delivery.state.value.shouldOfferClose)
        delivery.closeOffered()
        assertFalse(delivery.state.value.shouldOfferClose)

        delivery.close(acknowledgeExceptions = false)

        assertEquals(listOf(StockDeliveryWrite.Close(acknowledgeExceptions = false)), api.deliveryWrites)
        assertEquals("booked_in", delivery.state.value.delivery?.state)
        assertEquals("Closed.", (delivery.state.value.event as GoodsInEvent.Done).message)
        assertFalse(delivery.state.value.shouldOfferClose)
    }

    @Test
    fun `a refused close shows the reason and reloads the lines to check`() {
        val delivery = viewModel(closable())
        val exceptions = listOf(CloseException(code = "SKO-1", expected = 10.0, received = 8.0, issue = "Under delivered"))
        api.delivery = GoodsOutResult.Loaded(closable(exceptions))
        api.deliveryWriteResults = { GoodsOutResult.Invalid("Confirm the lines first", mapOf("acknowledge_exceptions" to listOf("Confirm the lines first"))) }

        delivery.close(acknowledgeExceptions = false)

        assertEquals("Confirm the lines first", (delivery.state.value.event as GoodsInEvent.Refused).message)
        assertEquals(exceptions, delivery.state.value.delivery?.closeExceptions)
        assertFalse(delivery.state.value.isWorking)
    }

    @Test
    fun `the close button shows on the check, place and done tabs only when aiku offers it`() {
        val tabs = DeliveryView.entries.filter { closable().closeActionIn(it) != null }

        assertEquals(listOf(DeliveryView.Check, DeliveryView.Place, DeliveryView.Done), tabs)
        assertNull(stockDelivery("booking_in", listOf(deliveryItem(1)), actions = listOf(GoodsInActionKey.PLACE)).closeActionIn(DeliveryView.Done))
    }

    @Test
    fun `lines that differ must be ticked before closing`() {
        val exceptions = listOf(CloseException(code = "SKO-1", expected = 10.0, received = 0.0, issue = "Not received"))

        assertTrue(canConfirmClose(emptyList(), isAcknowledged = false))
        assertFalse(canConfirmClose(exceptions, isAcknowledged = false))
        assertTrue(canConfirmClose(exceptions, isAcknowledged = true))
    }

    @Test
    fun `a confirmed surplus count is sent as confirmed`() {
        val delivery = viewModel(stockDelivery("received", listOf(deliveryItem(1, expected = 10.0)), actions = listOf(GoodsInActionKey.CHECK)))
        api.deliveryWriteResults = answer(stockDelivery("checked", listOf(deliveryItem(1, state = "checked", expected = 10.0, checked = 12.0))))

        delivery.check(itemId = 1, skoQuantity = 12.0, confirmSurplus = true)

        assertEquals(listOf(StockDeliveryWrite.Check(1, 12.0, confirmSurplus = true)), api.deliveryWrites)
    }

    @Test
    fun `a count asks about surplus only above what was sent and above the current count`() {
        val untouched = deliveryItem(1, expected = 10.0)
        val placedInFull = deliveryItem(2, state = "placed", expected = 10.0, checked = 10.0, placed = 10.0)
        val partlyPlaced = deliveryItem(3, state = "checked", expected = 10.0, checked = 7.0, placed = 7.0, outstanding = 3.0)
        val alreadyOver = deliveryItem(4, state = "checked", expected = 10.0, checked = 15.0, toPlace = 15.0)
        val inTenths = deliveryItem(5, state = "checked", expected = 0.3, checked = 0.1, placed = 0.1)

        assertEquals(null, surplusToConfirm(untouched, 9.0))
        assertEquals(null, surplusToConfirm(untouched, 10.0))
        assertEquals(2.0, surplusToConfirm(untouched, 12.0)!!, 0.0)
        assertEquals(10.0, surplusToConfirm(placedInFull, checkSheetTotal(placedInFull, 10.0))!!, 0.0)
        assertEquals(null, surplusToConfirm(partlyPlaced, checkSheetTotal(partlyPlaced, 3.0)))
        assertEquals(7.0, surplusToConfirm(partlyPlaced, checkSheetTotal(partlyPlaced, 10.0))!!, 0.0)
        assertEquals(null, surplusToConfirm(alreadyOver, 15.0))
        assertEquals(null, surplusToConfirm(alreadyOver, 12.0))
        assertEquals(6.0, surplusToConfirm(alreadyOver, 16.0)!!, 0.0)
        assertEquals(null, surplusToConfirm(inTenths, checkSheetTotal(inTenths, 0.2)))
    }

    @Test
    fun `a check the server raised to what is already placed shows its message`() {
        val delivery = viewModel(stockDelivery("booking_in", listOf(deliveryItem(1, state = "checked", checked = 8.0, placed = 6.0, toPlace = 2.0)), actions = listOf(GoodsInActionKey.CHECK)))
        val raised = stockDelivery("booking_in", listOf(deliveryItem(1, state = "checked", checked = 6.0, placed = 6.0)))
        api.deliveryWriteResults = answer(raised, message = "Raised to 6, already placed.")

        delivery.notReceived(itemId = 1)

        val event = delivery.state.value.event as GoodsInEvent.Done
        assertTrue(event.wasRaised)
        assertEquals("Raised to 6, already placed.", event.message)
    }

    @Test
    fun `check all is one write`() {
        val delivery = viewModel(stockDelivery("received", listOf(deliveryItem(1), deliveryItem(2)), actions = listOf(GoodsInActionKey.CHECK)))
        api.deliveryWriteResults = answer(stockDelivery("checked", listOf(deliveryItem(1, checked = 10.0), deliveryItem(2, checked = 10.0))))

        delivery.checkAll()

        assertEquals(listOf<StockDeliveryWrite>(StockDeliveryWrite.CheckAll), api.deliveryWrites)
    }

    @Test
    fun `a placement without an answer that turns out to be saved is not offered again`() {
        val item = deliveryItem(1, state = "checked", checked = 10.0, toPlace = 10.0, locations = listOf(itemLocation(5501, 220, "A-01")), hasPickingLocation = true)
        val other = deliveryItem(2, state = "checked", checked = 3.0, toPlace = 3.0, locations = listOf(itemLocation(5502, 221, "A-02")), hasPickingLocation = true)
        val delivery = viewModel(stockDelivery("checked", listOf(item, other), actions = listOf(GoodsInActionKey.PLACE)))
        api.deliveryWriteResults = { GoodsOutResult.ServerError(504) }
        delivery.place(itemId = 1, quantity = 4.0, target = PlaceTarget.Link(5501, "A-01"), setAsPickingLocation = false)

        api.delivery = GoodsOutResult.Loaded(stockDelivery("checked", listOf(item, other.copy(skoToPlace = 2.0)), actions = listOf(GoodsInActionKey.PLACE)))
        delivery.refresh()
        delivery.retryPlacement()
        assertEquals(listOf("req-1", "req-1"), api.deliveryWrites.map { (it as StockDeliveryWrite.Place).clientRequestId })

        api.delivery = GoodsOutResult.Loaded(stockDelivery("booking_in", listOf(item.copy(skoPlaced = 4.0, skoToPlace = 6.0), other), actions = listOf(GoodsInActionKey.PLACE)))
        delivery.refresh()
        delivery.retryPlacement()

        assertNull(delivery.state.value.unsurePlacement)
        assertEquals(2, api.deliveryWrites.size)
    }

    @Test
    fun `placing sends a fresh request id per tap and a retry reuses it`() {
        val item = deliveryItem(1, state = "checked", checked = 10.0, toPlace = 10.0, locations = listOf(itemLocation(5501, 220, "A-01")), hasPickingLocation = true)
        val delivery = viewModel(stockDelivery("checked", listOf(item), actions = listOf(GoodsInActionKey.PLACE)))
        val target = PlaceTarget.Link(5501, "A-01")
        api.deliveryWriteResults = { GoodsOutResult.Unreachable }

        delivery.place(itemId = 1, quantity = 4.0, target = target, setAsPickingLocation = false)

        val first = api.deliveryWrites.single() as StockDeliveryWrite.Place
        assertEquals("req-1", first.clientRequestId)
        assertEquals(first, delivery.state.value.unsurePlacement)
        assertEquals(GoodsOutProblem.Offline, (delivery.state.value.event as GoodsInEvent.Refused).problem)

        api.deliveryWriteResults = answer(stockDelivery("booking_in", listOf(item.copy(skoPlaced = 4.0, skoToPlace = 6.0))), message = "Already placed.", status = GoodsInWriteStatus.NOTHING_CHANGED)
        delivery.retryPlacement()

        val retried = api.deliveryWrites.last() as StockDeliveryWrite.Place
        assertEquals("req-1", retried.clientRequestId)
        assertNull(delivery.state.value.unsurePlacement)
        assertTrue((delivery.state.value.event as GoodsInEvent.Done).isNothingChanged)

        delivery.place(itemId = 1, quantity = 4.0, target = target, setAsPickingLocation = false)
        assertEquals("req-2", (api.deliveryWrites.last() as StockDeliveryWrite.Place).clientRequestId)
    }

    @Test
    fun `a refused placement keeps the field errors and is not retried`() {
        val item = deliveryItem(1, state = "checked", checked = 10.0, toPlace = 10.0)
        val delivery = viewModel(stockDelivery("checked", listOf(item), actions = listOf(GoodsInActionKey.PLACE)))
        api.deliveryWriteResults = { GoodsOutResult.Invalid("Too many", mapOf(GoodsInErrorKey.QUANTITY to listOf("Too many"))) }

        delivery.placeAll(itemId = 1, target = PlaceTarget.Location(330, "B-02"), setAsPickingLocation = true)

        val sent = api.deliveryWrites.single() as StockDeliveryWrite.PlaceAll
        assertTrue(sent.setAsPickingLocation)
        assertEquals(listOf("Too many"), delivery.state.value.writeErrors[GoodsInErrorKey.QUANTITY])
        assertNull(delivery.state.value.unsurePlacement)
    }

    @Test
    fun `a failed check needs its note and a passed check sends no incident`() {
        val delivery = viewModel(stockDelivery("received", listOf(deliveryItem(1)), actions = listOf(GoodsInActionKey.CHECKLIST)))
        api.deliveryWriteResults = answer(stockDelivery("received", listOf(deliveryItem(1))))

        delivery.recordCheck(key = "labels", result = CheckResult.Failed, body = " Torn ", incidentType = "damaged", incidentQuantity = 2.0)
        delivery.recordCheck(key = "wrap", result = CheckResult.Passed, body = "", incidentType = "damaged", incidentQuantity = 1.0)

        assertEquals(
            listOf(
                StockDeliveryWrite.RecordCheck(key = "labels", result = CheckResult.Failed, body = "Torn", incidentType = "damaged", incidentQuantity = 2.0, clientRequestId = "req-1"),
                StockDeliveryWrite.RecordCheck(key = "wrap", result = CheckResult.Passed, body = null, incidentType = null, incidentQuantity = null, clientRequestId = "req-2"),
            ),
            api.deliveryWrites,
        )
    }

    @Test
    fun `a check without an answer is sent again with the same id and the delivery is loaded again`() {
        val delivery = viewModel(stockDelivery("received", listOf(deliveryItem(1)), actions = listOf(GoodsInActionKey.CHECKLIST)))
        api.delivery = GoodsOutResult.Loaded(stockDelivery("received", listOf(deliveryItem(1), deliveryItem(2)), actions = listOf(GoodsInActionKey.CHECKLIST)))
        api.deliveryWriteResults = { GoodsOutResult.ServerError(504) }

        delivery.recordCheck(key = "labels", result = CheckResult.Failed, body = "Torn", incidentType = null, incidentQuantity = null)
        delivery.recordCheck(key = "labels", result = CheckResult.Failed, body = "Torn", incidentType = null, incidentQuantity = null)

        assertEquals(listOf("req-1", "req-1"), api.deliveryWrites.map { (it as StockDeliveryWrite.RecordCheck).clientRequestId })
        assertEquals(2, delivery.state.value.delivery?.items?.size)
    }

    @Test
    fun `a place that would be the only location of the SKO becomes its picking location by default`() {
        val none = deliveryItem(1)
        val one = deliveryItem(2, locations = listOf(itemLocation(5501, 220, "A-01")))
        val two = deliveryItem(3, locations = listOf(itemLocation(5501, 220, "A-01"), itemLocation(5502, 221, "A-02")))

        assertTrue(none.isPickingByDefault(isAnotherLocation = true))
        assertTrue(one.isPickingByDefault(isAnotherLocation = false))
        assertFalse(one.isPickingByDefault(isAnotherLocation = true))
        assertFalse(two.isPickingByDefault(isAnotherLocation = false))
        assertFalse(one.copy(hasPickingLocation = true).isPickingByDefault(isAnotherLocation = false))
    }

    @Test
    fun `scanning an SKO barcode jumps to its line or asks which line`() {
        val delivery = viewModel(
            stockDelivery(
                "received",
                listOf(deliveryItem(1, skoId = 77, barcode = "5060"), deliveryItem(2, skoId = 88, barcode = "7070"), deliveryItem(3, skoId = 88, barcode = "7070"), deliveryItem(4, skoId = 99)),
                actions = listOf(GoodsInActionKey.CHECK),
            ),
        )

        delivery.scanLine("5060")
        assertEquals(LineScanOutcome.Line(1), delivery.state.value.scanOutcome)

        delivery.scanOutcomeHandled()
        delivery.scanLine("7070")
        assertEquals(LineScanOutcome.Choose(code = "7070", itemIds = listOf(2, 3)), delivery.state.value.scanOutcome)

        delivery.scanOutcomeHandled()
        api.scanResult = GoodsOutResult.Loaded(ScanLookup(code = "u-99", type = ScanMatch.SKO, sko = ScannedSko(id = 99, code = "SKO-4")))
        delivery.scanLine("u-99")
        assertEquals(LineScanOutcome.Line(4), delivery.state.value.scanOutcome)

        delivery.scanOutcomeHandled()
        api.scanResult = GoodsOutResult.Loaded(ScanLookup(code = "u-12", type = ScanMatch.SKO, sko = ScannedSko(id = 12, code = "OTHER")))
        delivery.scanLine("u-12")
        assertEquals(LineScanOutcome.NotOnDelivery("u-12", skoId = 12), delivery.state.value.scanOutcome)
        assertEquals(listOf("u-99", "u-12"), api.scans)
    }

    @Test
    fun `a handed over delivery shows at once`() {
        val handoff = StockDeliveryHandoff()
        val delivery = stockDelivery("checked", listOf(deliveryItem(1)))
        handoff.hand(delivery)
        api.delivery = GoodsOutResult.Unreachable

        val opened = StockDeliveryViewModel(api, FakeInventoryApi(), FakeSessions(), warehouseId = 1, stockDeliveryId = 1, handoff = handoff)

        assertEquals("SD-1", opened.state.value.delivery?.reference)
        assertNull(handoff.take(1))
    }

    @Test
    fun `a scanned SKO not on the delivery can be added as an extra item, received and counted`() {
        val delivery = viewModel(stockDelivery("received", listOf(deliveryItem(1, skoId = 77)), actions = listOf(GoodsInActionKey.CHECK, GoodsInActionKey.ADD_ITEM)))
        api.addable = listOf(
            AddableItem(id = 5, field = "org_supplier_product_id", code = "LAV-10", sko = AddableSko(id = 12, code = "LAV-10")),
            AddableItem(id = 6, field = "org_supplier_product_id", code = "ROSE-5", sko = AddableSko(id = 13, code = "ROSE-5")),
        )
        api.scanResult = GoodsOutResult.Loaded(ScanLookup(code = "u-12", type = ScanMatch.SKO, sko = ScannedSko(id = 12, code = "LAV-10")))

        delivery.scanLine("u-12")
        assertEquals(LineScanOutcome.NotOnDelivery("u-12", skoId = 12), delivery.state.value.scanOutcome)
        assertTrue(delivery.state.value.canAddItems)

        delivery.loadAddable(search = null, orgStockId = 12)
        assertEquals(listOf<Pair<String?, Long?>>(null to 12L), api.addableQueries)
        assertEquals(listOf(5L), delivery.state.value.addable.items.map { it.id })

        delivery.addItem(itemId = 5, skoQuantity = 2.0)
        assertEquals(StockDeliveryWrite.AddItem(itemId = 5, skoQuantity = 2.0, clientRequestId = "req-1"), api.deliveryWrites.last())
    }

    @Test
    fun `a second scanned SKO never offers the one scanned before`() {
        val delivery = viewModel(stockDelivery("received", listOf(deliveryItem(1, skoId = 77)), actions = listOf(GoodsInActionKey.CHECK, GoodsInActionKey.ADD_ITEM)))
        api.addable = listOf(AddableItem(id = 5, field = "org_supplier_product_id", code = "LAV-10", sko = AddableSko(id = 12, code = "LAV-10")))
        delivery.loadAddable(search = null, orgStockId = 12)
        assertEquals(listOf(5L), delivery.state.value.addable.items.map { it.id })

        api.addableFailure = GoodsOutResult.Unreachable
        delivery.loadAddable(search = null, orgStockId = 13)

        assertTrue(delivery.state.value.addable.items.isEmpty())
        assertEquals(GoodsOutResult.Unreachable.problem(), delivery.state.value.addable.problem)
    }

    @Test
    fun `without the add item action an SKO not on the delivery is only reported`() {
        val delivery = viewModel(stockDelivery("received", listOf(deliveryItem(1, skoId = 77)), actions = listOf(GoodsInActionKey.CHECK)))

        assertFalse(delivery.state.value.canAddItems)
    }

    @Test
    fun `a count on a partly put away line adds up to the whole total`() {
        val partly = deliveryItem(1, state = "checked", expected = 30.0, checked = 7.0, placed = 7.0, toPlace = 0.0, outstanding = 23.0)
        val counted = partly.copy(skoChecked = 12.0, skoToPlace = 5.0, skoOutstanding = 18.0)
        val untouched = deliveryItem(2, expected = 10.0, checked = 4.0)

        assertTrue(partly.needsCheck)
        assertEquals(0.0, checkSheetStart(partly), 0.0)
        assertEquals(7.0, checkSheetTotal(partly, 0.0), 0.0)
        assertEquals(30.0, checkSheetTotal(partly, 23.0), 0.0)
        assertFalse(counted.needsCheck)
        assertEquals(5.0, checkSheetStart(counted), 0.0)
        assertEquals(12.0, checkSheetTotal(counted, 5.0), 0.0)
        assertEquals(4.0, checkSheetStart(untouched), 0.0)
        assertEquals(4.0, checkSheetTotal(untouched, 4.0), 0.0)
    }

    private fun feedbackPhoto(source: String): FeedbackPhoto =
        FeedbackPhoto(source = source, upload = VerbaUpload(name = source, mimeType = "image/jpeg", sizeBytes = 1L) { null })

    @Test
    fun `feedback without an answer is sent again with the same id, and a changed one gets a new id`() {
        val delivery = viewModel(stockDelivery("checked", listOf(deliveryItem(1))).copy(feedback = DeliveryFeedback()))
        api.deliveryWriteResults = { GoodsOutResult.Unreachable }

        delivery.sendFeedback(rating = 2, topics = listOf("packing"), comment = " Torn ", photos = listOf(feedbackPhoto("a")))
        delivery.sendFeedback(rating = 2, topics = listOf("packing"), comment = "Torn", photos = listOf(feedbackPhoto("a")))
        delivery.sendFeedback(rating = 2, topics = listOf("packing"), comment = "Torn", photos = listOf(feedbackPhoto("b")))

        val sent = api.deliveryWrites.map { it as StockDeliveryWrite.SendFeedback }
        assertEquals(listOf("req-1", "req-1", "req-2"), sent.map { it.clientRequestId })
        assertEquals("Torn", sent.first().comment)
    }

    @Test
    fun `refused feedback keeps its field errors`() {
        val delivery = viewModel(stockDelivery("checked", listOf(deliveryItem(1))).copy(feedback = DeliveryFeedback()))
        api.deliveryWriteResults = { GoodsOutResult.Invalid("Add a comment.", mapOf(GoodsInErrorKey.COMMENT to listOf("Add a comment."))) }

        delivery.sendFeedback(rating = 3, topics = emptyList(), comment = "", photos = emptyList())

        assertEquals(listOf("Add a comment."), delivery.state.value.writeErrors[GoodsInErrorKey.COMMENT])
    }

    @Test
    fun `the default comment comes and goes with its rating and never replaces typed text`() {
        val feedback = DeliveryFeedback(ratings = listOf(FeedbackRating(rating = 5, defaultComment = "All good"), FeedbackRating(rating = 3)))

        assertEquals("All good", feedback.commentAfterRating("", 5))
        assertEquals("", feedback.commentAfterRating("All good", 3))
        assertEquals("Torn", feedback.commentAfterRating("Torn", 5))
        assertEquals("Torn", feedback.commentAfterRating("Torn", 3))
        assertFalse(canSendFeedback(null, "Torn"))
        assertFalse(canSendFeedback(4, " "))
        assertTrue(canSendFeedback(4, "Torn"))
        assertTrue(canSendFeedback(5, ""))
    }
}
