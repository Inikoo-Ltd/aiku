import SwiftUI

struct ScanFeedbackBanner: View {
    var tone: Tone = .success
    let title: String
    var detail: String?
    var note: String?

    init(tone: Tone = .success, title: String, detail: String? = nil, note: String? = nil) {
        self.tone = tone
        self.title = title
        self.detail = detail
        self.note = note
    }

    var body: some View {
        HStack(spacing: 10) {
            icon.image
                .font(.system(size: 17, weight: .semibold))
                .accessibilityHidden(true)
            (Text(L10n.text(title)).fontWeight(.bold) + Text(detail.map { " \($0)" } ?? ""))
                .font(.aiku(14))
                .frame(maxWidth: .infinity, alignment: .leading)
            if let note {
                Text(L10n.text(note))
                    .font(.aiku(12))
                    .opacity(0.85)
            }
        }
        .foregroundStyle(.white)
        .padding(.horizontal, 14)
        .padding(.vertical, 12)
        .background(fill, in: RoundedRectangle(cornerRadius: 8))
        .accessibilityElement(children: .combine)
    }

    private var icon: AppIcon {
        switch tone {
        case .success, .lime: .check
        case .danger: .close
        case .warn, .orange: .warning
        case .info, .neutral: .info
        }
    }

    private var fill: Color {
        switch tone {
        case .success, .lime: Color(hex: 0x15803D)
        case .danger: Color(hex: 0xB91C1C)
        case .warn, .orange: Color(hex: 0xB45309)
        case .info, .neutral: Color(hex: 0x374151)
        }
    }
}

struct ScanViewfinder: View {
    var width: CGFloat = 300
    var height: CGFloat = 190
    @State private var laserAtBottom = false

    init(width: CGFloat = 300, height: CGFloat = 190) {
        self.width = width
        self.height = height
    }

    var body: some View {
        ZStack {
            ViewfinderCorners()
                .stroke(Color(hex: 0xFDE047), style: StrokeStyle(lineWidth: 4, lineCap: .round, lineJoin: .round))
            Rectangle()
                .fill(Color(hex: 0xFDE047))
                .frame(height: 2)
                .shadow(color: Color(hex: 0xFDE047, opacity: 0.7), radius: 6)
                .padding(.horizontal, 20)
                .offset(y: laserAtBottom ? height / 2 - 24 : 24 - height / 2)
        }
        .frame(width: width, height: height)
        .onAppear {
            withAnimation(.easeInOut(duration: 2.2).repeatForever(autoreverses: true)) {
                laserAtBottom = true
            }
        }
        .accessibilityHidden(true)
    }
}

private struct ViewfinderCorners: Shape {
    func path(in rect: CGRect) -> Path {
        let arm: CGFloat = 36
        let radius: CGFloat = 10
        var path = Path()
        path.move(to: CGPoint(x: rect.minX, y: rect.minY + arm))
        path.addLine(to: CGPoint(x: rect.minX, y: rect.minY + radius))
        path.addQuadCurve(to: CGPoint(x: rect.minX + radius, y: rect.minY), control: CGPoint(x: rect.minX, y: rect.minY))
        path.addLine(to: CGPoint(x: rect.minX + arm, y: rect.minY))
        path.move(to: CGPoint(x: rect.maxX - arm, y: rect.minY))
        path.addLine(to: CGPoint(x: rect.maxX - radius, y: rect.minY))
        path.addQuadCurve(to: CGPoint(x: rect.maxX, y: rect.minY + radius), control: CGPoint(x: rect.maxX, y: rect.minY))
        path.addLine(to: CGPoint(x: rect.maxX, y: rect.minY + arm))
        path.move(to: CGPoint(x: rect.maxX, y: rect.maxY - arm))
        path.addLine(to: CGPoint(x: rect.maxX, y: rect.maxY - radius))
        path.addQuadCurve(to: CGPoint(x: rect.maxX - radius, y: rect.maxY), control: CGPoint(x: rect.maxX, y: rect.maxY))
        path.addLine(to: CGPoint(x: rect.maxX - arm, y: rect.maxY))
        path.move(to: CGPoint(x: rect.minX + arm, y: rect.maxY))
        path.addLine(to: CGPoint(x: rect.minX + radius, y: rect.maxY))
        path.addQuadCurve(to: CGPoint(x: rect.minX, y: rect.maxY - radius), control: CGPoint(x: rect.minX, y: rect.maxY))
        path.addLine(to: CGPoint(x: rect.minX, y: rect.maxY - arm))
        return path
    }
}
