import SwiftUI

struct LoadMoreRow: View {
    let page: Int
    var accessibilityText = "Loading more…"
    let loadMore: () async -> Void
    @State private var isNearScreen = false

    var body: some View {
        let triggerLine = UIScreen.main.bounds.height + 240
        HStack(spacing: 8) {
            ProgressView()
            Text("Loading more…")
                .font(.aiku(13))
                .foregroundStyle(AikuColor.text3)
        }
        .frame(maxWidth: .infinity, minHeight: 44)
        .onGeometryChange(for: Bool.self) { proxy in
            proxy.frame(in: .global).minY < triggerLine
        } action: { isNear in
            isNearScreen = isNear
        }
        .task(id: LoadTrigger(isNearScreen: isNearScreen, page: page)) {
            guard isNearScreen else { return }
            await Task { await loadMore() }.value
        }
        .accessibilityElement(children: .combine)
        .accessibilityLabel(L10n.text(accessibilityText))
    }

    private struct LoadTrigger: Hashable {
        let isNearScreen: Bool
        let page: Int
    }
}
