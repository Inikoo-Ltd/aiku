import SwiftUI

struct DispatchDestination: View {
    let route: DispatchRoute

    var body: some View {
        switch route {
        case .pickingSessions:
            OnlineOnlyGate(reference: L10n.text("Picking sessions")) { DispatchPickingSessionsView() }
        case .pickingSession(let reference):
            OnlineOnlyGate(reference: reference) {
                DispatchSessionByReference(reference: reference, title: reference) { DispatchPickingSessionView(sessionID: $0) }
            }
        case .pickingSessionID(let id):
            OnlineOnlyGate(reference: L10n.text("Picking session")) { DispatchPickingSessionView(sessionID: id) }
        case .trolleys:
            DispatchTrolleysView()
        case .pickedBays:
            DispatchPickedBaysView()
        case .pickingSessionPick(let reference):
            OnlineOnlyGate(reference: reference) {
                DispatchSessionByReference(reference: reference, title: "Pick by location") { DispatchPickView(sessionID: $0) }
            }
        case .pickingSessionPickID(let id):
            OnlineOnlyGate(reference: L10n.text("Picking session")) { DispatchPickView(sessionID: id) }
        case .pickingSessionPack(let reference):
            OnlineOnlyGate(reference: reference) {
                DispatchSessionByReference(reference: reference, title: "Pack by scan") { DispatchPackView(sessionID: $0) }
            }
        case .pickingSessionPackID(let id):
            OnlineOnlyGate(reference: L10n.text("Picking session")) { DispatchPackView(sessionID: id) }
        }
    }
}
