import Foundation

enum ScannerReadyReason: Hashable, Sendable {
    case scannerChosen
    case scannerConnected

    init?(mode: ScanInputMode, hasExternalScanner: Bool) {
        switch mode {
        case .automatic:
            guard hasExternalScanner else { return nil }
            self = .scannerConnected
        case .scannerDevice:
            self = .scannerChosen
        case .camera:
            return nil
        }
    }

    var message: String {
        switch self {
        case .scannerChosen: "Profile → Scanning is set to Bluetooth scanner, so the camera stays off."
        case .scannerConnected: "A scanner is connected, so the camera stays off."
        }
    }
}

struct ScanCameraChoice: Hashable, Sendable {
    var mode: ScanInputMode
    var hasExternalScanner: Bool
    var isCameraChosen = false

    var scannerReady: ScannerReadyReason? {
        isCameraChosen ? nil : ScannerReadyReason(mode: mode, hasExternalScanner: hasExternalScanner)
    }

    var isOn: Bool { scannerReady == nil }

    var startsByItself: Bool { ScannerReadyReason(mode: mode, hasExternalScanner: hasExternalScanner) == nil }

    func asksForCameraAccess(cameraAllowed: Bool?) -> Bool {
        isOn && cameraAllowed == nil
    }

    func showsCameraBlocked(cameraAllowed: Bool?) -> Bool {
        isOn && cameraAllowed == false
    }

    func runsCamera(cameraAllowed: Bool?, isSupported: Bool) -> Bool {
        isOn && cameraAllowed == true && isSupported
    }

    func cannotScanBarcodes(cameraAllowed: Bool?, isSupported: Bool) -> Bool {
        isOn && cameraAllowed == true && !isSupported
    }

    func offersTorch(cameraAllowed: Bool?, isSupported: Bool, hasTorch: Bool) -> Bool {
        runsCamera(cameraAllowed: cameraAllowed, isSupported: isSupported) && hasTorch
    }
}
