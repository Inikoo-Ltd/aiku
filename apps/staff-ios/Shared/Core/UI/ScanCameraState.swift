import SwiftUI
import UIKit

@MainActor
struct ScanCameraState: DynamicProperty {
    @AppStorage(ScanSettingsKey.inputMode) private var inputMode = ScanInputMode.automatic
    @State private var isCameraChosen = false
    @State private var cameraAllowedAnswer: Bool? = nil
    @State private var isTorchWanted = false

    init() {}

    init(isCameraChosen: Bool) {
        _isCameraChosen = State(initialValue: isCameraChosen)
    }

    var choice: ScanCameraChoice {
        ScanCameraChoice(mode: inputMode, hasExternalScanner: ExternalScannerMonitor.shared.isConnected, isCameraChosen: isCameraChosen)
    }

    var scannerReady: ScannerReadyReason? { choice.scannerReady }
    var isOn: Bool { choice.isOn }
    var runsCamera: Bool { choice.runsCamera(cameraAllowed: cameraAllowedAnswer, isSupported: QRCodeScanner.isAvailable) }
    var showsCameraBlocked: Bool { choice.showsCameraBlocked(cameraAllowed: cameraAllowedAnswer) }
    var cannotScanBarcodes: Bool { choice.cannotScanBarcodes(cameraAllowed: cameraAllowedAnswer, isSupported: QRCodeScanner.isAvailable) }
    var offersTorch: Bool {
        choice.offersTorch(cameraAllowed: cameraAllowedAnswer, isSupported: QRCodeScanner.isAvailable, hasTorch: CameraTorch.isAvailable)
    }
    var isTorchOn: Bool { isTorchWanted && offersTorch }

    func useCamera() {
        isCameraChosen = true
    }

    func toggleTorch() {
        isTorchWanted = !isTorchOn
    }

    func askForCameraAccess() async {
        guard choice.asksForCameraAccess(cameraAllowed: cameraAllowedAnswer) else { return }
        cameraAllowedAnswer = await CameraPermission.request()
    }
}

struct ScannerReadyNotice: View {
    let reason: ScannerReadyReason
    let onUseCamera: () -> Void

    var body: some View {
        VStack(spacing: 12) {
            AppIcon.scannerDevice.image
                .font(.system(size: 40))
                .foregroundStyle(.white)
                .accessibilityHidden(true)
            Text("Ready — scan with your scanner")
                .font(.aiku(17, .bold))
                .foregroundStyle(.white)
                .multilineTextAlignment(.center)
            Text(L10n.text(reason.message))
                .font(.aiku(14))
                .foregroundStyle(Color(hex: 0xD1D5DB))
                .multilineTextAlignment(.center)
            Button(action: onUseCamera) {
                HStack(spacing: 8) {
                    AppIcon.camera.image
                    Text("Use the camera this time")
                }
                .font(.aiku(15, .semibold))
                .foregroundStyle(.white)
                .padding(.horizontal, 18)
                .frame(minHeight: 44)
                .overlay(Capsule().strokeBorder(Color.white.opacity(0.6)))
                .contentShape(Capsule())
            }
            .buttonStyle(.plain)
            .accessibilityIdentifier("scan.useCamera")
        }
        .padding(.horizontal, 24)
        .accessibilityElement(children: .contain)
        .accessibilityIdentifier("scan.scannerReady")
    }
}

struct CameraBlockedNotice: View {
    @Environment(\.openURL) private var openURL

    var body: some View {
        VStack(spacing: 10) {
            Text("Camera access is off")
                .font(.aiku(16, .bold))
                .foregroundStyle(AikuColor.text)
            Text("Turn the camera on in your phone settings. A scanner device works without it.")
                .font(.aiku(13))
                .foregroundStyle(AikuColor.text2)
            ErrorHelp(code: .cameraBlocked, alignment: .center)
            Button {
                if let url = URL(string: UIApplication.openSettingsURLString) {
                    openURL(url)
                }
            } label: {
                Text("Open settings")
                    .font(.aiku(14, .semibold))
                    .foregroundStyle(AikuColor.link)
                    .padding(.horizontal, 12)
                    .frame(minHeight: 44)
                    .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityIdentifier("scan.cameraBlocked.settings")
        }
        .multilineTextAlignment(.center)
        .padding(16)
        .frame(maxWidth: 420)
        .background(AikuColor.surface, in: RoundedRectangle(cornerRadius: 8))
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(AikuColor.border))
        .padding(.horizontal, 24)
        .accessibilityElement(children: .contain)
        .accessibilityIdentifier("scan.cameraBlocked")
    }
}

struct ScanTorchButton: View {
    let isOn: Bool
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            (isOn ? AppIcon.torchOn : AppIcon.torchOff).image
                .font(.system(size: 18, weight: .semibold))
                .foregroundStyle(isOn ? AikuColor.onScan : .white)
                .frame(width: 44, height: 44)
                .background(isOn ? AikuColor.scan : Color(hex: 0x111827, opacity: 0.6), in: Circle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(L10n.text(isOn ? "Turn torch off" : "Turn torch on"))
        .accessibilityIdentifier("scan.torch")
    }
}

struct ScanModeSwitch: View {
    let isCameraOn: Bool
    let onCamera: () -> Void
    let onScanner: () -> Void

    var body: some View {
        HStack(spacing: 4) {
            pill(.camera, title: "Camera", isActive: isCameraOn, action: onCamera)
            pill(.scannerDevice, title: "Bluetooth scanner", isActive: !isCameraOn, action: onScanner)
        }
        .font(.aiku(13, .semibold))
        .padding(4)
        .background(Color(hex: 0x111827, opacity: 0.6), in: Capsule())
    }

    private func pill(_ icon: AppIcon, title: String, isActive: Bool, action: @escaping () -> Void) -> some View {
        Button {
            if !isActive {
                action()
            }
        } label: {
            HStack(spacing: 6) {
                icon.image.font(.system(size: 14))
                Text(L10n.text(title))
            }
            .foregroundStyle(isActive ? AikuColor.onScan : .white)
            .padding(.horizontal, 12)
            .frame(height: 34)
            .background(isActive ? AikuColor.scan : Color.clear, in: Capsule())
            .contentShape(Capsule())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(isActive ? .isSelected : [])
    }
}
