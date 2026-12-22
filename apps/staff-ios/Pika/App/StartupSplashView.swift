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
                withAnimation(.easeOut(duration: 0.25)) { splash.reached(destination) }
            }
            .task {
                try? await Task.sleep(for: StartupSplashState.minimumVisible)
                withAnimation(.easeOut(duration: 0.25)) { splash.minimumVisibleTimePassed() }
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
        ZStack {
            Color("LaunchBackground")
                .ignoresSafeArea()
            Image("LaunchLogo")
                .accessibilityLabel(Text(verbatim: AppBrand.name))
            if showsProgress {
                ProgressView()
                    .tint(AikuColor.text3)
                    .offset(y: 72 + 32 + 12)
                    .transition(.opacity)
                    .accessibilityLabel("Loading")
            }
        }
        .animation(.easeInOut(duration: 0.3), value: showsProgress)
        .contentShape(Rectangle())
        .onTapGesture {}
        .accessibilityIdentifier("startup.splash")
    }
}

extension View {
    func startupSplash(destination: StartupDestination) -> some View {
        modifier(StartupSplashModifier(destination: destination))
    }
}
