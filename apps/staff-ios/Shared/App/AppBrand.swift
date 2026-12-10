import Foundation

enum AppBrand {
    static let logoImageName = "AppLogo"

    static var name: String {
        Bundle.main.object(forInfoDictionaryKey: "CFBundleDisplayName") as? String ?? "aiku"
    }
}
