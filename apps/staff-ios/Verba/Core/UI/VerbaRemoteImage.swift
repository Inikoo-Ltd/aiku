import SwiftUI
import UIKit

@MainActor
final class VerbaImageLoader {
    static let shared = VerbaImageLoader()

    private let cache = NSCache<NSString, UIImage>()
    private var running: [String: Task<UIImage?, Never>] = [:]

    func cached(_ url: String) -> UIImage? {
        cache.object(forKey: url as NSString)
    }

    func forgetAll() {
        cache.removeAllObjects()
        running = [:]
    }

    func image(for url: String) async -> UIImage? {
        if let image = cached(url) { return image }
        if let task = running[url] { return await task.value }
        let task = Task<UIImage?, Never> {
            guard let data = await Self.data(for: url) else { return nil }
            return UIImage(data: data)
        }
        running[url] = task
        let image = await task.value
        running[url] = nil
        if let image {
            cache.setObject(image, forKey: url as NSString)
        }
        return image
    }

    nonisolated static func data(for url: String) async -> Data? {
        if let endpoint = VerbaAPI.mobileEndpoint(for: url) {
            return try? await APIClient.shared.send(endpoint)
        }
        guard let remote = URL(string: url) else { return nil }
        return try? await URLSession.shared.data(from: remote).0
    }
}

struct VerbaRemoteImage: View {
    let url: String
    var contentMode: ContentMode = .fill
    var fallbackURL: String?
    @State private var image: UIImage?
    @State private var isLoading = true

    var body: some View {
        ZStack {
            if let image {
                Image(uiImage: image)
                    .resizable()
                    .aspectRatio(contentMode: contentMode)
            } else {
                VerbaColor.accentSoft
                if isLoading {
                    ProgressView()
                } else {
                    Image(systemName: "photo")
                        .font(.system(size: 22))
                        .foregroundStyle(VerbaColor.muted)
                }
            }
        }
        .clipped()
        .task(id: url) {
            image = VerbaImageLoader.shared.cached(url)
            guard image == nil else { return }
            isLoading = true
            image = await VerbaImageLoader.shared.image(for: url)
            if image == nil, let fallbackURL, fallbackURL != url {
                image = await VerbaImageLoader.shared.image(for: fallbackURL)
            }
            isLoading = false
        }
    }
}
