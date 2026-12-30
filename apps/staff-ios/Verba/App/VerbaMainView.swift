import SwiftUI

struct VerbaMainView: View {
    @State private var router = AppRouter()
    @State private var toasts = ToastCenter()
    @State private var tabs = VerbaTabs()
    @State private var showsWhatsNew = false
    @Environment(Session.self) private var session
    @Environment(\.scenePhase) private var scenePhase
    @Environment(AuthStore.self) private var authStore
    private let store = VerbaStore.shared
    private let calls = VerbaCallCenter.shared
    private let push = VerbaPush.shared
    private let appLinks = AppLinkInbox.shared

    var body: some View {
        @Bindable var tabs = tabs
        NavigationStack(path: $router.path) {
            tabRoot
                .safeAreaInset(edge: .bottom, spacing: 0) { VerbaTabBar() }
                .toolbar(.hidden, for: .navigationBar)
                .navigationDestination(for: VerbaRoute.self) { route in
                    destination(route)
                        .toolbar(.hidden, for: .navigationBar)
                        .onAppear { CurrentScreen.name = String(describing: route) }
                }
                .navigationDestination(for: ShellRoute.self) { route in
                    AccountDestination(route: route)
                        .onAppear { CurrentScreen.name = String(describing: route) }
                }
        }
        .overlay(alignment: .top) {
            VStack(spacing: 8) {
                VerbaMinimisedCallBar()
                if !calls.isShowingCallScreen {
                    VerbaCallCards()
                }
            }
            .padding(.top, 58)
        }
        .overlay(alignment: .top) {
            if let toast = toasts.current {
                ToastView(message: toast, onAction: toasts.performAction, onDismiss: toasts.dismiss)
                    .padding(.horizontal, 16)
                    .transition(.move(edge: .top).combined(with: .opacity))
            }
        }
        .animation(.easeOut(duration: 0.2), value: toasts.current)
        .environment(router)
        .environment(toasts)
        .environment(tabs)
        .verbaSheet(isPresented: $tabs.showsMeMenu) {
            VerbaMeMenu()
                .environment(router)
                .environment(toasts)
                .environment(tabs)
        }
        .verbaSheet(isPresented: $tabs.showsStatus) {
            VerbaStatusSheet()
                .environment(tabs)
                .environment(toasts)
        }
        .verbaSheet(item: $tabs.profile) { target in
            VerbaProfileSheet(personID: target.id)
                .environment(router)
                .environment(tabs)
                .environment(toasts)
        }
        .sheet(isPresented: $showsWhatsNew) {
            VerbaWhatsNewSheet(onClose: { showsWhatsNew = false })
                .presentationDetents([.medium, .large])
                .presentationCornerRadius(16)
        }
        .task {
            await store.restoreSaved(userID: authStore.userID)
            await store.refresh()
            store.keepRecentChatsSaved()
            while !Task.isCancelled {
                try? await Task.sleep(for: .seconds(60))
                if !Task.isCancelled, VerbaAppState.isInFront {
                    await store.refreshPresence()
                }
            }
        }
        .onChange(of: scenePhase, initial: true) { _, phase in
            LiveUpdates.shared.setForeground(phase != .background)
        }
        .onChange(of: scenePhase) { _, phase in
            guard phase == .active else { return }
            store.savedReconnected()
            Task {
                await store.refresh()
                store.keepRecentChatsSaved()
                await calls.refreshLive()
                if store.loadProblem == nil {
                    showNumberOnIcon()
                }
            }
        }
        .onChange(of: authStore.isSignedIn, initial: true) { _, isSignedIn in
            LiveUpdates.shared.setSignedIn(isSignedIn)
            push.setSignedIn(isSignedIn)
            if !isSignedIn { push.showOnIcon(unread: 0) }
        }
        .onChange(of: store.iconNumber, initial: true) { _, _ in
            showNumberOnIcon()
        }
        .onChange(of: VerbaSettings.shared.showsUnreadOnIcon) { _, _ in
            showNumberOnIcon()
        }
        .task(id: push.opened) {
            guard let message = push.opened else { return }
            if message.isCall {
                await openCall(of: message)
            } else {
                await openChat(of: message)
            }
            if push.opened == message {
                push.opened = nil
            }
        }
        .task(id: appLinks.pending) {
            switch appLinks.pending {
            case .conversation(let ulid)?:
                await openLinkedConversation(ulid)
            case .meeting(let code)?:
                _ = appLinks.take()
                calls.joinMeeting(code: code)
            default:
                break
            }
        }
        .environment(\.openURL, OpenURLAction { url in
            guard case .meeting(let code)? = Self.meetingLink(in: url) else { return .systemAction }
            calls.joinMeeting(code: code)
            return .handled
        })
        .verbaLiveReload(on: store.liveChannels, events: VerbaLiveEvent.list, matching: { event in
            store.noteSavedSlackChange(event)
            return store.needsListReload(for: event)
        }) {
            await store.refreshAfterChange()
        }
        .verbaReconnect {
            store.savedReconnected()
            await store.refreshAfterChange()
            store.keepRecentChatsSaved()
            await calls.refreshLive()
        }
        .task(id: store.identity?.myUserID) {
            guard let userID = store.identity?.myUserID, userID > 0 else { return }
            await calls.refreshLive()
            for await event in LiveUpdates.shared.events(on: LiveChannelName.personal(userID: userID)) {
                switch event.event {
                case VerbaLiveEvent.call:
                    calls.receive(event)
                    Task { await store.loadCounts() }
                case VerbaLiveEvent.callSummaries:
                    store.applyCallSummaries(event)
                case VerbaLiveEvent.message:
                    store.noteArrival(event)
                    store.noteSavedChange(event)
                case VerbaLiveEvent.messageUpdated, VerbaLiveEvent.messageDeleted, VerbaLiveEvent.reaction, VerbaLiveEvent.translated:
                    store.noteSavedChange(event)
                case VerbaLiveEvent.slackDeskCounts:
                    store.noteDeskCounts(event)
                case VerbaLiveEvent.read:
                    store.noteReadElsewhere(event)
                default:
                    break
                }
            }
        }
        .onChange(of: calls.notice) { _, notice in
            guard let notice else { return }
            toasts.show(L10n.text(notice), tone: .info)
            calls.notice = nil
        }
        .task {
            guard VerbaSettings.shared.hasUnseenRelease else { return }
            try? await Task.sleep(for: .seconds(1))
            showsWhatsNew = true
        }
        .verbaCallPermissionAlert(isActive: !calls.isShowingCallScreen)
        .fullScreenCover(isPresented: callScreenShown) {
            VerbaCallScreen()
                .environment(toasts)
        }
        .onDisappear { VerbaStatusBar.show(onDarkHeader: false) }
        .onChange(of: session.profile.name, initial: true) { _, name in
            store.setMe(name: name)
        }
        .onChange(of: router.path.isEmpty ? tabs.selected : nil, initial: true) { _, section in
            if let section {
                CurrentScreen.name = "verba.\(section.rawValue)"
            }
        }
    }

    private func showNumberOnIcon() {
        if let number = store.iconNumber {
            push.showOnIcon(unread: number)
        }
    }

    private func openCall(of message: VerbaPushMessage) async {
        if store.identity == nil {
            await store.refresh()
        }
        let didRefresh = await calls.refreshLive()
        guard !Task.isCancelled else { return }
        if message.joinsMeeting, let ulid = message.callULID {
            calls.openPushedCall(ulid, didRefresh: didRefresh)
        } else if calls.isShowingCallScreen {
            return
        } else if message.conversationULID != nil {
            await openChat(of: message)
        } else {
            router.open(VerbaRoute.calls)
        }
    }

    private func openChat(of message: VerbaPushMessage) async {
        if store.chatID(for: message) == nil {
            await store.refresh()
        }
        guard !Task.isCancelled else { return }
        guard let chatID = store.chatID(for: message) else {
            toasts.show(store.loadProblem ?? L10n.text("It no longer exists"), tone: .danger)
            return
        }
        if let messageID = message.messageID, message.conversationULID != nil {
            store.jumpTargets[chatID] = messageID
        }
        if tabs.visibleChatID != chatID {
            router.open(VerbaRoute.chat(id: chatID))
        }
    }

    static func meetingLink(in url: URL) -> AppLink? {
        AppLinks.meetingLink(from: url, apiBaseURL: AppConfiguration.current.apiBaseURL)
            ?? AppLinks.link(from: url, openedIn: .verba, isDebug: AikuStaffApp.isDebugBuild).flatMap { link in
                if case .meeting = link { return link }
                return nil
            }
    }

    private func openLinkedConversation(_ ulid: String) async {
        var step = ConversationLinkStep.next(chatID: store.chatID(forULID: ulid), hasRefreshed: false)
        if step == .refresh {
            await store.refresh()
            step = ConversationLinkStep.next(chatID: store.chatID(forULID: ulid), hasRefreshed: true)
        }
        _ = appLinks.take()
        switch step {
        case .open(let chatID):
            router.backToRoot()
            router.open(VerbaRoute.chat(id: chatID))
        case .notFound:
            toasts.show(L10n.text("This conversation was not found."), tone: .warn)
        case .refresh:
            break
        }
    }

    private var callScreenShown: Binding<Bool> {
        Binding {
            calls.isShowingCallScreen
        } set: { isShown in
            guard !isShown else { return }
            if calls.cameraCheck != nil {
                calls.finishCameraCheck(withCamera: nil)
            } else if calls.active != nil {
                calls.minimise()
            } else if calls.incoming != nil {
                calls.decline()
            }
        }
    }

    @ViewBuilder
    private var tabRoot: some View {
        switch tabs.selected {
        case .home: VerbaHomeView()
        case .ops, .verbs, .desks: VerbaChatListView(section: tabs.selected)
        case .alerts: VerbaChatView(chatID: VerbaStore.alertsChatID, isTabRoot: true)
        }
    }

    @ViewBuilder
    private func destination(_ route: VerbaRoute) -> some View {
        switch route {
        case .chat(let id): VerbaChatView(chatID: id)
        case .thread(let chatID, let messageID): VerbaThreadView(chatID: chatID, messageID: messageID)
        case .search: VerbaSearchView()
        case .searchIn(let chatID): VerbaSearchView(chatID: chatID)
        case .settings: VerbaSettingsView()
        case .settingsPage(let page): VerbaSettingsPageView(page: page)
        case .activity: VerbaActivityView().safeAreaInset(edge: .bottom, spacing: 0) { VerbaTabBar() }
        case .calls: VerbaCallsView().safeAreaInset(edge: .bottom, spacing: 0) { VerbaTabBar() }
        case .notes: VerbaNotesView().safeAreaInset(edge: .bottom, spacing: 0) { VerbaTabBar() }
        }
    }
}
