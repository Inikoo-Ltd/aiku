import SwiftUI

struct GoodsOutPickingStateView: View {
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    let note: GoodsOutDeliveryNote
    let present: (GoodsOutNoteSheet) -> Void
    private let store = GoodsOutStore.shared

    var body: some View {
        GoodsOutStateStepper(state: note.state)
        if note.isRemote {
            GoodsOutPeopleAndEquipment(note: note, present: present)
        } else {
            sampleCard
        }
        GoodsOutNoteDetails(note: note, present: present)
        pickingBody
    }

    @ViewBuilder
    private var sampleCard: some View {
        Card {
            if note.allows(.changePicker) {
                ListRow(pickerTitle, subtitle: "Picker", icon: .person) {
                    present(.picker)
                } trailing: {
                    changeLabel
                }
            } else {
                ListRow(pickerTitle, subtitle: "Picker", icon: .person)
            }
            if note.remote?.isDropshipping != true {
                RowDivider()
                if note.allows(.changeTrolley) {
                    ListRow(note.trolley.map { L10n.format("Trolley %@", $0) } ?? "No trolley", subtitle: "Picking into", icon: .trolley) {
                        present(.trolley(startsPicking: false))
                    } trailing: {
                        changeLabel
                    }
                } else {
                    ListRow(note.trolley.map { L10n.format("Trolley %@", $0) } ?? "No trolley", subtitle: "Picking into", icon: .trolley)
                }
            }
        }
    }

    @ViewBuilder
    private var pickingBody: some View {
        if store.rights.canScanToPick, note.canScanToPick, let next = note.nextLineToPick {
            GoodsOutScanPromptCard(
                title: "Scan to pick",
                location: next.pickLocation,
                detail: [next.sko, next.leftText].joined(separator: " · ")
            ) {
                router.open(GoodsOutRoute.scanToPick(reference: note.reference))
            }
            .accessibilityIdentifier("goodsOut.scanToPick")
            .hardwareScanner(isEnabled: note.state == .picking) { code in
                scanned(code)
            }
        }
        if !note.allLinesHandled, note.canWorkLines {
            Card {
                ListRow("Fast picking", subtitle: "Swipe through the lines in pick route order", icon: .swipe, showsChevron: true) {
                    router.open(GoodsOutRoute.fastPicking(reference: note.reference))
                }
            }
            .accessibilityIdentifier("goodsOut.fastPicking")
        }
        GoodsOutSectionTitle(title: "Items by location", detail: note.allLinesHandled ? "every line handled" : note.pickedProgress)
        GoodsOutLinesCard(lines: note.linesInPickRoute, showsLocationStock: true, onTap: note.canWorkLines ? { line in
            present(.itemActions(line: line.id))
        } : nil)
        if note.editsParcelsBeforePacking {
            GoodsOutRemoteParcelsEditor(note: note)
        }
        HelperText(note.allLinesHandled
            ? "Set as picked only appears once every line is picked, not picked or waiting. Dropshipping notes skip packing, so they show Set as packed here instead."
            : "Scan to pick shows only when the organisation allows it. Tap a line for Pick all, another location, Not picked or Set as waiting.")
    }

    private func scanned(_ code: String) {
        let reference = note.reference
        guard let queued = store.pickingScreenScan(reference, code: code) else { return }
        Task {
            let reply = await queued.value
            GoodsOutScanFeedback.show(reply, reference: reference, toasts: toasts)
        }
    }

    private var pickerTitle: String {
        guard let picker = note.picker else { return "No picker" }
        return picker == store.currentUser ? L10n.format("%@ (you)", picker) : picker
    }

    private var changeLabel: some View {
        Text("Change")
            .font(.aiku(14, .semibold))
            .foregroundStyle(AikuColor.link)
    }
}

@MainActor
enum GoodsOutScanFeedback {
    static func show(_ reply: GoodsOutScanReply, reference: String, toasts: ToastCenter) {
        switch reply.outcome {
        case .picked(let sko, _):
            toasts.show(reply.message ?? L10n.format("%@ picked ×%lld", sko, 1), sticky: false)
        case .lineComplete(let sko):
            toasts.show(reply.message ?? L10n.format("%@ is already picked", sko), tone: .warn)
        case .notOnNote(let scanned):
            toasts.show(reply.message ?? L10n.format("%@ is not on this delivery note", scanned), tone: .danger, sticky: false)
        case .notPicking:
            toasts.show(reply.message ?? L10n.format("%@ is not being picked", reference), tone: .warn)
        case .nothingChanged:
            toasts.show(reply.message ?? L10n.text("Nothing changed"), tone: .info, sticky: false)
        case .failed:
            toasts.show(reply.message ?? L10n.text("Could not pick"), tone: .danger, sticky: false)
        }
        if let warning = reply.warning {
            toasts.show(warning, tone: .warn)
        }
    }
}
