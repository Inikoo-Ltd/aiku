import SwiftUI

struct SystemConflictsView: View {
    @Environment(AppRouter.self) private var router
    private let store = SystemSyncStore.shared
    private let offline = OfflineWork.shared

    var body: some View {
        AppScreen(title: "Resolve conflicts", kicker: "Offline & sync") {
            if let loadError = store.loadError, !store.hasLoaded {
                InlineAlert(tone: .danger, title: "Couldn’t load the actions that need you", problem: loadError) {
                    AikuButton("Try again", icon: .retry, kind: .tertiary, size: .regular, fullWidth: false) {
                        Task { await store.load() }
                    }
                }
            } else if !store.hasLoaded {
                Card {
                    SkeletonRow()
                    SkeletonRow()
                }
            } else if store.openOperations.isEmpty {
                EmptyState(icon: .checkDouble, title: "Nothing needs you", message: "Everything you did offline has been recorded.", actionTitle: "Open sync queue") {
                    router.open(SystemRoute.syncQueue)
                }
            } else {
                HelperText("These actions done offline could not be recorded exactly as you did them. Do what each one says, then mark it.")
                CardList(ConflictGroup.grouping(store.openOperations)) { group in
                    if let record = group.sharedRecord {
                        recordRow(record, lines: group.lines.count)
                    } else if let entry = group.lines.first {
                        openRow(entry)
                    }
                }
            }
            let settled = store.recentOperations.filter { !$0.isOpen }
            if !settled.isEmpty {
                SectionHeading("Recent")
                CardList(settled) { entry in
                    SystemConflictRow(entry: entry, note: nil, iconTone: .neutral, showsChevron: entry.canRollback) { open(entry) }
                }
            }
        }
        .offlineIndicatorHidesNeedYou()
        .screenRefreshable {
            await store.load()
        }
        .task(id: offline.needsYouCount) {
            await store.load()
        }
    }

    private func openRow(_ entry: OfflineOperationEntry) -> some View {
        SystemConflictRow(entry: entry, note: OfflineTexts.instruction(entry) ?? OfflineTexts.reason(entry.reason), iconTone: .warn, showsChevron: true) {
            open(entry)
        }
    }

    private func recordRow(_ record: OfflineRecordKey, lines: Int) -> some View {
        ListRow(
            store.title(of: record, downloaded: offline.downloaded),
            subtitle: L10n.format("%lld lines need you", lines),
            chips: [Chip(lines.grouped, .warn)],
            showsChevron: true,
            action: { router.open(SystemRoute.conflictRecord(type: record.type, id: record.id)) }
        ) {
            IconTile(.document, tone: .warn)
        } trailing: {
            EmptyView()
        }
        .accessibilityIdentifier("system.conflictRecord.\(record.type.rawValue).\(record.id)")
    }

    private func open(_ entry: OfflineOperationEntry) {
        if let key = entry.key {
            router.open(SystemRoute.conflict(reference: String(key)))
        }
    }
}

struct SystemConflictRow: View {
    let entry: OfflineOperationEntry
    let note: String?
    let iconTone: Tone
    let showsChevron: Bool
    let action: () -> Void

    var body: some View {
        let summary = ConflictDetails.summary(entry, lineWord: L10n.text("Line"))
        let itemText = summary.itemText
        ListRow(
            summary.record ?? entry.operationLabel,
            subtitle: note ?? (itemText == nil ? entry.labels.subtitle : nil),
            detail: itemText.map { Text(verbatim: $0) },
            chips: [OfflineTexts.state(entry)].compactMap { $0 },
            showsChevron: showsChevron,
            action: action
        ) {
            IconTile(entry.offlineOperation?.icon ?? .sync, tone: iconTone)
        } trailing: {
            EmptyView()
        }
    }
}
