import SwiftUI
import UIKit

@MainActor
enum VerbaCustomEmojiImages {
    static let textSize: CGFloat = 20
    private static var pictures: [String: UIImage] = [:]
    private static var glyphs: [String: UIImage] = [:]

    static func picture(_ name: String) -> UIImage? {
        if let found = pictures[name] { return found }
        guard VerbaCustomEmoji.names.contains(name), let data = NSDataAsset(name: VerbaCustomEmoji.assetName(of: name))?.data, let image = UIImage(data: data) else { return nil }
        pictures[name] = image
        return image
    }

    static func glyph(_ name: String) -> UIImage? {
        if let found = glyphs[name] { return found }
        guard let image = picture(name) else { return nil }
        let glyph = fitted(image, side: textSize)
        glyphs[name] = glyph
        return glyph
    }

    private static func fitted(_ image: UIImage, side: CGFloat) -> UIImage {
        let scale = min(side / max(image.size.width, 1), side / max(image.size.height, 1))
        let drawn = CGSize(width: image.size.width * scale, height: image.size.height * scale)
        return UIGraphicsImageRenderer(size: CGSize(width: side, height: side)).image { _ in
            image.draw(in: CGRect(x: (side - drawn.width) / 2, y: (side - drawn.height) / 2, width: drawn.width, height: drawn.height))
        }
    }
}

struct VerbaEmojiGlyph: View {
    let emoji: String
    var side: CGFloat = 16
    var fontSize: CGFloat = 13

    var body: some View {
        if let name = VerbaCustomEmoji.pictureName(of: emoji), let picture = VerbaCustomEmojiImages.picture(name) {
            Image(uiImage: picture)
                .resizable()
                .scaledToFit()
                .frame(width: side, height: side)
                .accessibilityLabel(Text(verbatim: emoji))
        } else {
            Text(verbatim: emoji).font(.system(size: fontSize))
        }
    }
}
