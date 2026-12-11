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
