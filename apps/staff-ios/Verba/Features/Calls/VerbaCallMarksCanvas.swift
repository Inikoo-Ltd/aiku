import LiveKit
import SwiftUI

struct VerbaCallMarksCanvas: View {
    let marks: VerbaCallMarks
    let screen: VideoTrack
    @GestureState private var isTouching = false

    var body: some View {
        GeometryReader { geometry in
            TimelineView(.animation(paused: marks.markers.isEmpty)) { timeline in
                Canvas { context, size in
                    _ = timeline.date
                    draw(in: context, picture: picture(in: size))
                }
            }
            .contentShape(Rectangle())
            .gesture(
                DragGesture(minimumDistance: 0)
                    .updating($isTouching) { _, isTouching, _ in isTouching = true }
                    .onChanged { addPoint($0.location, picture: picture(in: geometry.size)) }
            )
        }
        .allowsHitTesting(marks.isDrawing)
        .onChange(of: isTouching) { _, isTouching in
            if !isTouching {
                marks.endStroke()
            }
        }
        .onDisappear { marks.endStroke() }
        .accessibilityHidden(true)
    }

    private func picture(in box: CGSize) -> CGRect {
        let dimensions = (screen as? Track)?.dimensions
        let width = CGFloat(dimensions.map { $0.width > 0 ? $0.width : 16 } ?? 16)
        let height = CGFloat(dimensions.map { $0.height > 0 ? $0.height : 9 } ?? 9)
        let scale = min(box.width / width, box.height / height)
        let size = CGSize(width: width * scale, height: height * scale)
        return CGRect(origin: CGPoint(x: (box.width - size.width) / 2, y: (box.height - size.height) / 2), size: size)
    }

    private func addPoint(_ location: CGPoint, picture: CGRect) {
        guard picture.width > 0, picture.height > 0 else { return }
        let x = (location.x - picture.minX) / picture.width
        let y = (location.y - picture.minY) / picture.height
        guard (0...1).contains(x), (0...1).contains(y) else { return }
        marks.addPoint(x: x, y: y)
    }

    private func draw(in context: GraphicsContext, picture: CGRect) {
        let now = VerbaCallMarks.now
        for marker in marks.markers.values {
            for stroke in marker.strokes.values {
                draw(stroke, of: marker, in: context, picture: picture, now: now)
            }
            if let pointer = marker.pointer {
                draw(pointer, of: marker, in: context, picture: picture, now: now)
            }
        }
    }

    private func draw(_ stroke: VerbaCallStroke, of marker: VerbaCallMarker, in context: GraphicsContext, picture: CGRect, now: TimeInterval) {
        let opacity = stroke.opacity(at: now)
        guard opacity > 0, stroke.points.count >= 2 else { return }
        let points = stride(from: 0, to: stroke.points.count - 1, by: 2).map {
            place(stroke.points[$0], stroke.points[$0 + 1], in: picture)
        }
        var path = Path()
        path.addLines(points)
        if points.count == 1 {
            path.addLine(to: CGPoint(x: points[0].x + 0.1, y: points[0].y))
        }
        var faded = context
        faded.opacity = opacity
        faded.stroke(path, with: .color(.black.opacity(0.55)), style: StrokeStyle(lineWidth: 6, lineCap: .round, lineJoin: .round))
        faded.stroke(path, with: .color(Color(hex: marker.colour)), style: StrokeStyle(lineWidth: 3.5, lineCap: .round, lineJoin: .round))
        if stroke.isLabelled {
            drawLabel(of: marker, at: CGPoint(x: points[0].x + 8, y: points[0].y - 18), in: faded)
        }
    }

    private func draw(_ pointer: VerbaCallPointer, of marker: VerbaCallMarker, in context: GraphicsContext, picture: CGRect, now: TimeInterval) {
        let centre = place(pointer.x, pointer.y, in: picture)
        let dot = Path(ellipseIn: CGRect(x: centre.x - 6, y: centre.y - 6, width: 12, height: 12))
        var faded = context
        faded.opacity = pointer.opacity(at: now)
        faded.fill(dot, with: .color(Color(hex: marker.colour)))
        faded.stroke(dot, with: .color(.white), lineWidth: 2)
        drawLabel(of: marker, at: CGPoint(x: centre.x + 10, y: centre.y + 4), in: faded)
    }

    private func drawLabel(of marker: VerbaCallMarker, at origin: CGPoint, in context: GraphicsContext) {
        let text = context.resolve(Text(verbatim: marker.name).font(.system(size: 11, weight: .semibold)).foregroundStyle(.white))
        let size = text.measure(in: CGSize(width: 200, height: 16))
        let box = CGRect(x: origin.x, y: max(2, origin.y), width: size.width + 8, height: 16)
        context.fill(Path(roundedRect: box, cornerRadius: 3), with: .color(Color(hex: marker.colour)))
        context.draw(text, at: CGPoint(x: box.midX, y: box.midY))
    }

    private func place(_ x: Double, _ y: Double, in picture: CGRect) -> CGPoint {
        CGPoint(x: picture.minX + x * picture.width, y: picture.minY + y * picture.height)
    }
}
