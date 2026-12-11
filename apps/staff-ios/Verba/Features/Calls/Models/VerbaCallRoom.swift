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
}

struct VerbaCallRoomEvents: Sendable {
    let changed: @MainActor @Sendable () -> Void
    let disconnected: @MainActor @Sendable () -> Void
    let chat: @MainActor @Sendable (_ identity: String, _ name: String, _ text: String) -> Void
}

@MainActor
final class VerbaCallRoom {
    nonisolated static let chatTopic = "meeting-chat"
    nonisolated static let maxChatLength = 1000

    let room: Room
    private let listener: VerbaCallRoomListener

    init(events: VerbaCallRoomEvents) {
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

    func setMicrophone(isOn: Bool) async {
        _ = try? await room.localParticipant.setMicrophone(enabled: isOn)
    }

    func setCamera(isOn: Bool) async {
        _ = try? await room.localParticipant.setCamera(enabled: isOn)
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

    func tiles(personID: (String) -> Int?) -> [VerbaCallTile] {
        let local = room.localParticipant
        let remote = room.remoteParticipants.values.sorted { ($0.joinedAt ?? .distantPast) < ($1.joinedAt ?? .distantPast) }
        let everyone: [Participant] = remote + [local]
        return everyone.map { participant in
            let identity = participant.identity?.stringValue ?? ""
            return VerbaCallTile(
                id: identity,
                personID: personID(identity),
                name: participant.name ?? "",
                isLocal: participant === local,
                isSpeaking: participant.isSpeaking,
                isMuted: !participant.isMicrophoneEnabled(),
                video: cameraTrack(of: participant),
                screen: screenTrack(of: participant)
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
        Task { @MainActor in disconnected() }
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
        guard topic == VerbaCallRoom.chatTopic, let participant, let text = VerbaCallRoom.chatText(from: data) else { return }
        let identity = participant.identity?.stringValue ?? ""
        let name = participant.name ?? ""
        let chat = events.chat
        Task { @MainActor in chat(identity, name, text) }
    }
}
