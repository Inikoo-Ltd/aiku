import Foundation
import Testing
@testable import Pika

@MainActor
struct AppRouterTests {
    @Test func switchSectionReplacesTheScreenItWasOpenedFrom() {
        let router = AppRouter()
        let filter = GoodsInDeliveryFilter(state: .dispatched, source: .partners)
        router.open(GoodsInRoute.backlog)
        router.switchSection(to: GoodsInRoute.stockDeliveriesFiltered(filter))
        #expect(router.path.count == 1)
        #expect(router.knownTopRoute(as: GoodsInRoute.self) == .stockDeliveriesFiltered(filter))
        router.back()
        #expect(router.path.isEmpty)
    }

    @Test func nextStockDeliveryGoesBackToTheListUnderTheDelivery() {
        let router = AppRouter()
        let filter = GoodsInDeliveryFilter(source: .partners)
        router.open(GoodsInRoute.stockDeliveriesFiltered(filter))
        router.open(GoodsInRoute.stockDelivery(id: 7, reference: "SD-7"))
        router.switchSection(to: GoodsInRoute.stockDeliveries, isSameScreen: \.isStockDeliveryList)
        #expect(router.path.count == 1)
        #expect(router.knownTopRoute(as: GoodsInRoute.self) == .stockDeliveries)
    }

    @Test func switchSectionKeepsADifferentScreenUnderneath() {
        let router = AppRouter()
        router.open(GoodsInRoute.backlog)
        router.open(GoodsInRoute.stockDelivery(id: 7, reference: "SD-7"))
        router.switchSection(to: GoodsInRoute.stockDeliveries, isSameScreen: \.isStockDeliveryList)
        #expect(router.path.count == 2)
        #expect(router.knownTopRoute(as: GoodsInRoute.self) == .stockDeliveries)
        router.back()
        #expect(router.knownTopRoute(as: GoodsInRoute.self) == .backlog)
    }

    @Test func switchSectionToTheSameRouteReturnsToIt() {
        let router = AppRouter()
        router.open(GoodsInRoute.returns)
        router.open(GoodsInRoute.returnDetail(id: 3, reference: "RT-3"))
        router.switchSection(to: GoodsInRoute.returns)
        #expect(router.path.count == 1)
        #expect(router.knownTopRoute(as: GoodsInRoute.self) == .returns)
    }

    @Test func aScreenTheStackDroppedIsForgotten() {
        let router = AppRouter()
        router.open(GoodsInRoute.stockDeliveries)
        router.open(GoodsInRoute.stockDelivery(id: 7, reference: "SD-7"))
        router.open(GoodsInRoute.placeItem(deliveryID: 7, itemID: 1, reference: "SD-7", skoCode: "SKO-1"))
        router.path.removeLast()
        router.switchSection(to: GoodsInRoute.stockDeliveries, isSameScreen: \.isStockDeliveryList)
        #expect(router.path.count == 1)
        #expect(router.knownTopRoute(as: GoodsInRoute.self) == .stockDeliveries)
    }

    @Test func replaceAndSelectKeepTheKnownRoutesInStep() {
        let router = AppRouter()
        router.open(GoodsInRoute.backlog)
        router.replace(with: GoodsInRoute.returns)
        #expect(router.path.count == 1)
        #expect(router.knownTopRoute(as: GoodsInRoute.self) == .returns)
        #expect(router.knownTopRoute(as: FulfilmentRoute.self) == nil)
        router.select(.menu)
        #expect(router.path.isEmpty)
        #expect(router.knownTopRoute(as: GoodsInRoute.self) == nil)
    }
}
