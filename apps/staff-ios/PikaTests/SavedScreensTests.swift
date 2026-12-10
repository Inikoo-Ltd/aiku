import Foundation
import Testing
@testable import Pika

@MainActor
struct SavedScreensTests {
    private static let myWork = #"""
    {"data":[{"kind":"delivery_note","id":101,"reference":"GB592347","state":"handling","state_label":"Picking","step":"to_pick","step_label":"To pick","items":4}],"counts":{"total":1,"delivery_notes":1}}
    """#

    private static let dashboard = #"""
    {"data":{"goods_out":{"unassigned":4,"handling":1,"handling_blocked":0,"packed":2,"in_warehouse":7},"goods_in":null,"inventory":null}}
    """#

    private static let inbox = #"""
    {"data":[
      {"id":"n1","kind":"delivery_note","event":"assigned","title":"GB592347 assigned to you","body":"","created_at":"2026-11-18T09:30:00+00:00","read_at":null},
      {"id":"n2","kind":"delivery_note","event":"assigned","title":"GB592300 assigned to you","body":"","created_at":"2026-11-17T16:05:00+00:00","read_at":null},
      {"id":"n3","kind":"pallet_return","event":"cancelled","title":"R1591 was cancelled","body":"","created_at":"2026-11-18T08:00:00+00:00","read_at":"2026-11-18T08:10:00+00:00"}
    ],"meta":{"current_page":1,"last_page":2},"unread":2}
    """#

    private func cacheFile() -> URL {
        FileManager.default.temporaryDirectory.appending(path: "screen-cache-\(UUID().uuidString).json")
    }

    private func signedInCache() -> ScreenCache {
        let cache = ScreenCache(fileURL: cacheFile())
        cache.signedIn(userID: 291)
        return cache
    }

    private func savedInbox(_ cache: ScreenCache) -> MobileInboxPage? {
        cache.readAnswer(MobileInboxPage.self, key: ScreenCacheKey.inbox)?.value
    }

    @Test("My work, the dashboard and the first Inbox page are saved as aiku answered them")
    func answersAreSaved() {
        let cache = signedInCache()

        cache.record(answerTo: ["warehouses", "1", "my-work"], query: [], statusCode: 200, body: Data(Self.myWork.utf8))
        cache.record(answerTo: ["warehouses", "1", "dashboard"], query: [], statusCode: 200, body: Data(Self.dashboard.utf8))
        cache.record(answerTo: ["inbox"], query: [URLQueryItem(name: "page", value: "1")], statusCode: 200, body: Data(Self.inbox.utf8))

        #expect(cache.readAnswer(MobileMyWorkPage.self, key: ScreenCacheKey.myWork(warehouseID: 1))?.value.rows.map(\.reference) == ["GB592347"])
        #expect(cache.readAnswer(DataEnvelope<MobileWarehouseDashboard>.self, key: ScreenCacheKey.warehouseDashboard(warehouseID: 1))?.value.value.goodsOut?.unassigned == 4)
        #expect(savedInbox(cache)?.notifications.map(\.id) == ["n1", "n2", "n3"])
    }

    @Test("Later Inbox pages, other screens and unreadable answers are not saved")
    func onlyKnownReadableAnswersAreSaved() {
        let cache = signedInCache()

        cache.record(answerTo: ["inbox"], query: [URLQueryItem(name: "page", value: "2")], statusCode: 200, body: Data(Self.inbox.utf8))
        cache.record(answerTo: ["warehouses", "1", "delivery-notes"], query: [], statusCode: 200, body: Data(Self.myWork.utf8))
        cache.record(answerTo: ["warehouses", "1", "my-work"], query: [], statusCode: 200, body: Data("not json".utf8))

        #expect(savedInbox(cache) == nil)
        #expect(cache.readAnswer(MobileMyWorkPage.self, key: ScreenCacheKey.myWork(warehouseID: 1)) == nil)
    }

    @Test("A 403 or 404 deletes the saved copy", arguments: [403, 404])
    func forbiddenOrMissingDeletes(_ statusCode: Int) {
        let cache = signedInCache()
        cache.record(answerTo: ["warehouses", "1", "dashboard"], query: [], statusCode: 200, body: Data(Self.dashboard.utf8))

        cache.record(answerTo: ["warehouses", "1", "dashboard"], query: [], statusCode: statusCode, body: Data())

        #expect(cache.readAnswer(DataEnvelope<MobileWarehouseDashboard>.self, key: ScreenCacheKey.warehouseDashboard(warehouseID: 1)) == nil)
    }

    @Test("A server error or no connection keeps the saved copy")
    func serverErrorKeeps() {
        let cache = signedInCache()
        cache.record(answerTo: ["warehouses", "1", "my-work"], query: [], statusCode: 200, body: Data(Self.myWork.utf8))

        cache.record(answerTo: ["warehouses", "1", "my-work"], query: [], statusCode: 503, body: Data())

        #expect(cache.readAnswer(MobileMyWorkPage.self, key: ScreenCacheKey.myWork(warehouseID: 1)) != nil)
    }

    @Test("A warehouse write drops My work, the dashboard and the badges, not the Inbox or clocking")
    func warehouseWriteDropsWarehouseWork() {
        let cache = signedInCache()
        cache.record(answerTo: ["warehouses", "1", "my-work"], query: [], statusCode: 200, body: Data(Self.myWork.utf8))
        cache.record(answerTo: ["warehouses", "1", "dashboard"], query: [], statusCode: 200, body: Data(Self.dashboard.utf8))
        cache.record(answerTo: ["inbox"], query: [], statusCode: 200, body: Data(Self.inbox.utf8))
        cache.save(MobileWorkBadges(myWork: 1), key: ScreenCacheKey.workBadges(warehouseID: 1))
        cache.save(MobileWorkBadges(myWork: 1), key: ScreenCacheKey.clocking)

        cache.forget(afterWriteTo: ["delivery-notes", "5", "pick"])

        #expect(cache.readAnswer(MobileMyWorkPage.self, key: ScreenCacheKey.myWork(warehouseID: 1)) == nil)
        #expect(cache.readAnswer(DataEnvelope<MobileWarehouseDashboard>.self, key: ScreenCacheKey.warehouseDashboard(warehouseID: 1)) == nil)
        #expect(cache.read(MobileWorkBadges.self, key: ScreenCacheKey.workBadges(warehouseID: 1)) == nil)
        #expect(savedInbox(cache) != nil)
        #expect(cache.read(MobileWorkBadges.self, key: ScreenCacheKey.clocking) != nil)
    }

    @Test("Reading one notification marks it read in the saved Inbox and drops the badges")
    func readingOneUpdatesTheSavedInbox() {
        let cache = signedInCache()
        cache.record(answerTo: ["inbox"], query: [], statusCode: 200, body: Data(Self.inbox.utf8))
        cache.record(answerTo: ["warehouses", "1", "my-work"], query: [], statusCode: 200, body: Data(Self.myWork.utf8))
        cache.save(MobileWorkBadges(myWork: 1), key: ScreenCacheKey.workBadges(warehouseID: 1))
        let answer = Data(#"{"data":{"id":"n1","kind":"delivery_note","event":"assigned","title":"t","body":"","read_at":"2026-11-18T10:00:00+00:00"}}"#.utf8)

        cache.forget(afterWriteTo: ["inbox", "n1", "read"], answer: answer)

        let saved = savedInbox(cache)
        #expect(saved?.notifications.first { $0.id == "n1" }?.readAt == "2026-11-18T10:00:00+00:00")
        #expect(saved?.notifications.first { $0.id == "n2" }?.isUnread == true)
        #expect(saved?.unread == 1)
        #expect(cache.read(MobileWorkBadges.self, key: ScreenCacheKey.workBadges(warehouseID: 1)) == nil)
        #expect(cache.readAnswer(MobileMyWorkPage.self, key: ScreenCacheKey.myWork(warehouseID: 1)) != nil)
    }

    @Test("Read all marks every saved notification read with aiku's unread count")
    func readAllUpdatesTheSavedInbox() {
        let cache = signedInCache()
        cache.record(answerTo: ["inbox"], query: [], statusCode: 200, body: Data(Self.inbox.utf8))

        cache.forget(afterWriteTo: ["inbox", "read-all"], answer: Data(#"{"data":{"unread":0}}"#.utf8))

        let saved = savedInbox(cache)
        #expect(saved?.notifications.allSatisfy { !$0.isUnread } == true)
        #expect(saved?.notifications.first { $0.id == "n3" }?.readAt == "2026-11-18T08:10:00+00:00")
        #expect(saved?.unread == 0)
    }

    @Test("Marking unread drops the saved Inbox")
    func markingUnreadDropsTheSavedInbox() {
        let cache = signedInCache()
        cache.record(answerTo: ["inbox"], query: [], statusCode: 200, body: Data(Self.inbox.utf8))

        cache.forget(afterWriteTo: ["inbox", "n3", "unread"], answer: Data())

        #expect(savedInbox(cache) == nil)
    }

    @Test("A warehouse no longer listed loses its saved My work and dashboard")
    func unlistedWarehouseLosesItsScreens() {
        let cache = signedInCache()
        cache.record(answerTo: ["warehouses", "1", "my-work"], query: [], statusCode: 200, body: Data(Self.myWork.utf8))
        cache.record(answerTo: ["warehouses", "4", "my-work"], query: [], statusCode: 200, body: Data(Self.myWork.utf8))
        cache.record(answerTo: ["warehouses", "1", "dashboard"], query: [], statusCode: 200, body: Data(Self.dashboard.utf8))

        cache.keepWarehouses([4])

        #expect(cache.readAnswer(MobileMyWorkPage.self, key: ScreenCacheKey.myWork(warehouseID: 1)) == nil)
        #expect(cache.readAnswer(DataEnvelope<MobileWarehouseDashboard>.self, key: ScreenCacheKey.warehouseDashboard(warehouseID: 1)) == nil)
        #expect(cache.readAnswer(MobileMyWorkPage.self, key: ScreenCacheKey.myWork(warehouseID: 4)) != nil)
    }

    @Test("My work opens on its saved copy and shows Last updated when aiku can't be reached")
    func myWorkShowsItsSavedCopyOffline() async {
        let cache = signedInCache()
        cache.record(answerTo: ["warehouses", "1", "my-work"], query: [], statusCode: 200, body: Data(Self.myWork.utf8))
        let feed = MyWorkFeed(cache: cache)

        await feed.reload(warehouseID: 1) { _ in throw APIError.offline }

        #expect(feed.rows.map(\.reference) == ["GB592347"])
        #expect(feed.loadError != nil)
        #expect(feed.lastUpdated != nil)
    }

    @Test("A fresh My work answer replaces the saved copy and hides Last updated")
    func myWorkFreshAnswerWins() async {
        let cache = signedInCache()
        cache.record(answerTo: ["warehouses", "1", "my-work"], query: [], statusCode: 200, body: Data(Self.myWork.utf8))
        let feed = MyWorkFeed(cache: cache)

        await feed.reload(warehouseID: 1) { _ in MobileMyWorkPage(rows: []) }

        #expect(feed.rows.isEmpty)
        #expect(feed.isEmpty)
        #expect(feed.lastUpdated == nil)
    }

    @Test("My work never shows another warehouse's saved copy")
    func myWorkSavedCopyIsPerWarehouse() async {
        let cache = signedInCache()
        cache.record(answerTo: ["warehouses", "1", "my-work"], query: [], statusCode: 200, body: Data(Self.myWork.utf8))
        let feed = MyWorkFeed(cache: cache)

        await feed.reload(warehouseID: 2) { _ in throw APIError.offline }

        #expect(feed.rows.isEmpty)
        #expect(feed.lastUpdated == nil)
    }

    @Test("The dashboard opens on its saved copy and shows Last updated when aiku can't be reached")
    func dashboardShowsItsSavedCopyOffline() async {
        let cache = signedInCache()
        cache.record(answerTo: ["warehouses", "1", "dashboard"], query: [], statusCode: 200, body: Data(Self.dashboard.utf8))
        let store = WarehouseDashboardStore(service: WarehouseDashboardService(dashboard: { _ in throw APIError.offline }), cache: cache)

        await store.load(warehouseID: 1)

        #expect(store.dashboard?.goodsOut?.unassigned == 4)
        #expect(!store.isShowingSkeleton)
        #expect(store.lastUpdated != nil)
    }

    @Test("The Inbox opens on its saved first page and shows Last updated when aiku can't be reached")
    func inboxShowsItsSavedCopyOffline() async {
        let cache = signedInCache()
        cache.record(answerTo: ["inbox"], query: [], statusCode: 200, body: Data(Self.inbox.utf8))
        let store = ShellInboxStore(service: InboxService(
            page: { _ in throw APIError.offline },
            unreadCount: { 0 },
            markRead: { _ in throw APIError.offline },
            markUnread: { _ in throw APIError.offline },
            markAllRead: { 0 }
        ), cache: cache)

        await store.load()

        #expect(store.notifications.map(\.id) == ["n1", "n2", "n3"])
        #expect(store.unreadCount == 2)
        #expect(store.loadError != nil)
        #expect(store.lastUpdated != nil)
    }

    @Test("Signing out leaves no saved screens behind")
    func signingOutClearsSavedScreens() {
        let cache = signedInCache()
        cache.record(answerTo: ["inbox"], query: [], statusCode: 200, body: Data(Self.inbox.utf8))

        cache.clear()
        cache.signedIn(userID: 291)

        #expect(savedInbox(cache) == nil)
    }
}
