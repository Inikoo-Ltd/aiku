import CoreImage
import Foundation
import ImageIO
import Observation
import UniformTypeIdentifiers

enum VerbaCallBackgroundPreset: String, CaseIterable, Sendable {
    case studio, ocean, forest, sunset, night

    var title: String {
        switch self {
        case .studio: "Studio grey"
        case .ocean: "Ocean"
        case .forest: "Forest"
        case .sunset: "Sunset"
        case .night: "Night"
        }
    }

    var stops: [UInt32] {
        switch self {
        case .studio: [0xF3F4F6, 0x9CA3AF, 0x374151]
        case .ocean: [0xCFFAFE, 0x0E7490, 0x164E63]
        case .forest: [0xDCFCE7, 0x15803D, 0x14532D]
        case .sunset: [0xFDE68A, 0xF97316, 0x9D174D]
        case .night: [0x6366F1, 0x312E81, 0x0F172A]
        }
    }

    var picture: CIImage? {
        let width = 1280
        let height = 720
        guard let space = CGColorSpace(name: CGColorSpace.sRGB),
              let context = CGContext(data: nil, width: width, height: height, bitsPerComponent: 8, bytesPerRow: 0, space: space, bitmapInfo: CGImageAlphaInfo.premultipliedLast.rawValue) else { return nil }
        let colours = stops.compactMap { stop in
            CGColor(colorSpace: space, components: [
                CGFloat(stop >> 16 & 0xFF) / 255,
                CGFloat(stop >> 8 & 0xFF) / 255,
                CGFloat(stop & 0xFF) / 255,
                1,
            ])
        }
        guard let gradient = CGGradient(colorsSpace: space, colors: colours as CFArray, locations: nil) else { return nil }
        context.drawLinearGradient(gradient, start: CGPoint(x: 0, y: height), end: CGPoint(x: width, y: 0), options: [])
        return context.makeImage().map { CIImage(cgImage: $0) }
    }
}

enum VerbaCallBackgroundChoice: Equatable, Sendable {
    case none, blur, upload
    case preset(VerbaCallBackgroundPreset)

    private static let key = "verba.call.background"

    static var remembered: VerbaCallBackgroundChoice {
        switch UserDefaults.standard.string(forKey: key) {
        case "blur": .blur
        case "upload": .upload
        case let saved?: VerbaCallBackgroundPreset(rawValue: saved).map(VerbaCallBackgroundChoice.preset) ?? .none
        case nil: .none
        }
    }

    func remember() {
        let saved: String? = switch self {
        case .none: nil
        case .blur: "blur"
        case .upload: "upload"
        case .preset(let preset): preset.rawValue
        }
        UserDefaults.standard.set(saved, forKey: Self.key)
    }
}

struct VerbaCallBackgroundError: Error {}

@MainActor
@Observable
final class VerbaCallBackground {
    private(set) var choice = VerbaCallBackgroundChoice.remembered
    private(set) var uploaded: CGImage?

    nonisolated private static let maxWidth = 1920
    nonisolated private static let maxHeight = 1080
    nonisolated private static let quality = 0.85

    private static var fileURL: URL {
        URL.applicationSupportDirectory.appending(path: "verba-call-background.jpg")
    }

    func loadUploaded() {
        guard uploaded == nil, let source = CGImageSourceCreateWithURL(Self.fileURL as CFURL, nil) else { return }
        uploaded = CGImageSourceCreateImageAtIndex(source, 0, nil)
    }

    func choose(_ choice: VerbaCallBackgroundChoice) {
        self.choice = choice
        choice.remember()
    }

    func effect() throws -> VerbaCallBackgroundEffect? {
        switch choice {
        case .none:
            return nil
        case .blur:
            return .blur
        case .preset(let preset):
            guard let picture = preset.picture else { throw VerbaCallBackgroundError() }
            return .picture(picture)
        case .upload:
            loadUploaded()
            guard let uploaded else { throw VerbaCallBackgroundError() }
            return .picture(CIImage(cgImage: uploaded))
        }
    }

    func keepUploaded(_ data: Data) async throws {
        let file = Self.fileURL
        uploaded = try await Task.detached {
            let picture = try Self.shrunk(data)
            try Self.save(picture, to: file)
            return picture
        }.value
    }

    func forgetUploaded() {
        try? FileManager.default.removeItem(at: Self.fileURL)
        uploaded = nil
    }

    nonisolated private static func shrunk(_ data: Data) throws -> CGImage {
        guard let source = CGImageSourceCreateWithData(data as CFData, nil),
              let properties = CGImageSourceCopyPropertiesAtIndex(source, 0, nil) as? [CFString: Any],
              let width = properties[kCGImagePropertyPixelWidth] as? Double,
              let height = properties[kCGImagePropertyPixelHeight] as? Double else { throw VerbaCallBackgroundError() }
        let orientation = (properties[kCGImagePropertyOrientation] as? UInt32).flatMap(CGImagePropertyOrientation.init(rawValue:)) ?? .up
        let isSideways = orientation.rawValue > CGImagePropertyOrientation.downMirrored.rawValue
        let shownWidth = isSideways ? height : width
        let shownHeight = isSideways ? width : height
        let scale = min(1, Double(maxWidth) / shownWidth, Double(maxHeight) / shownHeight)
        let options: [CFString: Any] = [
            kCGImageSourceCreateThumbnailFromImageAlways: true,
            kCGImageSourceCreateThumbnailWithTransform: true,
            kCGImageSourceShouldCacheImmediately: true,
            kCGImageSourceThumbnailMaxPixelSize: (max(width, height) * scale).rounded(),
        ]
        guard let picture = CGImageSourceCreateThumbnailAtIndex(source, 0, options as CFDictionary) else { throw VerbaCallBackgroundError() }
        return picture
    }

    nonisolated private static func save(_ picture: CGImage, to file: URL) throws {
        let encoded = NSMutableData()
        guard let destination = CGImageDestinationCreateWithData(encoded, UTType.jpeg.identifier as CFString, 1, nil) else { throw VerbaCallBackgroundError() }
        CGImageDestinationAddImage(destination, picture, [kCGImageDestinationLossyCompressionQuality: quality] as CFDictionary)
        guard CGImageDestinationFinalize(destination) else { throw VerbaCallBackgroundError() }
        try FileManager.default.createDirectory(at: file.deletingLastPathComponent(), withIntermediateDirectories: true)
        try (encoded as Data).write(to: file, options: [.atomic, .completeFileProtectionUntilFirstUserAuthentication])
        var saved = file
        var values = URLResourceValues()
        values.isExcludedFromBackup = true
        try saved.setResourceValues(values)
    }
}
