import SwiftUI
import UIKit

@MainActor
enum VerbaStatusBar {
    static func show(onDarkHeader isDark: Bool) {
        guard let window = UIApplication.shared.connectedScenes
            .compactMap({ $0 as? UIWindowScene })
            .flatMap(\.windows)
            .first(where: \.isKeyWindow) else { return }
        host(in: window)?.isOnDarkHeader = isDark
    }

    private static func host(in window: UIWindow) -> VerbaStatusBarHost? {
        if let host = window.rootViewController as? VerbaStatusBarHost {
            return host
        }
        guard let content = window.rootViewController, content.presentedViewController == nil else { return nil }
        let host = VerbaStatusBarHost()
        window.rootViewController = host
        host.addChild(content)
        content.view.frame = host.view.bounds
        content.view.autoresizingMask = [.flexibleWidth, .flexibleHeight]
        host.view.addSubview(content.view)
        content.didMove(toParent: host)
        return host
    }
}

final class VerbaStatusBarHost: UIViewController {
    var isOnDarkHeader = false {
        didSet {
            guard isOnDarkHeader != oldValue else { return }
            setNeedsStatusBarAppearanceUpdate()
        }
    }

    override var preferredStatusBarStyle: UIStatusBarStyle {
        isOnDarkHeader ? .lightContent : .default
    }

    override var childForStatusBarStyle: UIViewController? { nil }
}

extension View {
    func verbaStatusBar(onDarkHeader isDark: Bool) -> some View {
        modifier(VerbaStatusBarModifier(isOnDarkHeader: isDark))
    }
}

private struct VerbaStatusBarModifier: ViewModifier {
    let isOnDarkHeader: Bool

    func body(content: Content) -> some View {
        let isDark = isOnDarkHeader && VerbaColor.isSidebarDark
        content
            .onAppear { VerbaStatusBar.show(onDarkHeader: isDark) }
            .onChange(of: isDark) { _, newValue in VerbaStatusBar.show(onDarkHeader: newValue) }
    }
}
