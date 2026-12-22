import SwiftUI

struct ScanTabView: View {
    @Environment(AppRouter.self) private var router
    @Environment(Session.self) private var session
    @Environment(ToastCenter.self) private var toasts
    @AppStorage(ScanSettingsKey.inputMode) private var inputMode = ScanInputMode.automatic
    @State private var lookup = ShellScanLookup.live(.shared)
    @State private var warehouseStore = WarehouseStore.shared
    @State private var isCameraOpen = false
    @State private var opensCameraChosen = false
    @State private var hasStartedCameraByItself = false
    @State private var externalScanner = ExternalScannerMonitor.shared
    @State private var isChoosingWarehouse = false
    @State private var lastCode: String?
    @State private var typedCode = ""
    @FocusState private var isTypingCode: Bool

    var body: some View {
        AppScreen(title: lookup.outcome == nil ? "Scan" : "Result", kicker: L10n.format("Scan · %@", session.warehouseLabel), back: .none, spacing: 16) {
            if session.canScan {
                content
            } else {
                EmptyState(icon: .scan, title: "Scanning is not available", message: "Scanning is for accounts with warehouse or fulfilment access.")
            }
        }
        .fullScreenCover(isPresented: $isCameraOpen) {
            camera
                .hardwareScanner(onCode: scannedWithCamera)
        }
        .hardwareScanner(isEnabled: session.canScan && !isCameraOpen) { code in
            look(up: code)
        }
        .shellWarehouseSheet(isPresented: $isChoosingWarehouse)
        .onAppear(perform: startCameraByItself)
    }

    private var scanChoice: ScanCameraChoice {
        ScanCameraChoice(mode: inputMode, hasExternalScanner: externalScanner.isConnected)
    }

    @ViewBuilder
    private var content: some View {
        if warehouseStore.selectedID == nil, lookup.outcome != .needsWarehouse {
            ShellScanNeedsWarehouse { isChoosingWarehouse = true }
        }
        ShellScanOutcomeContent(lookup: lookup) {
            isTypingCode = true
        } onRetry: {
            if let lastCode {
                look(up: lastCode)
            }
        } onChooseWarehouse: {
            isChoosingWarehouse = true
        }
        listeningCard
        typeCodeField
        ShellScanCapabilities()
    }

    private var listeningCard: some View {
        VStack(alignment: .leading, spacing: 10) {
            HStack(spacing: 8) {
                (scanChoice.scannerReady == nil ? AppIcon.scan : AppIcon.scannerDevice).image
                    .font(.system(size: 18, weight: .semibold))
                    .accessibilityHidden(true)
                Text(L10n.text(listeningTitle))
                    .font(.aiku(14, .bold))
            }
            Text(L10n.text(scanChoice.scannerReady?.message ?? "SKO, location, delivery note or stock delivery. Opens the right screen."))
                .font(.aiku(13))
            AikuButton(scanChoice.scannerReady == nil ? "Scan with camera" : "Use the camera this time", icon: .camera, kind: .primary, size: .regular) {
                openCamera(chosen: true)
            }
            .accessibilityIdentifier("shell.scan.camera")
        }
        .foregroundStyle(AikuColor.onScan)
        .padding(14)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(AikuColor.scan, in: RoundedRectangle(cornerRadius: 12))
    }

    private var listeningTitle: String {
        if scanChoice.scannerReady != nil {
            return "Ready — scan with your scanner"
        }
        return switch inputMode {
        case .automatic: "Listening · camera or Bluetooth scanner"
        case .scannerDevice: "Listening · Bluetooth scanner"
        case .camera: "Camera scanning"
        }
    }

    private var typeCodeField: some View {
        VStack(alignment: .leading, spacing: 8) {
            FieldLabel("Type code")
            FieldBox(isFocused: isTypingCode, height: 48) {
                AppIcon.keyboard.image
                    .font(.system(size: 16))
                    .foregroundStyle(AikuColor.text4)
                    .padding(.leading, 14)
                    .accessibilityHidden(true)
                TextField("SKO, location, delivery note or stock delivery", text: $typedCode)
                    .font(.aiku(15))
                    .foregroundStyle(AikuColor.text)
                    .textInputAutocapitalization(.characters)
                    .autocorrectionDisabled()
                    .submitLabel(.go)
                    .focused($isTypingCode)
                    .onSubmit(submitTypedCode)
                    .padding(.horizontal, 10)
                    .accessibilityLabel("Type code")
                    .accessibilityIdentifier("shell.scan.codeField")
                Button("Go", action: submitTypedCode)
                    .font(.aiku(14, .semibold))
                    .foregroundStyle(AikuColor.link)
                    .frame(minWidth: 56, minHeight: 44)
                    .disabled(typedCode.trimmingCharacters(in: .whitespaces).isEmpty)
            }
        }
    }

    private var camera: some View {
        ShellScanCameraView(
            kicker: session.warehouseLabel,
            lookup: lookup,
            isCameraChosen: opensCameraChosen,
            onCode: scannedWithCamera,
            onClose: { isCameraOpen = false },
            onUseScanner: {
                inputMode = .scannerDevice
                isCameraOpen = false
                toasts.show("Bluetooth scanner selected", tone: .info)
            },
            onTypeCode: {
                isCameraOpen = false
                isTypingCode = true
            }
        )
    }

    private func startCameraByItself() {
        guard !hasStartedCameraByItself else { return }
        hasStartedCameraByItself = true
        guard scanChoice.startsByItself, lookup.outcome == nil, session.canScan else { return }
        openCamera(chosen: false)
    }

    private func openCamera(chosen: Bool) {
        lookup.clear()
        opensCameraChosen = chosen
        isCameraOpen = true
    }

    private func scannedWithCamera(_ rawCode: String) {
        let code = rawCode.trimmingCharacters(in: .whitespacesAndNewlines)
        if lookup.outcome == .notFound(code: code), lastCode == code {
            return
        }
        look(up: code, closingCamera: true)
    }

    private func submitTypedCode() {
        let code = typedCode.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !code.isEmpty else { return }
        isTypingCode = false
        typedCode = ""
        look(up: code)
    }

    private func look(up code: String, closingCamera: Bool = false) {
        lastCode = code
        Task {
            let outcome = await lookup.lookUp(code, warehouseID: warehouseStore.selectedID)
            switch outcome {
            case .found:
                if closingCamera {
                    isCameraOpen = false
                }
            case .notFound:
                ScanFeedback.shared.rejected()
            case .failed, .needsWarehouse, .sessionExpired, nil:
                break
            }
        }
    }
}
