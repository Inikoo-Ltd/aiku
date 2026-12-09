import SafariServices
import SwiftUI

struct ErrorHelp: View {
    let code: ErrorCode
    var alignment: HorizontalAlignment = .leading
    var isOnDark = false
    @State private var page: HelpPage?
    @State private var copiedReference: String?
    @State private var report: ProblemReportContext?
    private let references = SupportReferences.shared

    var body: some View {
        VStack(alignment: alignment, spacing: 0) {
            HStack(spacing: 6) {
                Text(verbatim: code.rawValue)
                    .font(.aiku(12))
                    .monospaced()
                    .foregroundStyle(isOnDark ? Color.white.opacity(0.8) : AikuColor.text3)
                Text(verbatim: "·")
                    .font(.aiku(12))
                    .foregroundStyle(isOnDark ? Color.white.opacity(0.8) : AikuColor.text4)
                    .accessibilityHidden(true)
                Button {
                    page = code.docsURL(language: LanguageStore.shared.languageID).map(HelpPage.init)
                } label: {
                    Text("What does this mean?")
                        .font(.aiku(12, .semibold))
                        .underline(isOnDark)
                        .foregroundStyle(isOnDark ? .white : AikuColor.link)
                        .frame(minHeight: 44)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityIdentifier("error.help.\(code.rawValue)")
            }
            if code.isServerSide {
                if let reference = references.recent() {
                    supportReference(reference)
                }
                LinkButton("Report a problem", size: 12) {
                    report = ProblemReportContext(category: .appError, errorCode: code)
                }
                .accessibilityIdentifier("error.help.report")
            }
        }
        .reportProblemSheet($report)
        .fullScreenCover(item: $page) { page in
            HelpBrowser(url: page.url)
                .ignoresSafeArea()
        }
    }

    private func supportReference(_ reference: String) -> some View {
        let isCopied = copiedReference == reference
        return Button {
            UIPasteboard.general.string = reference
            copiedReference = reference
        } label: {
            Text(isCopied ? L10n.text("Support reference copied") : L10n.format("Support reference: %@", reference))
                .font(.aiku(11))
                .monospaced()
                .foregroundStyle(isCopied ? AikuColor.success : AikuColor.text3)
                .multilineTextAlignment(alignment == .center ? .center : .leading)
                .frame(minHeight: 44)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityIdentifier("error.help.reference")
    }
}

private struct HelpPage: Identifiable {
    let url: URL
    var id: URL { url }
}

private struct HelpBrowser: UIViewControllerRepresentable {
    let url: URL

    func makeUIViewController(context: Context) -> SFSafariViewController {
        SFSafariViewController(url: url)
    }

    func updateUIViewController(_ controller: SFSafariViewController, context: Context) {}
}
