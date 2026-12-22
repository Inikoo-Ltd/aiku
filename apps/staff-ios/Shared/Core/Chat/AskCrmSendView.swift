import SwiftUI

struct AskCrmSendView: View {
    let reference: String
    @State private var store: AskCrmSendStore
    @Environment(\.signOut) private var signOut
    @FocusState private var isMessageFocused: Bool

    init(kind: StaffChatContextKind, contextID: Int, reference: String, service: AskCrmService = .live(.shared)) {
        self.reference = reference
        _store = State(initialValue: AskCrmSendStore(kind: kind, contextID: contextID, service: service))
    }

    var body: some View {
        AppScreen(title: "Ask CRM", kicker: reference) {
            if store.isSessionExpired {
                InlineAlert(title: "Your session has ended", message: "Sign in again to keep chatting.") {
                    LinkButton("Sign in again") { signOut() }
                }
            }
            if let problem = store.problem {
                InlineAlert(title: "Couldn’t open the conversation", problem: problem) {
                    LinkButton("Try again") {
                        Task { await store.send() }
                    }
                }
            }
            if let link = store.verbaLink {
                InlineAlert(tone: .success, title: "Sent to customer services. Their replies arrive in Verba.") {
                    LinkButton("Open in Verba") {
                        Task { await AppLinkOpener.open(link) }
                    }
                    .accessibilityIdentifier("askCrm.openInVerba")
                }
            }
        } footer: {
            composer
        }
    }

    private var composer: some View {
        HStack(alignment: .bottom, spacing: 8) {
            FieldBox(isFocused: isMessageFocused, height: 48, growsVertically: true) {
                TextField("Message customer services", text: $store.draft, axis: .vertical)
                    .font(.aiku(15))
                    .foregroundStyle(AikuColor.text)
                    .lineLimit(1...5)
                    .focused($isMessageFocused)
                    .padding(.horizontal, 14)
                    .padding(.vertical, 12)
                    .accessibilityLabel("Message")
                    .accessibilityIdentifier("askCrm.message")
            }
            AikuButton("Send", size: .regular, isLoading: store.isSending, fullWidth: false) {
                Task { await store.send() }
            }
            .disabled(!store.canSend)
            .accessibilityIdentifier("askCrm.send")
        }
    }
}
