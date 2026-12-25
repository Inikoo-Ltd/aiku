import SwiftUI

struct ClockingQrPanel: View {
    let location: ClockingLocationState
    let coordinates: String
    let onDetect: () -> Void
    let onOpenCamera: () -> Void

    var body: some View {
        VStack(spacing: 12) {
            VStack(spacing: 12) {
                HStack(spacing: 12) {
                    AppIcon.pin.image
                        .font(.system(size: 18))
                        .foregroundStyle(isFound ? AikuColor.success : AikuColor.text3)
                        .frame(width: 40, height: 40)
                        .background(AikuColor.surface, in: Circle())
                        .accessibilityHidden(true)
                    VStack(alignment: .leading, spacing: 2) {
                        Text(L10n.text(title))
                            .font(.aiku(15, .bold))
                            .foregroundStyle(AikuColor.text)
                        Text(detail)
                            .font(.aiku(12))
                            .foregroundStyle(AikuColor.text3)
                    }
                    .frame(maxWidth: .infinity, alignment: .leading)
                }
                .accessibilityElement(children: .combine)
                AikuButton(
                    isFound ? "Update location" : "Detect my location",
                    kind: .tertiary,
                    size: .regular,
                    isLoading: location == .detecting,
                    action: onDetect
                )
                .accessibilityIdentifier("clocking.detectLocation")
            }
            .padding(14)
            .background(isFound ? AikuColor.successSoft : AikuColor.surface2, in: RoundedRectangle(cornerRadius: 12))
            .overlay(RoundedRectangle(cornerRadius: 12).strokeBorder(isFound ? AikuColor.success : AikuColor.borderStrong))
            if location == .needed {
                Text("Waiting for your location…")
                    .font(.aiku(13))
                    .foregroundStyle(AikuColor.text3)
            }
            Button(action: onOpenCamera) {
                HStack(spacing: 8) {
                    AppIcon.scan.image.font(.system(size: 18))
                    Text("Open camera").font(.aiku(16, .semibold))
                }
            }
            .buttonStyle(AikuButtonStyle(kind: .scan, size: .large))
            .disabled(!location.allowsScanning)
            .accessibilityIdentifier("clocking.openCamera")
            Text("Scan the QR code on the clocking machine. The machine decides where you clocked.")
                .font(.aiku(12))
                .foregroundStyle(AikuColor.text4)
                .multilineTextAlignment(.center)
                .frame(maxWidth: .infinity)
        }
    }

    private var isFound: Bool { location == .found }

    private var title: String {
        switch location {
        case .found: "Location found"
        case .detecting: "Detecting your location…"
        case .needed: "Location needed"
        case .unavailable: "Location unavailable"
        case .notFound: "Couldn’t find your location"
        }
    }

    private var detail: String {
        switch location {
        case .found: "\(coordinates) — view on map"
        case .unavailable: L10n.text("Turn on location to send it with your scan. You can still scan: Aiku decides whether this machine needs it.")
        case .notFound: L10n.text("Try again, near a window if you can. You can still scan: Aiku decides whether this machine needs it.")
        case .needed, .detecting: L10n.text("Detect your location before you scan")
        }
    }
}

struct ClockingCodePanel<Code: View>: View {
    let instruction: String
    @ViewBuilder var code: Code

    var body: some View {
        VStack(spacing: 14) {
            Text(L10n.text(instruction))
                .font(.aiku(14))
                .foregroundStyle(AikuColor.text3)
                .multilineTextAlignment(.center)
            code
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 20)
        .frame(maxWidth: .infinity)
        .background(AikuColor.surface, in: RoundedRectangle(cornerRadius: 16))
        .overlay(RoundedRectangle(cornerRadius: 16).strokeBorder(AikuColor.border))
    }
}

struct ClockingPinCode: View {
    let pin: String

    var body: some View {
        Text(pin)
            .font(.aiku(44, .bold))
            .tracking(13)
            .monospacedDigit()
            .foregroundStyle(AikuColor.text)
            .padding(.leading, 13)
            .accessibilityLabel("PIN \(pin.map(String.init).joined(separator: " "))")
    }
}

@MainActor
enum ClockingCodes {
    static let quietZoneModules = 10

    private static var drawnBarcode: (code: String, modules: [Bool])?
    private static var drawnQrCode: (code: String, image: UIImage)?

    static func barcode(_ code: String) -> [Bool]? {
        if let drawnBarcode, drawnBarcode.code == code { return drawnBarcode.modules }
        let quietZone = [Bool](repeating: false, count: quietZoneModules)
        guard let bars = LinearBarcodeModules.code128(code) else { return nil }
        let modules = quietZone + bars + quietZone
        drawnBarcode = (code, modules)
        return modules
    }

    static func qrCode(_ code: String) -> UIImage? {
        if let drawnQrCode, drawnQrCode.code == code { return drawnQrCode.image }
        let text = BarcodeEncoding.trimmed(code)
        guard !text.isEmpty, let image = TwoFactorQRCode.image(of: Data(text.utf8), correctionLevel: "H") else { return nil }
        drawnQrCode = (code, image)
        return image
    }
}

struct ClockingBarcodeImage: View {
    let code: String
    let modules: [Bool]

    var body: some View {
        VStack(spacing: 14) {
            LinearBarcodeView(modules: modules, barHeight: 76)
                .padding(.vertical, 10)
                .frame(width: 280)
                .background(Color.white, in: RoundedRectangle(cornerRadius: 8))
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(AikuColor.border))
                .accessibilityElement()
                .accessibilityLabel("Your clocking barcode")
            Text(code)
                .font(.aiku(13, .semibold))
                .tracking(2.6)
                .foregroundStyle(AikuColor.text2)
        }
    }
}

struct ClockingQrImage: View {
    let image: UIImage

    var body: some View {
        Image(uiImage: image)
            .interpolation(.none)
            .resizable()
            .scaledToFit()
            .frame(width: 200, height: 200)
            .clipShape(RoundedRectangle(cornerRadius: 8))
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(AikuColor.border))
            .accessibilityElement()
            .accessibilityLabel("Your clocking QR code")
    }
}

struct ClockingNoCodeMessage: View {
    let method: ClockingMethod

    var title: String {
        switch method {
        case .pin, .qrCode: "No PIN yet"
        case .barcode: "No barcode yet"
        case .cameraQr: "No QR code yet"
        }
    }

    var message: String {
        switch method {
        case .pin, .qrCode: "No PIN has been generated for you yet. Please contact HR."
        case .barcode: "No barcode has been generated for you yet. Please contact HR."
        case .cameraQr: "No QR code has been generated for you yet. Please contact HR."
        }
    }

    var body: some View {
        SystemStateBody(
            icon: SystemStateIcon(icon: method == .pin ? .hash : (method == .barcode ? .barcode : .qrCode), foreground: AikuColor.text3, background: AikuColor.surface, size: 72, glyph: 34),
            title: L10n.text(title),
            message: Text(L10n.text(message)),
            spacing: 14
        )
        .padding(.vertical, 16)
    }
}
