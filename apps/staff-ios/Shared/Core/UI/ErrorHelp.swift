import SwiftUI
import WebKit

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
            HelpPageScreen(code: code, url: page.url)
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

private struct HelpPageScreen: View {
    let code: ErrorCode
    let url: URL
    @Environment(\.dismiss) private var dismiss
    @Environment(\.openURL) private var openURL
    @State private var hasFailed = false

    var body: some View {
        VStack(spacing: 0) {
            HeaderContainer {
                HStack(spacing: 4) {
                    Button {
                        dismiss()
                    } label: {
                        AppIcon.back.image
                            .font(.system(size: 20, weight: .semibold))
                            .foregroundStyle(AikuColor.onNav)
                            .frame(width: 44, height: 44)
                            .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(L10n.text("Back"))
                    .accessibilityIdentifier("error.help.page.back")
                    Text(verbatim: code.rawValue)
                        .font(.aiku(20, .bold))
                        .foregroundStyle(AikuColor.onNav)
                        .lineLimit(1)
                        .minimumScaleFactor(0.75)
                        .frame(maxWidth: .infinity, alignment: .leading)
                        .accessibilityAddTraits(.isHeader)
                    Button {
                        openURL(url)
                    } label: {
                        Text(L10n.text("Open in browser"))
                            .font(.aiku(13, .semibold))
                            .foregroundStyle(AikuColor.onNav)
                            .padding(.horizontal, 8)
                            .frame(minHeight: 44)
                            .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityIdentifier("error.help.page.browser")
                }
                .frame(minHeight: 44)
            }
            if hasFailed {
                InlineAlert(tone: .warn, title: "Couldn’t load the help page", message: "Check the connection, or open the page in the browser.") {
                    LinkButton("Open in browser", size: 13) { openURL(url) }
                        .accessibilityIdentifier("error.help.page.failed.browser")
                }
                .padding(16)
                Spacer(minLength: 0)
            } else {
                HelpWebView(url: url) { hasFailed = true }
            }
        }
        .background(AikuColor.bg.ignoresSafeArea())
    }
}

private struct HelpWebView: UIViewRepresentable {
    let url: URL
    let onFailure: () -> Void

    func makeUIView(context: Context) -> WKWebView {
        let webView = WKWebView()
        webView.navigationDelegate = context.coordinator
        webView.load(URLRequest(url: url))
        return webView
    }

    func updateUIView(_ webView: WKWebView, context: Context) {
        context.coordinator.onFailure = onFailure
    }

    func makeCoordinator() -> Coordinator {
        Coordinator(onFailure: onFailure)
    }

    final class Coordinator: NSObject, WKNavigationDelegate {
        var onFailure: () -> Void

        init(onFailure: @escaping () -> Void) {
            self.onFailure = onFailure
        }

        func webView(_ webView: WKWebView, didFailProvisionalNavigation navigation: WKNavigation!, withError error: Error) {
            if HelpPage.failsToLoad(after: error) {
                onFailure()
            }
        }
    }
}
