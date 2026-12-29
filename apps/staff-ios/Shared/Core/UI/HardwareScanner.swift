import SwiftUI
import UIKit

final class HardwareScanCaptureView: UIView {
    var onCode: (String) -> Void = { _ in }
    var onCutShort: () -> Void = {}
    var isListening = false {
        didSet { isListening ? claimKeyboardSoon(takingOver: true) : releaseKeyboard() }
    }

    private var detector = HardwareScanDetector()
    nonisolated(unsafe) private var observers: [NSObjectProtocol] = []

    override init(frame: CGRect) {
        super.init(frame: frame)
        isUserInteractionEnabled = false
        let center = NotificationCenter.default
        let reclaimingEvents: [Notification.Name] = [
            UITextField.textDidEndEditingNotification,
            UITextView.textDidEndEditingNotification,
            UIApplication.didBecomeActiveNotification,
            Self.didStopListening
        ]
        observers = reclaimingEvents.map { name in
            center.addObserver(forName: name, object: nil, queue: .main) { [weak self] _ in
                MainActor.assumeIsolated { self?.claimKeyboardSoon() }
            }
        }
    }

    required init?(coder: NSCoder) {
        fatalError("init(coder:) is not supported")
    }

    deinit {
        observers.forEach(NotificationCenter.default.removeObserver)
    }

    static let didStopListening = Notification.Name("HardwareScanCaptureView.didStopListening")

    override var canBecomeFirstResponder: Bool { isListening }

    override func didMoveToWindow() {
        super.didMoveToWindow()
        if window == nil {
            NotificationCenter.default.post(name: Self.didStopListening, object: nil)
        } else {
            claimKeyboardSoon(takingOver: true)
        }
    }

    override func pressesBegan(_ presses: Set<UIPress>, with event: UIPressesEvent?) {
        var unhandled: Set<UIPress> = []
        for press in presses {
            guard let key = press.key, key.modifierFlags.isDisjoint(with: [.command, .control, .alternate]) else {
                unhandled.insert(press)
                continue
            }
            let result = detector.onKey(Self.scanKey(of: key), atMillis: Int(press.timestamp * 1000))
            if let code = result.code {
                onCode(code)
            }
            if result.isCutShort {
                onCutShort()
            }
            if !result.isConsumed {
                unhandled.insert(press)
            }
        }
        if !unhandled.isEmpty {
            super.pressesBegan(unhandled, with: event)
        }
    }

    private static let modifierKeys: Set<UIKeyboardHIDUsage> = [
        .keyboardLeftShift, .keyboardRightShift, .keyboardLeftControl, .keyboardRightControl,
        .keyboardLeftAlt, .keyboardRightAlt, .keyboardLeftGUI, .keyboardRightGUI, .keyboardCapsLock
    ]

    static func scanKey(of key: UIKey) -> ScanKey {
        switch key.keyCode {
        case .keyboardReturnOrEnter, .keypadEnter, .keyboardTab:
            return .enter
        case let code where modifierKeys.contains(code):
            return .modifier
        default:
            let typed = key.characters.filter { !$0.unicodeScalars.allSatisfy(CharacterSet.controlCharacters.contains) }
            guard typed.count == 1, let character = typed.first else { return typed.isEmpty ? .modifier : .other }
            return .typed(character)
        }
    }

    private func claimKeyboardSoon(takingOver: Bool = false) {
        DispatchQueue.main.async { [weak self] in
            self?.claimKeyboard(takingOver: takingOver)
        }
    }

    private func claimKeyboard(takingOver: Bool = false) {
        guard isListening, let window, !isFirstResponder else { return }
        let current = window.firstResponderView
        if current is UITextInput { return }
        if current is HardwareScanCaptureView, !takingOver { return }
        becomeFirstResponder()
    }

    private func releaseKeyboard() {
        detector.reset()
        if isFirstResponder {
            resignFirstResponder()
            NotificationCenter.default.post(name: Self.didStopListening, object: nil)
        }
    }
}

private extension UIView {
    var firstResponderView: UIView? {
        if isFirstResponder { return self }
        for subview in subviews {
            if let responder = subview.firstResponderView {
                return responder
            }
        }
        return nil
    }
}

private struct HardwareScanCapture: UIViewRepresentable {
    let isListening: Bool
    let onCode: (String) -> Void
    let onCutShort: () -> Void

    func makeUIView(context: Context) -> HardwareScanCaptureView {
        let view = HardwareScanCaptureView()
        view.onCode = onCode
        view.onCutShort = onCutShort
        view.isListening = isListening
        return view
    }

    func updateUIView(_ view: HardwareScanCaptureView, context: Context) {
        view.onCode = onCode
        view.onCutShort = onCutShort
        if view.isListening != isListening {
            view.isListening = isListening
        }
    }
}

private struct HardwareScanner: ViewModifier {
    static let cutShortText = "The scan was cut short. Scan again."

    let isEnabled: Bool
    let onCode: (String) -> Void
    @Environment(ToastCenter.self) private var toasts: ToastCenter?
    @State private var isVisible = false

    func body(content: Content) -> some View {
        content
            .background {
                HardwareScanCapture(isListening: isVisible && isEnabled, onCode: { code in
                    ScanFeedback.shared.accepted()
                    onCode(code)
                }, onCutShort: {
                    ScanFeedback.shared.rejected()
                    toasts?.show(L10n.text(Self.cutShortText), tone: .danger)
                })
                    .frame(width: 0, height: 0)
                    .accessibilityHidden(true)
            }
            .onAppear { isVisible = true }
            .onDisappear { isVisible = false }
    }
}

extension View {
    func hardwareScanner(isEnabled: Bool = true, onCode: @escaping (String) -> Void) -> some View {
        modifier(HardwareScanner(isEnabled: isEnabled, onCode: onCode))
    }
}
