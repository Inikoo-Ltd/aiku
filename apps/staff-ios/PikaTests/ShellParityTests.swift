import Foundation
import Testing
@testable import Pika

@MainActor
struct ShellParityTests {
    private struct FixedTransport: HTTPTransport {
        let statusCode: Int?
        var body = ""

        func data(for request: URLRequest) async throws -> (Data, URLResponse) {
            guard let statusCode else { throw URLError(.notConnectedToInternet) }
            return (Data(body.utf8), HTTPURLResponse(url: request.url!, statusCode: statusCode, httpVersion: nil, headerFields: nil)!)
        }
    }

    private static let warehousesBody = #"{"data":[{"id":1,"slug":"ed","code":"ED","name":"Europa Drive","organisation":{"id":1,"slug":"aw","name":"AW UK"},"can":{"view_locations":true,"edit_locations":false}}]}"#

    private func client(status: Int?, body: String = "") -> APIClient {
        APIClient(
            configuration: AppConfiguration(apiBaseURL: URL(string: "https://app.aiku.test/app/api")!, mobileAppKey: "key"),
            transport: FixedTransport(statusCode: status, body: body),
            tokenProvider: { "1|tok" }
        )
    }

    private func isolatedStore() -> WarehouseStore {
        let name = "aiku.tests.warehouse-gate.\(UUID().uuidString)"
        let defaults = UserDefaults(suiteName: name)!
        defaults.removePersistentDomain(forName: name)
        let cache = FileWarehouseCache(fileURL: FileManager.default.temporaryDirectory.appending(path: "aiku-tests-\(UUID().uuidString)/warehouses.json"))
        return WarehouseStore(defaults: defaults, cache: cache)
    }

    @Test func offlineIndicatorFollowsTheConnectionThenWhatNeedsYouThenWhatIsSyncing() {
        #expect(OfflineIndicatorState.resolve(isOnline: false, waiting: 3, needYou: 2) == OfflineIndicatorState(kind: .offline, count: 3))
        #expect(OfflineIndicatorState.resolve(isOnline: true, waiting: 3, needYou: 2) == OfflineIndicatorState(kind: .needYou, count: 2))
        #expect(OfflineIndicatorState.resolve(isOnline: true, waiting: 3, needYou: 0) == OfflineIndicatorState(kind: .syncing, count: 3))
        #expect(OfflineIndicatorState.resolve(isOnline: true, waiting: 0, needYou: 0) == nil)
        #expect(OfflineIndicatorState.resolve(isOnline: true, waiting: 3, needYou: 2, showsNeedYou: false) == OfflineIndicatorState(kind: .syncing, count: 3))
        #expect(OfflineIndicatorState.resolve(isOnline: true, waiting: 0, needYou: 2, showsNeedYou: false) == nil)
    }

    @Test func offlineIndicatorTexts() {
        #expect(OfflineIndicatorState(kind: .offline, count: 0).text == "Offline")
        #expect(OfflineIndicatorState(kind: .offline, count: 3).text == "Offline · 3 waiting")
        #expect(OfflineIndicatorState(kind: .needYou, count: 2).text == "2 need you")
        #expect(OfflineIndicatorState(kind: .syncing, count: 3).text == "Syncing 3")
        #expect(OfflineIndicatorState(kind: .needYou, count: 2).opensConflicts)
        #expect(!OfflineIndicatorState(kind: .syncing, count: 2).opensConflicts)
    }

    @Test func warehouseGateWaitsForTheListThenShowsWhyItFailed() {
        let problem = LoadProblem("Server error (500)", code: .serverError)
        #expect(WarehouseGate.resolve(hasList: false, hasAnswer: false, failure: nil) == .loading)
        #expect(WarehouseGate.resolve(hasList: false, hasAnswer: false, failure: .offline) == .offline)
        #expect(WarehouseGate.resolve(hasList: false, hasAnswer: false, failure: .serverError(problem)) == .serverError(problem))
        #expect(WarehouseGate.resolve(hasList: false, hasAnswer: false, failure: .appKeyRejected) == .appKeyRejected)
        #expect(WarehouseGate.resolve(hasList: true, hasAnswer: false, failure: .offline) == .ready)
        #expect(WarehouseGate.resolve(hasList: false, hasAnswer: true, failure: nil) == .ready)
    }

    @Test func warehouseFailuresAreSortedLikeAndroid() {
        #expect(WarehouseLoadFailure.of(APIError.offline) == .offline)
        #expect(WarehouseLoadFailure.of(APIError.http(statusCode: 404)) == .appKeyRejected)
        #expect(WarehouseLoadFailure.of(APIError.rejected(message: "Not Found", statusCode: 404)) == .appKeyRejected)
        if case .serverError(let problem) = WarehouseLoadFailure.of(APIError.http(statusCode: 503)) {
            #expect(problem.code == .unavailable)
        } else {
            Issue.record("A 503 is a server error")
        }
        if case .failed = WarehouseLoadFailure.of(APIError.rejected(message: "Nope", statusCode: 409)) {} else {
            Issue.record("Another refusal is a plain failure")
        }
        #expect(WarehouseLoadFailure.endsSession(APIError.unauthorized))
        #expect(WarehouseLoadFailure.endsSession(APIError.http(statusCode: 403)))
        #expect(!WarehouseLoadFailure.endsSession(APIError.http(statusCode: 500)))
        #expect(!WarehouseLoadFailure.endsSession(APIError.offline))
    }

    @Test func aFirstLoadWithoutASavedListShowsItsFailureAndRetryRecovers() async {
        let store = isolatedStore()
        #expect(store.gate(for: 291) == .loading)

        await store.load(for: 291, apiClient: client(status: nil))
        #expect(store.gate(for: 291) == .offline)

        await store.retry(for: 291, apiClient: client(status: 200, body: Self.warehousesBody))
        #expect(store.gate(for: 291) == .ready)
        #expect(store.selected?.code == "ED")
    }

    @Test func anEmptyAnswerOpensTheAppWithoutWarehouses() async {
        let store = isolatedStore()

        await store.load(for: 291, apiClient: client(status: 200, body: #"{"data":[]}"#))

        #expect(store.gate(for: 291) == .ready)
        #expect(store.warehouses.isEmpty)
    }

    @Test func aRefusedTokenEndsTheSessionEvenWithASavedList() async {
        let store = isolatedStore()
        await store.load(for: 291, apiClient: client(status: 200, body: Self.warehousesBody))

        await store.refresh(for: 291, apiClient: client(status: 401))

        #expect(store.hasSessionEnded)
        store.reset()
        #expect(!store.hasSessionEnded)
    }

    @Test func aServerErrorOnTheFirstLoadIsAServerError() async {
        let store = isolatedStore()

        await store.load(for: 291, apiClient: client(status: 500))

        if case .serverError = store.gate(for: 291) {} else {
            Issue.record("Expected the server error state")
        }
        #expect(store.loadError != nil)
    }

    @Test func eachRouteNeedsTheAbilityAndroidAsksFor() {
        #expect(RouteAccess.requirement(for: LocationsRoute.movements(code: "A-1")) == .locations)
        #expect(RouteAccess.requirement(for: InventoryRoute.skoHistory(reference: "SKO-1")) == .inventory)
        #expect(RouteAccess.requirement(for: GoodsInRoute.backlog) == .goodsIn)
        #expect(RouteAccess.requirement(for: GoodsInRoute.placeItem(deliveryID: 1, itemID: 2, reference: "SD-1", skoCode: "SKO")) == .goodsIn)
        #expect(RouteAccess.requirement(for: GoodsInRoute.returnDetail(id: 1, reference: "RET-1")) == .returns)
        #expect(RouteAccess.requirement(for: GoodsOutRoute.deliveryNote(reference: "AR1")) == .goodsOut)
        #expect(RouteAccess.requirement(for: GoodsOutRoute.scanToPick(reference: "AR1")) == .pickAndPack)
        #expect(RouteAccess.requirement(for: GoodsOutRoute.addShipment(reference: "AR1")) == .pickAndPack)
        #expect(RouteAccess.requirement(for: GoodsOutRoute.externalShipment(reference: "AR1")) == .goodsOut)
        #expect(RouteAccess.requirement(for: GoodsOutRoute.onlineOnly(reference: "AR1")) == .goodsOut)
        #expect(RouteAccess.requirement(for: DispatchRoute.trolleys) == .goodsOut)
        #expect(RouteAccess.requirement(for: FulfilmentRoute.pallets) == .fulfilment)
        #expect(RouteRequirement.returns.module == "Goods in")
        #expect(RouteRequirement.pickAndPack.missingPermission == "pick_and_pack")
    }

    @Test func theWarehouseAbilitiesDecideAndTheModulesOnlyWithoutAWarehouse() {
        let viewer = MobileWarehouse.Abilities(viewLocations: false, editLocations: false, viewGoodsOut: true)
        #expect(RouteRequirement.goodsOut.isMet(abilities: viewer, modules: .nothing))
        #expect(!RouteRequirement.pickAndPack.isMet(abilities: viewer, modules: .everything))
        #expect(!RouteRequirement.inventory.isMet(abilities: viewer, modules: .everything))
        #expect(RouteRequirement.pickAndPack.isMet(abilities: nil, modules: .everything))
        #expect(!RouteRequirement.locations.isMet(abilities: nil, modules: .nothing))
    }

    @Test func aTextOnlyNotificationOpensItsDetails() {
        let target = MobileInboxTarget(kind: .deliveryNote, id: 7, reference: "AR7", warehouseID: 1)
        #expect(InboxFormat.showsDetails(.textOnly, opensRecords: true))
        #expect(!InboxFormat.showsDetails(.record(target, switchTo: nil), opensRecords: true))
        #expect(!InboxFormat.showsDetails(.unavailable, opensRecords: true))
        #expect(InboxFormat.showsDetails(.record(target, switchTo: nil), opensRecords: false))
        #expect(InboxFormat.detailsTitle(MobileInboxNotification(id: "1", title: "Stock check finished")) == "Stock check finished")
        #expect(InboxFormat.detailsTitle(MobileInboxNotification(id: "1", body: "Done")) == "Inbox")
    }

    @Test func aRefusedTokenOnTheInboxEndsTheSession() async {
        let store = ShellInboxStore(service: InboxService(
            page: { _ in throw APIError.unauthorized },
            unreadCount: { throw APIError.unauthorized },
            markRead: { _ in throw APIError.unauthorized },
            markUnread: { _ in throw APIError.unauthorized },
            markAllRead: { throw APIError.unauthorized }
        ))

        await store.load()
        #expect(store.hasSessionEnded)

        store.reset()
        #expect(!store.hasSessionEnded)

        await store.refreshUnread()
        #expect(store.hasSessionEnded)
    }

    @Test func anAppliedQueueRowWithAnOperationOpensItLikeAndroid() {
        let result = OfflineResult(status: "applied", operationID: 41, reason: nil, instruction: "none", message: nil, requestedQuantity: nil, appliedQuantity: nil, countedSince: false, taskReference: nil, conflictingUserName: nil)
        var applied = OfflineTestData.entry(1, state: .applied)
        applied.result = result
        var appliedWithoutOperation = OfflineTestData.entry(2, state: .applied)
        appliedWithoutOperation.result = OfflineResult(status: "applied", operationID: nil, reason: nil, instruction: "none", message: nil, requestedQuantity: nil, appliedQuantity: nil, countedSince: false, taskReference: nil, conflictingUserName: nil)
        var needsYou = OfflineTestData.entry(3, state: .needsYou)
        needsYou.result = result
        let waiting = OfflineTestData.entry(4, state: .waiting)

        #expect(SystemQueueRowTarget.route(for: applied) == .conflict(reference: "41"))
        #expect(SystemQueueRowTarget.route(for: appliedWithoutOperation) == nil)
        #expect(SystemQueueRowTarget.route(for: needsYou) == .conflict(reference: "41"))
        #expect(SystemQueueRowTarget.route(for: OfflineTestData.entry(5, state: .needsYou)) == .conflicts)
        #expect(SystemQueueRowTarget.route(for: waiting) == nil)
    }

    @Test func logOutWarnsOnlyWhenOfflineWithWorkWaiting() {
        #expect(ShellProfileContent.warnsBeforeSignOut(isOnline: false, waiting: 3))
        #expect(!ShellProfileContent.warnsBeforeSignOut(isOnline: true, waiting: 3))
        #expect(!ShellProfileContent.warnsBeforeSignOut(isOnline: false, waiting: 0))
    }

    @Test func aRefusedAppKeyAtSignInHasItsOwnAlert() {
        #expect(LoginFailure(.http(statusCode: 404)) == .appKeyRejected)
        #expect(LoginFailure(.rejected(message: "Not Found", statusCode: 404)) == .appKeyRejected)
        #expect(LoginFailure(.rejected(message: "Nope", statusCode: 409)) == .server(message: "Nope"))
        #expect(LoginFailure.appKeyRejected.title == "This app can’t connect to aiku")
        #expect(LoginFailure.appKeyRejected.message == "Its app key wasn’t accepted. Ask your administrator to check the app’s set-up.")
    }
}
