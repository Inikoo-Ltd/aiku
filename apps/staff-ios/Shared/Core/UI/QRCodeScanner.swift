import AVFoundation
import SwiftUI
import Vision
import VisionKit

struct QRCodeScanner: UIViewControllerRepresentable {
    static let warehouseSymbologies: [VNBarcodeSymbology] = [.qr, .code128, .ean13, .ean8, .upce, .code39, .code93, .itf14, .i2of5, .dataMatrix]

    var symbologies: [VNBarcodeSymbology] = [.qr]
    var isTorchOn = false
    let onCode: (String) -> Void

    init(symbologies: [VNBarcodeSymbology] = [.qr], isTorchOn: Bool = false, onCode: @escaping (String) -> Void) {
        self.symbologies = symbologies
        self.isTorchOn = isTorchOn
        self.onCode = onCode
    }

    static var isAvailable: Bool {
        DataScannerViewController.isSupported && DataScannerViewController.isAvailable
    }

    func makeUIViewController(context: Context) -> DataScannerViewController {
        let scanner = DataScannerViewController(
            recognizedDataTypes: [.barcode(symbologies: symbologies)],
            qualityLevel: .balanced,
            recognizesMultipleItems: false,
            isHighFrameRateTrackingEnabled: false,
            isHighlightingEnabled: true
        )
        scanner.delegate = context.coordinator
        try? scanner.startScanning()
        CameraTorch.light(isTorchOn, for: context.coordinator)
        return scanner
    }

    func updateUIViewController(_ controller: DataScannerViewController, context: Context) {
        context.coordinator.onCode = onCode
        CameraTorch.light(isTorchOn, for: context.coordinator)
    }

    static func dismantleUIViewController(_ controller: DataScannerViewController, coordinator: Coordinator) {
        controller.stopScanning()
        CameraTorch.light(false, for: coordinator)
    }

    func makeCoordinator() -> Coordinator {
        Coordinator(onCode: onCode)
    }

    final class Coordinator: NSObject, DataScannerViewControllerDelegate {
        var onCode: (String) -> Void
        private var hasDelivered = false

        init(onCode: @escaping (String) -> Void) {
            self.onCode = onCode
        }

        func dataScanner(_ dataScanner: DataScannerViewController, didAdd addedItems: [RecognizedItem], allItems: [RecognizedItem]) {
            guard !hasDelivered else { return }
            for item in addedItems {
                if case .barcode(let barcode) = item, let value = barcode.payloadStringValue, !value.isEmpty {
                    hasDelivered = true
                    dataScanner.stopScanning()
                    ScanFeedback.shared.accepted()
                    onCode(value)
                    return
                }
            }
        }
    }
}

enum CameraPermission {
    static func request() async -> Bool {
        switch AVCaptureDevice.authorizationStatus(for: .video) {
        case .authorized: true
        case .notDetermined: await AVCaptureDevice.requestAccess(for: .video)
        default: false
        }
    }
}

@MainActor
enum CameraTorch {
    private static var lighters: Set<ObjectIdentifier> = []

    static var isAvailable: Bool {
        AVCaptureDevice.default(for: .video)?.hasTorch == true
    }

    static func light(_ isOn: Bool, for owner: AnyObject) {
        let id = ObjectIdentifier(owner)
        let changed = isOn ? lighters.insert(id).inserted : lighters.remove(id) != nil
        guard changed else { return }
        Task { @MainActor in
            if isOn {
                try? await Task.sleep(for: .milliseconds(300))
            }
            set(!lighters.isEmpty)
        }
    }

    @discardableResult
    static func set(_ isOn: Bool) -> Bool {
        guard let device = AVCaptureDevice.default(for: .video), device.hasTorch, (try? device.lockForConfiguration()) != nil else {
            return false
        }
        device.torchMode = isOn ? .on : .off
        device.unlockForConfiguration()
        return true
    }
}
