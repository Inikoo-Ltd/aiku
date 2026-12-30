import SwiftUI

struct InventorySkoRow: View {
    let reference: String
    let chip: Chip?
    let subtitle: String
    var quantityText: String?
    var location: InventorySkoListLocation?
    var imageURL: String?
    var action: (() -> Void)?

    init(reference: String, chip: Chip?, subtitle: String, quantity: Double?, action: (() -> Void)? = nil) {
        self.init(reference: reference, chip: chip, subtitle: subtitle, quantityText: quantity?.grouped, action: action)
    }

    init(reference: String, chip: Chip?, subtitle: String, quantityText: String?, location: InventorySkoListLocation? = nil, imageURL: String? = nil, action: (() -> Void)? = nil) {
        self.reference = reference
        self.chip = chip
        self.subtitle = subtitle
        self.quantityText = quantityText
        self.location = location
        self.imageURL = imageURL
        self.action = action
    }

    private var locationLine: Text? {
        guard let location else { return nil }
        guard let quantity = location.quantityText else { return Text(verbatim: location.code) }
        return Text(verbatim: "\(location.code) · ")
            + Text(verbatim: quantity)
                .fontWeight(.bold)
                .foregroundStyle(location.isNegative ? Tone.danger.ink : AikuColor.text)
    }

    var body: some View {
        ListRow(reference, subtitle: subtitle.isEmpty ? nil : subtitle, detail: locationLine, chips: chip.map { [$0] } ?? [], action: action) {
            GoodsInPhoto(code: reference, imageURL: imageURL, size: 48)
        } trailing: {
            if let quantityText {
                Text(quantityText)
                    .font(.aiku(15, .bold))
                    .foregroundStyle(AikuColor.text)
                    .monospacedDigit()
                    .lineLimit(1)
                    .fixedSize()
            }
        }
        .accessibilityIdentifier(location.map { "inventory.sko.\(reference).\($0.code)" } ?? "inventory.sko.\(reference)")
    }
}

struct InventoryMovementRow: View {
    let movement: InventoryMovementDisplay
    var action: (() -> Void)?

    var body: some View {
        ListRow(
            movement.title,
            subtitle: movement.subtitle,
            chips: [movement.chip],
            action: action
        ) {
            ProductThumb(size: 48, label: L10n.format("Product photo of %@", movement.title))
        } trailing: {
            EmptyView()
        }
    }
}

struct InventoryInfoLine: Identifiable {
    let icon: AppIcon
    let text: String

    var id: String { text }
}

struct InventoryInfoCard: View {
    let title: String
    let lines: [InventoryInfoLine]

    var body: some View {
        VStack(alignment: .leading, spacing: 4) {
            Text(title)
                .font(.aiku(13, .bold))
                .foregroundStyle(AikuColor.text)
            ForEach(lines) { line in
                HStack(spacing: 10) {
                    line.icon.image
                        .font(.system(size: 14))
                        .foregroundStyle(AikuColor.text3)
                        .frame(width: 16)
                        .accessibilityHidden(true)
                    Text(line.text)
                        .font(.aiku(14))
                        .foregroundStyle(AikuColor.text2)
                        .frame(maxWidth: .infinity, alignment: .leading)
                }
                .frame(minHeight: 28)
            }
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 12)
        .frame(maxWidth: .infinity, alignment: .leading)
        .cardSurface()
    }
}

struct InventorySearchField: View {
    @Binding var text: String
    var placeholder: String
    var isFocused: FocusState<Bool>.Binding
    var onScan: (() -> Void)?
    var onSubmit: (() -> Void)?

    var body: some View {
        FieldBox(isFocused: isFocused.wrappedValue, height: 46) {
            AppIcon.search.image
                .font(.system(size: 17))
                .foregroundStyle(AikuColor.text4)
                .padding(.leading, 14)
                .accessibilityHidden(true)
            TextField(L10n.text(placeholder), text: $text)
                .font(.aiku(15))
                .foregroundStyle(AikuColor.text)
                .textInputAutocapitalization(.never)
                .autocorrectionDisabled()
                .submitLabel(.search)
                .focused(isFocused)
                .onSubmit { onSubmit?() }
                .padding(.horizontal, 10)
                .accessibilityLabel(L10n.text(placeholder))
            if !text.isEmpty {
                Button {
                    text = ""
                } label: {
                    AppIcon.close.image
                        .font(.system(size: 12, weight: .bold))
                        .foregroundStyle(AikuColor.text4)
                        .frame(width: 32, height: 44)
                }
                .buttonStyle(.plain)
                .accessibilityLabel("Clear search")
            }
            if let onScan {
                ScanButton(size: 36, action: onScan)
                    .padding(.trailing, 5)
            }
        }
    }
}

struct InventoryNoWarehouseState: View {
    var body: some View {
        EmptyState(icon: .warehouse, title: "No warehouse selected", message: "Choose a warehouse first")
            .accessibilityIdentifier("inventory.noWarehouse")
    }
}

struct StockScanCover: View {
    let kicker: String
    let title: String
    let hint: String
    let onClose: () -> Void
    let onCode: (String) -> Void
    private var scanCamera: ScanCameraState

    init(kicker: String, title: String, hint: String, onClose: @escaping () -> Void, onCode: @escaping (String) -> Void) {
        self.kicker = kicker
        self.title = title
        self.hint = hint
        self.onClose = onClose
        self.onCode = onCode
        scanCamera = ScanCameraState()
    }

    var body: some View {
        ZStack {
            if scanCamera.runsCamera {
                QRCodeScanner(symbologies: QRCodeScanner.warehouseSymbologies, isTorchOn: scanCamera.isTorchOn, onCode: onCode)
                    .ignoresSafeArea()
            } else {
                RadialGradient(colors: [Color(hex: 0x374151), Color(hex: 0x111827)], center: UnitPoint(x: 0.5, y: 0.35), startRadius: 10, endRadius: 520)
                    .ignoresSafeArea()
            }
            VStack(spacing: 16) {
                topBar
                ScanModeSwitch(isCameraOn: scanCamera.isOn, onCamera: { scanCamera.useCamera() }, onScanner: onClose)
                Spacer(minLength: 0)
                if let reason = scanCamera.scannerReady {
                    ScannerReadyNotice(reason: reason) { scanCamera.useCamera() }
                } else if scanCamera.showsCameraBlocked {
                    CameraBlockedNotice()
                } else {
                    ScanViewfinder()
                    Text(L10n.text(shownHint))
                        .font(.aiku(14))
                        .foregroundStyle(.white)
                        .multilineTextAlignment(.center)
                        .padding(.horizontal, 24)
                }
                Spacer(minLength: 0)
            }
        }
        .hardwareScanner(onCode: onCode)
        .task(id: scanCamera.isOn) {
            await scanCamera.askForCameraAccess()
        }
        .accessibilityIdentifier("stock.scan.camera")
    }

    private var shownHint: String {
        if scanCamera.cannotScanBarcodes { return "This device can’t scan barcodes. Type the code instead." }
        return hint
    }

    private var topBar: some View {
        HStack(spacing: 8) {
            Button(action: onClose) {
                AppIcon.close.image
                    .font(.system(size: 18, weight: .semibold))
                    .foregroundStyle(.white)
                    .frame(width: 44, height: 44)
                    .background(AikuColor.scrim, in: Circle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel("Close scanner")
            .accessibilityIdentifier("stock.scan.close")
            VStack(spacing: 0) {
                Text(L10n.text(kicker)).font(.aiku(12)).foregroundStyle(Color(hex: 0xD1D5DB))
                Text(L10n.text(title)).font(.aiku(16, .bold)).foregroundStyle(.white)
            }
            .lineLimit(1)
            .padding(.horizontal, 12)
            .padding(.vertical, 4)
            .background(AikuColor.scrim, in: Capsule())
            .frame(maxWidth: .infinity)
            if scanCamera.offersTorch {
                ScanTorchButton(isOn: scanCamera.isTorchOn) { scanCamera.toggleTorch() }
            } else {
                Color.clear.frame(width: 44, height: 44)
            }
        }
        .padding(.horizontal, 16)
        .padding(.top, 8)
    }
}

struct InlineScanCamera: View {
    let hint: String
    let onCode: (String) -> Void
    private var scanCamera: ScanCameraState

    init(hint: String, onCode: @escaping (String) -> Void) {
        self.hint = hint
        self.onCode = onCode
        scanCamera = ScanCameraState(isCameraChosen: true)
    }

    var body: some View {
        VStack(spacing: 0) {
            if let reason = scanCamera.scannerReady {
                ScannerReadyNotice(reason: reason) { scanCamera.useCamera() }
                    .padding(.vertical, 16)
                    .frame(maxWidth: .infinity)
                    .background(Color(hex: 0x111827), in: RoundedRectangle(cornerRadius: 12))
            } else if scanCamera.showsCameraBlocked {
                CameraBlockedNotice()
            } else if scanCamera.runsCamera {
                QRCodeScanner(symbologies: QRCodeScanner.warehouseSymbologies, isTorchOn: scanCamera.isTorchOn, onCode: onCode)
                    .frame(height: 200)
                    .clipShape(RoundedRectangle(cornerRadius: 12))
                    .accessibilityLabel(L10n.text(hint))
                    .overlay(alignment: .topTrailing) {
                        if scanCamera.offersTorch {
                            ScanTorchButton(isOn: scanCamera.isTorchOn) { scanCamera.toggleTorch() }
                                .padding(8)
                        }
                    }
            } else if scanCamera.cannotScanBarcodes {
                HelperText("This device can’t scan barcodes. Type the code instead.")
            } else {
                ProgressView()
                    .frame(maxWidth: .infinity, minHeight: 44)
            }
        }
        .task(id: scanCamera.isOn) {
            await scanCamera.askForCameraAccess()
        }
        .accessibilityIdentifier("stock.scan.inlineCamera")
    }
}

struct InventoryScopeChips<Option: Hashable>: View {
    let options: [Option]
    let selection: Option
    let title: (Option) -> String
    let count: (Option) -> Int?
    let onSelect: (Option) -> Void

    var body: some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(spacing: 6) {
                ForEach(options, id: \.self) { option in
                    FilterChip(title(option), count: count(option), isSelected: option == selection) {
                        onSelect(option)
                    }
                }
            }
            .padding(.horizontal, 16)
        }
        .scrollBounceBehavior(.basedOnSize, axes: [.horizontal, .vertical])
        .padding(.horizontal, -16)
    }
}

struct InventoryQuantityField: View {
    let title: String
    @Binding var value: Double
    let range: ClosedRange<Double>
    var packedIn: Double?

    var body: some View {
        VStack(alignment: .leading, spacing: 6) {
            FieldLabel(title)
            DecimalQuantityStepper(value: $value, valueText: StockConfirmText.quantityLabel(value, packedIn: packedIn), range: range, packedIn: packedIn)
        }
    }
}

struct InventoryLoadAlert: View {
    let title: String
    let problem: LoadProblem
    let retry: () -> Void

    var body: some View {
        InlineAlert(tone: .danger, title: title, problem: problem) {
            LinkButton("Try again", size: 13, action: retry)
                .frame(minHeight: 44, alignment: .leading)
        }
    }
}

struct InventorySkeletonCard: View {
    var rows = 4

    var body: some View {
        Card {
            ForEach(0..<rows, id: \.self) { index in
                if index > 0 {
                    RowDivider()
                }
                SkeletonRow()
            }
        }
        .accessibilityLabel("Loading")
    }
}

struct InventoryFamilyStatusSections: View {
    let skoStatus: [InventoryFamilyStatusItem]
    let quantityStatus: [InventoryFamilyStatusItem]

    var body: some View {
        if !skoStatus.isEmpty {
            SectionHeading("SKO status")
            StatGrid(columns: 2) {
                ForEach(Array(skoStatus.enumerated()), id: \.offset) { _, item in
                    InventoryFamilyStatusTile(item: item)
                }
            }
        }
        if !quantityStatus.isEmpty {
            SectionHeading("Quantity status")
            StatGrid(columns: 2) {
                ForEach(Array(quantityStatus.enumerated()), id: \.offset) { _, item in
                    InventoryFamilyQuantityStatusRow(item: item)
                }
            }
        }
    }
}

struct InventoryFamilyStatusTile: View {
    let item: InventoryFamilyStatusItem

    var body: some View {
        HStack(spacing: 12) {
            Image(systemName: item.symbol)
                .font(.system(size: 24))
                .foregroundStyle(item.tone.statusTint)
                .accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 2) {
                Text(item.count.grouped)
                    .font(.aiku(22, .bold))
                    .foregroundStyle(AikuColor.text)
                    .monospacedDigit()
                    .lineLimit(1)
                    .minimumScaleFactor(0.7)
                Text(item.title)
                    .font(.aiku(13))
                    .foregroundStyle(AikuColor.text3)
                    .lineLimit(2)
            }
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 12)
        .frame(maxWidth: .infinity, minHeight: 64, alignment: .leading)
        .cardSurface(radius: 10)
        .accessibilityElement(children: .combine)
    }
}

struct InventoryFamilyQuantityStatusRow: View {
    let item: InventoryFamilyStatusItem

    var body: some View {
        HStack(spacing: 10) {
            Image(systemName: item.symbol)
                .font(.system(size: 16))
                .foregroundStyle(item.tone.statusTint)
                .accessibilityHidden(true)
            Text(item.title)
                .font(.aiku(14))
                .foregroundStyle(AikuColor.text2)
                .lineLimit(2)
                .frame(maxWidth: .infinity, alignment: .leading)
            Text(item.count.grouped)
                .font(.aiku(15, .bold))
                .foregroundStyle(AikuColor.text)
                .monospacedDigit()
                .lineLimit(1)
                .fixedSize()
        }
        .padding(.horizontal, 12)
        .padding(.vertical, 10)
        .frame(maxWidth: .infinity, minHeight: 48, alignment: .leading)
        .cardSurface(radius: 10)
        .accessibilityElement(children: .combine)
    }
}

private extension Tone {
    @MainActor var statusTint: Color {
        self == .neutral ? AikuColor.text3 : foreground
    }
}
