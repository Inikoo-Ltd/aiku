import CoreImage
import CoreImage.CIFilterBuiltins
import CoreVideo
import Vision

enum VerbaCallBackgroundEffect: @unchecked Sendable {
    case blur
    case picture(CIImage)
}

final class VerbaCallBackgroundRenderer {
    private static let blurShare: CGFloat = 1 / 60
    private static let blurDownscale: CGFloat = 4

    private let context = CIContext(options: [.cacheIntermediates: false])
    private let segmentation = VNSequenceRequestHandler()
    private let request: VNGeneratePersonSegmentationRequest = {
        let request = VNGeneratePersonSegmentationRequest()
        request.qualityLevel = .balanced
        request.outputPixelFormat = kCVPixelFormatType_OneComponent8
        return request
    }()
    private var pool: CVPixelBufferPool?
    private var poolSize = CGSize.zero

    func render(_ buffer: CVPixelBuffer, size: CGSize, orientation: CGImagePropertyOrientation, effect: VerbaCallBackgroundEffect) -> CVPixelBuffer? {
        autoreleasepool {
            guard let mask = personMask(in: buffer, orientation: orientation), let output = outputBuffer(of: size) else { return nil }
            let upright = CIImage(cvPixelBuffer: buffer).oriented(orientation)
            let frame = CGRect(origin: .zero, size: orientation.isSideways ? CGSize(width: size.height, height: size.width) : size)
            let person = Self.fill(upright, in: frame)
            let blend = CIFilter.blendWithMask()
            blend.inputImage = person
            blend.backgroundImage = background(effect, behind: person, in: frame)
            blend.maskImage = Self.fill(Self.stretch(CIImage(cvPixelBuffer: mask), to: upright.extent.size), in: frame)
            guard let blended = blend.outputImage?.cropped(to: frame).oriented(orientation.inverse) else { return nil }
            context.render(blended, to: output, bounds: CGRect(origin: .zero, size: size), colorSpace: CGColorSpace(name: CGColorSpace.sRGB))
            return output
        }
    }

    private func personMask(in buffer: CVPixelBuffer, orientation: CGImagePropertyOrientation) -> CVPixelBuffer? {
        do {
            try segmentation.perform([request], on: buffer, orientation: orientation)
        } catch {
            return nil
        }
        return request.results?.first?.pixelBuffer
    }

    private func background(_ effect: VerbaCallBackgroundEffect, behind person: CIImage, in frame: CGRect) -> CIImage {
        switch effect {
        case .picture(let picture):
            return Self.fill(picture, in: frame)
        case .blur:
            let scale = 1 / Self.blurDownscale
            let radius = min(frame.width, frame.height) * Self.blurShare * scale
            return person
                .clampedToExtent()
                .transformed(by: CGAffineTransform(scaleX: scale, y: scale))
                .applyingGaussianBlur(sigma: radius)
                .transformed(by: CGAffineTransform(scaleX: Self.blurDownscale, y: Self.blurDownscale))
                .cropped(to: frame)
        }
    }

    private func outputBuffer(of size: CGSize) -> CVPixelBuffer? {
        if pool == nil || poolSize != size {
            let attributes: [CFString: Any] = [
                kCVPixelBufferPixelFormatTypeKey: kCVPixelFormatType_32BGRA,
                kCVPixelBufferWidthKey: Int(size.width),
                kCVPixelBufferHeightKey: Int(size.height),
                kCVPixelBufferMetalCompatibilityKey: true,
                kCVPixelBufferIOSurfacePropertiesKey: [String: Any](),
            ]
            var created: CVPixelBufferPool?
            CVPixelBufferPoolCreate(nil, nil, attributes as CFDictionary, &created)
            pool = created
            poolSize = size
        }
        guard let pool else { return nil }
        var output: CVPixelBuffer?
        CVPixelBufferPoolCreatePixelBuffer(nil, pool, &output)
        return output
    }

    private static func fill(_ image: CIImage, in frame: CGRect) -> CIImage {
        let extent = image.extent
        guard extent.width > 0, extent.height > 0 else { return image }
        let scale = max(frame.width / extent.width, frame.height / extent.height)
        return image
            .transformed(by: CGAffineTransform(translationX: -extent.midX, y: -extent.midY)
                .concatenating(CGAffineTransform(scaleX: scale, y: scale))
                .concatenating(CGAffineTransform(translationX: frame.midX, y: frame.midY)))
            .cropped(to: frame)
    }

    private static func stretch(_ image: CIImage, to size: CGSize) -> CIImage {
        image.transformed(by: CGAffineTransform(scaleX: size.width / image.extent.width, y: size.height / image.extent.height))
    }
}

extension CGImagePropertyOrientation {
    var isSideways: Bool {
        self == .right || self == .left
    }

    var inverse: CGImagePropertyOrientation {
        switch self {
        case .right: .left
        case .left: .right
        default: self
        }
    }
}
