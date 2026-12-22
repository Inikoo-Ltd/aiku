import SwiftUI

private enum GoodsInCameraSheet: Identifiable, Hashable {
    case typeCode
    case check(itemID: Int)
    case chooseLine(code: String, itemIDs: [Int])
    case addExtra(scanned: GoodsInScannedExtra)

    var id: String {
        switch self {
        case .typeCode: "typeCode"
        case .check(let itemID): "check-\(itemID)"
        case .chooseLine(let code, _): "choose-\(code)"
        case .addExtra(let scanned): "add-extra-\(scanned.code)"
        }
    }
}

private enum GoodsInCameraFeedback: Equatable {
    case found(String)
    case problem(String)
}

struct GoodsInCheckScanScreen: View {
    let reference: String
    let feed: GoodsInDeliveryFeed

    var body: some View {
        Group {
            if let delivery = feed.delivery {
                GoodsInCheckScanContent(feed: feed, delivery: delivery)
            } else {
                GoodsInLoadingScreen(
                    title: reference,
                    kicker: "Stock delivery",
                    failedTitle: L10n.format("%@ could not be loaded", reference),
                    problem: feed.loadError,
                    retry: { Task { await feed.load() } }
                )
            }
        }
        .onAppear {
            feed.chosenView = .check
            Task { await feed.load() }
        }
    }
}

private struct GoodsInCheckScanContent: View {
    let feed: GoodsInDeliveryFeed
    let delivery: MobileStockDelivery
    @Environment(AppRouter.self) private var router
    @State private var currentItemID: Int?
    @State private var feedback: GoodsInCameraFeedback?
    @State private var sheet: GoodsInCameraSheet?
    @State private var sheetProblem: String?
    var scanCamera = ScanCameraState()
    @State private var scannerAttempt = 0

    private var current: MobileStockDeliveryItem? {
        currentItemID.flatMap(delivery.item) ?? delivery.items.first(where: \.needsCheck)
    }

    var body: some View {
        VStack(spacing: 0) {
            ScrollView {
                VStack(spacing: 16) {
                    topBar
                    ScanModeSwitch(isCameraOn: scanCamera.isOn, onCamera: { scanCamera.useCamera() }, onScanner: { router.back() })
                    if let reason = scanCamera.scannerReady {
                        ScannerReadyNotice(reason: reason) { scanCamera.useCamera() }
                            .padding(.vertical, 24)
                    } else if scanCamera.showsCameraBlocked {
                        CameraBlockedNotice()
                    } else {
                        camera
                        Text(hint)
                            .font(.aiku(14))
                            .foregroundStyle(.white)
                            .multilineTextAlignment(.center)
                            .padding(.horizontal, 16)
                    }
                    feedbackView
                        .padding(.horizontal, 16)
                }
                .padding(.vertical, 8)
            }
            panel
        }
        .background(RadialGradient(colors: [Color(hex: 0x374151), Color(hex: 0x111827)], center: UnitPoint(x: 0.5, y: 0.35), startRadius: 10, endRadius: 520).ignoresSafeArea())
        .toolbar(.hidden, for: .navigationBar)
        .accessibilityIdentifier("goodsIn.checkScan")
        .hardwareScanner(isEnabled: sheet == nil) { code in
            Task { await feed.scanLine(code) }
        }
        .task(id: scanCamera.isOn) {
            await scanCamera.askForCameraAccess()
        }
        .goodsInEvents(
            feed.event,
            onHandled: { feed.event = nil },
            onSheetProblem: sheet == nil ? nil : { sheetProblem = $0 },
            doneText: doneText,
            onDone: closeSheet
        )
        .onChange(of: feed.scanOutcome) { _, outcome in
            handle(outcome)
        }
        .aikuSheet(item: $sheet) { open in
            sheetContent(open)
        }
    }

    private var hint: String {
        if scanCamera.cannotScanBarcodes { return L10n.text("This device can’t scan barcodes. Type the code instead.") }
        return L10n.text("Point at the item barcode")
    }

    @ViewBuilder
    private var camera: some View {
        ZStack {
            if scanCamera.runsCamera, sheet == nil {
                QRCodeScanner(symbologies: QRCodeScanner.warehouseSymbologies, isTorchOn: scanCamera.isTorchOn) { code in
                    Task { await feed.scanLine(code) }
                }
                .id(scannerAttempt)
                .clipShape(RoundedRectangle(cornerRadius: 14))
            }
            ScanViewfinder()
        }
        .frame(width: 300, height: 190)
    }

    private var topBar: some View {
        HStack(spacing: 8) {
            roundButton(.close, label: "Close scanner") { router.back() }
            VStack(spacing: 0) {
                Text("Goods in · Checking").font(.aiku(12)).foregroundStyle(Color(hex: 0xD1D5DB))
                Text(delivery.reference).font(.aiku(16, .bold)).foregroundStyle(.white)
            }
            .lineLimit(1)
            .frame(maxWidth: .infinity)
            if scanCamera.offersTorch {
                ScanTorchButton(isOn: scanCamera.isTorchOn) { scanCamera.toggleTorch() }
            } else {
                Color.clear.frame(width: 44, height: 44)
            }
        }
        .padding(.horizontal, 16)
    }

    private func roundButton(_ icon: AppIcon, label: String, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            icon.image
                .font(.system(size: 18, weight: .semibold))
                .foregroundStyle(.white)
                .frame(width: 44, height: 44)
                .background(Color(hex: 0x111827, opacity: 0.6), in: Circle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(L10n.text(label))
    }

    @ViewBuilder
    private var feedbackView: some View {
        if let code = feed.lookingUpCode {
            ScanFeedbackBanner(tone: .info, title: L10n.format("Looking up %@…", code))
        } else if case .found(let code) = feedback {
            ScanFeedbackBanner(tone: .success, title: L10n.format("%@ found", code))
                .accessibilityIdentifier("goodsIn.checkScan.found")
        } else if case .problem(let text) = feedback {
            ScanFeedbackBanner(tone: .danger, title: text)
                .accessibilityIdentifier("goodsIn.checkScan.problem")
        }
    }

    private var panel: some View {
        VStack(alignment: .leading, spacing: 12) {
            Capsule()
                .fill(AikuColor.borderStrong)
                .frame(width: 40, height: 4)
                .frame(maxWidth: .infinity)
            if let item = current {
                Text(currentItemID != nil ? "Scanned" : "Next to check")
                    .font(.aiku(12, .semibold))
                    .foregroundStyle(AikuColor.text3)
                HStack(spacing: 12) {
                    GoodsInPhoto(code: item.code, imageURL: item.sko?.imageUrl)
                    VStack(alignment: .leading, spacing: 2) {
                        Text(item.code).font(.aiku(16, .bold)).foregroundStyle(AikuColor.text)
                        Text(item.name).font(.aiku(13)).foregroundStyle(AikuColor.text3).lineLimit(2)
                    }
                    .frame(maxWidth: .infinity, alignment: .leading)
                    VStack(alignment: .trailing, spacing: 0) {
                        (Text(GoodsInText.quantity(item.skoChecked ?? 0, label: item.skoCheckedLabel)).font(.aiku(22, .bold)).foregroundColor(AikuColor.text)
                            + Text(" / \(GoodsInText.quantity(item.skoExpected, label: item.skoExpectedLabel))").font(.aiku(14, .medium)).foregroundColor(AikuColor.text3))
                            .monospacedDigit()
                        Text("checked").font(.aiku(11)).foregroundStyle(AikuColor.text3)
                    }
                }
                .accessibilityElement(children: .combine)
                .accessibilityIdentifier("goodsIn.checkScan.current")
                if item.skoExpected > 0 {
                    ProgressBar(value: min(max((item.skoChecked ?? 0) / item.skoExpected, 0), 1))
                }
            } else {
                Text("Every item on this delivery is checked.")
                    .font(.aiku(14))
                    .foregroundStyle(AikuColor.text2)
            }
            HStack(spacing: 10) {
                AikuButton("Type code", icon: .keyboard, kind: .tertiary, size: .regular) {
                    open(.typeCode)
                }
                .accessibilityIdentifier("goodsIn.checkScan.typeCode")
                if delivery.canCheck, let item = current, currentItemID != nil {
                    AikuButton("Set checked quantity", kind: .secondary, size: .regular) {
                        open(.check(itemID: item.id))
                    }
                    .accessibilityIdentifier("goodsIn.checkScan.setQuantity")
                }
            }
            AikuButton("Done · back to items", icon: .check, kind: .tertiary) { router.back() }
                .accessibilityIdentifier("goodsIn.checkScan.done")
        }
        .padding(.horizontal, 16)
        .padding(.top, 16)
        .padding(.bottom, 20)
        .background(UnevenRoundedRectangle(topLeadingRadius: 16, topTrailingRadius: 16).fill(AikuColor.surface).ignoresSafeArea(edges: .bottom))
    }

    @ViewBuilder
    private func sheetContent(_ open: GoodsInCameraSheet) -> some View {
        switch open {
        case .typeCode:
            GoodsInTypeCodeSheet(title: "Type code", subtitle: "Type the barcode or the SKO code", label: "Barcode or SKO code", actionTitle: "Find") { code in
                sheet = nil
                Task { await feed.scanLine(code) }
            } onCancel: {
                closeSheet()
            }
        case .check(let itemID):
            if let item = delivery.item(itemID) {
                GoodsInCheckedQuantitySheet(
                    item: item,
                    isWorking: feed.isWorking,
                    problem: sheetProblem ?? feed.writeErrors.values.first,
                    onSave: { quantity in Task { await feed.check(itemID: item.id, skoQuantity: quantity) } },
                    onNotReceived: { Task { await feed.notReceived(itemID: item.id) } },
                    onRestNotReceived: { Task { await feed.restNotReceived(itemID: item.id) } },
                    onDismiss: closeSheet
                )
                .goodsInSurplusConfirm(feed)
            }
        case let .chooseLine(code, itemIDs):
            GoodsInChooseLineSheet(code: code, items: itemIDs.compactMap(delivery.item)) { item in
                sheet = nil
                showLine(item.id)
            }
        case .addExtra(let scanned):
            GoodsInAddExtraItemSheet(
                delivery: delivery,
                scanned: scanned,
                addable: feed.addable,
                isWorking: feed.working.map(\.isAddItem) ?? false,
                problem: sheetProblem ?? feed.writeErrors.values.first,
                onSearch: { search, orgStockID in await feed.loadAddable(search: search, orgStockID: orgStockID) },
                onAdd: { itemID, quantity in Task { await feed.addItem(itemID: itemID, skoQuantity: quantity) } },
                onDismiss: closeSheet
            )
        }
    }

    private func open(_ next: GoodsInCameraSheet) {
        sheetProblem = nil
        sheet = next
    }

    private func closeSheet() {
        sheet = nil
        sheetProblem = nil
        feed.clearWriteErrors()
    }

    private func showLine(_ itemID: Int) {
        currentItemID = itemID
        feedback = delivery.item(itemID).map { .found($0.code) }
    }

    private func handle(_ outcome: GoodsInLineScanOutcome?) {
        guard let outcome else { return }
        switch outcome {
        case .line(let itemID):
            showLine(itemID)
        case let .choose(code, itemIDs):
            open(.chooseLine(code: code, itemIDs: itemIDs))
        case let .notOnDelivery(code, skoID):
            ScanFeedback.shared.rejected()
            if let skoID, delivery.canAddItems {
                open(.addExtra(scanned: GoodsInScannedExtra(code: code, skoID: skoID)))
            } else {
                feedback = .problem(L10n.format("%@ is not on %@", code, delivery.reference))
            }
        case .failed(_, let message):
            feedback = .problem(message)
        }
        feed.scanOutcome = nil
        Task { @MainActor in
            try? await Task.sleep(for: .milliseconds(1500))
            scannerAttempt += 1
        }
    }

    private func doneText() -> String? {
        guard case let .check(itemID, sent, _) = feed.lastWrite else { return nil }
        let item = (feed.delivery ?? delivery).item(itemID)
        let code = item?.code ?? ""
        if item?.wasRaised(above: sent) == true {
            return L10n.format("%@ raised to %@: that much is already placed", code, GoodsInText.quantity(item?.skoChecked ?? 0, label: item?.skoCheckedLabel))
        }
        return sent == 0 ? L10n.format("%@ set as not received", code) : L10n.format("%@ · %@ checked", code, GoodsInText.number(sent))
    }
}
