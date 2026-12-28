import SwiftUI
import UIKit
import UniformTypeIdentifiers

@MainActor
enum VerbaNotesClipboard {
    static let lifetime: TimeInterval = 30

    static func copy(_ text: String) {
        UIPasteboard.general.setItems(
            [[UTType.utf8PlainText.identifier: text]],
            options: [.localOnly: true, .expirationDate: Date().addingTimeInterval(lifetime)]
        )
    }
}

struct VerbaNoteTextView: UIViewRepresentable {
    let text: String
    var isSecret = false
    var isTitle = false
    var isDone = false
    var isFocused = false
    let onFocus: () -> Void
    let onChange: (String) -> Void
    var onReturn: ((String, String) -> Void)?

    func makeCoordinator() -> Coordinator {
        Coordinator(self)
    }

    func makeUIView(context: Context) -> UITextView {
        let view = UITextView()
        view.delegate = context.coordinator
        view.isScrollEnabled = false
        view.backgroundColor = .clear
        view.textContainerInset = UIEdgeInsets(top: 4, left: 0, bottom: 4, right: 0)
        view.textContainer.lineFragmentPadding = 0
        view.adjustsFontForContentSizeCategory = true
        view.setContentCompressionResistancePriority(.defaultLow, for: .horizontal)
        return view
    }

    func updateUIView(_ view: UITextView, context: Context) {
        context.coordinator.parent = self
        let base = UIFont.preferredFont(forTextStyle: isTitle ? .title2 : .body)
        view.font = isTitle ? UIFont.systemFont(ofSize: base.pointSize, weight: .bold) : base
        view.textColor = UIColor(isDone ? VerbaColor.muted : VerbaColor.text)
        if view.text != text { view.text = text }
        let changesKeyboard = view.isFirstResponder && (view.autocorrectionType == .no) != isSecret
        view.autocorrectionType = isSecret ? .no : .default
        view.spellCheckingType = isSecret ? .no : .default
        view.autocapitalizationType = isSecret ? .none : .sentences
        view.smartQuotesType = isSecret ? .no : .default
        view.smartDashesType = isSecret ? .no : .default
        view.smartInsertDeleteType = isSecret ? .no : .default
        view.inlinePredictionType = isSecret ? .no : .default
        if #available(iOS 18.0, *) {
            view.writingToolsBehavior = isSecret ? .none : .default
        }
        if changesKeyboard { view.reloadInputViews() }
        if isFocused, !view.isFirstResponder, !context.coordinator.hasTakenFocus {
            context.coordinator.hasTakenFocus = true
            DispatchQueue.main.async { view.becomeFirstResponder() }
        } else if !isFocused {
            context.coordinator.hasTakenFocus = false
        }
    }

    func sizeThatFits(_ proposal: ProposedViewSize, uiView: UITextView, context: Context) -> CGSize? {
        guard let width = proposal.width, width > 0, width.isFinite else { return nil }
        return CGSize(width: width, height: uiView.sizeThatFits(CGSize(width: width, height: .greatestFiniteMagnitude)).height)
    }

    final class Coordinator: NSObject, UITextViewDelegate {
        var parent: VerbaNoteTextView
        var hasTakenFocus = false

        init(_ parent: VerbaNoteTextView) {
            self.parent = parent
        }

        func textViewDidBeginEditing(_ view: UITextView) {
            hasTakenFocus = true
            parent.onFocus()
        }

        func textViewDidChange(_ view: UITextView) {
            parent.onChange(view.text)
        }

        func textView(_ view: UITextView, shouldChangeTextIn range: NSRange, replacementText: String) -> Bool {
            guard replacementText == "\n", let onReturn = parent.onReturn, let cut = Range(range, in: view.text) else { return true }
            onReturn(String(view.text[..<cut.lowerBound]), String(view.text[cut.upperBound...]))
            return false
        }
    }
}

struct VerbaNotesActivity: UIViewRepresentable {
    let onTouch: () -> Void

    func makeUIView(context: Context) -> Probe {
        Probe(onTouch: onTouch)
    }

    func updateUIView(_ view: Probe, context: Context) {}

    final class Probe: UIView {
        private let recogniser: TouchRecogniser

        init(onTouch: @escaping () -> Void) {
            recogniser = TouchRecogniser(onTouch: onTouch)
            super.init(frame: .zero)
            isUserInteractionEnabled = false
        }

        @available(*, unavailable)
        required init?(coder: NSCoder) {
            nil
        }

        override func willMove(toWindow newWindow: UIWindow?) {
            super.willMove(toWindow: newWindow)
            window?.removeGestureRecognizer(recogniser)
            newWindow?.addGestureRecognizer(recogniser)
        }
    }

    final class TouchRecogniser: UIGestureRecognizer {
        private let onTouch: () -> Void

        init(onTouch: @escaping () -> Void) {
            self.onTouch = onTouch
            super.init(target: nil, action: nil)
            cancelsTouchesInView = false
            delaysTouchesEnded = false
        }

        override func touchesBegan(_ touches: Set<UITouch>, with event: UIEvent) {
            onTouch()
            state = .failed
        }
    }
}
