import SwiftUI

struct SystemConflictRecordView: View {
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    @Environment(\.signOut) private var signOut
    private let store = SystemSyncStore.shared
    private let offline = OfflineWork.shared
    let record: OfflineRecordKey
    @State private var results: [ConflictLineResult] = []

    private var group: ConflictGroup {
        ConflictGroup(record: record, lines: store.openOperations.filter { $0.record?.key == record })
    }

    private var title: String {
        store.title(of: record, downloaded: offline.downloaded)
    }

    private var hasFooter: Bool {
        !results.isEmpty || !group.bulkResolutions.isEmpty
    }

    var body: some View {
        screen
            .offlineIndicatorHidesNeedYou()
            .screenRefreshable {
                guard results.isEmpty, store.resolvingAll == nil else { return }
                await store.load()
            }
            .task {
                if !store.hasLoaded {
                    await store.load()
                }
            }
    }

    @ViewBuilder
    private var screen: some View {
        if hasFooter {
            AppScreen(title: title, kicker: "Resolve conflicts") {
                content
            } footer: {
                footer
            }
        } else {
            AppScreen(title: title, kicker: "Resolve conflicts") {
                content
            }
        }
    }

    @ViewBuilder
    private var content: some View {
        if !results.isEmpty {
            lineResults
        } else if let problem = store.loadError, !store.hasLoaded {
            InlineAlert(title: "Couldn’t load the actions that need you", problem: problem) {
                LinkButton("Try again") {
                    Task { await store.load() }
                }
            }
        } else if !store.hasLoaded {
            Card {
                SkeletonRow()
                SkeletonRow()
            }
        } else if group.lines.isEmpty {
            EmptyState(icon: .checkDouble, title: "Nothing needs you", message: "Everything you did offline has been recorded.", actionTitle: "Back") {
                router.back()
            }
        } else {
            openLines
        }
    }

    @ViewBuilder
    private var openLines: some View {
        HelperText(L10n.format("%lld lines need you", group.lines.count))
        CardList(group.lines) { line in
            SystemConflictRow(entry: line, note: OfflineTexts.instruction(line) ?? OfflineTexts.reason(line.reason), iconTone: .warn, showsChevron: true) {
                if let key = line.key {
                    router.open(SystemRoute.conflict(reference: String(key)))
                }
            }
        }
        if !group.bulkResolutions.isEmpty {
            HelperText("The buttons below apply to every line of this record. To handle one line on its own, open it.")
        }
    }

    @ViewBuilder
    private var lineResults: some View {
        SectionHeading("What happened to each line")
        CardList(results) { result in
            ListRow(
                result.line.labels.title.isEmpty ? result.line.operationLabel : result.line.labels.title,
                subtitle: result.isResolved ? result.line.labels.subtitle : result.failure,
                icon: result.line.offlineOperation?.icon ?? .sync,
                iconTone: result.isResolved ? .success : .danger,
                chips: result.outcome.map { [OfflineTexts.state($0)].compactMap { $0 } } ?? [Chip("Not done", .danger)]
            )
        }
    }

    @ViewBuilder
    private var footer: some View {
        if !results.isEmpty {
            AikuButton("Back", kind: .tertiary) { router.back() }
                .accessibilityIdentifier("system.conflictRecord.back")
        } else {
            VStack(spacing: 8) {
                ForEach(OfflineResolution.footerButtons(group.bulkResolutions), id: \.resolution) { button in
                    let resolution = button.resolution
                    AikuButton(
                        L10n.format("%@ (all %lld lines)", L10n.text(resolution.label), group.lines.count),
                        look: button.look,
                        isLoading: store.resolvingAll == resolution
                    ) {
                        Task { await resolveAll(with: resolution) }
                    }
                    .disabled(store.resolvingAll != nil)
                    .accessibilityIdentifier("system.resolveAll.\(resolution.rawValue)")
                }
            }
        }
    }

    private func resolveAll(with resolution: OfflineResolution) async {
        guard let outcome = await store.resolveAll(record, with: resolution) else { return }
        switch outcome {
        case .sessionExpired:
            signOut()
        case .finished(let finished):
            let resolved = finished.filter(\.isResolved).count
            results = finished
            toasts.show(L10n.format("%lld of %lld lines resolved", resolved, finished.count), tone: resolved == finished.count ? .success : .danger)
            if resolved > 0 {
                offline.syncNow(.manual)
            }
        }
    }
}
