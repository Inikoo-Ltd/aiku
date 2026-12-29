import SwiftUI

struct StartupSplashModifier: ViewModifier {
    let destination: StartupDestination
    @State private var splash = StartupSplashState()

    func body(content: Content) -> some View {
        content
            .accessibilityHidden(splash.isVisible)
            .overlay {
                if splash.isVisible {
                    StartupSplashView(showsProgress: splash.showsProgress)
                        .transition(.opacity)
                }
            }
            .onChange(of: destination, initial: true) { _, destination in
                withAnimation(.easeOut(duration: StartupSplashState.crossfade)) { splash.reached(destination) }
            }
            .task {
                try? await Task.sleep(for: StartupSplashState.minimumVisible)
                withAnimation(.easeOut(duration: StartupSplashState.crossfade)) { splash.minimumVisibleTimePassed() }
            }
            .task {
                try? await Task.sleep(for: StartupSplashState.progressDelay)
                splash.progressDelayPassed()
            }
    }
}

struct StartupSplashView: View {
    let showsProgress: Bool

    var body: some View {
        GeometryReader { proxy in
            let logoSide = StartupSplashLayout.logoSide(screen: proxy.size)
            ZStack {
                AuthBackdrop()
                Image("LaunchLogo")
                    .resizable()
                    .scaledToFit()
                    .frame(width: logoSide, height: logoSide)
                    .accessibilityLabel(Text(verbatim: AppBrand.name))
                if showsProgress {
                    ProgressView()
                        .tint(AikuColor.text3)
                        .offset(y: StartupSplashLayout.progressOffset(logoSide: logoSide))
                        .transition(.opacity)
                        .accessibilityLabel("Loading")
                }
            }
            .frame(width: proxy.size.width, height: proxy.size.height)
        }
        .ignoresSafeArea()
        .animation(.easeInOut(duration: 0.3), value: showsProgress)
        .contentShape(Rectangle())
        .onTapGesture {}
        .accessibilityIdentifier("startup.splash")
    }
}

enum StartupSplashLayout {
    static let logoScreenFraction: CGFloat = 0.42
    static let progressSize: CGFloat = 24
    static let progressGap: CGFloat = 32

    static func logoSide(screen: CGSize) -> CGFloat {
        min(screen.width, screen.height) * logoScreenFraction
    }

    static func progressOffset(logoSide: CGFloat) -> CGFloat {
        logoSide / 2 + progressGap + progressSize / 2
    }
}

extension View {
    func startupSplash(destination: StartupDestination) -> some View {
        modifier(StartupSplashModifier(destination: destination))
    }
}
