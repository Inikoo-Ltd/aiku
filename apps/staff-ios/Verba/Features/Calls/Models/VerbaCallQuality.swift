import Foundation
import LiveKit

struct VerbaCallQualitySample: Hashable, Sendable {
    var path: String?
    var connection: String
    var rttMs: Double?
    var lossPct: Double?
    var jitterMs: Double?
    var sentAudioKbps: Int?
    var sentVideoKbps: Int?
    var receivedAudioKbps: Int?
    var receivedVideoKbps: Int?

    var fields: [String: Any] {
        let measured: [String: Any?] = [
            "path": path,
            "connection": connection,
            "rtt_ms": rttMs,
            "loss_pct": lossPct,
            "jitter_ms": jitterMs,
            "sent_audio_kbps": sentAudioKbps,
            "sent_video_kbps": sentVideoKbps,
            "received_audio_kbps": receivedAudioKbps,
            "received_video_kbps": receivedVideoKbps
        ]
        return measured.compactMapValues { $0 }
    }
}

@MainActor
final class VerbaCallQualitySampler {
    static let wait: Duration = .seconds(2)

    private static let paths = ["udp", "tcp", "relay"]

    private struct Totals {
        var sentAudio: Double = 0
        var sentVideo: Double = 0
        var receivedAudio: Double = 0
        var receivedVideo: Double = 0
        var lost: Double = 0
        var packets: Double = 0
    }

    private var previous: (at: ContinuousClock.Instant, totals: Totals)?

    func measure(_ room: Room, until deadline: ContinuousClock.Instant) async -> VerbaCallQualitySample? {
        guard room.connectionState == .connected else { return nil }
        let participants = [room.localParticipant] + room.remoteParticipants.values.map { $0 as Participant }
        let tracks = participants.flatMap { $0.trackPublications.values.compactMap(\.track) }
        guard !tracks.isEmpty else { return nil }
        let earlier = tracks.map(\.statistics)
        for track in tracks {
            await track.set(reportStatistics: true)
        }
        var isFresh = false
        while !isFresh, !Task.isCancelled, ContinuousClock.now < deadline {
            try? await Task.sleep(for: .milliseconds(100))
            isFresh = zip(tracks, earlier).allSatisfy { $0.statistics != nil && $0.statistics !== $1 }
        }
        for track in tracks {
            await track.set(reportStatistics: false)
        }
        let hasAnyFresh = zip(tracks, earlier).contains { $0.statistics !== $1 }
        guard hasAnyFresh, !Task.isCancelled else { return nil }
        return sample(of: tracks.compactMap(\.statistics), connection: room.localParticipant.connectionQuality)
    }

    private func sample(of reports: [TrackStatistics], connection: ConnectionQuality) -> VerbaCallQualitySample {
        var sample = VerbaCallQualitySample(connection: Self.name(of: connection))
        var totals = Totals()
        for report in reports {
            for sent in report.outboundRtpStream {
                let bytes = Double(sent.bytesSent ?? 0)
                if sent.kind == "audio" { totals.sentAudio += bytes } else { totals.sentVideo += bytes }
            }
            for received in report.inboundRtpStream {
                let bytes = Double(received.bytesReceived ?? 0)
                if received.kind == "audio" { totals.receivedAudio += bytes } else { totals.receivedVideo += bytes }
                totals.lost += Double(received.packetsLost ?? 0)
                totals.packets += Double(received.packetsReceived ?? 0)
                if received.kind == "audio", let jitter = received.jitter {
                    sample.jitterMs = max(sample.jitterMs ?? 0, jitter * 1000)
                }
            }
            for pair in report.iceCandidatePair where pair.nominated == true && pair.state == .succeeded {
                if let roundTrip = pair.currentRoundTripTime {
                    sample.rttMs = max(sample.rttMs ?? 0, roundTrip * 1000)
                }
                if let local = report.localIceCandidate, local.id == pair.localCandidateId {
                    sample.path = Self.worse(sample.path, Self.path(of: local))
                }
            }
        }

        let now = ContinuousClock.now
        if let previous {
            let milliseconds = (now - previous.at) / .milliseconds(1)
            func delta(_ total: KeyPath<Totals, Double>) -> Double {
                max(0, totals[keyPath: total] - previous.totals[keyPath: total])
            }
            func kbps(_ total: KeyPath<Totals, Double>) -> Int {
                Int((delta(total) * 8 / milliseconds).rounded())
            }
            sample.sentAudioKbps = kbps(\.sentAudio)
            sample.sentVideoKbps = kbps(\.sentVideo)
            sample.receivedAudioKbps = kbps(\.receivedAudio)
            sample.receivedVideoKbps = kbps(\.receivedVideo)
            let lost = delta(\.lost)
            let packets = lost + delta(\.packets)
            if packets > 0 {
                sample.lossPct = (lost / packets * 1000).rounded() / 10
            }
        }
        previous = (now, totals)
        return sample
    }

    private static func path(of candidate: LocalIceCandidateStatistics) -> String {
        if candidate.candidateType == .relay { return "relay" }
        return candidate.protocol == "tcp" ? "tcp" : "udp"
    }

    private static func worse(_ first: String?, _ second: String) -> String {
        guard let first, let rank = paths.firstIndex(of: first), let other = paths.firstIndex(of: second) else { return second }
        return paths[max(rank, other)]
    }

    private static func name(of connection: ConnectionQuality) -> String {
        switch connection {
        case .excellent: "excellent"
        case .good: "good"
        case .poor: "poor"
        case .lost: "lost"
        default: "unknown"
        }
    }
}
