import Foundation

struct VerbaCallPing: Hashable, Sendable {
    let at: Date
    let ms: Int
}

struct VerbaCallMicReading: Hashable, Sendable {
    var roundTrip: Double?
    var packetsSent: UInt64
    var packetsLost: Int64
    var jitter: Double?
}

struct VerbaCallConnection: Hashable, Sendable {
    static let history = 150
    static let chartLength = 60
    static let every: Duration = .seconds(2)

    let server: String
    private(set) var pings: [VerbaCallPing] = []
    private(set) var lastPing: Int?
    private(set) var averagePing: Int?
    private(set) var packetLoss: Double?
    private(set) var jitter: Int?
    private var lastSent: UInt64 = 0
    private var lastLost: Int64 = 0

    init(url: String) {
        server = URL(string: url)?.host() ?? url
    }

    var pingNow: Int? { lastPing ?? averagePing }

    var chartPings: [VerbaCallPing] { Array(pings.suffix(Self.chartLength)) }

    var chartTop: Int { max(100, chartPings.map(\.ms).max() ?? 0) }

    mutating func record(_ reading: VerbaCallMicReading, at date: Date = Date()) {
        if let roundTrip = reading.roundTrip {
            let ms = Int((roundTrip * 1000).rounded())
            pings = Array((pings + [VerbaCallPing(at: date, ms: ms)]).suffix(Self.history))
            lastPing = ms
            averagePing = Int((Double(pings.reduce(0) { $0 + $1.ms }) / Double(pings.count)).rounded())
        }
        let sentNow = Int64(reading.packetsSent) - Int64(lastSent)
        let lostNow = max(0, reading.packetsLost - lastLost)
        if sentNow > 0 {
            packetLoss = (Double(lostNow) / Double(sentNow + lostNow) * 1000).rounded() / 10
        }
        lastSent = reading.packetsSent
        lastLost = reading.packetsLost
        if let jitter = reading.jitter {
            self.jitter = Int((jitter * 1000).rounded())
        }
    }
}
