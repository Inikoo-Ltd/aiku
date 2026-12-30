import Foundation

struct VerbaCallRateLimiter: Sendable {
    private struct Bucket: Sendable {
        var tokens: Double
        var at: TimeInterval
    }

    let perSecond: Double
    let burst: Double
    private var buckets: [String: Bucket] = [:]

    init(perSecond: Double, burst: Double) {
        self.perSecond = perSecond
        self.burst = burst
    }

    mutating func allow(_ identity: String, now: TimeInterval) -> Bool {
        var bucket = buckets[identity] ?? Bucket(tokens: burst, at: now)
        bucket.tokens = min(burst, bucket.tokens + max(0, now - bucket.at) * perSecond)
        bucket.at = now
        guard bucket.tokens >= 1 else {
            buckets[identity] = bucket
            return false
        }
        bucket.tokens -= 1
        buckets[identity] = bucket
        return true
    }
}

enum VerbaCallChat {
    static let authorColours: [UInt32] = [0xEF4444, 0xF59E0B, 0x22C55E, 0x06B6D4, 0x3B82F6, 0xA855F7, 0xEC4899, 0x84CC16]
    static let groupSeconds: TimeInterval = 5 * 60

    static func sendLimiter() -> VerbaCallRateLimiter {
        VerbaCallRateLimiter(perSecond: 1, burst: 5)
    }

    static func receiveLimiter() -> VerbaCallRateLimiter {
        VerbaCallRateLimiter(perSecond: 2, burst: 20)
    }

    static func colourIndex(of identity: String, count: Int) -> Int {
        guard count > 0 else { return 0 }
        let hash = identity.unicodeScalars.reduce(Int32(0)) { hash, scalar in
            hash &* 31 &+ Int32(String(scalar).utf16.first ?? 0)
        }
        return Int(hash.magnitude % UInt32(count))
    }

    static func authorColour(of identity: String) -> UInt32 {
        authorColours[colourIndex(of: identity, count: authorColours.count)]
    }

    static func isGuest(_ identity: String) -> Bool {
        identity.hasPrefix("guest-")
    }

    static func continuesPrevious(_ lines: [VerbaCallChatLine], at index: Int) -> Bool {
        guard index > 0, index < lines.count else { return false }
        let previous = lines[index - 1]
        let line = lines[index]
        return previous.identity == line.identity && line.sentAt.timeIntervalSince(previous.sentAt) < groupSeconds
    }
}
