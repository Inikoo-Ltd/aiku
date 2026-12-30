import AVFoundation
import Foundation
import LiveKit

enum VerbaAudioRoute: String, Hashable, Sendable {
    case phone
    case speaker
    case headset
    case bluetooth

    var title: String {
        switch self {
        case .phone: "Phone"
        case .speaker: "Speaker"
        case .headset: "Headset"
        case .bluetooth: "Bluetooth"
        }
    }

    var systemImage: String {
        switch self {
        case .phone: "iphone"
        case .speaker: "speaker.wave.2.fill"
        case .headset: "headphones"
        case .bluetooth: "airpodspro"
        }
    }
}

struct VerbaAudioOption: Hashable, Sendable {
    let route: VerbaAudioRoute
    var name = ""
    var portUID: String?
}

enum VerbaCallAudioRules {
    static func needsRouteChoice(_ options: [VerbaAudioOption]) -> Bool {
        options.count > 2
    }

    static func quickSwitch(_ options: [VerbaAudioOption], current: VerbaAudioRoute?) -> VerbaAudioOption? {
        guard options.count == 2 else { return nil }
        return options.first { $0.route != current }
    }

    static func route(ofOutput port: AVAudioSession.Port) -> VerbaAudioRoute {
        switch port {
        case .builtInSpeaker: .speaker
        case .headphones, .usbAudio: .headset
        case .bluetoothHFP, .bluetoothA2DP, .bluetoothLE: .bluetooth
        default: .phone
        }
    }
}

@MainActor
enum VerbaCallAudio {
    static func options() -> [VerbaAudioOption] {
        let session = AVAudioSession.sharedInstance()
        var options = [VerbaAudioOption(route: .phone), VerbaAudioOption(route: .speaker)]
        for input in session.availableInputs ?? [] {
            switch input.portType {
            case .headsetMic, .usbAudio:
                if !options.contains(where: { $0.route == .headset }) {
                    options.append(VerbaAudioOption(route: .headset, name: input.portName, portUID: input.uid))
                }
            case .bluetoothHFP, .bluetoothLE:
                if !options.contains(where: { $0.route == .bluetooth }) {
                    options.append(VerbaAudioOption(route: .bluetooth, name: input.portName, portUID: input.uid))
                }
            default:
                break
            }
        }
        for output in session.currentRoute.outputs {
            let route = VerbaCallAudioRules.route(ofOutput: output.portType)
            if route == .headset || route == .bluetooth, !options.contains(where: { $0.route == route }) {
                options.append(VerbaAudioOption(route: route, name: output.portName))
            }
        }
        return options
    }

    static func currentRoute() -> VerbaAudioRoute? {
        AVAudioSession.sharedInstance().currentRoute.outputs.first.map { VerbaCallAudioRules.route(ofOutput: $0.portType) }
    }

    static func choose(_ option: VerbaAudioOption) {
        let session = AVAudioSession.sharedInstance()
        guard option.route != .speaker else {
            AudioManager.shared.isSpeakerOutputPreferred = true
            try? session.overrideOutputAudioPort(.speaker)
            return
        }
        AudioManager.shared.isSpeakerOutputPreferred = false
        try? session.overrideOutputAudioPort(.none)
        let inputs = session.availableInputs ?? []
        let input = option.portUID.flatMap { uid in inputs.first { $0.uid == uid } } ?? (option.route == .phone ? inputs.first { $0.portType == .builtInMic } : nil)
        if let input {
            try? session.setPreferredInput(input)
        }
    }
}
