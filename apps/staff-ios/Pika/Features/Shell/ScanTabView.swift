import SwiftUI

struct ScanTabView: View {
    @Environment(AppRouter.self) private var router
    @Environment(Session.self) private var session
    @Environment(\.signOut) private var signOut
    @State private var lookup = ShellScanLookup.live(.shared)
    @State private var warehouseStore = WarehouseStore.shared
    @State private var isChoosingWarehouse = false
    @State private var isVisible = false
    @State private var scannerAttempt = 0
    @State private var repeats = RepeatedScanFilter()
    @State private var lastCode: String?
    var scanCamera = ScanCameraState()
    private let theme = ThemeStore.shared

    var body: some View {
        if session.canScan {
            viewfinderScreen(camera: Palette(theme: theme.theme, dark: true))
        } else {
            AppScreen(title: "Scan", kicker: L10n.format("Scan · %@", session.warehouseLabel), back: .none, spacing: 16) {
                EmptyState(icon: .scan, title: "Scanning is not available", message: "Scanning is for accounts with warehouse or fulfilment access.")
            }
        }
    }

    private func viewfinderScreen(camera: Palette) -> some View {
        ScreenScaffold(scrolls: false, spacing: 0) {
            topBar(camera)
        } content: {
            VStack(spacing: 0) {
                viewfinderArea(camera)
                bottomPanel(camera)
            }
        } footer: {
            EmptyView()
        }
        .hardwareScanner(isEnabled: isVisible) { code in
            look(up: code)
        }
        .shellWarehouseSheet(isPresented: $isChoosingWarehouse)
        .onAppear { isVisible = true }
        .onDisappear { isVisible = false }
        .task(id: scanCamera.isOn) {
            await scanCamera.askForCameraAccess()
        }
        .accessibilityIdentifier("shell.scan.root")
    }

    private func topBar(_ camera: Palette) -> some View {
        HStack(spacing: 12) {
            ShellScanRoundButton(icon: .close, label: "Close scanner", isActive: false, camera: camera) {
                router.select(.home)
            }
            VStack(alignment: .leading, spacing: 0) {
                if !session.warehouseLabel.isEmpty {
                    Text(session.warehouseLabel)
                        .font(.aiku(12))
                        .foregroundStyle(camera.onNav2.color)
                        .lineLimit(1)
                }
                Text("Scan")
                    .font(.aiku(18, .bold))
                    .foregroundStyle(camera.text.color)
                    .accessibilityAddTraits(.isHeader)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            if scanCamera.offersTorch {
                ShellScanRoundButton(
                    icon: scanCamera.isTorchOn ? .torchOn : .torchOff,
                    label: scanCamera.isTorchOn ? "Turn torch off" : "Turn torch on",
                    isActive: scanCamera.isTorchOn,
                    camera: camera
                ) {
                    scanCamera.toggleTorch()
                }
            }
        }
        .padding(.horizontal, 16)
        .padding(.top, 8)
        .padding(.bottom, 12)
        .frame(maxWidth: .infinity)
        .background(camera.bg.color.ignoresSafeArea(edges: .top))
    }

    private func viewfinderArea(_ camera: Palette) -> some View {
        ZStack {
            camera.surface2.color
            if scanCamera.runsCamera, isVisible {
                QRCodeScanner(symbologies: QRCodeScanner.warehouseSymbologies, isTorchOn: scanCamera.isTorchOn) { code in
                    scannedWithCamera(code)
                }
                .id(scannerAttempt)
            }
            if let reason = scanCamera.scannerReady {
                ScannerReadyNotice(reason: reason) { scanCamera.useCamera() }
            } else {
                GeometryReader { proxy in
                    ShellScanBrackets()
                        .fill(camera.scan.color)
                        .frame(width: ShellScanBrackets.width, height: ShellScanBrackets.height)
                        .position(x: proxy.size.width / 2, y: ShellScanBrackets.centreY(in: proxy.size.height))
                        .accessibilityHidden(true)
                }
            }
            if scanCamera.showsCameraBlocked {
                CameraBlockedNotice()
            }
            VStack {
                Spacer(minLength: 0)
                ShellScanStatusPill(status: ShellScanStatus.resolve(lookingUpCode: lookup.lookingUpCode, outcome: lookup.outcome), camera: camera)
                    .padding(.horizontal, 16)
                    .padding(.bottom, 24)
            }
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .clipped()
    }

    private func bottomPanel(_ camera: Palette) -> some View {
        VStack(spacing: 12) {
            outcomeCard
            Text(L10n.text(hint))
                .font(.aiku(14))
                .foregroundStyle(camera.text2.color)
                .multilineTextAlignment(.center)
                .frame(maxWidth: .infinity)
            Button(action: openSearch) {
                HStack(spacing: 8) {
                    AppIcon.keyboard.image
                        .accessibilityHidden(true)
                    Text("Type code")
                }
                .font(.aiku(15, .semibold))
                .foregroundStyle(camera.text.color)
                .frame(maxWidth: .infinity, minHeight: 48)
                .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(camera.borderStrong.color))
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityIdentifier("shell.scan.typeCode")
        }
        .padding(.horizontal, 16)
        .padding(.top, 16)
        .padding(.bottom, 20)
        .frame(maxWidth: .infinity)
        .background(camera.surface.color)
    }

    @ViewBuilder
    private var outcomeCard: some View {
        switch lookup.outcome {
        case .notFound(let code):
            ShellScanNotFoundCard(code: code, onTypeCode: openSearch)
        case .needsWarehouse:
            ShellScanNeedsWarehouse { isChoosingWarehouse = true }
        case .sessionExpired:
            InlineAlert(tone: .warn, title: "Your session has ended", message: "Sign in again to keep scanning.") {
                LinkButton("Sign in again") { signOut() }
            }
        case .found, .failed, nil:
            if warehouseStore.selectedID == nil {
                ShellScanNeedsWarehouse { isChoosingWarehouse = true }
            }
        }
    }

    private var hint: String {
        if scanCamera.cannotScanBarcodes { return "This device can’t scan barcodes. Type the code instead." }
        return "Point at a SKO, location or delivery note barcode. A scanner device works too, without tapping anything."
    }

    private func openSearch() {
        router.open(ShellRoute.search)
    }

    private func scannedWithCamera(_ rawCode: String) {
        let code = rawCode.trimmingCharacters(in: .whitespacesAndNewlines)
        let isSameUnknownCode = lookup.outcome == .notFound(code: code) && lastCode == code
        guard repeats.accepts(code, at: Date()), !isSameUnknownCode else {
            restartCameraSoon()
            return
        }
        look(up: code, restartsCamera: true)
    }

    private func restartCameraSoon() {
        Task {
            try? await Task.sleep(for: .seconds(RepeatedScanFilter.quietPeriod))
            scannerAttempt += 1
        }
    }

    private func look(up code: String, restartsCamera: Bool = false) {
        lastCode = code
        Task {
            let outcome = await lookup.lookUp(code, warehouseID: warehouseStore.selectedID)
            switch outcome {
            case .found(let target):
                if let link = target.link {
                    lookup.clear()
                    router.shellFollow(link)
                }
            case .notFound:
                ScanFeedback.shared.rejected()
            case .failed, .needsWarehouse, .sessionExpired, nil:
                break
            }
            if restartsCamera {
                restartCameraSoon()
            }
        }
    }
}

struct ShellScanBrackets: Shape {
    static let width: CGFloat = 280
    static let height: CGFloat = 200
    static let arm: CGFloat = 44
    static let stroke: CGFloat = 4
    static let radius: CGFloat = 12
    static let verticalBias: CGFloat = -0.2

    static func centreY(in areaHeight: CGFloat) -> CGFloat {
        areaHeight / 2 + (areaHeight - height) / 2 * verticalBias
    }

    func path(in rect: CGRect) -> Path {
        let frame = rect.insetBy(dx: Self.stroke / 2, dy: Self.stroke / 2)
        let outline = Path(roundedRect: frame, cornerRadius: Self.radius).strokedPath(StrokeStyle(lineWidth: Self.stroke))
        let arm = Self.arm
        let corners = [
            CGRect(x: rect.minX, y: rect.minY, width: arm, height: arm),
            CGRect(x: rect.maxX - arm, y: rect.minY, width: arm, height: arm),
            CGRect(x: rect.minX, y: rect.maxY - arm, width: arm, height: arm),
            CGRect(x: rect.maxX - arm, y: rect.maxY - arm, width: arm, height: arm)
        ]
        var path = Path()
        for corner in corners {
            path.addPath(outline.intersection(Path(corner)))
        }
        return path
    }
}

struct ShellScanStatusPill: View {
    let status: ShellScanStatus
    let camera: Palette

    var body: some View {
        HStack(spacing: 10) {
            if case .lookingUp = status {
                ProgressView()
                    .tint(camera.text.color)
                    .frame(width: 18, height: 18)
            } else {
                Circle()
                    .fill(status.isFailed ? camera.danger.color : camera.success.color)
                    .frame(width: 8, height: 8)
                    .accessibilityHidden(true)
            }
            Text(status.text)
                .font(.aiku(14))
                .foregroundStyle(status.isFailed ? camera.dangerInk.color : camera.text.color)
                .lineLimit(2)
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 10)
        .background(status.isFailed ? camera.dangerSoft.color : camera.bg.opacity(0.85).color, in: Capsule())
        .frame(maxWidth: 420)
        .accessibilityElement(children: .combine)
        .accessibilityIdentifier("shell.scan.status")
    }
}

struct ShellScanRoundButton: View {
    let icon: AppIcon
    let label: String
    let isActive: Bool
    let camera: Palette
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            icon.image
                .font(.system(size: 20, weight: .semibold))
                .foregroundStyle(isActive ? camera.onScan.color : camera.text.color)
                .frame(width: 44, height: 44)
                .background(isActive ? camera.scan.color : camera.surface.color, in: Circle())
                .contentShape(Circle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(L10n.text(label))
    }
}
