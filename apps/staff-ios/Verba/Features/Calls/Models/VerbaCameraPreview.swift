import AVFoundation
import Foundation
import LiveKit
import Observation

enum VerbaCameraPreviewState: Hashable, Sendable {
    case starting
    case notAsked
    case on
    case blocked
    case missing
    case failed

    var message: String? {
        switch self {
        case .starting, .on: nil
        case .notAsked: "Verba uses the camera only while you have it on in a call. Your iPhone will ask you next."
        case .blocked: "Verba is not allowed to use the camera. Allow it in the phone's Settings, or join without camera."
        case .missing: "No camera was found. You can still join without camera."
        case .failed: "Could not start the camera. It may be in use by another app."
        }
    }
}

@MainActor
@Observable
final class VerbaCameraPreview {
    private(set) var state = VerbaCameraPreviewState.starting
    private(set) var track: LocalVideoTrack?
    private(set) var backgroundFailed = false
    private(set) var isFrontCamera = true
    @ObservationIgnored private var processor: VerbaCallBackgroundProcessor?
    @ObservationIgnored private var isStopped = false

    func start(showing background: VerbaCallBackground, isFrontCamera: Bool = true) async {
        state = .starting
        self.isFrontCamera = isFrontCamera
        if AVCaptureDevice.authorizationStatus(for: .video) == .notDetermined {
            state = .notAsked
            return
        }
        guard await Self.mayUseCamera() else {
            state = .blocked
            return
        }
        guard AVCaptureDevice.default(for: .video) != nil else {
            state = .missing
            return
        }
        show(background)
        let started = await LocalVideoTrack.createCameraTrack(options: CameraCaptureOptions(position: isFrontCamera ? .front : .back), processor: processor)
        do {
            try await started.start()
        } catch {
            state = isStopped ? state : .failed
            return
        }
        guard !isStopped else {
            try? await started.stop()
            return
        }
        track = started
        state = .on
    }

    func allowAndStart(showing background: VerbaCallBackground) async {
        state = .starting
        guard await AVCaptureDevice.requestAccess(for: .video) else {
            state = .blocked
            return
        }
        await start(showing: background, isFrontCamera: isFrontCamera)
    }

    func show(_ background: VerbaCallBackground) {
        backgroundFailed = false
        let effect: VerbaCallBackgroundEffect?
        do {
            effect = try background.effect()
        } catch {
            backgroundFailed = true
            return
        }
        if let effect, let processor {
            processor.show(effect)
            return
        }
        processor = effect.map { effect in
            VerbaCallBackgroundProcessor(effect: effect) { [weak self] in
                Task { @MainActor in self?.backgroundFailed = true }
            }
        }
        track?.capturer.processor = processor
    }

    func switchCamera() async {
        guard let capturer = track?.capturer as? CameraCapturer else { return }
        if (try? await capturer.switchCameraPosition()) == true {
            isFrontCamera.toggle()
        }
    }

    func stop() async {
        isStopped = true
        let stopping = track
        track = nil
        try? await stopping?.stop()
    }

    private static func mayUseCamera() async -> Bool {
        switch AVCaptureDevice.authorizationStatus(for: .video) {
        case .authorized: true
        case .notDetermined: await AVCaptureDevice.requestAccess(for: .video)
        default: false
        }
    }
}
