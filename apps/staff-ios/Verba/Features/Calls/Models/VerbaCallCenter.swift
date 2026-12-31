import AVFAudio
import Foundation
import Observation
import UIKit

struct VerbaIncomingCall: Hashable, Sendable {
    let ulid: String
    let callerID: Int
    let callerName: String
    let isVideo: Bool
    let place: String?
    var rungAt: String?
}

enum VerbaCallLayout: String, Hashable, Sendable {
    case grid
    case focus

    private static let key = "verba.call.layout"

    static var remembered: VerbaCallLayout {
        UserDefaults.standard.string(forKey: key) == VerbaCallLayout.focus.rawValue ? .focus : .grid
    }

    func remember() {
        UserDefaults.standard.set(rawValue, forKey: Self.key)
    }

    static func canChoose(people: Int, hasSharedScreen: Bool) -> Bool {
        !hasSharedScreen && people >= 3
    }
}

enum VerbaRingState: Hashable, Sendable {
    case ringing
    case declined
    case noAnswer

    static func of(inviteState state: String?) -> VerbaRingState {
        switch state {
        case "ringing": .ringing
        case "declined": .declined
        default: .noAnswer
        }
    }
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
    var identity = ""
    var sentAt = Date()
}

enum VerbaHostRequest: Hashable, Sendable {
    case mute
    case letSpeak
    case remove
    case stopScreenShare
    case allowScreenShare
    case makeHost
}

enum VerbaCallPermissionPrompt: Hashable, Sendable {
    case allowMicrophone
    case microphoneBlocked

    var title: String {
        switch self {
        case .allowMicrophone: "Allow the microphone"
        case .microphoneBlocked: "The microphone is off for Verba"
        }
    }

    var message: String {
        switch self {
        case .allowMicrophone: "Verba uses the microphone so the others in the call can hear you. Your iPhone will ask you next."
        case .microphoneBlocked: "Without the microphone you cannot join calls. Allow it for Verba in your phone's settings."
        }
    }

    var confirmTitle: String {
        switch self {
        case .allowMicrophone: "Continue"
        case .microphoneBlocked: "Open settings"
        }
    }

    static func before(_ permission: AVAudioApplication.recordPermission) -> VerbaCallPermissionPrompt? {
        switch permission {
        case .undetermined: .allowMicrophone
        case .denied: .microphoneBlocked
        default: nil
        }
    }
}

struct VerbaCameraCheck: Identifiable {
    let id = UUID()
    let title: String
    let answeringCallUlid: String?
    var isInCall = false
    let proceed: @MainActor (Bool) -> Void
}

struct VerbaActiveCall {
    let id = UUID()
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
    var mayOwnLink = false
    var hadOthers = false
    var isWaitingForReturn = false
    var isReconnecting = false
    var lostReason: String?
    var isRejoining = false
    var microphoneCleaning = VerbaMicrophoneCleaning.remembered
    var canRecord = false
    var recordingBy: String?
    var isLocked = false
    var isMuted = false
    var isCameraOn = false
    var isSpeakerOn = false
    var layout: VerbaCallLayout = .remembered
    var chat: [VerbaCallChatLine] = []
    var chatError: String?
    var connectedAt: Date?
    var hostUserID: Int?
    var isMeHost = false
    var screenShareBlocked: Set<String> = []
    var micBlocked: Set<String> = []
    var isMicBlockedByHost = false
    var isOnMobileData = false
    var roomRecordingBy: String?
    var chatUnread = 0
    var audioOptions: [VerbaAudioOption] = []
    var audioRoute: VerbaAudioRoute?
    var connection: VerbaCallConnection?

    var hasHost: Bool { hostUserID != nil }
    var shownRecordingBy: String? { roomRecordingBy ?? recordingBy }
    var showsMobileDataNote: Bool { phase == .live && isOnMobileData && (isVideo || isCameraOn) && !isLost }
    var mayLock: Bool { isMeHost }
    var isLost: Bool { lostReason != nil }

    func isHost(_ tile: VerbaCallTile) -> Bool {
        guard let hostUserID else { return false }
        return tile.id == String(hostUserID)
    }

    func isMicBlocked(_ tile: VerbaCallTile) -> Bool {
        tile.isLocal ? isMicBlockedByHost : micBlocked.contains(tile.id)
    }

    var isEveryoneElseMicBlocked: Bool {
        let everyoneElse = others
        return !everyoneElse.isEmpty && everyoneElse.allSatisfy { micBlocked.contains($0.id) }
    }
    var isRecording: Bool { shownRecordingBy != nil }
    var canEndLink: Bool { meetingURL != nil && mayOwnLink }
    var others: [VerbaCallTile] { tiles.filter { !$0.isLocal } }
    var me: VerbaCallTile? { tiles.first { $0.isLocal } }
    var presenter: VerbaCallTile? { others.last { $0.screen != nil } }
    var peopleCount: Int { max(tiles.count, 1) }
}

@MainActor
@Observable
final class VerbaCallCenter {
    static let shared = VerbaCallCenter()
    private static let myMeetingsKey = "verba.call.myMeetings"
    private static let droppedText = "The call dropped. Rejoin to carry on."
    private static let secondsLeftAlone = 75
    private static let declinedMarker = "declined"

    private(set) var incoming: VerbaIncomingCall?
    private(set) var startedMeeting: VerbaIncomingCall?
    var active: VerbaActiveCall?
    var isMinimised = false
    var notice: String?
    let marks = VerbaCallMarks()
    let background = VerbaCallBackground()
    var cameraProblem: String?
    var cameraCheck: VerbaCameraCheck?
    var isFrontCamera = true
    private(set) var permissionPrompt: VerbaCallPermissionPrompt?
    @ObservationIgnored private var permissionAnswer: CheckedContinuation<Bool, Never>?
    private(set) var live: [String: VerbaAPICall] = [:]
    @ObservationIgnored private var left: Set<String> = []
    @ObservationIgnored private var room: VerbaCallRoom?
    @ObservationIgnored private var roomKey: UUID?
    @ObservationIgnored private var closingRoom: Task<Void, Never>?
    @ObservationIgnored private var leftAloneTask: Task<Void, Never>?
    @ObservationIgnored private var pingTask: Task<Void, Never>?
    @ObservationIgnored private var connectionTask: Task<Void, Never>?
    @ObservationIgnored private var ringTimeoutTask: Task<Void, Never>?
    @ObservationIgnored private var incomingTimeoutTask: Task<Void, Never>?
    @ObservationIgnored private var dismissed: [String: String] = [:]
    @ObservationIgnored private var myMeetingCodes = Set(UserDefaults.standard.stringArray(forKey: VerbaCallCenter.myMeetingsKey) ?? [])
    @ObservationIgnored private var othersMeetingCodes: Set<String> = []
    @ObservationIgnored private let ringer = VerbaCallRinger()
    @ObservationIgnored private var pingSeconds = 20
    @ObservationIgnored private var ringSeconds = 30
    @ObservationIgnored private var nextChatID = 1
    @ObservationIgnored private var chatSendLimiter = VerbaCallChat.sendLimiter()
    @ObservationIgnored private var chatReceiveLimiter = VerbaCallChat.receiveLimiter()
    @ObservationIgnored private var isChatOpen = false
    @ObservationIgnored private var network: VerbaCallNetwork?
    @ObservationIgnored private var routeObserver: (any NSObjectProtocol)?
    private var store: VerbaStore { .shared }
    private let api = VerbaAPI()

    var isShowingCallScreen: Bool {
        cameraCheck != nil || (incoming != nil && active == nil) || (active != nil && !isMinimised)
    }

    func forgetSignedInPerson() {
        stopRinging()
        startedMeeting = nil
        cameraCheck = nil
        leave(isRingTimeout: false)
        notice = nil
        live = [:]
        left = []
        dismissed = [:]
        myMeetingCodes = []
        othersMeetingCodes = []
        UserDefaults.standard.removeObject(forKey: Self.myMeetingsKey)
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
        } else if check.answeringCallUlid != nil {
            ringForWaitingCall()
        }
    }

    private func checkCamera(title: String, answering callUlid: String? = nil, isInCall: Bool = false, then proceed: @escaping @MainActor (Bool) -> Void) {
        guard cameraCheck == nil else { return }
        guard VerbaCallDataMode.remembered != .audio else {
            proceed(true)
            return
        }
        cameraCheck = VerbaCameraCheck(title: title, answeringCallUlid: callUlid, isInCall: isInCall, proceed: proceed)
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
        let callID = begin(title: person.name, isVideo: isVideo, isDirect: true)
        active?.isCameraOn = withCamera
        Task {
            guard let chatID = await store.directChat(with: personID), let ulid = store.chat(chatID)?.ulid else {
                connectionFailed(callID, text: "Couldn't start the call")
                return
            }
            await connect(callID) { try await $0.startCall(ulid: ulid, isVideo: isVideo) }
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
        let callID = begin(title: store.title(of: chat), isVideo: isVideo, isDirect: false)
        active?.isCameraOn = withCamera
        Task { await connect(callID) { try await $0.startCall(ulid: ulid, isVideo: isVideo) } }
    }

    func startMeeting(_ meeting: VerbaAPIMeeting, title: String, ringing personIDs: [Int]) {
        guard active == nil else { return }
        remember(meetingCode: meeting.code)
        let callID = begin(title: title, isVideo: true, isDirect: false)
        active?.isCameraOn = false
        let code = meeting.code
        Task {
            await connect(callID, isMeetingLink: true) { try await $0.joinMeeting(code: code) }
            if !personIDs.isEmpty, active?.id == callID {
                invite(personIDs)
            }
        }
    }

    func createMeeting(title: String) async -> VerbaAPIMeeting? {
        guard let meeting = try? await api.createMeeting(title: title), !meeting.code.isEmpty else { return nil }
        remember(meetingCode: meeting.code)
        return meeting
    }

    private func remember(meetingCode code: String) {
        guard myMeetingCodes.insert(code).inserted else { return }
        UserDefaults.standard.set(Array(myMeetingCodes), forKey: Self.myMeetingsKey)
    }

    private func mayOwnLink(of call: VerbaAPICall) -> Bool {
        guard let code = call.meetingUrl.flatMap({ Self.meetingCode(in: $0) }), !othersMeetingCodes.contains(code) else { return false }
        if let maker = call.meetingMadeByUserId {
            return maker == store.identity?.myUserID
        }
        return myMeetingCodes.contains(code) || (call.isMeeting && call.startedByUserId == store.identity?.myUserID)
    }

    private func rememberMeetingOfMine(_ call: VerbaAPICall) {
        guard call.isMeeting, startedWithoutMe(call), let code = call.meetingUrl.flatMap({ Self.meetingCode(in: $0) }) else { return }
        remember(meetingCode: code)
    }

    private func startedWithoutMe(_ call: VerbaAPICall) -> Bool {
        guard let me = store.identity?.myUserID, call.conversationType != "dm", call.endedAt == nil, call.startedByUserId != me else { return false }
        let hasBeenIn = (call.joinedUserIds ?? []).contains(me) || (call.presentUserIds ?? []).contains(me)
        return !hasBeenIn && !(call.invites ?? []).contains { $0.userId == me }
    }

    static func meetingCode(in link: String) -> String? {
        let trimmed = link.trimmingCharacters(in: .whitespacesAndNewlines)
        let afterMarker = trimmed.range(of: "/meet/").map { String(trimmed[$0.upperBound...]) } ?? trimmed
        let code = afterMarker.split(whereSeparator: { $0 == "/" || $0 == "?" || $0 == "#" }).first.map(String.init) ?? ""
        return code.count == 24 && code.allSatisfy({ $0.isASCII && ($0.isLetter || $0.isNumber) }) ? code : nil
    }

    func joinMeeting(code: String) {
        guard active == nil else { return }
        let callID = begin(title: L10n.text("Meeting"), isVideo: true, isDirect: false)
        active?.isCameraOn = false
        Task { await connect(callID, isMeetingLink: true) { try await $0.joinMeeting(code: code) } }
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
        let callID = begin(title: entry.title, isVideo: entry.isVideo, isDirect: entry.otherPersonID != nil)
        active?.isOutgoing = false
        active?.isCameraOn = withCamera
        Task { await connect(callID) { try await $0.joinCall(callUlid) } }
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
        ringer.stop()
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
        stopRinging()
        leave(isRingTimeout: false)
        let callID = begin(title: call.place.map { meetingTitle($0) } ?? call.callerName, isVideo: call.isVideo, isDirect: call.place == nil)
        active?.isOutgoing = false
        active?.isCameraOn = withCamera
        active?.isSpeakerOn = withCamera
        Task { await connect(callID) { try await $0.joinCall(call.ulid) } }
    }

    func joinStartedMeeting() {
        guard let meeting = startedMeeting else { return }
        startedMeeting = nil
        leave(isRingTimeout: false)
        joinCall(meeting.ulid, title: meetingTitle(meeting.place))
    }

    private func meetingTitle(_ name: String?) -> String {
        guard let name, !name.isEmpty else { return L10n.text("Meeting") }
        return name
    }

    func dismissStartedMeeting() {
        guard let meeting = startedMeeting else { return }
        startedMeeting = nil
        dismissed[meeting.ulid] = Self.declinedMarker
    }

    func openPushedCall(_ ulid: String, didRefresh: Bool) {
        if active?.ulid == ulid {
            restore()
            return
        }
        guard active == nil else { return }
        if let call = live[ulid] {
            join(call)
        } else if didRefresh {
            notice = "Call ended"
        } else {
            joinCall(ulid, title: L10n.text("Meeting"))
        }
    }

    private func joinCall(_ ulid: String, title: String) {
        let callID = begin(title: title, isVideo: true, isDirect: false)
        active?.isOutgoing = false
        active?.isCameraOn = false
        Task { await connect(callID) { try await $0.joinCall(ulid) } }
    }

    func rejoinDropped() {
        guard let call = active, call.isLost, !call.isRejoining, let ulid = call.ulid else { return }
        active?.isRejoining = true
        active?.isCameraOn = false
        let callID = call.id
        Task { await connect(callID) { try await $0.joinCall(ulid) } }
    }

    func decline() {
        guard let call = incoming else { return }
        stopRinging()
        dismissed[call.ulid] = call.rungAt ?? Self.declinedMarker
        Task { try? await api.declineCall(call.ulid) }
        ringNext()
    }

    private func stopRinging() {
        incoming = nil
        incomingTimeoutTask?.cancel()
        ringer.stop()
    }

    private func ringForWaitingCall() {
        guard incoming != nil, active == nil else { return }
        Task {
            await closingRoom?.value
            guard incoming != nil, active == nil else { return }
            ringer.start()
        }
    }

    private func ringNext() {
        guard incoming == nil, let next = live.values.first(where: { isRingingMe($0) }) else { return }
        ring(next)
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

    func hangUpAndWait() async {
        guard let call = active else { return }
        if let ulid = call.ulid {
            left.insert(ulid)
        }
        finish(notice: nil)
        guard let ulid = call.ulid else { return }
        let leaving = Task { _ = try? await api.leaveCall(ulid, isRingTimeout: false) }
        let limit = Task {
            try? await Task.sleep(for: .seconds(3))
            leaving.cancel()
        }
        await leaving.value
        limit.cancel()
    }

    func toggleMute() {
        guard var call = active else { return }
        if call.isMicBlockedByHost {
            call.isMuted = true
            active = call
            notice = "The host muted you."
            return
        }
        call.isMuted.toggle()
        active = call
        let isOn = !call.isMuted
        Task {
            if let room {
                await switchMicrophone(of: room, isOn: isOn)
            }
            refreshTiles()
        }
    }

    private func switchMicrophone(of room: VerbaCallRoom, isOn: Bool) async {
        if isOn, await !mayUseMicrophone() {
            microphoneFailed("Verba may not use your microphone. Allow it in the system privacy settings, then try again.")
            return
        }
        if await !room.setMicrophone(isOn: isOn), isOn {
            microphoneFailed(active?.isMicBlockedByHost == true ? "The host muted you." : "Your microphone could not be turned on.")
        }
    }

    private func mayUseMicrophone() async -> Bool {
        switch VerbaCallPermissionPrompt.before(AVAudioApplication.shared.recordPermission) {
        case .allowMicrophone?:
            guard await ask(.allowMicrophone) else { return false }
            return await AVAudioApplication.requestRecordPermission()
        case .microphoneBlocked?:
            if await ask(.microphoneBlocked), let url = URL(string: UIApplication.openSettingsURLString) {
                await UIApplication.shared.open(url)
            }
            return false
        case nil:
            return true
        }
    }

    private func ask(_ prompt: VerbaCallPermissionPrompt) async -> Bool {
        await withCheckedContinuation { continuation in
            permissionAnswer?.resume(returning: false)
            permissionAnswer = continuation
            permissionPrompt = prompt
        }
    }

    func answerPermissionPrompt(_ isYes: Bool) {
        let answer = permissionAnswer
        permissionAnswer = nil
        permissionPrompt = nil
        answer?.resume(returning: isYes)
    }

    private func microphoneFailed(_ reason: String) {
        guard active != nil, active?.isLost != true else { return }
        active?.isMuted = true
        notice = reason
    }

    func toggleCamera() {
        guard let call = active, !call.isLost, call.dataMode != .audio else { return }
        guard !call.isCameraOn else {
            setCamera(isOn: false)
            return
        }
        let callID = call.id
        checkCamera(title: "Turn on the camera", isInCall: true) { [weak self] withCamera in
            guard let self, withCamera, self.active?.id == callID else { return }
            self.setCamera(isOn: true)
        }
    }

    private func setCamera(isOn: Bool) {
        guard var call = active else { return }
        call.isCameraOn = isOn
        active = call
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
        room.isFrontCamera = isFrontCamera
        do {
            room.setBackground(try background.effect())
        } catch {
            backgroundFailed()
            return
        }
        guard await room.setCamera(isOn: true, dataMode: dataMode) else {
            active?.isCameraOn = false
            cameraProblem = "Could not start the camera. It may be in use by another app."
            return
        }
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
        guard active?.isCameraOn == true, let room else { return }
        Task {
            await room.switchCamera()
            isFrontCamera = room.isFrontCamera
            refreshTiles()
        }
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
            stopRinging()
        }
        if startedMeeting?.ulid == call.ulid {
            startedMeeting = nil
        }
        let title = call.conversationName.flatMap { $0.isEmpty ? nil : store.shownNames(in: $0) } ?? starterName(of: call)
        let callID = begin(title: title, isVideo: call.isVideo, isDirect: call.isDirect ?? false)
        active?.isOutgoing = false
        active?.isCameraOn = false
        let ulid = call.ulid
        Task { await connect(callID) { try await $0.joinCall(ulid) } }
    }

    func starterName(of call: VerbaAPICall) -> String {
        let known = store.identity.flatMap { identity in call.startedByUserId.flatMap { store.person(identity.local($0))?.name } }
        return known ?? call.startedByName ?? ""
    }

    func toggleSpeaker() {
        guard var call = active else { return }
        call.isSpeakerOn.toggle()
        call.audioRoute = call.isSpeakerOn ? .speaker : .phone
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
            active?.mayOwnLink = true
        }
        return link
    }

    func endMeetingLink() async -> String? {
        let problem = "Could not end the meeting link. Try again."
        guard let link = active?.meetingURL, let code = Self.meetingCode(in: link) else { return problem }
        do {
            guard try await api.endMeeting(code: code) else { return problem }
            hangUp()
            return nil
        } catch {
            guard statusCode(of: error) == 403 else { return problem }
            othersMeetingCodes.insert(code)
            active?.mayOwnLink = false
            return "Only the person who made the link can end it."
        }
    }

    func toggleLock() async -> Bool? {
        guard let call = active, let ulid = call.ulid, call.meetingURL != nil else { return nil }
        guard let changed = try? await api.lockMeeting(ulid, isLocked: !call.isLocked) else { return nil }
        if active?.ulid == ulid {
            follow(changed)
        }
        return changed.meetingLocked ?? !call.isLocked
    }

    func setMicrophoneCleaning(_ cleaning: VerbaMicrophoneCleaning) {
        cleaning.remember()
        active?.microphoneCleaning = cleaning
        Task { await room?.apply(cleaning) }
    }

    func setLayout(_ layout: VerbaCallLayout) {
        layout.remember()
        active?.layout = layout
    }

    func chooseAudio(_ option: VerbaAudioOption) {
        VerbaCallAudio.choose(option)
        active?.isSpeakerOn = option.route == .speaker
        active?.audioRoute = option.route
        Task {
            try? await Task.sleep(for: .milliseconds(300))
            refreshAudio()
        }
    }

    func switchAudio() {
        guard let call = active else { return }
        if let option = VerbaCallAudioRules.quickSwitch(call.audioOptions, current: call.audioRoute) {
            chooseAudio(option)
        }
    }

    private func refreshAudio() {
        guard active != nil else { return }
        active?.audioOptions = VerbaCallAudio.options()
        active?.audioRoute = VerbaCallAudio.currentRoute()
    }

    private func watchAudioRoutes() {
        guard routeObserver == nil else { return }
        routeObserver = NotificationCenter.default.addObserver(forName: AVAudioSession.routeChangeNotification, object: nil, queue: .main) { [weak self] _ in
            Task { @MainActor in self?.refreshAudio() }
        }
    }

    private func stopWatchingAudioRoutes() {
        if let routeObserver {
            NotificationCenter.default.removeObserver(routeObserver)
        }
        routeObserver = nil
    }

    private func watchNetwork() {
        if network == nil {
            network = VerbaCallNetwork { [weak self] isExpensive in
                self?.networkChanged(isExpensive: isExpensive)
            }
        }
        network?.start()
    }

    private func networkChanged(isExpensive: Bool) {
        guard let call = active, call.isOnMobileData != isExpensive else { return }
        active?.isOnMobileData = isExpensive
        guard let room else { return }
        room.isMetered = isExpensive
        let dataMode = call.dataMode
        Task {
            await room.apply(dataMode)
            refreshTiles()
        }
    }

    func setChatOpen(_ isOpen: Bool) {
        isChatOpen = isOpen
        if isOpen {
            active?.chatUnread = 0
        }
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
        let identity = room.room.localParticipant.identity?.stringValue ?? ""
        guard chatSendLimiter.allow(identity, now: ProcessInfo.processInfo.systemUptime) else {
            active?.chatError = L10n.text("You're sending too fast. Wait a moment.")
            return
        }
        active?.chatError = nil
        Task {
            guard await room.sendChat(body) else {
                active?.chatError = L10n.text("The message was not sent. Try again.")
                return
            }
            appendChat(name: store.me.name, identity: identity, isMine: true, text: body)
        }
    }

    @discardableResult
    func refreshLive() async -> Bool {
        guard store.callsEnabled, store.identity != nil, let answer = try? await api.liveCalls() else { return false }
        pingSeconds = answer.pingSeconds ?? pingSeconds
        ringSeconds = answer.ringSeconds ?? ringSeconds
        live = Dictionary((answer.data ?? []).map { ($0.ulid, $0) }, uniquingKeysWith: { $1 })
        if let ringing = incoming, live[ringing.ulid] == nil {
            stopRinging()
        }
        if let started = startedMeeting, live[started.ulid] == nil {
            startedMeeting = nil
        }
        if let dropped = active, dropped.isLost, !dropped.isRejoining, let ulid = dropped.ulid, live[ulid] == nil {
            finish(notice: "Call ended")
        }
        for call in answer.data ?? [] {
            apply(call)
        }
        return true
    }

    func receive(_ event: LiveEvent) {
        guard let call = VerbaAPICall.decode(event.data) else { return }
        apply(call)
    }

    private func apply(_ call: VerbaAPICall) {
        live[call.ulid] = call.endedAt == nil ? call : nil
        rememberMeetingOfMine(call)
        if active?.ulid == call.ulid {
            follow(call)
        }
        if incoming?.ulid == call.ulid, !isRingingMe(call) {
            stopRinging()
            ringNext()
        } else if incoming == nil, isRingingMe(call) {
            ring(call)
        }
        if startedMeeting?.ulid == call.ulid, !startedWithoutMe(call) {
            startedMeeting = nil
        } else if startedMeeting == nil, startedWithoutMe(call), dismissed[call.ulid] == nil, active?.ulid != call.ulid, !isQuiet(for: call) {
            startedMeeting = VerbaIncomingCall(
                ulid: call.ulid,
                callerID: call.startedByUserId.flatMap { store.identity?.local($0) } ?? 0,
                callerName: starterName(of: call),
                isVideo: call.isVideo,
                place: call.conversationName
            )
        }
    }

    private func isQuiet(for call: VerbaAPICall) -> Bool {
        let isSilenced = store.identity.map { (call.silencedUserIds ?? []).contains($0.myUserID) } ?? false
        return isSilenced || VerbaSettings.shared.quietUntil(in: store.scheduleTimeZone) != nil
    }

    private func isRingingMe(_ call: VerbaAPICall) -> Bool {
        guard let me = store.identity?.myUserID, call.endedAt == nil, call.ulid != active?.ulid else { return false }
        if (call.presentUserIds ?? []).contains(me) || isQuiet(for: call) {
            return false
        }
        if let invite = call.invites?.first(where: { $0.userId == me }) {
            return invite.state == "ringing" && dismissed[call.ulid] != (invite.rungAt ?? "")
        }
        guard call.conversationType == "dm", call.startedByUserId != me, call.answeredAt == nil, dismissed[call.ulid] == nil else { return false }
        return (call.elapsedSeconds ?? 0) < ringSeconds
    }

    private func ring(_ call: VerbaAPICall) {
        guard let identity = store.identity else { return }
        let me = identity.myUserID
        let invite = call.invites?.first { $0.userId == me }
        let callerUserID = invite?.invitedById ?? call.startedByUserId
        let callerID = identity.local(callerUserID)
        let callerName = store.person(callerID)?.name ?? invite?.invitedByName ?? call.startedByName ?? ""
        let place = invite == nil && call.conversationType == "dm" ? nil : call.conversationName ?? ""
        incoming = VerbaIncomingCall(ulid: call.ulid, callerID: callerID, callerName: callerName, isVideo: call.isVideo, place: place, rungAt: invite?.rungAt)
        if active == nil {
            ringer.start()
        } else {
            ringer.vibrateOnce()
        }
        let ulid = call.ulid
        let marker = invite?.rungAt ?? "rung"
        let seconds = max(5, ringSeconds - (invite == nil ? (call.elapsedSeconds ?? 0) : 0))
        incomingTimeoutTask?.cancel()
        incomingTimeoutTask = Task { [weak self] in
            try? await Task.sleep(for: .seconds(seconds))
            guard !Task.isCancelled, let self, self.incoming?.ulid == ulid else { return }
            self.stopRinging()
            self.dismissed[ulid] = marker
            self.ringNext()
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
        active.mayOwnLink = mayOwnLink(of: call)
        active.isLocked = call.meetingLocked ?? false
        active.guestsWaiting = call.guestsWaiting ?? []
        active.guestsIn = call.guestsIn ?? []
        active.canRecord = call.canRecord ?? false
        active.recordingBy = call.recordingBy
        active.hostUserID = call.hostUserId
        active.isMeHost = call.hostUserId == me
        active.screenShareBlocked = Set(call.screenShareBlockedIdentities ?? [])
        active.micBlocked = Set(call.micBlockedIdentities ?? [])
        let wasMicBlocked = active.isMicBlockedByHost
        active.isMicBlockedByHost = active.micBlocked.contains(String(me))
        let mustSilenceMicrophone = active.isMicBlockedByHost && !wasMicBlocked && !active.isMuted
        if active.isMicBlockedByHost {
            active.isMuted = true
        }
        active.presentIDs = (call.presentUserIds ?? []).filter { $0 != me }.map(identity.local)
        if !call.isMeeting, let name = call.conversationName, !name.isEmpty, !active.isDirect {
            active.title = name
        }
        var ringing: [Int: VerbaRingState] = [:]
        var names: [Int: String] = [:]
        for invite in call.invites ?? [] where !(call.presentUserIds ?? []).contains(invite.userId) {
            let id = identity.local(invite.userId)
            ringing[id] = VerbaRingState.of(inviteState: invite.state)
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
        if mustSilenceMicrophone {
            silenceMicrophone()
        }
        if (call.removedUserIds ?? []).contains(me) {
            removedByHost(hostName: nil)
            return
        }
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

    private func begin(title: String, isVideo: Bool, isDirect: Bool) -> UUID {
        stopRinging()
        isMinimised = false
        notice = nil
        var call = VerbaActiveCall(title: title, isVideo: isVideo, isDirect: isDirect, isOutgoing: true)
        call.isCameraOn = isVideo
        call.isSpeakerOn = isVideo
        active = call
        chatSendLimiter = VerbaCallChat.sendLimiter()
        chatReceiveLimiter = VerbaCallChat.receiveLimiter()
        isChatOpen = false
        watchNetwork()
        watchAudioRoutes()
        return call.id
    }

    private func connect(_ callID: UUID, isMeetingLink: Bool = false, _ request: @escaping @Sendable (VerbaAPI) async throws -> VerbaAPICallJoin) async {
        await closingRoom?.value
        let join: VerbaAPICallJoin
        do {
            join = try await request(api)
        } catch {
            if error is VerbaRemovedFromMeeting, active?.id == callID {
                endAsRemoved()
                return
            }
            connectionFailed(callID, text: isMeetingLink ? Self.meetingJoinFailure(statusCode: statusCode(of: error)) : failureText(error))
            return
        }
        guard active?.id == callID else {
            if active?.ulid != join.call.ulid {
                try? await api.leaveCall(join.call.ulid, isRingTimeout: false)
            }
            return
        }
        active?.ulid = join.call.ulid
        follow(join.call)
        guard active?.id == callID else { return }
        let key = UUID()
        let room = VerbaCallRoom(events: VerbaCallRoomEvents(
            changed: { [weak self] in self?.roomChanged() },
            disconnected: { [weak self] loss in self?.roomDisconnected(key, loss: loss) },
            chat: { [weak self] identity, name, text in self?.receiveChat(identity: identity, name: name, text: text) },
            mark: { [weak self] identity, name, mark in self?.marks.receive(mark, identity: identity, name: self?.nickname(of: identity) ?? (name.isEmpty ? L10n.text("Guest") : name)) },
            backgroundFailed: { [weak self] in self?.backgroundFailed() },
            host: { [weak self] message in self?.receiveHost(message) }
        ))
        room.isMetered = active?.isOnMobileData ?? false
        room.isFrontCamera = isFrontCamera
        self.room = room
        roomKey = key
        marks.send = { [weak room] in await room?.sendMark($0) }
        do {
            try await room.connect(url: join.url, token: join.token)
        } catch {
            guard roomKey == key else { return }
            let wasLost = active?.isLost == true
            loseConnection()
            active?.lostReason = wasLost ? Self.droppedText : "Couldn't connect the call"
            return
        }
        guard roomKey == key, let call = active, call.id == callID else {
            await room.disconnect()
            return
        }
        active?.lostReason = nil
        active?.isRejoining = false
        room.setSpeaker(isOn: call.isSpeakerOn)
        refreshAudio()
        let isWaiting = call.isOutgoing && call.isDirect && !call.hadOthers && !room.hasOthers && call.presentIDs.isEmpty
        active?.phase = isWaiting ? .ringing : .live
        active?.connectedAt = isWaiting ? nil : call.connectedAt ?? .now
        roomChanged()
        startPinging(join.call.ulid)
        startReadingConnection(url: join.url)
        if isWaiting {
            startRingTimeout()
        }
        await switchMicrophone(of: room, isOn: !call.isMuted)
        guard roomKey == key, let dataMode = active?.dataMode else { return }
        await room.apply(dataMode)
        guard roomKey == key, let connected = active else { return }
        if connected.dataMode == .audio {
            active?.isCameraOn = false
        } else if connected.isCameraOn {
            await startCamera(connected.dataMode)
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

    private func statusCode(of error: Error) -> Int? {
        switch error as? APIError {
        case .rejected(_, let statusCode): return statusCode
        case .http(let statusCode): return statusCode
        default: return nil
        }
    }

    nonisolated static func meetingJoinFailure(statusCode: Int?) -> String {
        statusCode == 403 || statusCode == 404 ? "This meeting has ended, or you cannot join it." : "Could not join the meeting. Try again."
    }

    private func failureText(_ error: Error) -> String {
        if statusCode(of: error) == 403 {
            return "You can no longer join this call."
        }
        return serverMessage(error) ?? "Couldn't start the call"
    }

    private func connectionFailed(_ callID: UUID, text: String) {
        guard let call = active, call.id == callID else { return }
        guard !call.isLost else {
            active?.isRejoining = false
            active?.lostReason = text
            return
        }
        active = nil
        isMinimised = false
        notice = text
        ringForWaitingCall()
    }

    private func roomChanged() {
        guard let room, let dataMode = active?.dataMode else { return }
        active?.isReconnecting = room.isReconnecting
        active?.roomRecordingBy = room.recordingStarter
        if room.hasOthers {
            active?.hadOthers = true
        }
        watchForReturn()
        if dataMode != .auto {
            Task { await room.apply(dataMode); refreshTiles() }
        }
        refreshTiles()
        if active?.phase == .ringing, room.hasOthers {
            active?.phase = .live
            active?.connectedAt = .now
            ringTimeoutTask?.cancel()
        }
    }

    private func roomDisconnected(_ key: UUID, loss: VerbaCallLoss) {
        guard active != nil, roomKey == key else { return }
        if loss != .movedElsewhere, isListedAsRemoved() {
            endAsRemoved()
            return
        }
        switch loss {
        case .movedElsewhere: finish(notice: "You joined this call somewhere else, so it moved there.")
        case .takenOut: finish(notice: "Call ended")
        case .connection: loseConnection()
        }
    }

    private func loseConnection() {
        pingTask?.cancel()
        connectionTask?.cancel()
        ringTimeoutTask?.cancel()
        stopWatchingForReturn()
        room = nil
        roomKey = nil
        marks.show(screenOf: nil)
        marks.send = nil
        cameraProblem = nil
        active?.tiles = []
        active?.isCameraOn = false
        active?.isReconnecting = false
        active?.isRejoining = false
        active?.lostReason = Self.droppedText
        if cameraCheck?.isInCall == true {
            cameraCheck = nil
        }
        if isMinimised {
            notice = Self.droppedText
        }
    }

    private func watchForReturn() {
        guard let call = active, let room, call.isDirect, call.hadOthers, !room.hasOthers, !room.isReconnecting else {
            stopWatchingForReturn()
            return
        }
        guard leftAloneTask == nil else { return }
        active?.isWaitingForReturn = true
        leftAloneTask = Task { [weak self] in
            try? await Task.sleep(for: .seconds(Self.secondsLeftAlone))
            guard !Task.isCancelled else { return }
            self?.leave(isRingTimeout: false)
        }
    }

    private func stopWatchingForReturn() {
        leftAloneTask?.cancel()
        leftAloneTask = nil
        if active?.isWaitingForReturn == true {
            active?.isWaitingForReturn = false
        }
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
        marks.show(screenOf: active?.presenter?.id, sharers: Set(active?.tiles.filter { $0.screen != nil }.map(\.id) ?? []))
    }

    private func nickname(of identity: String) -> String? {
        Int(identity).flatMap { store.nicknames[$0] }
    }

    private func receiveHost(_ message: VerbaHostMessage) {
        guard active != nil else { return }
        switch message.action {
        case .muted:
            active?.isMuted = true
            active?.isMicBlockedByHost = true
            silenceMicrophone()
            notice = L10n.format("%@ muted you.", hostName(fallback: message.hostName))
        case .unmuted:
            active?.isMicBlockedByHost = false
            notice = L10n.format("%@ let you speak again.", hostName(fallback: message.hostName))
        case .screenShareStopped:
            notice = L10n.format("%@ stopped your screen share.", hostName(fallback: message.hostName))
        case .screenShareAllowed:
            notice = L10n.format("%@ let you share your screen again.", hostName(fallback: message.hostName))
        case .removed:
            removedByHost(hostName: message.hostName)
        }
    }

    private func silenceMicrophone() {
        guard let room else { return }
        Task {
            _ = await room.setMicrophone(isOn: false)
            refreshTiles()
        }
    }

    private func removedByHost(hostName name: String?) {
        guard let call = active else { return }
        if let ulid = call.ulid {
            left.insert(ulid)
        }
        finish(notice: L10n.format("%@ removed you from the meeting.", hostName(fallback: name ?? "")))
    }

    private func isListedAsRemoved() -> Bool {
        guard let ulid = active?.ulid, let me = store.identity?.myUserID else { return false }
        return (live[ulid]?.removedUserIds ?? []).contains(me)
    }

    private func endAsRemoved() {
        guard let call = active else { return }
        if let ulid = call.ulid {
            left.insert(ulid)
        }
        finish(notice: "The host removed you from this meeting.")
    }

    private func hostName(fallback: String) -> String {
        let host = active?.hostUserID.flatMap { userID in store.identity.map { $0.local(userID) } }
        if let host, let nickname = store.nicknames[host] {
            return nickname
        }
        if !fallback.isEmpty {
            return fallback
        }
        return host.flatMap { store.person($0)?.name } ?? L10n.text("Host")
    }

    func host(_ request: VerbaHostRequest, identity: String) async -> String? {
        guard let ulid = active?.ulid, active?.isMeHost == true else { return "Couldn't update the call" }
        do {
            let call: VerbaAPICall
            switch request {
            case .mute:
                call = try await api.muteInCall(ulid, identity: identity, isMuted: true)
            case .letSpeak:
                call = try await api.muteInCall(ulid, identity: identity, isMuted: false)
            case .remove:
                call = try await api.removeFromCall(ulid, identity: identity)
            case .stopScreenShare:
                call = try await api.setScreenShare(ulid, identity: identity, isAllowed: false)
            case .allowScreenShare:
                call = try await api.setScreenShare(ulid, identity: identity, isAllowed: true)
            case .makeHost:
                guard let userID = Int(identity) else { return "Couldn't update the call" }
                call = try await api.handOverHost(ulid, userID: userID)
            }
            if active?.ulid == ulid {
                follow(call)
            }
            return nil
        } catch {
            return serverMessage(error) ?? "Couldn't update the call"
        }
    }

    func hostMuteEveryone(_ isMuted: Bool) async -> String? {
        guard let ulid = active?.ulid, active?.isMeHost == true else { return "Couldn't update the call" }
        do {
            let call = try await api.muteEveryoneInCall(ulid, isMuted: isMuted)
            if active?.ulid == ulid {
                follow(call)
            }
            return nil
        } catch {
            return serverMessage(error) ?? "Couldn't update the call"
        }
    }

    private func receiveChat(identity: String, name: String, text: String) {
        guard active?.isDirect == false, chatReceiveLimiter.allow(identity, now: ProcessInfo.processInfo.systemUptime) else { return }
        appendChat(name: nickname(of: identity) ?? name, identity: identity, isMine: false, text: text)
        if !isChatOpen {
            active?.chatUnread += 1
        }
    }

    private func appendChat(name: String, identity: String, isMine: Bool, text: String) {
        active?.chat.append(VerbaCallChatLine(id: nextChatID, authorName: name, isMine: isMine, text: text, identity: identity, sentAt: Date()))
        nextChatID += 1
        if let count = active?.chat.count, count > 300 {
            active?.chat.removeFirst(count - 300)
        }
    }

    private func startReadingConnection(url: String) {
        connectionTask?.cancel()
        if active?.connection?.server != VerbaCallConnection(url: url).server {
            active?.connection = VerbaCallConnection(url: url)
        }
        connectionTask = Task { [weak self] in
            while !Task.isCancelled {
                try? await Task.sleep(for: VerbaCallConnection.every)
                guard !Task.isCancelled, let room = self?.room, let reading = await room.microphoneReading() else { continue }
                guard !Task.isCancelled else { return }
                self?.active?.connection?.record(reading)
            }
        }
    }

    private func startPinging(_ ulid: String) {
        pingTask?.cancel()
        let seconds = pingSeconds
        let api = api
        let sampler = VerbaCallQualitySampler()
        pingTask = Task { [weak self] in
            while !Task.isCancelled {
                let pingAt = ContinuousClock.now + .seconds(seconds)
                try? await Task.sleep(until: pingAt - VerbaCallQualitySampler.wait)
                guard !Task.isCancelled else { return }
                var quality: VerbaCallQualitySample?
                if let room = self?.room?.room {
                    quality = await sampler.measure(room, until: pingAt)
                }
                try? await Task.sleep(until: pingAt)
                guard !Task.isCancelled else { return }
                do {
                    let call = try await api.pingCall(ulid, quality: quality)
                    guard !Task.isCancelled else { return }
                    self?.apply(call)
                } catch {
                    guard !Task.isCancelled, let self else { return }
                    if let code = self.statusCode(of: error), code == 403 || code == 404 {
                        self.finish(notice: "Call ended")
                        return
                    }
                }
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
        connectionTask?.cancel()
        ringTimeoutTask?.cancel()
        stopWatchingForReturn()
        network?.stop()
        stopWatchingAudioRoutes()
        answerPermissionPrompt(false)
        isChatOpen = false
        isFrontCamera = true
        if cameraCheck?.isInCall == true {
            cameraCheck = nil
        }
        let room = room
        self.room = nil
        roomKey = nil
        marks.show(screenOf: nil)
        marks.send = nil
        cameraProblem = nil
        active = nil
        isMinimised = false
        self.notice = notice
        let earlier = closingRoom
        closingRoom = Task {
            await earlier?.value
            await room?.disconnect()
        }
        ringForWaitingCall()
        Task { await store.loadCalls(markingSeen: false) }
    }
}
