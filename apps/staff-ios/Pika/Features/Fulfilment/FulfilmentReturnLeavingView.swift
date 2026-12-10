import SwiftUI

struct FulfilmentReturnLeavingCard: View {
    let live: PalletReturnLive
    let detail: MobilePalletReturnDetail
    @State private var isChanging = false

    var body: some View {
        if detail.howItLeaves.canChange || !detail.howItLeaves.addressText.isEmpty {
            Card {
                ListRow(
                    "How it leaves",
                    subtitle: PalletReturnText.leaving(detail),
                    icon: .goodsOut,
                    iconTone: .info,
                    action: detail.howItLeaves.canChange ? { isChanging = true } : nil,
                    trailing: {
                        if detail.howItLeaves.canChange {
                            Text("Change")
                                .font(.aiku(14, .semibold))
                                .foregroundStyle(AikuColor.link)
                        }
                    }
                )
                .disabled(live.isWorking)
                .accessibilityIdentifier("fulfilment.return.leaving")
            }
            .aikuSheet(isPresented: $isChanging) {
                FulfilmentReturnLeavingSheet(live: live, detail: detail) { isChanging = false }
            }
        }
    }
}

private struct FulfilmentReturnLeavingSheet: View {
    let live: PalletReturnLive
    let detail: MobilePalletReturnDetail
    let onClose: () -> Void
    @State private var choice: ReturnLeavingChoice

    init(live: PalletReturnLive, detail: MobilePalletReturnDetail, onClose: @escaping () -> Void) {
        self.live = live
        self.detail = detail
        self.onClose = onClose
        _choice = State(initialValue: ReturnLeavingChoice(isCollection: detail.isCollection))
    }

    var body: some View {
        SheetScaffold(title: "How does it leave?", subtitle: detail.reference) {
            if detail.howItLeaves.canSetCollection || detail.isCollection {
                RadioCard("Customer collects", subtitle: "No shipment is needed.", isSelected: choice.isCollection) {
                    choice.isCollection = true
                }
                .accessibilityIdentifier("fulfilment.return.leaving.collects")
            }
            if detail.howItLeaves.canSetShipment {
                SheetSectionLabel("Ship to")
                addresses
            }
            if let message = live.sheetError {
                InlineAlert(title: message)
            }
        } footer: {
            AikuButton("Save", isLoading: live.isSavingLeaving) {
                Task { await save() }
            }
            .disabled(live.isWorking || !choice.isComplete(live.addresses))
            .accessibilityIdentifier("fulfilment.return.leaving.save")
            AikuButton("Cancel", kind: .tertiary, action: onClose)
        }
        .task {
            live.clearErrors()
            if detail.howItLeaves.canSetShipment {
                await live.loadAddresses()
            }
        }
    }

    @ViewBuilder
    private var addresses: some View {
        if let message = live.addressesError {
            GoodsOutLoadProblem(title: "Couldn’t load the customer’s addresses", problem: message) {
                Task { await live.loadAddresses() }
            }
        } else if live.isLoadingAddresses, live.addresses.isEmpty {
            ProgressView().frame(maxWidth: .infinity)
        } else if live.addresses.isEmpty {
            HelperText("The customer has no address yet. Add one on the web.")
        } else {
            ForEach(live.addresses) { address in
                RadioCard(
                    address.lines.first ?? "",
                    subtitle: PalletReturnText.addressDetail(address),
                    isSelected: !choice.isCollection && choice.addressID(in: live.addresses) == address.id
                ) {
                    choice.isCollection = false
                    choice.chosenAddressID = address.id
                }
                .accessibilityIdentifier("fulfilment.return.leaving.address.\(address.id)")
            }
        }
    }

    private func save() async {
        guard choice.isChanged(from: detail, addresses: live.addresses) else {
            onClose()
            return
        }
        if await live.setLeaving(collection: choice.isCollection, addressID: choice.addressID(in: live.addresses)) {
            onClose()
        }
    }
}
