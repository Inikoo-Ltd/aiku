import AudioToolbox
import AVFoundation
import Foundation

@MainActor
final class VerbaCallRinger {
    private static let secondsBetweenVibrations = 3
    private static let tone = makeTone()

    private var player: AVAudioPlayer?
    private var vibration: Task<Void, Never>?

    func start() {
        guard vibration == nil else { return }
        vibration = Task {
            while !Task.isCancelled {
                AudioServicesPlaySystemSound(kSystemSoundID_Vibrate)
                try? await Task.sleep(for: .seconds(Self.secondsBetweenVibrations))
            }
        }
        guard !VerbaVoiceRecorder.isAnyRecording else { return }
        VerbaVoicePlayer.shared.stop()
        let session = AVAudioSession.sharedInstance()
        try? session.setCategory(.soloAmbient, mode: .default)
        try? session.setActive(true)
        player = try? AVAudioPlayer(data: Self.tone, fileTypeHint: AVFileType.wav.rawValue)
        player?.numberOfLoops = -1
        player?.play()
    }

    func vibrateOnce() {
        AudioServicesPlaySystemSound(kSystemSoundID_Vibrate)
    }

    func stop() {
        vibration?.cancel()
        vibration = nil
        guard let player else { return }
        player.stop()
        self.player = nil
        try? AVAudioSession.sharedInstance().setActive(false, options: .notifyOthersOnDeactivation)
    }

    private static func makeTone() -> Data {
        let samplesPerSecond = 22_050
        let sampleCount = samplesPerSecond * 3
        var samples = Data(capacity: sampleCount * 2)
        for index in 0..<sampleCount {
            let time = Double(index) / Double(samplesPerSecond)
            let level = toneLevel(at: time)
            samples.append(littleEndian: Int16(level * 32_000))
        }
        var file = Data()
        file.append(contentsOf: Array("RIFF".utf8))
        file.append(littleEndian: UInt32(36 + samples.count))
        file.append(contentsOf: Array("WAVEfmt ".utf8))
        file.append(littleEndian: UInt32(16))
        file.append(littleEndian: UInt16(1))
        file.append(littleEndian: UInt16(1))
        file.append(littleEndian: UInt32(samplesPerSecond))
        file.append(littleEndian: UInt32(samplesPerSecond * 2))
        file.append(littleEndian: UInt16(2))
        file.append(littleEndian: UInt16(16))
        file.append(contentsOf: Array("data".utf8))
        file.append(littleEndian: UInt32(samples.count))
        file.append(samples)
        return file
    }

    private static func toneLevel(at time: Double) -> Double {
        let burstSeconds = 0.4
        let secondBurstStart = 0.6
        let burstTime = time < secondBurstStart ? time : time - secondBurstStart
        guard burstTime < burstSeconds else { return 0 }
        let fade = min(1, min(burstTime, burstSeconds - burstTime) / 0.02)
        let low = sin(2 * Double.pi * 440 * time)
        let high = sin(2 * Double.pi * 554 * time)
        return (low + high) / 2 * fade
    }
}

private extension Data {
    mutating func append<Value: FixedWidthInteger>(littleEndian value: Value) {
        Swift.withUnsafeBytes(of: value.littleEndian) { append(contentsOf: $0) }
    }
}
