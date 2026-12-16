import SwiftUI

struct VerbaWallpaper: View {
    var pattern: VerbaWallpaperPattern
    var colourHex: UInt32
    @Environment(\.colorScheme) private var colorScheme

    var body: some View {
        let base = colorScheme == .dark ? VerbaColor.surface : Color(hex: colourHex)
        let ink = colorScheme == .dark ? Color.white : Color(hex: 0x3D3C44)
        base.overlay {
            Canvas { context, size in
                switch pattern {
                case .plain:
                    break
                case .dots:
                    let step: CGFloat = 18
                    for x in stride(from: step / 2, to: size.width, by: step) {
                        for y in stride(from: step / 2, to: size.height, by: step) {
                            context.fill(Path(ellipseIn: CGRect(x: x - 1.2, y: y - 1.2, width: 2.4, height: 2.4)), with: .color(ink.opacity(0.1)))
                        }
                    }
                case .waves:
                    for y in stride(from: CGFloat(14), to: size.height, by: 26) {
                        var path = Path()
                        path.move(to: CGPoint(x: 0, y: y))
                        for x in stride(from: CGFloat(0), through: size.width, by: 4) {
                            path.addLine(to: CGPoint(x: x, y: y + sin(x / 18) * 4))
                        }
                        context.stroke(path, with: .color(ink.opacity(0.07)), lineWidth: 1.2)
                    }
                case .watercolour:
                    let blots: [(CGFloat, CGFloat, CGFloat, UInt32)] = [(0.15, 0.2, 0.55, 0xB9A7FF), (0.85, 0.35, 0.5, 0x9FD8C4), (0.4, 0.75, 0.6, 0xF6C7A8), (0.9, 0.9, 0.45, 0xA8C8F6)]
                    var blurred = context
                    blurred.addFilter(.blur(radius: 40))
                    for blot in blots {
                        let radius = blot.2 * size.width / 2
                        let rect = CGRect(x: blot.0 * size.width - radius, y: blot.1 * size.height - radius, width: radius * 2, height: radius * 2)
                        blurred.fill(Path(ellipseIn: rect), with: .color(Color(hex: blot.3).opacity(colorScheme == .dark ? 0.12 : 0.28)))
                    }
                case .snow:
                    var seed: UInt64 = 7
                    func next() -> CGFloat {
                        seed = seed &* 6364136223846793005 &+ 1442695040888963407
                        return CGFloat(seed >> 33) / CGFloat(UInt32.max >> 1)
                    }
                    let count = Int(size.width * size.height / 900)
                    for _ in 0..<count {
                        let diameter = 1.5 + next() * 3
                        let rect = CGRect(x: next() * size.width, y: next() * size.height, width: diameter, height: diameter)
                        context.fill(Path(ellipseIn: rect), with: .color(ink.opacity(0.09)))
                    }
                }
            }
        }
        .accessibilityHidden(true)
    }
}

struct VerbaBubbleStyle: ViewModifier {
    let isMine: Bool
    @Environment(\.colorScheme) private var colorScheme
    private let settings = VerbaSettings.shared

    func body(content: Content) -> some View {
        content
            .padding(.horizontal, 10)
            .padding(.vertical, 7)
            .background(fill, in: RoundedRectangle(cornerRadius: 12))
            .environment(\.colorScheme, isDarkBubble ? .dark : colorScheme)
    }

    private var isDarkBubble: Bool { isMine && settings.bubbleHex.map(VerbaSettings.isDark) == true }

    private var fill: Color {
        if isMine, let hex = settings.bubbleHex, colorScheme == .light || VerbaSettings.isDark(hex) {
            return Color(hex: hex)
        }
        return isMine ? VerbaColor.accentSoft : VerbaColor.surfaceSoft
    }
}
