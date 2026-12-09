import SwiftUI

extension AppRouter {
    func shellFollow(_ link: ShellLink) {
        switch link {
        case .shell(let route): open(route)
        case .system(let route): open(route)
        case .inventory(let route): open(route)
        case .locations(let route): open(route)
        case .goodsIn(let route): open(route)
        case .goodsOut(let route): open(route)
        case .dispatch(let route): open(route)
        case .fulfilment(let route): open(route)
        case .tab(let tab): select(tab)
        }
    }

    func openInboxRecord(_ target: MobileInboxTarget) {
        switch target.kind {
        case .deliveryNote: open(GoodsOutRoute.deliveryNoteID(id: target.id))
        case .pickingSession: open(DispatchRoute.pickingSessionID(id: target.id))
        case .customerReturn: open(GoodsInRoute.returnDetail(id: target.id, reference: target.reference))
        case .palletReturn: open(FulfilmentRoute.palletReturn(id: target.id, reference: target.reference))
        }
    }
}
