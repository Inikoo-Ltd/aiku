import SwiftUI

struct VerbaIncomingCallView: View {
    let call: VerbaIncomingCall
    private let calls = VerbaCallCenter.shared

    var body: some View {
        VStack(spacing: 0) {
            Text(verbatim: VerbaPerson(id: 0, name: call.callerName, handle: "", isOnline: false).initials)
                .font(.system(size: 40, weight: .bold))
                .foregroundStyle(.white)
                .frame(width: 112, height: 112)
                .background(VerbaColor.avatarColour(for: call.callerID), in: Circle())
                .padding(.top, 72)
                .accessibilityHidden(true)
            Text(L10n.format(call.place == nil ? "%@ is calling you" : "%@ is calling you into a meeting", call.callerName))
                .font(.system(size: 22, weight: .bold))
                .foregroundStyle(.white)
                .multilineTextAlignment(.center)
                .padding(.top, 24)
                .padding(.horizontal, 24)
            Text(subtitle)
                .font(.system(size: 14))
                .foregroundStyle(.white.opacity(0.7))
                .padding(.top, 8)
            Spacer()
            HStack(alignment: .top, spacing: 0) {
                answerButton(title: "Accept", systemImage: "phone.fill", colour: VerbaColor.primary, identifier: "verba.call.accept") {
                    calls.accept(withCamera: false)
                }
                answerButton(title: "Answer with camera on", systemImage: "video.fill", colour: VerbaColor.callControl, identifier: "verba.call.acceptVideo") {
                    calls.accept(withCamera: true)
                }
                answerButton(title: "Decline", systemImage: "phone.down.fill", colour: VerbaColor.badge, identifier: "verba.call.decline") {
                    calls.decline()
                }
            }
            .padding(.horizontal, 24)
            .padding(.bottom, 40)
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .background(VerbaColor.callBackground.ignoresSafeArea())
    }

    private var subtitle: String {
        let kind = L10n.text(call.isVideo ? "Video call" : "Voice call")
        guard let place = call.place, !place.isEmpty else { return kind }
        return "\(kind) · \(place)"
    }

    private func answerButton(title: String, systemImage: String, colour: Color, identifier: String, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            VStack(spacing: 10) {
                Image(systemName: systemImage)
                    .font(.system(size: 24))
                    .foregroundStyle(.white)
                    .frame(width: 72, height: 72)
                    .background(colour, in: Circle())
                Text(L10n.text(title))
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(.white)
                    .multilineTextAlignment(.center)
                    .fixedSize(horizontal: false, vertical: true)
            }
            .frame(maxWidth: .infinity)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityIdentifier(identifier)
    }
}

struct VerbaCallCards: View {
    private let calls = VerbaCallCenter.shared

    var body: some View {
        VStack(spacing: 8) {
            if let call = calls.incoming, calls.active != nil {
                VerbaCallCard(
                    title: L10n.format(call.place == nil ? "%@ is calling you" : "%@ is calling you into a meeting", call.callerName),
                    place: call.place,
                    leavesCurrentCall: true,
                    joinTitle: call.place == nil ? "Accept" : "Join",
                    dismissTitle: "Decline",
                    onJoin: { calls.accept(withCamera: false) },
                    onJoinWithCamera: { calls.accept(withCamera: true) },
                    onDismiss: { calls.decline() }
                )
                .accessibilityIdentifier("verba.call.secondCall")
            }
            if let meeting = calls.startedMeeting {
                VerbaCallCard(
                    title: L10n.format("%@ started a call", meeting.callerName),
                    place: meeting.place,
                    leavesCurrentCall: calls.active != nil,
                    joinTitle: "Join",
                    dismissTitle: "Dismiss",
                    onJoin: { calls.joinStartedMeeting() },
                    onJoinWithCamera: nil,
                    onDismiss: { calls.dismissStartedMeeting() }
                )
                .accessibilityIdentifier("verba.call.startedMeeting")
            }
        }
        .padding(.horizontal, 12)
    }
}

private struct VerbaCallCard: View {
    let title: String
    let place: String?
    let leavesCurrentCall: Bool
    let joinTitle: String
    let dismissTitle: String
    let onJoin: () -> Void
    let onJoinWithCamera: (() -> Void)?
    let onDismiss: () -> Void

    var body: some View {
        VStack(alignment: .leading, spacing: 10) {
            HStack(alignment: .top, spacing: 10) {
                Image(systemName: "phone.fill")
                    .font(.system(size: 15))
                    .foregroundStyle(VerbaColor.callPositive)
                    .accessibilityHidden(true)
                VStack(alignment: .leading, spacing: 2) {
                    Text(verbatim: title)
                        .font(.system(size: 15, weight: .bold))
                        .foregroundStyle(.white)
                    if let place, !place.isEmpty {
                        Text(verbatim: place)
                            .font(.system(size: 13))
                            .foregroundStyle(.white.opacity(0.7))
                            .lineLimit(1)
                    }
                    if leavesCurrentCall {
                        Text(L10n.text("Answering leaves your current call."))
                            .font(.system(size: 13))
                            .foregroundStyle(.white.opacity(0.7))
                    }
                }
                Spacer(minLength: 0)
            }
            HStack(spacing: 8) {
                button(dismissTitle, colour: VerbaColor.badge, action: onDismiss)
                button(joinTitle, colour: VerbaColor.primary, action: onJoin)
                if let onJoinWithCamera {
                    Button(action: onJoinWithCamera) {
                        Image(systemName: "video.fill")
                            .font(.system(size: 15))
                            .foregroundStyle(.white)
                            .frame(width: 52, height: 44)
                            .background(VerbaColor.primary, in: RoundedRectangle(cornerRadius: 8))
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(Text(L10n.text("Answer with camera on")))
                }
            }
        }
        .padding(12)
        .background(VerbaColor.callBackground, in: RoundedRectangle(cornerRadius: 12))
        .shadow(color: .black.opacity(0.35), radius: 10, y: 3)
        .accessibilityElement(children: .contain)
    }

    private func button(_ title: String, colour: Color, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Text(L10n.text(title))
                .font(.system(size: 14, weight: .bold))
                .foregroundStyle(.white)
                .frame(maxWidth: .infinity, minHeight: 44)
                .background(colour, in: RoundedRectangle(cornerRadius: 8))
        }
        .buttonStyle(.plain)
    }
}
