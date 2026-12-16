import SwiftUI

struct VerbaLoadMoreRow: View {
    var title = "Show more"
    let isLoading: Bool
    var problem: String?
    let action: () -> Void

    var body: some View {
        VStack(spacing: 0) {
            if let problem {
                Text(verbatim: problem)
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.muted)
                    .multilineTextAlignment(.center)
                    .padding(.top, 10)
            }
            Button(action: action) {
                Group {
                    if isLoading {
                        ProgressView()
                    } else {
                        Text(L10n.text(title))
                            .font(.system(size: 13, weight: .bold))
                            .foregroundStyle(VerbaColor.textSoft)
                    }
                }
                .frame(maxWidth: .infinity, minHeight: 44)
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .disabled(isLoading)
        }
    }
}
