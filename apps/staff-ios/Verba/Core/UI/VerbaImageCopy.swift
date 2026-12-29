import UIKit

enum VerbaImageCopy {
    @MainActor
    static func copy(_ url: String) async -> Bool {
        guard let data = await VerbaImageLoader.data(for: url), let image = UIImage(data: data) else { return false }
        UIPasteboard.general.image = image
        return true
    }
}
