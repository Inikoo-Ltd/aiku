import CoreImage
import Foundation
import LiveKit
import os

final class VerbaCallBackgroundProcessor: NSObject, VideoProcessor, @unchecked Sendable {
    private static let failuresBeforeGivingUp = 15

    private let renderer = VerbaCallBackgroundRenderer()
    private let effect: OSAllocatedUnfairLock<VerbaCallBackgroundEffect>
    private let onFailure: @Sendable () -> Void
    private var failures = 0

    init(effect: VerbaCallBackgroundEffect, onFailure: @escaping @Sendable () -> Void) {
        self.effect = OSAllocatedUnfairLock(initialState: effect)
        self.onFailure = onFailure
    }

    func show(_ newEffect: VerbaCallBackgroundEffect) {
        effect.withLock { $0 = newEffect }
    }

    func process(frame: VideoFrame) -> VideoFrame? {
        let size = CGSize(width: Int(frame.dimensions.width), height: Int(frame.dimensions.height))
        guard let buffer = frame.toCVPixelBuffer(),
              let output = renderer.render(buffer, size: size, orientation: Self.orientation(of: frame.rotation), effect: effect.withLock { $0 }) else {
            failures += 1
            if failures == Self.failuresBeforeGivingUp {
                failures = 0
                onFailure()
            }
            return nil
        }
        failures = 0
        return VideoFrame(
            dimensions: frame.dimensions,
            rotation: frame.rotation,
            timeStampNs: frame.timeStampNs,
            buffer: CVPixelVideoBuffer(pixelBuffer: output)
        )
    }

    private static func orientation(of rotation: VideoRotation) -> CGImagePropertyOrientation {
        switch rotation {
        case ._90: .right
        case ._180: .down
        case ._270: .left
        default: .up
        }
    }
}
