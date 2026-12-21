import Foundation
import Observation

struct VerbaCallMark: Codable, Sendable {
    enum Kind: String, Codable, Sendable {
        case pointer = "p"
        case pointerGone = "h"
        case stroke = "d"
        case clear = "c"
        case drawingOff = "o"
    }

    nonisolated static let topic = "marks"
    private static let maxPayloadBytes = 2048
    private static let maxValues = 128

    var t: Kind
    var s: String
    var x: Double?
    var y: Double?
    var k: Int?
    var p: [Double]?
    var e: Int?
    var off: Bool?

    var pointCount: Int {
        t == .stroke ? max(1, (p?.count ?? 0) / 2) : 1
    }

    static func read(_ data: Data) -> VerbaCallMark? {
        guard data.count <= maxPayloadBytes,
              var mark = try? JSONDecoder().decode(VerbaCallMark.self, from: data),
              mark.s.utf16.count <= 128 else { return nil }
        switch mark.t {
        case .pointer:
            guard let x = mark.x, let y = mark.y else { return nil }
            mark.x = clamp(x)
            mark.y = clamp(y)
        case .stroke:
            guard mark.k != nil, let points = mark.p, points.count.isMultiple(of: 2), points.count <= maxValues else { return nil }
            mark.p = points.map(clamp)
        case .pointerGone, .clear, .drawingOff:
            break
        }
        return mark
    }

    private static func clamp(_ value: Double) -> Double {
        min(1, max(0, value))
    }
}

struct VerbaCallStroke {
    var points: [Double] = []
    var lastAt: TimeInterval
    var endedAt: TimeInterval?
    let isLabelled: Bool

    func end(at now: TimeInterval) -> TimeInterval? {
        endedAt ?? (now - lastAt > VerbaCallMarks.staleStrokeSeconds ? lastAt : nil)
    }

    func opacity(at now: TimeInterval) -> Double {
        guard let end = end(at: now) else { return 1 }
        return max(0, min(1, 1 - (now - end - VerbaCallMarks.fadeAfterSeconds) / VerbaCallMarks.fadeSeconds))
    }
}

struct VerbaCallPointer {
    let x: Double
    let y: Double
    let at: TimeInterval

    func opacity(at now: TimeInterval) -> Double {
        max(0, min(1, (VerbaCallMarks.pointerSeconds - (now - at)) / 0.5))
    }
}

struct VerbaCallMarker {
    let name: String
    let colour: UInt32
    var strokes: [Int: VerbaCallStroke] = [:]
    var pointer: VerbaCallPointer?
}

@MainActor
@Observable
final class VerbaCallMarks {
    nonisolated static let fadeAfterSeconds: TimeInterval = 3
    nonisolated static let fadeSeconds: TimeInterval = 1
    nonisolated static let pointerSeconds: TimeInterval = 3
    nonisolated static let staleStrokeSeconds: TimeInterval = 10
    private static let pointsPerSecond = 150.0
    private static let batchValues = 120
    private static let colours: [UInt32] = [0xEF4444, 0xF59E0B, 0x22C55E, 0x06B6D4, 0x3B82F6, 0xA855F7, 0xEC4899, 0x84CC16]

    static var now: TimeInterval { ProcessInfo.processInfo.systemUptime }

    private(set) var markers: [String: VerbaCallMarker] = [:]
    private(set) var screenID: String?
    private var drawingOffBy: Set<String> = []
    private var sharers: Set<String> = []

    var isDrawingOff: Bool {
        screenID.map(drawingOffBy.contains) ?? false
    }

    var hasPencil = false

    @ObservationIgnored var send: ((Data) async -> Void)?
    @ObservationIgnored var me: (identity: String, name: String)?
    @ObservationIgnored private var budgets: [String: (tokens: Double, at: TimeInterval)] = [:]
    @ObservationIgnored private var strokeKey = 0
    @ObservationIgnored private var lastPoint: (x: Double, y: Double)?
    @ObservationIgnored private var batch: [Double] = []
    @ObservationIgnored private var batchTask: Task<Void, Never>?
    @ObservationIgnored private var pruneTask: Task<Void, Never>?
    @ObservationIgnored private var sending: Task<Void, Never>?

    var isDrawing: Bool {
        hasPencil && !isDrawingOff && screenID != nil
    }

    func show(screenOf identity: String?, sharers now: Set<String> = []) {
        drawingOffBy.subtract(sharers.subtracting(now))
        sharers = now
        guard identity != screenID else { return }
        batchTask?.cancel()
        batchTask = nil
        batch = []
        lastPoint = nil
        markers = [:]
        budgets = [:]
        hasPencil = false
        screenID = identity
    }

    func receive(_ mark: VerbaCallMark, identity: String, name: String) {
        if mark.t == .drawingOff {
            guard mark.s == identity else { return }
            if mark.off == true {
                drawingOffBy.insert(identity)
            } else {
                drawingOffBy.remove(identity)
            }
            if isDrawingOff {
                endStroke()
            }
            return
        }
        guard let screenID, mark.s == screenID else { return }
        guard !isDrawingOff || identity == screenID, isWithinBudget(identity, points: mark.pointCount) else { return }
        apply(mark, identity: identity, name: name)
    }

    func addPoint(x: Double, y: Double) {
        guard isDrawing, let screenID else { return }
        if let lastPoint, hypot(x - lastPoint.x, y - lastPoint.y) < 0.002 { return }
        lastPoint = (x, y)
        let point = [rounded(x), rounded(y)]
        applyMine(VerbaCallMark(t: .stroke, s: screenID, k: strokeKey, p: point))
        batch += point
        if batch.count >= Self.batchValues {
            sendBatch(isLast: false)
        }
        guard batchTask == nil else { return }
        batchTask = Task { [weak self] in
            while !Task.isCancelled {
                try? await Task.sleep(for: .milliseconds(50))
                guard !Task.isCancelled else { return }
                self?.sendBatch(isLast: false)
            }
        }
    }

    func endStroke() {
        guard lastPoint != nil, let screenID else { return }
        batchTask?.cancel()
        batchTask = nil
        sendBatch(isLast: true)
        applyMine(VerbaCallMark(t: .stroke, s: screenID, k: strokeKey, p: [], e: 1))
        strokeKey += 1
        lastPoint = nil
    }

    func clearMine() {
        guard let screenID else { return }
        let mark = VerbaCallMark(t: .clear, s: screenID)
        applyMine(mark)
        publish(mark)
    }

    private func sendBatch(isLast: Bool) {
        guard let screenID, isLast || !batch.isEmpty else { return }
        publish(VerbaCallMark(t: .stroke, s: screenID, k: strokeKey, p: batch, e: isLast ? 1 : nil))
        batch = []
    }

    private func publish(_ mark: VerbaCallMark) {
        guard let send, let data = try? JSONEncoder().encode(mark) else { return }
        let previous = sending
        sending = Task {
            await previous?.value
            await send(data)
        }
    }

    private func applyMine(_ mark: VerbaCallMark) {
        guard let me else { return }
        apply(mark, identity: me.identity, name: me.name)
    }

    private func apply(_ mark: VerbaCallMark, identity: String, name: String) {
        let now = Self.now
        guard mark.t != .clear else {
            markers[identity] = nil
            return
        }
        var marker = markers[identity] ?? VerbaCallMarker(name: name, colour: Self.colour(for: identity))
        switch mark.t {
        case .pointer:
            marker.pointer = VerbaCallPointer(x: mark.x ?? 0, y: mark.y ?? 0, at: now)
        case .pointerGone:
            marker.pointer = nil
        case .stroke:
            let key = mark.k ?? 0
            let points = mark.p ?? []
            let hasLiveStroke = marker.strokes.values.contains { $0.endedAt.map { now - $0 < Self.fadeAfterSeconds } ?? true }
            var stroke = marker.strokes[key] ?? VerbaCallStroke(lastAt: now, isLabelled: !hasLiveStroke)
            stroke.points += points
            stroke.lastAt = now
            if mark.e == 1 {
                stroke.endedAt = now
            }
            marker.strokes[key] = stroke
            if points.count >= 2 {
                marker.pointer = VerbaCallPointer(x: points[points.count - 2], y: points[points.count - 1], at: now)
            }
        case .clear, .drawingOff:
            return
        }
        markers[identity] = marker
        startPruning()
    }

    private func startPruning() {
        guard pruneTask == nil else { return }
        pruneTask = Task { [weak self] in
            while let self, !self.markers.isEmpty {
                try? await Task.sleep(for: .milliseconds(250))
                self.prune()
            }
            self?.pruneTask = nil
        }
    }

    private func prune() {
        let now = Self.now
        for (identity, marker) in markers {
            var kept = marker
            kept.strokes = marker.strokes.filter { _, stroke in
                stroke.end(at: now).map { now - $0 <= Self.fadeAfterSeconds + Self.fadeSeconds } ?? true
            }
            if let pointer = marker.pointer, now - pointer.at > Self.pointerSeconds {
                kept.pointer = nil
            }
            let isChanged = kept.strokes.count != marker.strokes.count || (kept.pointer == nil) != (marker.pointer == nil)
            if kept.strokes.isEmpty, kept.pointer == nil {
                markers[identity] = nil
            } else if isChanged {
                markers[identity] = kept
            }
        }
    }

    private func isWithinBudget(_ identity: String, points: Int) -> Bool {
        let now = Self.now
        var budget = budgets[identity] ?? (Self.pointsPerSecond, now)
        budget.tokens = min(Self.pointsPerSecond, budget.tokens + (now - budget.at) * Self.pointsPerSecond)
        budget.at = now
        let isAllowed = budget.tokens >= Double(points)
        if isAllowed {
            budget.tokens -= Double(points)
        }
        budgets[identity] = budget
        return isAllowed
    }

    private func rounded(_ value: Double) -> Double {
        (value * 10000).rounded() / 10000
    }

    private static func colour(for identity: String) -> UInt32 {
        let hash = identity.unicodeScalars.reduce(Int32(0)) { hash, scalar in
            hash &* 31 &+ Int32(String(scalar).utf16.first ?? 0)
        }
        return colours[Int(hash.magnitude) % colours.count]
    }
}
