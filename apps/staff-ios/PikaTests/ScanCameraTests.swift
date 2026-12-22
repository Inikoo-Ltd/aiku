import Foundation
import Testing
@testable import Pika

struct ScanCameraTests {
    @Test func automaticStartsTheCameraUnlessAScannerIsConnected() {
        let alone = ScanCameraChoice(mode: .automatic, hasExternalScanner: false)
        #expect(alone.isOn)
        #expect(alone.scannerReady == nil)
        #expect(alone.startsByItself)

        let withScanner = ScanCameraChoice(mode: .automatic, hasExternalScanner: true)
        #expect(!withScanner.isOn)
        #expect(withScanner.scannerReady == .scannerConnected)
        #expect(!withScanner.startsByItself)
    }

    @Test(arguments: [false, true])
    func bluetoothScannerModeNeverStartsTheCameraByItself(hasExternalScanner: Bool) {
        let choice = ScanCameraChoice(mode: .scannerDevice, hasExternalScanner: hasExternalScanner)

        #expect(!choice.isOn)
        #expect(choice.scannerReady == .scannerChosen)
        #expect(!choice.startsByItself)
    }

    @Test(arguments: [false, true])
    func cameraModeAlwaysStartsTheCamera(hasExternalScanner: Bool) {
        let choice = ScanCameraChoice(mode: .camera, hasExternalScanner: hasExternalScanner)

        #expect(choice.isOn)
        #expect(choice.scannerReady == nil)
        #expect(choice.startsByItself)
    }

    @Test(arguments: [(ScanInputMode.automatic, true), (.scannerDevice, false), (.scannerDevice, true)])
    func usingTheCameraThisTimeTurnsItOnAndHidesTheNotice(mode: ScanInputMode, hasExternalScanner: Bool) {
        var choice = ScanCameraChoice(mode: mode, hasExternalScanner: hasExternalScanner)
        #expect(choice.scannerReady != nil)

        choice.isCameraChosen = true

        #expect(choice.isOn)
        #expect(choice.scannerReady == nil)
        #expect(!choice.startsByItself)
    }

    @Test(arguments: ScanInputMode.allCases, [false, true])
    func aCameraButtonTheUserTappedStartsTheCameraInEveryMode(mode: ScanInputMode, hasExternalScanner: Bool) {
        let choice = ScanCameraChoice(mode: mode, hasExternalScanner: hasExternalScanner, isCameraChosen: true)

        #expect(choice.isOn)
        #expect(choice.scannerReady == nil)
        #expect(choice.asksForCameraAccess(cameraAllowed: nil))
        #expect(choice.runsCamera(cameraAllowed: true, isSupported: true))
        #expect(choice.showsCameraBlocked(cameraAllowed: false))
    }

    @Test func theNoticeSaysWhyTheCameraStaysOff() {
        #expect(ScannerReadyReason.scannerChosen.message == "Profile → Scanning is set to Bluetooth scanner, so the camera stays off.")
        #expect(ScannerReadyReason.scannerConnected.message == "A scanner is connected, so the camera stays off.")
    }

    @Test func cameraAccessIsOnlyAskedForWhileTheCameraIsOn() {
        let on = ScanCameraChoice(mode: .camera, hasExternalScanner: false)
        #expect(on.asksForCameraAccess(cameraAllowed: nil))
        #expect(!on.asksForCameraAccess(cameraAllowed: true))
        #expect(!on.asksForCameraAccess(cameraAllowed: false))

        let off = ScanCameraChoice(mode: .scannerDevice, hasExternalScanner: false)
        #expect(!off.asksForCameraAccess(cameraAllowed: nil))
    }

    @Test func refusedAccessShowsTheBlockedStateOnlyWhileTheCameraIsOn() {
        let on = ScanCameraChoice(mode: .automatic, hasExternalScanner: false)
        #expect(on.showsCameraBlocked(cameraAllowed: false))
        #expect(!on.showsCameraBlocked(cameraAllowed: nil))
        #expect(!on.showsCameraBlocked(cameraAllowed: true))
        #expect(!on.runsCamera(cameraAllowed: false, isSupported: true))

        let off = ScanCameraChoice(mode: .automatic, hasExternalScanner: true)
        #expect(!off.showsCameraBlocked(cameraAllowed: false))
    }

    @Test func theCameraRunsOnlyWhenOnAllowedAndSupported() {
        let on = ScanCameraChoice(mode: .camera, hasExternalScanner: false)
        #expect(on.runsCamera(cameraAllowed: true, isSupported: true))
        #expect(!on.runsCamera(cameraAllowed: nil, isSupported: true))
        #expect(!on.runsCamera(cameraAllowed: true, isSupported: false))
        #expect(on.cannotScanBarcodes(cameraAllowed: true, isSupported: false))
        #expect(!on.cannotScanBarcodes(cameraAllowed: true, isSupported: true))

        let off = ScanCameraChoice(mode: .scannerDevice, hasExternalScanner: false)
        #expect(!off.runsCamera(cameraAllowed: true, isSupported: true))
        #expect(!off.cannotScanBarcodes(cameraAllowed: true, isSupported: false))
    }

    @Test func theTorchIsOfferedOnlyWhileTheCameraRunsOnAPhoneWithATorch() {
        let on = ScanCameraChoice(mode: .camera, hasExternalScanner: false)
        #expect(on.offersTorch(cameraAllowed: true, isSupported: true, hasTorch: true))
        #expect(!on.offersTorch(cameraAllowed: true, isSupported: true, hasTorch: false))
        #expect(!on.offersTorch(cameraAllowed: false, isSupported: true, hasTorch: true))
        #expect(!on.offersTorch(cameraAllowed: true, isSupported: false, hasTorch: true))

        let off = ScanCameraChoice(mode: .automatic, hasExternalScanner: true)
        #expect(!off.offersTorch(cameraAllowed: true, isSupported: true, hasTorch: true))
    }
}
