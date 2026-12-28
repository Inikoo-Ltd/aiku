import type { Room } from "livekit-client"

export type CallQualitySample = {
    path?: "udp" | "tcp" | "relay"
    connection?: string
    rtt_ms?: number
    loss_pct?: number
    jitter_ms?: number
    sent_audio_kbps?: number
    sent_video_kbps?: number
    received_audio_kbps?: number
    received_video_kbps?: number
}

const PATH_RANK = { udp: 0, tcp: 1, relay: 2 } as const

export const callQualitySampler = (room: Room) => {
    let previous: { at: number; totals: Record<string, number> } | null = null

    return async (): Promise<CallQualitySample | null> => {
        if (room.state !== "connected") return null

        const publications = [
            ...room.localParticipant.trackPublications.values(),
            ...[...room.remoteParticipants.values()].flatMap((participant) => [...participant.trackPublications.values()]),
        ]
        const stats = new Map<string, any>()
        for (const publication of publications) {
            const report = await publication.track?.getRTCStatsReport().catch(() => undefined)
            report?.forEach((stat: any) => stats.set(stat.id, stat))
        }

        const totals: Record<string, number> = {}
        const add = (key: string, value: number | undefined) => (totals[key] = (totals[key] ?? 0) + (value ?? 0))
        const sample: CallQualitySample = { connection: room.localParticipant.connectionQuality }
        const roundTrips: number[] = []
        let jitter: number | undefined

        stats.forEach((stat) => {
            if (stat.type === "outbound-rtp") add(`sent_${stat.kind}`, stat.bytesSent)
            if (stat.type === "inbound-rtp") {
                add(`received_${stat.kind}`, stat.bytesReceived)
                add("lost", stat.packetsLost)
                add("packets", stat.packetsReceived)
                if (stat.kind === "audio" && stat.jitter !== undefined) jitter = Math.max(jitter ?? 0, stat.jitter * 1000)
            }
            if (stat.type === "candidate-pair" && stat.nominated && stat.state === "succeeded") {
                if (stat.currentRoundTripTime !== undefined) roundTrips.push(stat.currentRoundTripTime * 1000)
                const local = stats.get(stat.localCandidateId)
                const path = local?.candidateType === "relay" ? "relay" : local?.protocol === "tcp" ? "tcp" : local ? "udp" : undefined
                if (path && (!sample.path || PATH_RANK[path] > PATH_RANK[sample.path])) sample.path = path
            }
        })

        if (roundTrips.length) sample.rtt_ms = Math.max(...roundTrips)
        if (jitter !== undefined) sample.jitter_ms = jitter

        const now = Date.now()
        if (previous) {
            const seconds = (now - previous.at) / 1000
            const delta = (key: string) => Math.max(0, (totals[key] ?? 0) - (previous!.totals[key] ?? 0))
            const kbps = (key: string) => Math.round((delta(key) * 8) / 1000 / seconds)
            sample.sent_audio_kbps = kbps("sent_audio")
            sample.sent_video_kbps = kbps("sent_video")
            sample.received_audio_kbps = kbps("received_audio")
            sample.received_video_kbps = kbps("received_video")
            const lost = delta("lost")
            const packets = lost + delta("packets")
            if (packets) sample.loss_pct = Math.round((lost / packets) * 1000) / 10
        }
        previous = { at: now, totals }

        return sample
    }
}
