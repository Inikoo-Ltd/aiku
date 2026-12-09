import Foundation
import Observation

struct VerbaIncomingCall: Hashable, Sendable {
    let callerID: Int
    let isVideo: Bool
    let place: String
}

enum VerbaCallLayout: Hashable, Sendable {
    case grid
    case focus
}

enum VerbaCallDataUse: String, CaseIterable, Hashable, Sendable {
    case auto = "Auto"
    case lowData = "Low data"
    case audioOnly = "Audio only"
}

enum VerbaRingState: Hashable, Sendable {
    case ringing
    case noAnswer
}

struct VerbaCallChatLine: Identifiable, Hashable, Sendable {
    let id: Int
    let authorID: Int
    let text: String
}

struct VerbaActiveCall: Sendable {
    var title: String
    var isVideo: Bool
    var participantIDs: [Int]
    var mutedIDs: Set<Int> = []
    var ringing: [Int: VerbaRingState] = [:]
    var guestWaiting: String?
    var isRecording = false
    var isLocked = false
    var isMuted = false
    var isCameraOn = false
    var isSharingScreen = false
    var isBackgroundBlurred = false
    var layout: VerbaCallLayout = .focus
    var dataUse: VerbaCallDataUse = .auto
    var chat: [VerbaCallChatLine] = []
    var startedAt = Date.now

    var speakerID: Int? { participantIDs.first }
}

@MainActor
@Observable
final class VerbaCallCenter {
    static let shared = VerbaCallCenter()
    static let ringSeconds: Double = 3

    var incoming: VerbaIncomingCall?
    var active: VerbaActiveCall?
    var isMinimised = false
    private var nextChatID = 1
    private let store = VerbaStore.shared

    var isShowingCallScreen: Bool {
        incoming != nil || (active != nil && !isMinimised)
    }

    func ring(from personID: Int, isVideo: Bool, place: String) {
        guard active == nil else { return }
        incoming = VerbaIncomingCall(callerID: personID, isVideo: isVideo, place: place)
    }

    func accept(withCamera: Bool) {
        guard let call = incoming, let caller = store.person(call.callerID) else { return }
        incoming = nil
        start(title: caller.name, isVideo: call.isVideo, joined: [caller.id], rung: [], cameraOn: withCamera)
    }

    func decline() {
        guard let call = incoming, let caller = store.person(call.callerID) else { return }
        incoming = nil
        logCall(title: caller.name, seed: caller.id, isVideo: call.isVideo, outcome: .missed)
    }

    func callBack(_ entry: VerbaCallEntry) {
        if let person = store.people.first(where: { $0.name == entry.title && !$0.isApp }) {
            call(person.id, isVideo: entry.isVideo)
        } else {
            startMeeting(title: entry.title, ringing: [])
        }
    }

    func call(_ personID: Int, isVideo: Bool) {
        guard let person = store.person(personID) else { return }
        start(title: person.name, isVideo: isVideo, joined: [], rung: [personID], cameraOn: isVideo)
    }

    func startMeeting(title: String, ringing personIDs: [Int]) {
        start(title: title, isVideo: true, joined: [], rung: personIDs, cameraOn: false)
    }

    func joinSampleMeeting(title: String, people: [Int] = [1, 2]) {
        start(title: title, isVideo: true, joined: people, rung: [], cameraOn: false)
        active?.mutedIDs = Set(people.dropFirst().prefix(1))
        active?.isRecording = true
        active?.guestWaiting = "Tom"
        active?.chat = [VerbaCallChatLine(id: 0, authorID: people.first ?? 1, text: "Sharing the price list now")]
    }

    func minimise() {
        isMinimised = true
    }

    func restore() {
        isMinimised = false
    }

    func hangUp() {
        guard let call = active else { return }
        active = nil
        isMinimised = false
        let minutes = max(1, Int(Date.now.timeIntervalSince(call.startedAt) / 60))
        let seed = call.participantIDs.count == 1 ? call.participantIDs[0] : call.title.count
        logCall(title: call.title, seed: seed, isVideo: call.isVideo, outcome: .answered(minutes: minutes), people: peopleLine(call.participantIDs))
    }

    func toggleMute() { active?.isMuted.toggle() }
    func toggleCamera() { active?.isCameraOn.toggle() }
    func toggleScreenShare() { active?.isSharingScreen.toggle() }
    func toggleRecording() { active?.isRecording.toggle() }
    func toggleLock() { active?.isLocked.toggle() }
    func toggleBackgroundBlur() { active?.isBackgroundBlurred.toggle() }
    func setLayout(_ layout: VerbaCallLayout) { active?.layout = layout }
    func setDataUse(_ dataUse: VerbaCallDataUse) { active?.dataUse = dataUse }

    func admitGuest() {
        active?.guestWaiting = nil
    }

    func denyGuest() {
        active?.guestWaiting = nil
    }

    func ringIntoCall(_ personID: Int) {
        guard active != nil, active?.participantIDs.contains(personID) == false else { return }
        active?.ringing[personID] = .ringing
        answerLater([personID])
    }

    func sendChat(_ text: String) {
        let body = text.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !body.isEmpty, active != nil else { return }
        active?.chat.append(VerbaCallChatLine(id: nextChatID, authorID: store.me.id, text: body))
        nextChatID += 1
    }

    var meetingLink: String {
        let slug = (active?.title ?? "meeting").lowercased().split(whereSeparator: { !$0.isLetter && !$0.isNumber }).joined(separator: "-")
        return "https://aiku.io/vx/meet/\(slug)"
    }

    private func start(title: String, isVideo: Bool, joined: [Int], rung: [Int], cameraOn: Bool) {
        incoming = nil
        isMinimised = false
        var call = VerbaActiveCall(title: title, isVideo: isVideo, participantIDs: joined)
        call.isCameraOn = cameraOn
        for id in rung {
            call.ringing[id] = .ringing
        }
        active = call
        answerLater(rung)
    }

    private func answerLater(_ personIDs: [Int]) {
        guard !personIDs.isEmpty else { return }
        Task { [weak self] in
            try? await Task.sleep(for: .seconds(Self.ringSeconds))
            self?.settleRinging(personIDs)
        }
    }

    private func settleRinging(_ personIDs: [Int]) {
        guard var call = active else { return }
        for id in personIDs where call.ringing[id] == .ringing {
            if store.person(id)?.isOnline == true {
                call.ringing[id] = nil
                call.participantIDs.append(id)
            } else {
                call.ringing[id] = .noAnswer
            }
        }
        active = call
    }

    private func peopleLine(_ ids: [Int]) -> String? {
        let names = ids.compactMap { store.person($0)?.name }
        return names.count > 1 ? names.joined(separator: ", ") : nil
    }

    private func logCall(title: String, seed: Int, isVideo: Bool, outcome: VerbaCallOutcome, people: String? = nil) {
        let initials = title.split(separator: " ").prefix(2).compactMap { $0.first.map(String.init) }.joined().uppercased()
        let id = (store.calls.map(\.id).max() ?? 0) + 1
        let time = Date.now.formatted(.dateTime.hour(.twoDigits(amPM: .omitted)).minute(.twoDigits))
        store.calls.insert(VerbaCallEntry(id: id, title: title, initials: initials, colourSeed: seed, isVideo: isVideo, outcome: outcome, time: "Today \(time)", people: people), at: 0)
    }
}
