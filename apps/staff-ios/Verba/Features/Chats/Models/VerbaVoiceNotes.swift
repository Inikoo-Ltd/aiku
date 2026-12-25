import AVFoundation
import Foundation
import Observation

struct VerbaRecordedVoice: Sendable {
    let data: Data
    let seconds: Double
}

@MainActor
@Observable
final class VerbaVoiceRecorder {
    static let maxSeconds = 180
    private static weak var recording: VerbaVoiceRecorder?

    static var isAnyRecording: Bool { recording?.recorder?.isRecording == true }

    private(set) var isRecording = false
    private(set) var elapsed: TimeInterval = 0
    private(set) var problem: String?
    private var recorder: AVAudioRecorder?
    private var ticker: Task<Void, Never>?

    var secondsLeft: Int {
        max(0, Self.maxSeconds - Int(elapsed))
    }

    func start() async {
        problem = nil
        guard await AVAudioApplication.requestRecordPermission() else {
            problem = L10n.text("Verba cannot use the microphone. Allow it in Settings to record a voice note.")
            return
        }
        do {
            let session = AVAudioSession.sharedInstance()
            try session.setCategory(.playAndRecord, mode: .default, options: [.defaultToSpeaker, .allowBluetoothHFP])
            try session.setActive(true)
            let file = FileManager.default.temporaryDirectory.appendingPathComponent("voice-\(UUID().uuidString).m4a")
            let recorder = try AVAudioRecorder(url: file, settings: [
                AVFormatIDKey: kAudioFormatMPEG4AAC,
                AVSampleRateKey: 44_100,
                AVNumberOfChannelsKey: 1,
                AVEncoderAudioQualityKey: AVAudioQuality.medium.rawValue,
            ])
            guard recorder.record(forDuration: TimeInterval(Self.maxSeconds)) else {
                problem = L10n.text("The voice note could not be recorded.")
                return
            }
            self.recorder = recorder
            elapsed = 0
            isRecording = true
            Self.recording = self
            ticker = Task { [weak self] in
                while !Task.isCancelled {
                    try? await Task.sleep(for: .milliseconds(200))
                    guard let self, let recorder = self.recorder else { return }
                    if recorder.isRecording {
                        self.elapsed = recorder.currentTime
                    } else {
                        self.elapsed = TimeInterval(Self.maxSeconds)
                        return
                    }
                }
            }
        } catch {
            problem = error.localizedDescription
        }
    }

    func finish() -> VerbaRecordedVoice? {
        guard let recorder else { return nil }
        let seconds = recorder.isRecording ? recorder.currentTime : elapsed
        recorder.stop()
        let data = try? Data(contentsOf: recorder.url)
        reset(recorder)
        guard let data, !data.isEmpty, seconds >= 0.5 else { return nil }
        return VerbaRecordedVoice(data: data, seconds: min(seconds, TimeInterval(Self.maxSeconds)))
    }

    func cancel() {
        guard let recorder else { return }
        recorder.stop()
        reset(recorder)
    }

    private func reset(_ recorder: AVAudioRecorder) {
        try? FileManager.default.removeItem(at: recorder.url)
        ticker?.cancel()
        ticker = nil
        self.recorder = nil
        isRecording = false
        if Self.recording === self {
            Self.recording = nil
        }
        elapsed = 0
        try? AVAudioSession.sharedInstance().setActive(false, options: .notifyOthersOnDeactivation)
    }
}

@MainActor
@Observable
final class VerbaVoicePlayer {
    static let shared = VerbaVoicePlayer()
    static let rates: [Float] = [1, 1.5, 2]

    private(set) var currentID: Int?
    private(set) var loadingID: Int?
    private(set) var isPlaying = false
    private(set) var progress: Double = 0
    private(set) var rate: Float = 1
    private(set) var failedID: Int?
    private(set) var knownDurations: [Int: Double] = [:]
    private var player: AVAudioPlayer?
    private var ticker: Task<Void, Never>?

    func isCurrent(_ id: Int) -> Bool {
        currentID == id
    }

    func toggle(_ id: Int, url: String) async -> Bool {
        if currentID == id, let player {
            if player.isPlaying {
                player.pause()
                isPlaying = false
            } else {
                player.play()
                isPlaying = true
            }
            return false
        }
        stop()
        loadingID = id
        failedID = nil
        defer { if loadingID == id { loadingID = nil } }
        guard let data = await VerbaImageLoader.data(for: url), loadingID == id else {
            if loadingID == id {
                failedID = id
            }
            return false
        }
        do {
            try AVAudioSession.sharedInstance().setCategory(.playback, mode: .spokenAudio)
            try AVAudioSession.sharedInstance().setActive(true)
            let player = try AVAudioPlayer(data: data)
            knownDurations[id] = player.duration
            player.enableRate = true
            player.rate = rate
            player.prepareToPlay()
            player.play()
            self.player = player
            currentID = id
            isPlaying = true
            progress = 0
            watch(player)
            return true
        } catch {
            failedID = id
            return false
        }
    }

    func play(_ id: Int, url: String, from seconds: Double) async {
        if currentID != id || player == nil {
            guard await toggle(id, url: url) else { return }
        }
        guard let player, currentID == id else { return }
        player.currentTime = min(max(0, seconds), player.duration)
        progress = player.duration > 0 ? player.currentTime / player.duration : 0
        if !player.isPlaying {
            player.play()
            isPlaying = true
            watch(player)
        }
    }

    func cycleRate() {
        let next = Self.rates.firstIndex(of: rate).map { Self.rates[($0 + 1) % Self.rates.count] } ?? 1
        rate = next
        player?.rate = next
    }

    func stop() {
        ticker?.cancel()
        ticker = nil
        player?.stop()
        player = nil
        currentID = nil
        loadingID = nil
        isPlaying = false
        progress = 0
    }

    private func watch(_ player: AVAudioPlayer) {
        ticker?.cancel()
        ticker = Task { [weak self] in
            while !Task.isCancelled {
                try? await Task.sleep(for: .milliseconds(100))
                guard let self, self.player === player else { return }
                if player.duration > 0 {
                    self.progress = min(1, player.currentTime / player.duration)
                }
                if !player.isPlaying, self.isPlaying {
                    self.stop()
                    return
                }
            }
        }
    }
}
