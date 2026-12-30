import SwiftUI

enum GoodsOutBacklogSegment: String, CaseIterable, Hashable {
    case deliveryNotes
    case sessions
    case pickers
    case packers

    @MainActor
    var title: String {
        switch self {
        case .deliveryNotes: L10n.text("Delivery notes")
        case .sessions: L10n.text("Sessions")
        case .pickers: L10n.text("Pickers")
        case .packers: L10n.text("Packers")
        }
    }
}

struct GoodsOutBacklogView: View {
    @Environment(AppRouter.self) private var router
    @Environment(Session.self) private var session
    @State private var segment: GoodsOutBacklogSegment = .deliveryNotes
    @State private var openPerson: GoodsOutBacklogPerson?
    private let store = GoodsOutStore.shared

    var body: some View {
        AppScreen(title: "Dispatching backlog", kicker: L10n.format("Goods out · %@", session.warehouseLabel)) {
            ModuleTabs(.goodsOut, current: .goodsOutBacklog)
        } content: {
            if store.isRemote {
                SegmentedControl(options: GoodsOutBacklogSegment.allCases, selection: $segment, title: \.title)
                switch segment {
                case .deliveryNotes:
                    channelCards
                    pickersNow
                    HelperText("Same as the web Dispatching backlog: one row per sales channel, counts by state. Tap a channel to open its delivery notes.")
                case .sessions:
                    sessions
                case .pickers:
                    pickersNow
                case .packers:
                    packers
                }
            } else {
                DispatchNoWarehouse()
                    .accessibilityIdentifier("goodsOut.noWarehouse")
            }
        }
        .loadsGoodsOut()
        .task(id: GoodsOutListLoadKey(query: GoodsOutListQuery(), warehouseID: store.warehouseID, isRemote: store.isRemote)) {
            await refresh()
        }
        .screenRefreshable {
            await refresh()
        }
        .liveReload(on: store.isRemote ? LiveChannelName.dispatchingBacklog(selectedOrganisationID: WarehouseStore.shared.selected?.organisation.id) : nil, events: LiveEventName.backlog) {
            await refresh()
        }
        .reloadOnReturnToApp { await refresh() }
        .aikuSheet(item: $openPerson) { shown in
            GoodsOutPersonSheet(person: shown.person, isPacker: shown.isPacker) { route in
                openPerson = nil
                route()
            } close: {
                openPerson = nil
            }
        }
    }

    private func refresh() async {
        guard store.isRemote else { return }
        async let personnel: Void = store.loadPersonnel()
        await store.loadBacklogCounts()
        await personnel
    }

    private func sessionAction(_ person: GoodsOutPersonActivity) -> (() -> Void)? {
        if let id = person.sessionID {
            return { router.open(DispatchRoute.pickingSessionID(id: id)) }
        }
        return person.sessionReference.map { reference in { router.open(DispatchRoute.pickingSession(reference: reference)) } }
    }

    private var pickerActivities: [GoodsOutPersonActivity] { store.pickersNow }

    private var packerActivities: [GoodsOutPersonActivity] { store.packersNow }

    @ViewBuilder
    private var channelCards: some View {
        let rows = store.backlogRows
        if let error = store.countsError, rows.isEmpty {
            GoodsOutLoadProblem(title: "Couldn’t load the backlog", problem: error) {
                Task { await store.loadBacklogCounts() }
            }
        } else if store.isRemote, store.counts == nil {
            GoodsOutSkeletonCard(rows: 2)
        } else if rows.isEmpty {
            EmptyState(icon: .backlog, title: "Nothing in the backlog", message: "Every delivery note has been dispatched.")
        }
        ForEach(rows) { row in
            GoodsOutBacklogChannelCard(row: row) {
                store.showChannel(row.channel)
                router.open(GoodsOutRoute.deliveryNotes)
            } onOpenState: { state in
                store.showBucket(state, channel: row.channel)
                router.open(GoodsOutRoute.deliveryNotes)
            }
        }
    }

    @ViewBuilder
    private var pickersNow: some View {
        let active = pickerActivities
        GoodsOutSectionTitle(title: "Pickers now")
        if let error = store.personnelError, active.isEmpty {
            GoodsOutLoadProblem(title: "Couldn’t load who is working", problem: error) {
                Task { await store.loadPersonnel() }
            }
        } else if active.isEmpty {
            EmptyState(icon: .person, title: "Nobody is picking", message: "Pickers appear here while they work.")
        } else {
            Card {
                ForEach(Array(active.enumerated()), id: \.element.id) { index, person in
                    if index > 0 {
                        RowDivider()
                    }
                    ListRow(
                        person.name,
                        subtitle: person.subtitle,
                        icon: .person,
                        showsChevron: true
                    ) {
                        openPerson = GoodsOutBacklogPerson(person: person, isPacker: false)
                    }
                }
            }
        }
    }

    @ViewBuilder
    private var sessions: some View {
        let withSessions = pickerActivities.filter { $0.sessionReference != nil }
        GoodsOutSectionTitle(title: "Picking sessions now")
        if withSessions.isEmpty {
            EmptyState(icon: .trolley, title: "No open picking sessions")
        } else {
            Card {
                ForEach(Array(withSessions.enumerated()), id: \.element.id) { index, person in
                    if index > 0 {
                        RowDivider()
                    }
                    if let reference = person.sessionReference {
                        ListRow(
                            reference,
                            subtitle: "\(person.name) · \(person.subtitle)",
                            icon: .trolley,
                            showsChevron: true
                        ) {
                            sessionAction(person)?()
                        }
                    }
                }
            }
        }
        AikuButton("All picking sessions", kind: .secondary) {
            router.open(DispatchRoute.pickingSessions)
        }
    }

    @ViewBuilder
    private var packers: some View {
        let packers = packerActivities
        GoodsOutSectionTitle(title: "Packers now")
        if packers.isEmpty {
            EmptyState(icon: .packed, title: "Nobody is packing", message: "Packers appear here while they work.")
        } else {
            Card {
                ForEach(Array(packers.enumerated()), id: \.element.id) { index, packer in
                    if index > 0 {
                        RowDivider()
                    }
                    ListRow(packer.name, subtitle: packer.subtitle, icon: .packed, showsChevron: true) {
                        openPerson = GoodsOutBacklogPerson(person: packer, isPacker: true)
                    }
                }
            }
        }
    }
}

struct GoodsOutBacklogPerson: Identifiable, Hashable {
    let person: GoodsOutPersonActivity
    let isPacker: Bool

    var id: String { "\(isPacker ? "packer" : "picker")-\(person.id)" }
}

private struct GoodsOutPersonSheet: View {
    @Environment(AppRouter.self) private var router
    let person: GoodsOutPersonActivity
    let isPacker: Bool
    let open: (@escaping () -> Void) -> Void
    let close: () -> Void

    private var isEmpty: Bool { person.sessions.isEmpty && person.deliveryNotes.isEmpty && person.trolleys.isEmpty }

    var body: some View {
        SheetScaffold(title: person.name, subtitle: isPacker ? "Packing now" : "Picking now") {
            if isEmpty {
                HelperText("Nothing assigned right now.")
            } else {
                Card {
                    ForEach(person.sessions) { session in
                        ListRow(session.reference, subtitle: "Picking session", icon: .trolley, showsChevron: true) {
                            open { router.open(DispatchRoute.pickingSessionID(id: session.id)) }
                        }
                        RowDivider()
                    }
                    ForEach(person.deliveryNotes) { note in
                        ListRow(note.reference, subtitle: "Delivery note", icon: .deliveryNote, showsChevron: true) {
                            open {
                                GoodsOutStore.shared.remember(id: note.id, reference: note.reference)
                                router.open(GoodsOutRoute.deliveryNoteID(id: note.id))
                            }
                        }
                        RowDivider()
                    }
                    ForEach(Array(person.trolleys.enumerated()), id: \.offset) { _, trolley in
                        ListRow(trolley, subtitle: "Trolley", icon: .trolley, iconTone: .neutral)
                        RowDivider()
                    }
                }
            }
        } footer: {
            AikuButton("Close", kind: .tertiary, action: close)
        }
    }
}

private struct GoodsOutBacklogChannelCard: View {
    let row: GoodsOutBacklogRow
    let onOpen: () -> Void
    let onOpenState: (GoodsOutDeliveryNoteState) -> Void

    private let columns = Array(repeating: GridItem(.flexible(), spacing: 6), count: 4)

    var body: some View {
        VStack(alignment: .leading, spacing: 10) {
            Button(action: onOpen) {
                HStack(spacing: 8) {
                    Text(row.channel.title)
                        .font(.aiku(15, .bold))
                        .foregroundStyle(AikuColor.text)
                    Spacer()
                    Text(L10n.format("Total %lld", row.total))
                        .font(.aiku(14, .semibold))
                        .foregroundStyle(AikuColor.text2)
                        .monospacedDigit()
                    AppIcon.chevronRight.image
                        .font(.system(size: 15, weight: .semibold))
                        .foregroundStyle(AikuColor.faint)
                }
                .frame(minHeight: 44)
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel("\(row.channel.title) delivery notes")
            .accessibilityIdentifier("goodsOut.backlog.\(row.channel.rawValue)")
            LazyVGrid(columns: columns, spacing: 6) {
                ForEach(GoodsOutDeliveryNoteState.backlogColumns, id: \.self) { state in
                    Button {
                        onOpenState(state)
                    } label: {
                        tile(value: row.count(state), label: state.title, tone: tone(for: state, count: row.count(state)))
                    }
                    .buttonStyle(.plain)
                    .accessibilityIdentifier("goodsOut.backlog.\(row.channel.rawValue).\(state.rawValue)")
                }
            }
        }
        .padding(.horizontal, 14)
        .padding(.top, 4)
        .padding(.bottom, 14)
        .frame(maxWidth: .infinity, alignment: .leading)
        .cardSurface()
    }

    private func tone(for state: GoodsOutDeliveryNoteState, count: Int) -> Tone {
        switch state {
        case .todo, .queued: .neutral
        case .waiting: count > 0 ? .warn : .neutral
        case .finalised: .success
        default: .info
        }
    }

    private func tile(value: Int, label: String, tone: Tone) -> some View {
        VStack(spacing: 2) {
            Text("\(value)")
                .font(.aiku(17, .bold))
                .foregroundStyle(tone == .neutral ? AikuColor.text2 : tone.foreground)
                .monospacedDigit()
            Text(label)
                .font(.aiku(10, .semibold))
                .foregroundStyle(AikuColor.text3)
                .lineLimit(1)
                .minimumScaleFactor(0.8)
        }
        .padding(.vertical, 8)
        .padding(.horizontal, 2)
        .frame(maxWidth: .infinity, minHeight: 44)
        .background(tone.background, in: RoundedRectangle(cornerRadius: 8))
        .contentShape(RoundedRectangle(cornerRadius: 8))
        .accessibilityElement(children: .combine)
    }
}
