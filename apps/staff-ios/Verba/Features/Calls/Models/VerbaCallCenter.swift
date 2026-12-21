import Foundation
import Observation

struct VerbaIncomingCall: Hashable, Sendable {
    let ulid: String
    let callerID: Int
    let callerName: String
    let isVideo: Bool
    let place: String?
}

enum VerbaCallLayout: Hashable, Sendable {
    case grid
    case focus
}

enum VerbaRingState: Hashable, Sendable {
    case ringing
    case noAnswer
}

enum VerbaCallPhase: Hashable, Sendable {
    case connecting
    case ringing
    case live
}

struct VerbaCallChatLine: Identifiable, Hashable, Sendable {
    let id: Int
    let authorName: String
    let isMine: Bool
    let text: String
}

struct VerbaCameraCheck: Identifiable {
    let id = UUID()
    let title: String
    let answeringCallUlid: String?
    let proceed: @MainActor (Bool) -> Void
}

struct VerbaActiveCall {
    var ulid: String?
    var title: String
    var isVideo: Bool
    var isDirect: Bool
    var isOutgoing: Bool
    var phase: VerbaCallPhase = .connecting
    var tiles: [VerbaCallTile] = []
    var ringing: [Int: VerbaRingState] = [:]
    var ringingNames: [Int: String] = [:]
    var presentIDs: [Int] = []
    var guestsWaiting: [VerbaAPICallGuest] = []
    var guestsIn: [VerbaAPICallGuest] = []
    var dataMode = VerbaCallDataMode.remembered
    var meetingURL: String?
    var isMeeting = false
    var madeLinkHere = false
    var canRecord = false
    var recordingBy: String?
    var isLocked = false
    var isMuted = false
    var isCameraOn = false
    var isSpeakerOn = false
    var layout: VerbaCallLayout = .focus
    var chat: [VerbaCallChatLine] = []
    var chatError: String?
    var connectedAt: Date?

    var isRecording: Bool { recordingBy != nil }
    var canEndLink: Bool { meetingURL != nil && madeLinkHere }
    var others: [VerbaCallTile] { tiles.filter { !$0.isLocal } }
    var me: VerbaCallTile? { tiles.first { $0.isLocal } }
    var presenter: VerbaCallTile? { others.last { $0.screen != nil } }
    var peopleCount: Int { max(tiles.count, 1) }
}

@MainActor
@Observable
final class VerbaCallCenter {
    static let shared = VerbaCallCenter()

    var incoming: VerbaIncomingCall?
    var active: VerbaActiveCall?
    var isMinimised = false
    var notice: String?
    let marks = VerbaCallMarks()
    let background = VerbaCallBackground()
    var cameraProblem: String?
    var cameraCheck: VerbaCameraCheck?
    private(set) var live: [String: VerbaAPICall] = [:]
    @ObservationIgnored private var left: Set<String> = []
    @ObservationIgnored private var room: VerbaCallRoom?
    @ObservationIgnored private var pingTask: Task<Void, Never>?
    @ObservationIgnored private var ringTimeoutTask: Task<Void, Never>?
    @ObservationIgnored private var incomingTimeoutTask: Task<Void, Never>?
    @ObservationIgnored private var dismissed: [String: String] = [:]
    @ObservationIgnored private var meetingCodesMadeHere: Set<String> = []
    @ObservationIgnored private var pingSeconds = 20
    @ObservationIgnored private var ringSeconds = 30
    @ObservationIgnored private var nextChatID = 1
    private var store: VerbaStore { .shared }
    private let api = VerbaAPI()

    var isShowingCallScreen: Bool {
        cameraCheck != nil || incoming != nil || (active != nil && !isMinimised)
    }

    func forgetSignedInPerson() {
        incoming = nil
        incomingTimeoutTask?.cancel()
        cameraCheck = nil
        leave(isRingTimeout: false)
        notice = nil
        live = [:]
        left = []
        dismissed = [:]
        meetingCodesMadeHere = []
        marks.me = nil
        background.forgetUploaded()
        background.choose(.none)
    }

    var meetingLink: String? {
        active?.meetingURL
    }

    func finishCameraCheck(withCamera: Bool?) {
        guard let check = cameraCheck else { return }
        cameraCheck = nil
        if let withCamera {
            check.proceed(withCamera)
        }
    }

    private func checkCamera(title: String, answering callUlid: String? = nil, then proceed: @escaping @MainActor (Bool) -> Void) {
        guard cameraCheck == nil else { return }
        guard VerbaCallDataMode.remembered != .audio else {
            proceed(true)
            return
        }
        cameraCheck = VerbaCameraCheck(title: title, answeringCallUlid: callUlid, proceed: proceed)
    }

    func call(_ personID: Int, isVideo: Bool) {
        guard active == nil, store.person(personID) != nil else { return }
        guard isVideo else {
            placeCall(to: personID, isVideo: false, withCamera: false)
            return
        }
        checkCamera(title: "Start a video call") { [weak self] withCamera in
            self?.placeCall(to: personID, isVideo: true, withCamera: withCamera)
        }
    }

    private func placeCall(to personID: Int, isVideo: Bool, withCamera: Bool) {
        guard active == nil, let person = store.person(personID) else { return }
        begin(title: person.name, isVideo: isVideo, isDirect: true)
        active?.isCameraOn = withCamera
        Task {
            guard let chatID = await store.directChat(with: personID), let ulid = store.chat(chatID)?.ulid else {
                fail("Couldn't start the call")
                return
            }
            await connect { try await $0.startCall(ulid: ulid, isVideo: isVideo) }
        }
    }

    func start(in chat: VerbaChat, isVideo: Bool) {
        if let personID = chat.directPersonID {
            call(personID, isVideo: isVideo)
            return
        }
        guard active == nil, chat.ulid != nil else { return }
        guard isVideo else {
            startCall(in: chat, isVideo: false, withCamera: false)
            return
        }
        checkCamera(title: "Start a video call") { [weak self] withCamera in
            self?.startCall(in: chat, isVideo: true, withCamera: withCamera)
        }
    }

    private func startCall(in chat: VerbaChat, isVideo: Bool, withCamera: Bool) {
        guard active == nil, let ulid = chat.ulid else { return }
        begin(title: store.title(of: chat), isVideo: isVideo, isDirect: false)
        active?.isCameraOn = withCamera
        Task { await connect { try await $0.startCall(ulid: ulid, isVideo: isVideo) } }
    }

    func startMeeting(title: String, ringing personIDs: [Int]) {
        guard active == nil else { return }
        begin(title: title, isVideo: true, isDirect: false)
        active?.isCameraOn = false
        Task {
            await connect { api in
                let meeting = try await api.createMeeting(title: title)
                await self.remember(meetingCode: meeting.code)
                return try await api.joinMeeting(code: meeting.code)
            }
            if !personIDs.isEmpty {
                invite(personIDs)
            }
        }
    }

    func meetingLink(title: String) async -> String? {
        guard let meeting = try? await api.createMeeting(title: title) else { return nil }
        remember(meetingCode: meeting.code)
        return meeting.url
    }

    private func remember(meetingCode code: String) {
        meetingCodesMadeHere.insert(code)
    }

    private func isMadeHere(_ link: String?) -> Bool {
        guard let link, let code = Self.meetingCode(in: link) else { return false }
        return meetingCodesMadeHere.contains(code)
    }

    static func meetingCode(in link: String) -> String? {
        let trimmed = link.trimmingCharacters(in: .whitespacesAndNewlines)
        let afterMarker = trimmed.range(of: "/meet/").map { String(trimmed[$0.upperBound...]) } ?? trimmed
        let code = afterMarker.split(whereSeparator: { $0 == "/" || $0 == "?" || $0 == "#" }).first.map(String.init) ?? ""
        return code.count == 24 && code.allSatisfy({ $0.isASCII && ($0.isLetter || $0.isNumber) }) ? code : nil
    }

    func joinMeeting(code: String) {
        guard active == nil else { return }
        begin(title: L10n.text("Meeting"), isVideo: true, isDirect: false)
        active?.isCameraOn = false
        Task { await connect { try await $0.joinMeeting(code: code) } }
    }

    func rejoin(_ entry: VerbaCallEntry) {
        guard active == nil, entry.callUlid != nil else { return }
        guard entry.isVideo else {
            rejoin(entry, withCamera: false)
            return
        }
        checkCamera(title: "Rejoin") { [weak self] withCamera in
            self?.rejoin(entry, withCamera: withCamera)
        }
    }

    private func rejoin(_ entry: VerbaCallEntry, withCamera: Bool) {
        guard active == nil, let callUlid = entry.callUlid else { return }
        begin(title: entry.title, isVideo: entry.isVideo, isDirect: entry.otherPersonID != nil)
        active?.isOutgoing = false
        active?.isCameraOn = withCamera
        Task { await connect { try await $0.joinCall(callUlid) } }
    }

    func callBack(_ entry: VerbaCallEntry) {
        if let personID = entry.otherPersonID, store.person(personID) != nil {
            call(personID, isVideo: entry.isVideo)
        } else if let ulid = entry.conversationUlid, let chat = store.chats.first(where: { $0.ulid == ulid }) {
            start(in: chat, isVideo: entry.isVideo)
        }
    }

    func accept(withCamera: Bool) {
        guard let call = incoming else { return }
        guard withCamera else {
            answer(call, withCamera: false)
            return
        }
        checkCamera(title: call.place == nil ? "Answer with video" : "Join the call", answering: call.ulid) { [weak self] withCamera in
            self?.answer(call, withCamera: withCamera)
        }
    }

    private func answer(_ call: VerbaIncomingCall, withCamera: Bool) {
        guard incoming?.ulid == call.ulid else { return }
        incoming = nil
        incomingTimeoutTask?.cancel()
        begin(title: call.place ?? call.callerName, isVideo: call.isVideo, isDirect: call.place == nil)
        active?.isOutgoing = false
        active?.isCameraOn = withCamera
        active?.isSpeakerOn = withCamera
        Task { await connect { try await $0.joinCall(call.ulid) } }
    }

    func decline() {
        guard let call = incoming else { return }
        incoming = nil
        incomingTimeoutTask?.cancel()
        dismissed[call.ulid] = "declined"
        Task { try? await api.declineCall(call.ulid) }
    }

    func minimise() {
        isMinimised = true
    }

    func restore() {
        isMinimised = false
    }

    func hangUp() {
        leave(isRingTimeout: false)
    }

    func toggleMute() {
        guard var call = active else { return }
        call.isMuted.toggle()
        active = call
        let isOn = !call.isMuted
        Task { await room?.setMicrophone(isOn: isOn); refreshTiles() }
    }

    func toggleCamera() {
        guard var call = active, call.dataMode != .audio else { return }
        call.isCameraOn.toggle()
        active = call
        let isOn = call.isCameraOn
        let dataMode = call.dataMode
        Task {
            if isOn {
                await startCamera(dataMode)
            } else {
                await room?.setCamera(isOn: false)
            }
            refreshTiles()
        }
    }

    private func startCamera(_ dataMode: VerbaCallDataMode) async {
        guard let room else { return }
        cameraProblem = nil
        do {
            room.setBackground(try background.effect())
        } catch {
            backgroundFailed()
            return
        }
        await room.setCamera(isOn: true, dataMode: dataMode)
    }

    private func backgroundFailed() {
        guard active != nil else { return }
        active?.isCameraOn = false
        cameraProblem = "Your background could not be applied, so the camera stayed off. Choose No background effect in the settings to turn it on without one."
        Task { await room?.setCamera(isOn: false); refreshTiles() }
    }

    func chooseBackground(_ choice: VerbaCallBackgroundChoice) {
        background.choose(choice)
        cameraProblem = nil
        guard active?.isCameraOn == true, let room else { return }
        do {
            room.setBackground(try background.effect())
        } catch {
            cameraProblem = "Your background could not be changed. The others still see what they saw before."
        }
    }

    func removeBackgroundPicture() {
        background.forgetUploaded()
        if background.choice == .upload {
            chooseBackground(.none)
        }
    }

    func switchCamera() {
        guard active?.isCameraOn == true else { return }
        Task { await room?.switchCamera(); refreshTiles() }
    }

    func setDataMode(_ dataMode: VerbaCallDataMode) {
        guard var call = active, call.dataMode != dataMode else { return }
        call.dataMode = dataMode
        let hadCamera = call.isCameraOn
        if dataMode == .audio {
            call.isCameraOn = false
        }
        active = call
        dataMode.remember()
        Task {
            await room?.apply(dataMode)
            if hadCamera {
                await room?.setCamera(isOn: false)
                await startCamera(dataMode)
            }
            refreshTiles()
        }
    }

    func liveCall(inConversation ulid: String?) -> VerbaAPICall? {
        guard let ulid else { return nil }
        return live.values.first { $0.conversationUlid == ulid && $0.endedAt == nil && $0.ulid != active?.ulid && !(($0.isDirect ?? false) && left.contains($0.ulid)) }
    }

    func join(_ call: VerbaAPICall) {
        guard active == nil else { return }
        if incoming?.ulid == call.ulid {
            incoming = nil
            incomingTimeoutTask?.cancel()
        }
        let title = call.conversationName.flatMap { $0.isEmpty ? nil : store.shownNames(in: $0) } ?? starterName(of: call)
        begin(title: title, isVideo: call.isVideo, isDirect: call.isDirect ?? false)
        active?.isOutgoing = false
        active?.isCameraOn = false
        let ulid = call.ulid
        Task { await connect { try await $0.joinCall(ulid) } }
    }

    func starterName(of call: VerbaAPICall) -> String {
        let known = store.identity.flatMap { identity in call.startedByUserId.flatMap { store.person(identity.local($0))?.name } }
        return known ?? call.startedByName ?? ""
    }

    func removeGuest(_ guest: VerbaAPICallGuest) {
        guard let ulid = active?.ulid else { return }
        active?.guestsIn.removeAll { $0.ulid == guest.ulid }
        update(ulid) { try await $0.decideGuest(ulid, guestUlid: guest.ulid, decision: "remove") }
    }

    func toggleSpeaker() {
        guard var call = active else { return }
        call.isSpeakerOn.toggle()
        active = call
        room?.setSpeaker(isOn: call.isSpeakerOn)
    }

    func startRecording(keepAudioMonths: Int) {
        guard let call = active, let ulid = call.ulid, call.canRecord, !call.isRecording else { return }
        update(ulid) { try await $0.setCallRecording(ulid, isOn: true, keepAudioMonths: keepAudioMonths) }
    }

    func stopRecording() {
        guard let call = active, let ulid = call.ulid, call.canRecord, call.isRecording else { return }
        update(ulid) { try await $0.setCallRecording(ulid, isOn: false) }
    }

    func shareLink() async -> String? {
        guard let call = active, let ulid = call.ulid else { return nil }
        if let link = call.meetingURL { return link }
        guard let link = try? await api.shareCallLink(ulid: ulid), !link.isEmpty else { return nil }
        if let code = Self.meetingCode(in: link) {
            remember(meetingCode: code)
        }
        if active?.ulid == ulid {
            active?.meetingURL = link
            active?.madeLinkHere = true
        }
        return link
    }

    func endMeetingLink() async -> Bool {
        guard let link = active?.meetingURL, let code = Self.meetingCode(in: link) else { return false }
        guard (try? await api.endMeeting(code: code)) == true else { return false }
        hangUp()
        return true
    }

    func toggleLock() {
        guard let call = active, let ulid = call.ulid, call.isMeeting else { return }
        let isLocked = !call.isLocked
        update(ulid) { try await $0.lockMeeting(ulid, isLocked: isLocked) }
    }

    func setLayout(_ layout: VerbaCallLayout) {
        active?.layout = layout
    }

    func admitGuest(_ guest: VerbaAPICallGuest) {
        decide(guest, decision: "admit")
    }

    func denyGuest(_ guest: VerbaAPICallGuest) {
        decide(guest, decision: "deny")
    }

    func ringIntoCall(_ personID: Int) {
        guard active != nil, active?.ringing[personID] != .ringing else { return }
        active?.ringing[personID] = .ringing
        active?.ringingNames[personID] = store.person(personID)?.name
        invite([personID])
    }

    func sendChat(_ text: String) {
        let body = String(text.trimmingCharacters(in: .whitespacesAndNewlines).prefix(VerbaCallRoom.maxChatLength))
        guard !body.isEmpty, active?.isDirect == false, let room else { return }
        active?.chatError = nil
        Task {
            guard await room.sendChat(body) else {
                active?.chatError = L10n.text("The message was not sent. Try again.")
                return
            }
            appendChat(name: store.me.name, isMine: true, text: body)
        }
    }

    func refreshLive() async {
        guard store.callsEnabled, store.identity != nil, let answer = try? await api.liveCalls() else { return }
        pingSeconds = answer.pingSeconds ?? pingSeconds
        ringSeconds = answer.ringSeconds ?? ringSeconds
        live = Dictionary((answer.data ?? []).map { ($0.ulid, $0) }, uniquingKeysWith: { $1 })
        for call in answer.data ?? [] {
            apply(call)
        }
    }

    func receive(_ event: LiveEvent) {
        guard let call = VerbaAPICall.decode(event.data) else { return }
        apply(call)
    }

    private func apply(_ call: VerbaAPICall) {
        live[call.ulid] = call.endedAt == nil ? call : nil
        if active?.ulid == call.ulid {
            follow(call)
        }
        if incoming?.ulid == call.ulid, !isRingingMe(call) {
            incoming = nil
            incomingTimeoutTask?.cancel()
        } else if incoming == nil, active == nil, isRingingMe(call) {
            ring(call)
        }
    }

    private func isRingingMe(_ call: VerbaAPICall) -> Bool {
        guard let me = store.identity?.myUserID, call.endedAt == nil else { return false }
        let present = call.presentUserIds ?? []
        if present.contains(me) || (call.silencedUserIds ?? []).contains(me) || dismissed[call.ulid] == "declined" {
            return false
        }
        if let invite = call.invites?.first(where: { $0.userId == me }) {
            return invite.state == "ringing" && dismissed[call.ulid] != (invite.rungAt ?? "")
        }
        guard call.conversationType == "dm", call.startedByUserId != me, dismissed[call.ulid] == nil else { return false }
        return (call.elapsedSeconds ?? 0) < ringSeconds
    }

    private func ring(_ call: VerbaAPICall) {
        guard let identity = store.identity else { return }
        let me = identity.myUserID
        let invite = call.invites?.first { $0.userId == me }
        let callerUserID = invite?.invitedById ?? call.startedByUserId
        let callerID = identity.local(callerUserID)
        let callerName = store.person(callerID)?.name ?? invite?.invitedByName ?? call.startedByName ?? ""
        let place = call.conversationType == "dm" ? nil : call.conversationName
        incoming = VerbaIncomingCall(ulid: call.ulid, callerID: callerID, callerName: callerName, isVideo: call.isVideo, place: place)
        let ulid = call.ulid
        let marker = invite?.rungAt ?? "rung"
        let seconds = max(5, ringSeconds - (invite == nil ? (call.elapsedSeconds ?? 0) : 0))
        incomingTimeoutTask?.cancel()
        incomingTimeoutTask = Task { [weak self] in
            try? await Task.sleep(for: .seconds(seconds))
            guard !Task.isCancelled, let self, self.incoming?.ulid == ulid else { return }
            self.incoming = nil
            self.dismissed[ulid] = marker
        }
    }

    private func follow(_ call: VerbaAPICall) {
        guard var active, let identity = store.identity else { return }
        let me = identity.myUserID
        active.isVideo = active.isVideo || call.isVideo
        active.isMeeting = call.isMeeting
        active.isDirect = call.isDirect ?? active.isDirect
        if active.isDirect {
            active.chat = []
        }
        active.meetingURL = call.meetingUrl
        active.madeLinkHere = isMadeHere(call.meetingUrl)
        active.isLocked = call.meetingLocked ?? false
        active.guestsWaiting = call.guestsWaiting ?? []
        active.guestsIn = call.guestsIn ?? []
        active.canRecord = call.canRecord ?? false
        active.recordingBy = call.recordingBy
        active.presentIDs = (call.presentUserIds ?? []).filter { $0 != me }.map(identity.local)
        if !call.isMeeting, let name = call.conversationName, !name.isEmpty, !active.isDirect {
            active.title = name
        }
        var ringing: [Int: VerbaRingState] = [:]
        var names: [Int: String] = [:]
        for invite in call.invites ?? [] where !(call.presentUserIds ?? []).contains(invite.userId) {
            let id = identity.local(invite.userId)
            ringing[id] = invite.state == "ringing" ? .ringing : .noAnswer
            names[id] = store.person(id)?.name ?? invite.name
        }
        active.ringing = ringing
        active.ringingNames = names
        if active.phase == .ringing, !active.presentIDs.isEmpty {
            active.phase = .live
            active.connectedAt = active.connectedAt ?? .now
            ringTimeoutTask?.cancel()
        }
        self.active = active
        if call.endedAt != nil {
            finish(notice: endNotice(call.outcome, wasAnswered: call.answeredAt != nil))
        }
    }

    private func endNotice(_ outcome: String?, wasAnswered: Bool) -> String {
        if wasAnswered { return "Call ended" }
        switch outcome {
        case "declined": return "Call declined"
        case "missed", "cancelled": return "No answer"
        default: return "Call ended"
        }
    }

    private func begin(title: String, isVideo: Bool, isDirect: Bool) {
        incoming = nil
        isMinimised = false
        notice = nil
        var call = VerbaActiveCall(title: title, isVideo: isVideo, isDirect: isDirect, isOutgoing: true)
        call.isCameraOn = isVideo
        call.isSpeakerOn = isVideo
        active = call
    }

    private func connect(_ request: @escaping @Sendable (VerbaAPI) async throws -> VerbaAPICallJoin) async {
        let join: VerbaAPICallJoin
        do {
            join = try await request(api)
        } catch {
            fail(failureText(error))
            return
        }
        guard active != nil else {
            try? await api.leaveCall(join.call.ulid, isRingTimeout: false)
            return
        }
        active?.ulid = join.call.ulid
        follow(join.call)
        guard active != nil else { return }
        let room = VerbaCallRoom(events: VerbaCallRoomEvents(
            changed: { [weak self] in self?.roomChanged() },
            disconnected: { [weak self] in self?.roomDisconnected() },
            chat: { [weak self] identity, name, text in self?.receiveChat(identity: identity, name: name, text: text) },
            mark: { [weak self] identity, name, mark in self?.marks.receive(mark, identity: identity, name: self?.nickname(of: identity) ?? (name.isEmpty ? L10n.text("Guest") : name)) },
            backgroundFailed: { [weak self] in self?.backgroundFailed() }
        ))
        self.room = room
        marks.send = { [weak room] in await room?.sendMark($0) }
        do {
            try await room.connect(url: join.url, token: join.token)
        } catch {
            self.room = nil
            try? await api.leaveCall(join.call.ulid, isRingTimeout: false)
            fail("Couldn't connect the call")
            return
        }
        guard let call = active else {
            await room.disconnect()
            return
        }
        room.setSpeaker(isOn: call.isSpeakerOn)
        let isWaiting = call.isOutgoing && call.isDirect && !room.hasOthers && call.presentIDs.isEmpty
        active?.phase = isWaiting ? .ringing : .live
        active?.connectedAt = isWaiting ? nil : .now
        refreshTiles()
        startPinging(join.call.ulid)
        if isWaiting {
            startRingTimeout()
        }
        await room.setMicrophone(isOn: !call.isMuted)
        await room.apply(call.dataMode)
        if call.dataMode == .audio {
            active?.isCameraOn = false
        } else if call.isCameraOn {
            await startCamera(call.dataMode)
        }
        refreshTiles()
    }

    private func serverMessage(_ error: Error) -> String? {
        switch error as? APIError {
        case .validation(let message, _, _), .rejected(let message, _), .tooManyAttempts(let message):
            message.isEmpty ? nil : message
        default:
            nil
        }
    }

    private func failureText(_ error: Error) -> String {
        serverMessage(error) ?? "Couldn't start the call"
    }

    private func fail(_ text: String) {
        active = nil
        isMinimised = false
        notice = text
    }

    private func roomChanged() {
        guard let dataMode = active?.dataMode else { return }
        if dataMode != .auto {
            Task { await room?.apply(dataMode); refreshTiles() }
        }
        refreshTiles()
        if active?.phase == .ringing, room?.hasOthers == true {
            active?.phase = .live
            active?.connectedAt = .now
            ringTimeoutTask?.cancel()
        }
    }

    private func roomDisconnected() {
        guard active != nil, room != nil else { return }
        leave(isRingTimeout: false)
    }

    private func refreshTiles() {
        guard let room, active != nil else { return }
        let identity = store.identity
        let nicknames = store.nicknames
        active?.tiles = room.tiles(personID: { value in
            guard let userID = Int(value) else { return nil }
            return identity?.local(userID)
        }, nickname: { nicknames[$0] })
        marks.me = active?.me.map { ($0.id, store.me.name) }
        marks.show(screenOf: active?.presenter?.id)
    }

    private func nickname(of identity: String) -> String? {
        Int(identity).flatMap { store.nicknames[$0] }
    }

    private func receiveChat(identity: String, name: String, text: String) {
        guard active?.isDirect == false else { return }
        appendChat(name: nickname(of: identity) ?? name, isMine: false, text: text)
    }

    private func appendChat(name: String, isMine: Bool, text: String) {
        active?.chat.append(VerbaCallChatLine(id: nextChatID, authorName: name, isMine: isMine, text: text))
        nextChatID += 1
        if let count = active?.chat.count, count > 300 {
            active?.chat.removeFirst(count - 300)
        }
    }

    private func startPinging(_ ulid: String) {
        pingTask?.cancel()
        let seconds = pingSeconds
        let api = api
        pingTask = Task {
            while !Task.isCancelled {
                try? await Task.sleep(for: .seconds(seconds))
                guard !Task.isCancelled else { return }
                try? await api.pingCall(ulid)
            }
        }
    }

    private func startRingTimeout() {
        ringTimeoutTask?.cancel()
        let seconds = ringSeconds + 5
        ringTimeoutTask = Task { [weak self] in
            try? await Task.sleep(for: .seconds(seconds))
            guard !Task.isCancelled, let self, self.active?.phase == .ringing else { return }
            self.leave(isRingTimeout: true)
        }
    }

    private func invite(_ personIDs: [Int]) {
        guard let ulid = active?.ulid, let identity = store.identity else { return }
        let userIDs = personIDs.map(identity.remote)
        update(ulid) { try await $0.inviteToCall(ulid, userIDs: userIDs) }
    }

    private func decide(_ guest: VerbaAPICallGuest, decision: String) {
        guard let ulid = active?.ulid else { return }
        active?.guestsWaiting.removeAll { $0.ulid == guest.ulid }
        update(ulid) { try await $0.decideGuest(ulid, guestUlid: guest.ulid, decision: decision) }
    }

    private func update(_ ulid: String, _ request: @escaping @Sendable (VerbaAPI) async throws -> VerbaAPICall) {
        let api = api
        Task {
            do {
                let call = try await request(api)
                if active?.ulid == ulid {
                    follow(call)
                }
            } catch {
                notice = serverMessage(error) ?? "Couldn't update the call"
            }
        }
    }

    private func leave(isRingTimeout: Bool) {
        guard let call = active else { return }
        if let ulid = call.ulid {
            left.insert(ulid)
            Task { try? await api.leaveCall(ulid, isRingTimeout: isRingTimeout) }
        }
        finish(notice: isRingTimeout ? "No answer" : nil)
    }

    private func finish(notice: String?) {
        pingTask?.cancel()
        ringTimeoutTask?.cancel()
        let room = room
        self.room = nil
        marks.show(screenOf: nil)
        marks.send = nil
        cameraProblem = nil
        active = nil
        isMinimised = false
        self.notice = notice
        Task {
            await room?.disconnect()
            await store.loadCalls(markingSeen: false)
        }
    }
}
