import SwiftUI

struct HrLoadMoreFooter: View {
    let pagination: HrPagination?
    let problem: LoadProblem?
    let loadMore: () async -> Void

    var body: some View {
        if let pagination, pagination.hasMore {
            if let problem {
                InlineAlert(tone: .danger, title: "Couldn’t load more", problem: problem) {
                    LinkButton("Try again", size: 13) { Task { await loadMore() } }
                }
                .accessibilityIdentifier("hr.loadMore.failed")
            } else {
                LoadMoreRow(page: pagination.currentPage) { await loadMore() }
                    .accessibilityIdentifier("hr.loadMore")
            }
        }
    }
}
