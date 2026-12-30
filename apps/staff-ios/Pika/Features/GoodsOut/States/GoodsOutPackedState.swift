import SwiftUI

struct GoodsOutPackedStateView: View {
    @Environment(AppRouter.self) private var router
    let note: GoodsOutDeliveryNote
    let present: (GoodsOutNoteSheet) -> Void

    var body: some View {
        if note.isRemote {
            GoodsOutRemoteShippingStateView(note: note, present: present)
        } else {
            sampleBody
        }
    }

    @ViewBuilder
    private var sampleBody: some View {
        GoodsOutStateStepper(state: note.state)
        if note.isCollection {
            GoodsOutSummaryCard(title: "Collection", detail: "The customer collects it from the warehouse. No shipping, no shipment.", icon: .locations)
            GoodsOutParcelsCard(parcels: note.parcels)
            printSection
            HelperText("Collection is set on the order. On a replacement delivery note it can be switched on the delivery note itself. Finalise for collection leaves it ready for the customer.")
        } else if note.shipments.isEmpty {
            if note.shipsViaPlatform, let platform = note.platform {
                let otherPlatform = platform == "Faire" ? "TikTok" : "Faire"
                GoodsOutSummaryCard(title: "Shipped by the platform", detail: L10n.format("The label comes from %@, not from our shippers.", platform), icon: .deliveryNote)
                GoodsOutParcelsCard(parcels: note.parcels)
                printSection
                HelperText(L10n.format("The same applies to %@ orders (“Get shipment from %@”). After the shipment arrives, print the label and finalise as usual.", otherPlatform, otherPlatform))
            } else {
                Card {
                    ListRow("No shipment yet", subtitle: "Add a shipment to create the label", icon: .deliveryNote, iconTone: .warn, showsChevron: true) {
                        router.open(GoodsOutRoute.addShipment(reference: note.reference))
                    }
                }
                GoodsOutSectionTitle(title: "Parcels")
                GoodsOutParcelsCard(parcels: note.parcels)
                printSection
            }
        } else {
            GoodsOutShipmentsCard(note: note)
            if !note.shipsViaPlatform {
                AikuButton("Add another shipment", kind: .tertiary) {
                    router.open(GoodsOutRoute.addShipment(reference: note.reference))
                }
                .accessibilityIdentifier("goodsOut.addAnotherShipment")
            }
            printSection
            HelperText("While any insert is unprinted, Finalise is blocked: “Print every insert before continuing”. If the carrier refuses, the label error shows its answer.")
        }
    }

    @ViewBuilder
    private var printSection: some View {
        if !note.leaflets.isEmpty {
            GoodsOutSectionTitle(title: "Print")
            GoodsOutLeafletsCard(note: note)
        }
    }
}

struct GoodsOutRemoteShippingStateView: View {
    let note: GoodsOutDeliveryNote
    let present: (GoodsOutNoteSheet) -> Void
    @State private var opener = GoodsOutDocumentOpener()

    var body: some View {
        GoodsOutStateStepper(state: note.state)
        if note.state == .finalised {
            GoodsOutSummaryCard(
                title: note.isCollection ? "Ready for the customer to collect" : "Ready to dispatch",
                detail: [note.shipperTitle, note.parcelCountText, note.shippedWeightText].joined(separator: " · ")
            )
        }
        GoodsOutPeopleAndEquipment(note: note, present: present)
        GoodsOutNoteDetails(note: note, present: present)
        if note.isCollection {
            GoodsOutSummaryCard(title: "Collection", detail: "The customer collects it from the warehouse. No shipping, no shipment.", icon: .locations)
        } else if note.shipments.isEmpty {
            if note.isShippingByExternal {
                GoodsOutSummaryCard(title: note.externalShippingTitle, detail: note.externalShippingDetail, icon: .deliveryNote)
            } else if note.allows(.addShipment) {
                Card {
                    ListRow("No shipment yet", subtitle: "Add a shipment to create the label", icon: .deliveryNote, iconTone: .warn)
                }
            }
        }
        GoodsOutRemoteShipmentsBlock(note: note, opener: opener)
        GoodsOutBoxPackingListBlock(note: note, opener: opener)
        if note.state == .packed, note.packingDetails?.parcelsEditable == true {
            GoodsOutRemoteParcelsEditor(note: note)
        } else if !note.parcels.isEmpty {
            GoodsOutSectionTitle(title: L10n.format("Parcels (%lld)", note.parcels.count))
            GoodsOutParcelsCard(parcels: note.parcels)
        }
        if !note.packableLines.isEmpty {
            GoodsOutSectionTitle(title: "Lines", detail: note.packedProgress)
            GoodsOutPackLinesCard(lines: note.packableLines, onTap: note.canPackLines ? { present(.packLine(line: $0.id)) } : nil)
        }
        if let footNote = note.packingFootNote {
            HelperText(footNote)
        }
        Color.clear
            .frame(height: 0)
            .goodsOutDocumentPreview(opener)
    }
}
