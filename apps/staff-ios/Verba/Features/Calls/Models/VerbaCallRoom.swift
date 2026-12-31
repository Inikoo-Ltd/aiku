import AVFoundation
import Foundation
import LiveKit

struct VerbaCallTile: Identifiable {
    let id: String
    let personID: Int?
    let name: String
    let isLocal: Bool
    let isSpeaking: Bool
    let isMuted: Bool
    let video: VideoTrack?
    let screen: VideoTrack?
    var signal: VerbaCallSignal?
}

enum VerbaCallSignal: Int, Hashable, Sendable {
    case lost = 0
    case weak = 1
    case good = 2
    case excellent = 3

    var bars: Int { rawValue }

    var showsOnTile: Bool { self != .excellent }

    var label: String {
        switch self {
        case .excellent: "Connection: excellent"
        case .good: "Connection: good"
        case .weak: "Connection: weak"
        case .lost: "Connection lost"
        }
    }

    static func of(_ quality: ConnectionQuality) -> VerbaCallSignal? {
        switch quality {
        case .excellent: .excellent
        case .good: .good
        case .poor: .weak
        case .lost: .lost
        default: nil
        }
    }
}

enum VerbaCallDataMode: String, CaseIterable, Sendable {
    case auto, low, audio

    private static let key = "verba.call.dataMode"

    static var remembered: VerbaCallDataMode {
        UserDefaults.standard.string(forKey: key).flatMap(VerbaCallDataMode.init(rawValue:)) ?? .auto
    }

    func remember() {
        UserDefaults.standard.set(rawValue, forKey: Self.key)
    }

    var title: String {
        switch self {
        case .auto: "Auto"
        case .low: "Low data"
        case .audio: "Audio only"
        }
    }

    var hint: String {
        switch self {
        case .auto: "Best quality your connection allows."
        case .low: "Smaller video both ways, for a slow network."
        case .audio: "No camera video either way. Voices and shared screens stay."
        }
    }
}

struct VerbaMicrophoneCleaning: Codable, Hashable, Sendable {
    var removesNoise = true
    var removesEcho = true
    var evensVolume = true

    enum Part: CaseIterable, Sendable {
        case noise, echo, volume

        var title: String {
            switch self {
            case .noise: "Noise suppression"
            case .echo: "Echo cancellation"
            case .volume: "Automatic volume"
            }
        }
    }

    private static let key = "verba.call.microphoneCleaning"

    subscript(part: Part) -> Bool {
        get {
            switch part {
            case .noise: removesNoise
            case .echo: removesEcho
            case .volume: evensVolume
            }
        }
        set {
            switch part {
            case .noise: removesNoise = newValue
            case .echo: removesEcho = newValue
            case .volume: evensVolume = newValue
            }
        }
    }

    static var remembered: VerbaMicrophoneCleaning {
        UserDefaults.standard.data(forKey: key).flatMap { try? JSONDecoder().decode(VerbaMicrophoneCleaning.self, from: $0) } ?? VerbaMicrophoneCleaning()
    }

    func remember() {
        UserDefaults.standard.set(try? JSONEncoder().encode(self), forKey: Self.key)
    }

    var captureOptions: AudioCaptureOptions {
        AudioCaptureOptions(echoCancellation: removesEcho, autoGainControl: evensVolume, noiseSuppression: removesNoise)
    }

    var processingOptions: AudioProcessingOptions {
        AudioProcessingOptions(echoCancellation: removesEcho, autoGainControl: evensVolume, noiseSuppression: removesNoise)
    }
}

enum VerbaHostAction: String, Hashable, Sendable {
    case muted
    case unmuted
    case removed
    case screenShareStopped = "screen_share_stopped"
    case screenShareAllowed = "screen_share_allowed"
}

struct VerbaHostMessage: Hashable, Sendable {
    nonisolated static let topic = "host"

    let action: VerbaHostAction
    let hostName: String

    static func read(_ data: Data) -> VerbaHostMessage? {
        guard data.count <= 4096,
              let object = try? JSONSerialization.jsonObject(with: data) as? [String: Any],
              let kind = object["kind"] as? String,
              let action = VerbaHostAction(rawValue: kind) else { return nil }
        let name = (object["by"] as? String)?.trimmingCharacters(in: .whitespacesAndNewlines) ?? ""
        return VerbaHostMessage(action: action, hostName: name)
    }
}

enum VerbaCallLoss: Hashable, Sendable {
    case movedElsewhere
    case takenOut
    case connection
}

struct VerbaCallRoomEvents: Sendable {
    let changed: @MainActor @Sendable () -> Void
    let disconnected: @MainActor @Sendable (VerbaCallLoss) -> Void
    let chat: @MainActor @Sendable (_ identity: String, _ name: String, _ text: String) -> Void
    let mark: @MainActor @Sendable (_ identity: String, _ name: String, _ mark: VerbaCallMark) -> Void
    let backgroundFailed: @MainActor @Sendable () -> Void
    let host: @MainActor @Sendable (VerbaHostMessage) -> Void
}

@MainActor
final class VerbaCallRoom {
    nonisolated static let chatTopic = "meeting-chat"
    nonisolated static let maxChatLength = 1000

    let room: Room
    private let listener: VerbaCallRoomListener
    private let events: VerbaCallRoomEvents
    private var appliedQuality: [String: VideoQuality] = [:]
    private var backgroundProcessor: VerbaCallBackgroundProcessor?
    private var cameraWork: Task<Bool, Never>?
    var isMetered = false
    var isFrontCamera = true

    init(events: VerbaCallRoomEvents) {
        self.events = events
        listener = VerbaCallRoomListener(events: events)
        room = Room(delegate: listener)
    }

    func connect(url: String, token: String) async throws {
        try await room.connect(url: url, token: token)
    }

    func disconnect() async {
        await room.disconnect()
    }

    var hasOthers: Bool {
        !room.remoteParticipants.isEmpty
    }

    var isReconnecting: Bool {
        room.connectionState == .reconnecting
    }

    func microphoneReading() async -> VerbaCallMicReading? {
        guard room.connectionState == .connected, let track = room.localParticipant.firstAudioPublication?.track as? LocalAudioTrack else { return nil }
        await track.set(reportStatistics: true)
        guard let statistics = track.statistics else { return nil }
        let remote = statistics.remoteInboundRtpStream.first
        return VerbaCallMicReading(
            roundTrip: remote?.roundTripTime,
            packetsSent: statistics.outboundRtpStream.first?.packetsSent ?? 0,
            packetsLost: remote?.packetsLost ?? 0,
            jitter: remote?.jitter
        )
    }

    func setMicrophone(isOn: Bool) async -> Bool {
        let wasPublished = room.localParticipant.firstAudioPublication != nil
        let cleaning = VerbaMicrophoneCleaning.remembered
        do {
            _ = try await room.localParticipant.setMicrophone(enabled: isOn, captureOptions: cleaning.captureOptions)
        } catch {
            return false
        }
        if isOn, wasPublished {
            await apply(cleaning)
        }
        return true
    }

    func apply(_ cleaning: VerbaMicrophoneCleaning) async {
        guard let track = room.localParticipant.firstAudioPublication?.track as? LocalAudioTrack else { return }
        let options = cleaning.processingOptions
        await Task.detached {
            _ = try? track.setAudioProcessingOptions(options)
        }.value
    }

    @discardableResult
    func setCamera(isOn: Bool, dataMode: VerbaCallDataMode = .auto) async -> Bool {
        let previous = cameraWork
        let work = Task {
            _ = await previous?.value
            return await applyCamera(isOn: isOn, dataMode: dataMode)
        }
        cameraWork = work
        return await work.value
    }

    private func applyCamera(isOn: Bool, dataMode: VerbaCallDataMode) async -> Bool {
        let participant = room.localParticipant
        guard isOn, dataMode != .audio, participant.firstCameraPublication == nil else {
            do {
                _ = try await participant.setCamera(enabled: isOn && dataMode != .audio)
                return true
            } catch {
                return false
            }
        }
        let isLow = Self.capturesLow(dataMode, isMetered: isMetered)
        let options = CameraCaptureOptions(position: isFrontCamera ? .front : .back, dimensions: isLow ? .h360_169 : .h720_169, fps: isLow ? 15 : 30)
        let track = await LocalVideoTrack.createCameraTrack(options: options, processor: backgroundProcessor)
        do {
            _ = try await participant.publish(videoTrack: track)
            return true
        } catch {
            return false
        }
    }

    func setBackground(_ effect: VerbaCallBackgroundEffect?) {
        if let effect, let backgroundProcessor {
            backgroundProcessor.show(effect)
            return
        }
        backgroundProcessor = effect.map { effect in
            let failed = events.backgroundFailed
            return VerbaCallBackgroundProcessor(effect: effect) {
                Task { @MainActor in failed() }
            }
        }
        (room.localParticipant.firstCameraPublication?.track as? LocalVideoTrack)?.capturer.processor = backgroundProcessor
    }

    func switchCamera() async {
        let track = room.localParticipant.firstCameraPublication?.track as? LocalVideoTrack
        if (try? await (track?.capturer as? CameraCapturer)?.switchCameraPosition()) == true {
            isFrontCamera.toggle()
        }
    }

    nonisolated static func capturesLow(_ dataMode: VerbaCallDataMode, isMetered: Bool) -> Bool {
        dataMode == .low || isMetered
    }

    nonisolated static func recordingStarter(fromMetadata metadata: String?) -> String? {
        guard let data = metadata?.data(using: .utf8), data.count <= 8192,
              let object = try? JSONSerialization.jsonObject(with: data) as? [String: Any],
              let recording = object["recording"] as? [String: Any],
              let starter = (recording["by"] as? String)?.trimmingCharacters(in: .whitespacesAndNewlines),
              !starter.isEmpty
        else { return nil }
        return starter
    }

    var recordingStarter: String? {
        Self.recordingStarter(fromMetadata: room.metadata)
    }

    func apply(_ dataMode: VerbaCallDataMode) async {
        for participant in room.remoteParticipants.values {
            for publication in participant.trackPublications.values {
                guard let remote = publication as? RemoteTrackPublication, remote.kind == .video else { continue }
                let isScreen = remote.source == .screenShareVideo
                if dataMode == .audio, !isScreen {
                    try? await remote.set(subscribed: false)
                    continue
                }
                try? await remote.set(subscribed: true)
                let quality: VideoQuality = Self.capturesLow(dataMode, isMetered: isMetered) && !isScreen ? .low : .high
                if appliedQuality[remote.sid.stringValue] != quality {
                    appliedQuality[remote.sid.stringValue] = quality
                    try? await remote.set(videoQuality: quality)
                }
            }
        }
    }

    func setSpeaker(isOn: Bool) {
        AudioManager.shared.isSpeakerOutputPreferred = isOn
    }

    func sendChat(_ text: String) async -> Bool {
        guard let data = try? JSONSerialization.data(withJSONObject: ["m": text]) else { return false }
        do {
            try await room.localParticipant.publish(data: data, options: DataPublishOptions(topic: Self.chatTopic, reliable: true))
            return true
        } catch {
            return false
        }
    }

    func sendMark(_ data: Data) async {
        try? await room.localParticipant.publish(data: data, options: DataPublishOptions(topic: VerbaCallMark.topic, reliable: true))
    }

    func tiles(personID: (String) -> Int?, nickname: (Int) -> String?) -> [VerbaCallTile] {
        let local = room.localParticipant
        let remote = room.remoteParticipants.values.sorted { ($0.joinedAt ?? .distantPast) < ($1.joinedAt ?? .distantPast) }
        let everyone: [Participant] = remote + [local]
        return everyone.map { participant in
            let identity = participant.identity?.stringValue ?? ""
            let knownID = personID(identity)
            return VerbaCallTile(
                id: identity,
                personID: knownID,
                name: knownID.flatMap(nickname) ?? participant.name ?? "",
                isLocal: participant === local,
                isSpeaking: participant.isSpeaking,
                isMuted: !participant.isMicrophoneEnabled(),
                video: cameraTrack(of: participant),
                screen: screenTrack(of: participant),
                signal: VerbaCallSignal.of(participant.connectionQuality)
            )
        }
    }

    private func cameraTrack(of participant: Participant) -> VideoTrack? {
        guard let publication = participant.firstCameraPublication, !publication.isMuted else { return nil }
        return publication.track as? VideoTrack
    }

    private func screenTrack(of participant: Participant) -> VideoTrack? {
        guard let publication = participant.firstScreenSharePublication, !publication.isMuted else { return nil }
        return publication.track as? VideoTrack
    }

    nonisolated static func chatText(from data: Data) -> String? {
        guard data.count <= 8192,
              let object = try? JSONSerialization.jsonObject(with: data) as? [String: Any],
              let text = object["m"] as? String,
              text.count <= maxChatLength else { return nil }
        let clean = text.trimmingCharacters(in: .whitespacesAndNewlines)
        return clean.isEmpty ? nil : clean
    }
}

private final class VerbaCallRoomListener: NSObject, RoomDelegate, @unchecked Sendable {
    private let events: VerbaCallRoomEvents

    init(events: VerbaCallRoomEvents) {
        self.events = events
    }

    private func changed() {
        let changed = events.changed
        Task { @MainActor in changed() }
    }

    func room(_ room: Room, didUpdateConnectionState connectionState: ConnectionState, from oldConnectionState: ConnectionState) {
        changed()
    }

    func room(_ room: Room, didDisconnectWithError error: LiveKitError?) {
        let disconnected = events.disconnected
        let loss: VerbaCallLoss
        switch error?.type {
        case .some(.duplicateIdentity): loss = .movedElsewhere
        case .some(.participantRemoved), .some(.roomDeleted): loss = .takenOut
        default: loss = .connection
        }
        Task { @MainActor in disconnected(loss) }
    }

    func room(_ room: Room, didUpdateMetadata metadata: String?) {
        changed()
    }

    func room(_ room: Room, participant: Participant, didUpdateConnectionQuality quality: ConnectionQuality) {
        changed()
    }

    func room(_ room: Room, participantDidConnect participant: RemoteParticipant) {
        changed()
    }

    func room(_ room: Room, participantDidDisconnect participant: RemoteParticipant) {
        changed()
    }

    func room(_ room: Room, didUpdateSpeakingParticipants participants: [Participant]) {
        changed()
    }

    func room(_ room: Room, participant: RemoteParticipant, didSubscribeTrack publication: RemoteTrackPublication) {
        changed()
    }

    func room(_ room: Room, participant: RemoteParticipant, didUnsubscribeTrack publication: RemoteTrackPublication) {
        changed()
    }

    func room(_ room: Room, participant: LocalParticipant, didPublishTrack publication: LocalTrackPublication) {
        changed()
    }

    func room(_ room: Room, participant: LocalParticipant, didUnpublishTrack publication: LocalTrackPublication) {
        changed()
    }

    func room(_ room: Room, participant: Participant, trackPublication: TrackPublication, didUpdateIsMuted isMuted: Bool) {
        changed()
    }

    func room(_ room: Room, participant: RemoteParticipant?, didReceiveData data: Data, forTopic topic: String, encryptionType: EncryptionType) {
        if topic == VerbaHostMessage.topic {
            guard participant == nil, let message = VerbaHostMessage.read(data) else { return }
            let received = events.host
            Task { @MainActor in received(message) }
            return
        }
        guard let participant else { return }
        let identity = participant.identity?.stringValue ?? ""
        let name = participant.name ?? ""
        if topic == VerbaCallMark.topic, let mark = VerbaCallMark.read(data) {
            let received = events.mark
            Task { @MainActor in received(identity, name, mark) }
            return
        }
        guard topic == VerbaCallRoom.chatTopic, let text = VerbaCallRoom.chatText(from: data) else { return }
        let chat = events.chat
        Task { @MainActor in chat(identity, name, text) }
    }
}
