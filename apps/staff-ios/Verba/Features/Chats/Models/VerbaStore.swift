import Foundation
import Observation

@MainActor
@Observable
final class VerbaStore {
    private(set) static var shared = VerbaStore()

    nonisolated static let meID = 0
    nonisolated static let aikuID = -1
    nonisolated static let unknownID = -2
    nonisolated static let alertsChatID = "alerts"
    private static let deliveredBatch = 50

    nonisolated static func slackGuestID(for name: String) -> Int {
        let hash = name.unicodeScalars.reduce(5381) { ($0 &* 33 &+ Int($1.value)) % 1_000_000 }
        return -1000 - hash
    }

    var people: [VerbaPerson] = [VerbaPerson(id: meID, name: "", handle: "", isOnline: true)]
    var typists: [String: [Int: VerbaTypist]] = [:]
    private var lastTypingSent: [String: Date] = [:]
    var chats: [VerbaChat] = []
    var messages: [String: [VerbaMessage]] = [:]
    var threadReplies: [Int: [VerbaMessage]] = [:]
    var threadParents: [Int: VerbaMessage] = [:]
    var threadProblems: [Int: String] = [:]
    var threadCursors: [Int: String] = [:]
    var writeProblem: VerbaWriteProblem?
    var workingCards: Set<Int> = []
    var pinnedMessages: [String: [VerbaMessage]] = [:]
    var pinnedProblems: [String: String] = [:]
    var jumpTargets: [String: Int] = [:]
    var firstNewMessageIDs: [String: Int] = [:]
    var activity: [VerbaActivityItem] = []
    var calls: [VerbaCallEntry] = []
    var searchResults: [(chatID: String, message: VerbaMessage)] = []
    var isSearching = false
    var searchProblem: String?
    var isLoadingOlderDeskResults = false
    private(set) var deskSearch: DeskSearch?

    struct DeskSearch: Equatable {
        let query: String
        let filters: [URLQueryItem]
        let cursor: String
    }
    var activityProblem: String?
    var callsProblem: String?
    var hasLoadedActivity = false
    var hasLoadedCalls = false
    private(set) var activityUnread = 0
    private(set) var missedCalls = 0
    private(set) var callSummariesUnread = 0
    private(set) var directSlack: [String: VerbaDirectSlack] = [:]
    private(set) var teamIDs: Set<Int> = []
    private(set) var listedDesks: [VerbaAPIListedDesk] = []
    private(set) var deskListed: [String: Bool] = [:]
    private(set) var deskTopics: [String: String] = [:]
    private(set) var deskPurposes: [String: String] = [:]
    private(set) var deskInvitees: [String: [VerbaSlackInvitee]] = [:]
    private(set) var deskWriteReasons: [String: String] = [:]
    private(set) var deskOptions: [String: VerbaAPISlackDeskOptions] = [:]
    private(set) var directGaps: [String: VerbaAPIDirectGaps] = [:]
    private var slackIDByUserID: [Int: String]?
    var callsEnabled = true
    private(set) var opsJoin: VerbaOpsJoin?
    private(set) var directJoin: VerbaDirectJoin?
    private(set) var hubJoin: VerbaHubJoin?
    private(set) var joinWebURL: URL?
    var wallpaperPatterns: [VerbaAPIWallpaperPattern] = []
    private var isWallpaperSeasonSeen = false
    var wallpaperColours: [VerbaAPIWallpaperColour] = []
    var stories: [VerbaStory] = []
    var recentPeopleIDs: [Int] = []
    var homeStarredPeopleIDs: [Int] = []
    private(set) var activityKind = "all"
    var homePeopleChats: [Int: String] = [:]
    var hasLoadedHome = false
    var homeProblem: String?
    var scheduled: [VerbaScheduledMessage] = []
    var scheduledProblem: String?
    private var accountTimeZone: TimeZone?
    var everyoneQuestion: VerbaEveryoneQuestion?
    @ObservationIgnored private var keptWork: [VerbaWritingPlace: VerbaUnsentWork] = [:]
    @ObservationIgnored private var outgoingByID: [Int: VerbaOutgoing] = [:]
    @ObservationIgnored private var scheduleAttempt: (message: [String], key: String)?
    var myStatusEmoji: String?
    var myStatusText: String?
    private(set) var nicknames: [Int: String] = [:]
    private(set) var recordChips: [String: [VerbaRecordChip]] = [:]
    private(set) var recordCards: [String: VerbaRecordCard] = [:]
    private var ownNames: [Int: String] = [:]
    private var nextMessageID = -1

    var isLoading = false
    var hasLoaded = false
    var loadProblem: String?
    var deskDirectory: [VerbaDeskListing] = []
    var canCreateDesks = false
    var isVerbaAdmin: Bool { canCreateDesks }
    var aikuUserID: Int?
    var deskDirectoryProblem: String?
    var loadingChatIDs: Set<String> = []
    var chatProblems: [String: String] = [:]
    var deskCanWrite: [String: Bool] = [:]
    private var slackWrites: [String: VerbaAPISlackWrite] = [:]
    private var slackMentionables: [String: [VerbaMentionable]] = [:]
    private var slackChannelMentionables: [String: [VerbaMentionable]] = [:]
    private(set) var settingsProblem: VerbaWriteProblem?
    private(set) var chatCategories: [VerbaChatCategory] = []
    private(set) var categoriesProblem: VerbaWriteProblem?
    private var confirmedCategories: [VerbaChatCategory] = []
    private var categoriesTask: Task<Void, Never>?
    private var waitingCategorySaves = 0
    private var accountSettings: VerbaAPISettings?
    private var settingsTask: Task<Void, Never>?
    private var settingsChanges = 0
    private var waitingSettingsChanges = 0
    private(set) var keptUnreadChatID: String?
    private var keptUnreadMessageID: Int?
    private(set) var histories: [String: VerbaHistory] = [:]
    private(set) var loadingOlderChatIDs: Set<String> = []
    private(set) var olderProblemChatIDs: Set<String> = []
    private(set) var nextActivityBefore: String?
    private(set) var nextCallsPage: Int?
    private(set) var callsQuery = ""
    private(set) var callsMissedOnly = false
    private(set) var isLoadingMoreActivity = false
    private(set) var isLoadingMoreCalls = false
    private(set) var loadMoreProblem: String?
    private(set) var identity: VerbaRemoteIdentity?
    private var participants: [String: [VerbaAPIParticipant]] = [:]
    private var starredKeys: [String] = []
    private var mutedDeskIDs: [Int] = []
    private var countedSlackMessageKeys: [String] = []
    private var deskMuteTask: Task<Void, Never>?
    private var waitingDeskMuteSaves = 0
    private var deskMuteChanges = 0
    private(set) var slackLiveChannels: [String] = []
    private var latestSlackTS: [String: String] = [:]
    private var slackDirectChannelIDs: [Int: Int] = [:]
    private var threadsReadIn: String?
    private(set) var draftPlaceKeys: Set<String> = []
    private var unreadByHand: Set<String> = []
    private(set) var openChatID: String?
    private(set) var openThreadChatID: String?
    @ObservationIgnored private var openThreadID: Int?
    private var slackTSByMessageID: [Int: String] = [:]
    private let api = VerbaAPI()
    private(set) var savedOnlyChatIDs: Set<String> = []
    private let savedChats = VerbaSavedChats.shared
    @ObservationIgnored private var lastSavedLists: VerbaSavedLists?
    @ObservationIgnored private var keepingTask: Task<Void, Never>?
    @ObservationIgnored private var unchangedTask: Task<Void, Never>?
    @ObservationIgnored private var fetchAgainTasks: [String: Task<Void, Never>] = [:]
    @ObservationIgnored private var fetchedForSaving: [String: VerbaFetchedChat] = [:]
    @ObservationIgnored private var hasReconnected = false

    private var refreshTask: Task<Void, Never>?
    @ObservationIgnored private var refreshStartedAt = Date.distantPast
    @ObservationIgnored private var needsAnotherRefresh = false
    @ObservationIgnored private var isForgotten = false

    func restoreSaved(userID: Int?) async {
        guard let userID, userID > 0, identity == nil else { return }
        guard let lists = await savedChats.lists(of: userID), identity == nil, !isForgotten else { return }
        lastSavedLists = lists
        apply(settings: lists.settings, conversations: lists.conversations, coworkers: lists.coworkers, desks: lists.desks, slackDirectUnread: lists.slackDirectUnread, deskMuteChangesBefore: deskMuteChanges)
        hasLoaded = true
    }

    func savedReconnected() {
        keepingTask?.cancel()
        keepingTask = nil
        unchangedTask?.cancel()
        fetchAgainTasks.values.forEach { $0.cancel() }
        fetchAgainTasks = [:]
        hasReconnected = true
        let saved = savedChats
        Task { await saved.stopFollowingAll() }
    }

    func keepRecentChatsSaved() {
        guard identity != nil, !isForgotten else { return }
        let spread: Duration = hasReconnected ? .milliseconds(Int.random(in: 0..<VerbaRecentChats.reconnectSpreadMilliseconds)) : .zero
        keepRecentChats(after: VerbaRecentChats.firstAfter + spread)
        if hasReconnected {
            unchangedTask?.cancel()
            unchangedTask = Task {
                try? await Task.sleep(for: VerbaRecentChats.firstAfter + spread + .seconds(VerbaRecentChats.unchangedAgainAfter))
                guard !Task.isCancelled else { return }
                keepRecentChats(after: .zero)
            }
        }
    }

    private func keepRecentChats(after wait: Duration, attempt: Int = 0) {
        keepingTask?.cancel()
        keepingTask = Task {
            try? await Task.sleep(for: wait)
            guard !Task.isCancelled, !isForgotten else { return }
            let startedAt = Date()
            let following = await savedChats.followedKeys()
            let wanted = VerbaRecentChats.due(chats, fetched: fetchedForSaving, following: following, now: startedAt)
            var outcomes: [String: VerbaChatFetch] = [:]
            for start in stride(from: 0, to: wanted.count, by: VerbaRecentChats.atOnce) {
                let ids = wanted[start..<min(start + VerbaRecentChats.atOnce, wanted.count)].map(\.id)
                let pair = await withTaskGroup(of: (String, VerbaChatFetch).self) { group in
                    for id in ids {
                        group.addTask { (id, await self.fetchForSaving(id)) }
                    }
                    var all: [(String, VerbaChatFetch)] = []
                    for await each in group {
                        all.append(each)
                    }
                    return all
                }
                pair.forEach { outcomes[$0.0] = $0.1 }
                guard !Task.isCancelled, !isForgotten, !pair.contains(where: { $0.1 == .unreachable }) else { break }
            }
            guard !Task.isCancelled, !isForgotten else { return }
            for chat in wanted where outcomes[chat.id] == .done {
                if let key = VerbaSavedPlace.key(ulid: chat.ulid, channelID: chat.slackChannelID) {
                    fetchedForSaving[key] = VerbaFetchedChat(newest: chat.lastMessageAt, at: startedAt)
                }
            }
            outcomes.filter { $0.value == .overtaken }.keys.forEach(fetchAgainSoon)
            keepingTask = nil
            let hasFailed = outcomes.values.contains { $0 == .failed || $0 == .unreachable }
            if hasFailed, attempt < VerbaRecentChats.retryAfter.count {
                keepRecentChats(after: VerbaRecentChats.retryAfter[attempt], attempt: attempt + 1)
            }
        }
    }

    private func fetchAgainSoon(_ chatID: String) {
        fetchAgainTasks[chatID]?.cancel()
        fetchAgainTasks[chatID] = Task {
            try? await Task.sleep(for: VerbaRecentChats.fetchAgainAfter)
            guard !Task.isCancelled, !isForgotten else { return }
            let outcome = await fetchForSaving(chatID)
            fetchAgainTasks[chatID] = nil
            switch outcome {
            case .done:
                break
            case .overtaken:
                fetchAgainSoon(chatID)
            case .failed, .unreachable:
                guard let chat = chat(chatID), let key = VerbaSavedPlace.key(ulid: chat.ulid, channelID: chat.slackChannelID) else { return }
                await savedChats.stopFollowing(key)
                fetchedForSaving[key] = nil
                if keepingTask == nil {
                    keepRecentChats(after: VerbaRecentChats.retryAfter[0], attempt: 1)
                }
            }
        }
    }

    private func fetchForSaving(_ chatID: String) async -> VerbaChatFetch {
        guard let chat = chat(chatID), let userID = identity?.myUserID, openChatID != chatID, !loadingChatIDs.contains(chatID),
              let key = VerbaSavedPlace.key(ulid: chat.ulid, channelID: chat.slackChannelID) else { return .done }
        let newest = chat.lastMessageAt
        let changesBefore = await savedChats.changes(of: key)
        do {
            if let channelID = chat.slackChannelID {
                let answer = try await api.slackMessages(channelID: channelID)
                guard !isForgotten, self.chat(chatID) != nil else { return .done }
                guard await savedChats.changes(of: key) == changesBefore else { return .overtaken }
                await savedChats.keepDesk(answer, in: key, of: userID, newest: newest, isOpened: false)
            } else if let ulid = chat.ulid {
                let api = api
                async let slackAnswer = !chat.sharesSlack ? nil : try? api.directSlackMessages(ulid: ulid)
                let page = try await api.messages(ulid: ulid)
                let slackPage = await slackAnswer
                guard !isForgotten, self.chat(chatID) != nil else { return .done }
                guard await savedChats.changes(of: key) == changesBefore else { return .overtaken }
                await savedChats.keepVerba(page, isWholeChat: page.count < VerbaHistory.pageSize, slack: slackPage, in: key, of: userID, newest: newest, isOpened: false)
            }
            return .done
        } catch where error.isCancellation {
            return .done
        } catch {
            if VerbaRecentChats.isRefusal(error) {
                await savedChats.forget([key])
                return .done
            }
            return error as? APIError == .offline ? .unreachable : .failed
        }
    }

    func noteSavedChange(_ event: LiveEvent) {
        guard !isForgotten, let userID = identity?.myUserID else { return }
        let payload = VerbaLiveEvent.payload(event)
        guard let ulid = payload["conversation_ulid"] as? String, let key = VerbaSavedPlace.key(ulid: ulid, channelID: nil) else { return }
        let saved = savedChats
        if event.event == VerbaLiveEvent.messageDeleted {
            if let messageID = payload["id"] as? Int {
                Task { await saved.removeVerba(messageID, in: key, of: userID) }
            }
            return
        }
        let message = Self.decoded(VerbaAPIMessage.self, from: payload)
        let isNew = event.event == VerbaLiveEvent.message
        Task {
            let isFollowing = await saved.isFollowing(key)
            if let message {
                await saved.arrived(verba: message, in: key, of: userID)
            }
            guard let chatID = ulidToChatID[ulid] else { return }
            if message == nil ? isFollowing : isNew && !isFollowing {
                fetchAgainSoon(chatID)
            }
        }
    }

    func noteSavedSlackChange(_ event: LiveEvent) {
        guard event.event == VerbaLiveEvent.slackMessage, !isForgotten, let userID = identity?.myUserID else { return }
        let payload = VerbaLiveEvent.payload(event)
        guard let channelID = payload["channel_id"] as? Int else { return }
        let desk = chats.first { $0.slackChannelID == channelID }
        let direct = chats.first { $0.slackChannelID == nil && directSlack[$0.id]?.channelID == channelID }
        guard let chat = desk ?? direct, let key = VerbaSavedPlace.key(ulid: chat.ulid, channelID: chat.slackChannelID) else { return }
        let saved = savedChats
        let kind = payload["kind"] as? String
        if kind == "deleted" {
            if let ts = payload["ts"] as? String {
                Task { await saved.removeSlack(ts, in: key, of: userID) }
            }
            return
        }
        let isInThread = (payload["in_thread"] as? Bool) == true || (payload["in_thread"] as? String) == "true"
        let isNewInStream = kind == "new" && !isInThread
        let message = Self.decoded(VerbaAPISlackMessage.self, from: payload["message"])
        Task {
            let isFollowing = await saved.isFollowing(key)
            if isNewInStream, desk != nil, VerbaRecentChats.isKept(chat), !isFollowing {
                fetchAgainSoon(chat.id)
            }
            guard let message else {
                if isFollowing {
                    fetchAgainSoon(chat.id)
                }
                return
            }
            if desk != nil {
                await saved.arrived(desk: message, in: key, of: userID)
            } else {
                await saved.arrived(directSlack: message, in: key, of: userID)
            }
        }
    }

    private static func decoded<Value: Decodable>(_ type: Value.Type, from payload: Any?) -> Value? {
        guard let payload, JSONSerialization.isValidJSONObject(payload), let data = try? JSONSerialization.data(withJSONObject: payload) else { return nil }
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        return try? decoder.decode(Value.self, from: data)
    }

    private func keepSavedOlder(verba page: [VerbaAPIMessage], before: Int?, desk deskPage: [VerbaAPISlackMessage], deskBefore: String?, directSlack slackPage: [VerbaAPISlackMessage], slackBefore: String?, of chat: VerbaChat) {
        guard !isForgotten, let userID = identity?.myUserID, let key = VerbaSavedPlace.key(ulid: chat.ulid, channelID: chat.slackChannelID) else { return }
        let saved = savedChats
        Task {
            if !page.isEmpty {
                await saved.keepOlder(verba: page, before: before, in: key, of: userID)
            }
            if !deskPage.isEmpty {
                await saved.keepOlder(desk: deskPage, before: deskBefore, in: key, of: userID)
            }
            if !slackPage.isEmpty {
                await saved.keepOlder(directSlack: slackPage, before: slackBefore, in: key, of: userID)
            }
        }
    }

    private func showSaved(_ chat: VerbaChat, identity: VerbaRemoteIdentity) async {
        guard let key = VerbaSavedPlace.key(ulid: chat.ulid, channelID: chat.slackChannelID),
              let saved = await savedChats.chat(key, of: identity.myUserID), !saved.isEmpty,
              messages[chat.id] == nil, !isForgotten else { return }
        if chat.slackChannelID != nil {
            var guests: [Int: VerbaPerson] = [:]
            let list = deskRows(saved.deskMessages, identity: identity, guests: &guests)
            remember(Array(guests.values))
            var history = VerbaHistory(cursor: nil, hasOlder: false, isSlackChat: true)
            history.oldestDate = saved.deskMessages.compactMap { VerbaHistory.slackDate($0.ts) }.min()
            show(list, history: history, in: chat.id)
            if let channel = saved.deskChannel {
                update(chat.id) {
                    $0.topic = channel.topic ?? channel.purpose ?? $0.topic
                    $0.memberCount = channel.memberCount ?? $0.memberCount
                    $0.bookmarks = (channel.bookmarks ?? []).map(VerbaBookmark.init)
                }
            }
        } else if let ulid = chat.ulid {
            let rows = verbaRows(saved.messages, identity: identity, participants: participants[ulid] ?? [])
            var history = VerbaHistory(oldestID: saved.messages.map(\.id).min(), hasOlder: false)
            history.oldestDate = saved.messages.compactMap { VerbaRemote.date($0.createdAt) }.min()
            show(rows + directSlackRows(saved.directSlack, in: chat.id, identity: identity), history: history, in: chat.id)
        }
        savedOnlyChatIDs.insert(chat.id)
    }

    private func keepSaved(verba page: [VerbaAPIMessage], slack: VerbaAPIDirectSlackPage?, of chatID: String) {
        guard !isForgotten, let userID = identity?.myUserID, let chat = chat(chatID),
              let key = VerbaSavedPlace.key(ulid: chat.ulid, channelID: chat.slackChannelID) else { return }
        let saved = savedChats
        let newest = chat.lastMessageAt
        fetchedForSaving[key] = VerbaFetchedChat(newest: newest, at: Date())
        Task { await saved.keepVerba(page, isWholeChat: page.count < VerbaHistory.pageSize, slack: slack, in: key, of: userID, newest: newest, isOpened: true) }
    }

    private func keepSaved(desk answer: VerbaAPISlackMessages, of chatID: String) {
        guard !isForgotten, let userID = identity?.myUserID, let chat = chat(chatID),
              let key = VerbaSavedPlace.key(ulid: chat.ulid, channelID: chat.slackChannelID) else { return }
        let saved = savedChats
        let newest = chat.lastMessageAt
        fetchedForSaving[key] = VerbaFetchedChat(newest: newest, at: Date())
        Task { await saved.keepDesk(answer, in: key, of: userID, newest: newest, isOpened: true) }
    }

    private func forgetSaved(_ chatID: String) {
        guard let chat = chat(chatID), let key = VerbaSavedPlace.key(ulid: chat.ulid, channelID: chat.slackChannelID) else { return }
        let saved = savedChats
        Task { await saved.forget([key]) }
    }

    private func keepSavedLists(settings: VerbaAPISettings, conversations: [VerbaAPIConversation], coworkers: [VerbaAPICoworker], desks: VerbaAPISlackDesks?, directUnread: [Int: VerbaAPISlackDirectUnread]?) {
        let quietCoworkers = coworkers.map { coworker in
            var kept = coworker
            kept.slackActive = nil
            return kept
        }
        let lists = VerbaSavedLists(
            userID: settings.userId,
            settings: settings,
            conversations: conversations,
            coworkers: coworkers.isEmpty ? lastSavedLists?.coworkers ?? [] : quietCoworkers,
            desks: desks ?? lastSavedLists?.desks,
            slackDirectUnread: directUnread ?? lastSavedLists?.slackDirectUnread
        )
        lastSavedLists = lists
        let saved = savedChats
        Task {
            await saved.keepLists(lists)
            await saved.forget(VerbaRecentChats.unlisted(in: await saved.chats(of: lists.userID), conversations: conversations, desks: desks))
        }
    }

    static func forgetSignedInPerson() {
        shared.forgetSignedInWork()
        shared = VerbaStore()
    }

    func refresh() async {
        if let refreshTask {
            await refreshTask.value
            return
        }
        let task = Task {
            repeat {
                needsAnotherRefresh = false
                refreshStartedAt = Date()
                await performRefresh()
            } while needsAnotherRefresh
            refreshTask = nil
        }
        refreshTask = task
        await task.value
    }

    func refreshAfterChange() async {
        if refreshTask != nil, Date().timeIntervalSince(refreshStartedAt) > Self.freshRefreshSeconds {
            needsAnotherRefresh = true
        }
        await refresh()
    }

    private static let freshRefreshSeconds: TimeInterval = 0.5

    func refreshPresence() async {
        guard identity != nil, refreshTask == nil, let answer = try? await api.coworkers(), !isForgotten else { return }
        applyPresence(answer.me)
        let now = Date()
        let fresh = Dictionary((answer.data ?? []).map { ($0.id, VerbaRemote.person($0, now: now)) }, uniquingKeysWith: { first, _ in first })
        let shown = people.map { person in
            guard let coworker = fresh[person.id] else { return person }
            var updated = person
            updated.isOnline = coworker.isOnline
            updated.statusEmoji = coworker.statusEmoji
            updated.statusText = coworker.statusText
            updated.statusUntil = coworker.statusUntil
            updated.quietUntil = coworker.quietUntil
            updated.leaveUntil = coworker.leaveUntil
            return updated
        }
        if shown != people {
            people = shown
        }
    }

    private func performRefresh() async {
        guard !isForgotten else { return }
        isLoading = true
        defer { isLoading = false }
        let changesBefore = settingsChanges
        let deskMuteChangesBefore = deskMuteChanges
        let startedAt = refreshStartedAt
        do {
            async let settingsAnswer = api.settings()
            async let conversationsAnswer = api.conversations()
            async let coworkersAnswer = api.coworkers()
            async let desksAnswer = try? api.slackDesks()
            async let directUnreadAnswer = try? api.slackDirectUnread()
            async let countsAnswer = try? api.unreadCounts()
            let settings = try await settingsAnswer
            applyAccountSettings(settings, askedAfter: changesBefore)
            let conversations = try await conversationsAnswer
            let coworkersReply = try? await coworkersAnswer
            let coworkers = coworkersReply?.data ?? []
            if let reply = coworkersReply {
                applyPresence(reply.me)
            }
            let desks = await desksAnswer
            let directUnread = await directUnreadAnswer
            let counts = await countsAnswer
            guard !isForgotten else { return }
            apply(settings: settings, conversations: conversations, coworkers: coworkers, desks: desks, slackDirectUnread: directUnread, deskMuteChangesBefore: deskMuteChangesBefore)
            keepSavedLists(settings: settings, conversations: conversations, coworkers: coworkers, desks: desks, directUnread: directUnread)
            if let counts {
                apply(counts: counts)
            }
            loadProblem = nil
            hasLoaded = true
            if desks != nil, directUnread != nil {
                VerbaPush.shared.clearDeliveredAndRead(shownBefore: startedAt)
            }
            await acknowledgeDelivery()
        } catch where error.isCancellation {
            return
        } catch {
            loadProblem = error.localizedDescription
        }
    }

    func loadAccountSettings() async {
        let changesBefore = settingsChanges
        guard let settings = try? await api.settings(), !isForgotten else { return }
        wallpaperPatterns = settings.wallpaper?.patterns ?? wallpaperPatterns
        wallpaperColours = settings.wallpaper?.colours ?? wallpaperColours
        applyAccountSettings(settings, askedAfter: changesBefore)
    }

    func changeSetting(_ change: VerbaAccountChange) {
        VerbaSettings.shared.apply(change)
        settingsChanges += 1
        waitingSettingsChanges += 1
        let previous = settingsTask
        settingsTask = Task {
            await previous?.value
            do {
                accountSettings = try await api.updateSettings(change)
            } catch {
                settingsProblem = VerbaWriteProblem(text: error.localizedDescription)
            }
            waitingSettingsChanges -= 1
            if waitingSettingsChanges == 0, !isForgotten, let accountSettings {
                VerbaSettings.shared.applyAccount(accountSettings)
            }
        }
    }

    private func applyAccountSettings(_ settings: VerbaAPISettings, askedAfter changes: Int) {
        guard !isForgotten else { return }
        accountTimeZone = settings.timezone.flatMap(TimeZone.init(identifier:)) ?? accountTimeZone
        guard changes == settingsChanges, waitingSettingsChanges == 0 else { return }
        accountSettings = settings
        VerbaSettings.shared.applyAccount(settings)
    }

    private func acknowledgeDelivery() async {
        let waiting = chats.filter { $0.unread > 0 }.compactMap(\.ulid)
        for start in stride(from: 0, to: waiting.count, by: Self.deliveredBatch) {
            try? await api.markDelivered(ulids: Array(waiting[start..<min(start + Self.deliveredBatch, waiting.count)]))
        }
    }

    private func apply(settings: VerbaAPISettings, conversations: [VerbaAPIConversation], coworkers: [VerbaAPICoworker], desks: VerbaAPISlackDesks?, slackDirectUnread: [Int: VerbaAPISlackDirectUnread]?, deskMuteChangesBefore: Int) {
        let identity = VerbaRemoteIdentity(myUserID: settings.userId, languageID: settings.languageId)
        if self.identity?.myUserID != identity.myUserID {
            draftPlaceKeys = Self.savedDraftPlaceKeys(of: identity.myUserID)
        }
        self.identity = identity
        starredKeys = settings.starred ?? []
        let isDeskMuteAnswerFresh = deskMuteChangesBefore == deskMuteChanges && waitingDeskMuteSaves == 0
        if isDeskMuteAnswerFresh {
            mutedDeskIDs = settings.mutedDesks ?? []
        }
        confirmedCategories = settings.categories ?? confirmedCategories
        if waitingCategorySaves == 0 {
            chatCategories = confirmedCategories
        }
        canCreateDesks = desks?.isVerbaAdmin ?? false
        aikuUserID = desks?.aikuUserId
        listedDesks = desks?.slackListedChannels ?? listedDesks
        if !coworkers.isEmpty {
            teamIDs = Set(coworkers.filter { $0.inTeam == true }.map { identity.local($0.id) })
        }
        slackLiveChannels = ([desks?.slackLiveChannel].compactMap { $0 } + (desks?.slackLiveTeamChannels ?? [])).map { "private-\($0)" }
        callsEnabled = settings.callsEnabled ?? true
        opsJoin = VerbaOpsJoin(settings.join)
        directJoin = VerbaDirectJoin(settings.join)
        hubJoin = VerbaHubJoin(settings.join)
        joinWebURL = settings.join?.webUrl.flatMap(URL.init(string:))
        wallpaperPatterns = settings.wallpaper?.patterns ?? wallpaperPatterns
        isWallpaperSeasonSeen = false
        wallpaperColours = settings.wallpaper?.colours ?? wallpaperColours
        let starred = Set(starredKeys)
        let now = Date()
        var known: [Int: VerbaPerson] = [:]
        for person in people where person.isGuest || person.id < Self.aikuID {
            var guest = person
            guest.name = ownNames[person.id] ?? person.name
            known[person.id] = guest
        }
        for coworker in coworkers {
            known[coworker.id] = VerbaRemote.person(coworker, now: now)
        }
        for conversation in conversations {
            participants[conversation.ulid] = conversation.participants ?? []
            for participant in conversation.participants ?? [] where known[identity.local(participant.id)].map(\.isGuest) ?? true {
                known[identity.local(participant.id)] = VerbaRemote.person(participant, identity: identity)
            }
        }
        var me = person(Self.meID) ?? VerbaPerson(id: Self.meID, name: "", handle: "", isOnline: true)
        if me.name.isEmpty, let name = settings.chatName, !name.isEmpty {
            me.name = name
        }
        me.isOnline = true
        me.statusEmoji = myStatusEmoji
        me.statusText = myStatusText
        known[Self.meID] = me
        people = known.values.sorted { $0.id == Self.meID ? true : $1.id == Self.meID ? false : $0.name < $1.name }
        let conversationChats = conversations.compactMap { VerbaRemote.chat($0, identity: identity, starred: starred) }
        let deskChats = (desks?.slackChannels ?? []).map { VerbaRemote.chat($0, isPrivate: false, starred: starred) }
            + (desks?.slackPrivateChannels ?? []).map { VerbaRemote.chat($0, isPrivate: true, starred: starred) }
        let peopleWithVerbaDM = Set(conversationChats.compactMap(\.directPersonID))
        if desks != nil || slackDirectUnread != nil {
            var channelIDs: [Int: Int] = [:]
            for channel in desks?.slackDirectChannels ?? [] {
                if let userID = channel.otherUserId {
                    channelIDs[identity.local(userID)] = channel.id
                }
            }
            for (userID, direct) in slackDirectUnread ?? [:] {
                if let channelID = direct.channelId {
                    channelIDs[identity.local(userID)] = channelID
                }
            }
            slackDirectChannelIDs = channelIDs
        }
        let slackDirectChats = (desks?.slackDirectChannels ?? [])
            .filter { $0.otherUserId.map { !peopleWithVerbaDM.contains(identity.local($0)) } ?? true }
            .map { VerbaRemote.directChat($0, identity: identity, starred: starred) }
        var seen = Set<String>()
        let earlier = Dictionary(chats.filter(\.isSlack).map { ($0.id, $0) }, uniquingKeysWith: { first, _ in first })
        let slackChats = desks == nil ? chats.filter(\.isSlack) : deskChats + slackDirectChats
        let earlierSlackUnread = Dictionary(chats.map { ($0.id, $0.slackUnread) }, uniquingKeysWith: { first, _ in first })
        chats = (conversationChats + slackChats)
            .filter { seen.insert($0.id).inserted }
            .map { chat in earlier[chat.id].map(chat.keepingLoadedDetails) ?? chat }
        let mutedDesks = Set(mutedDeskIDs)
        for index in chats.indices where chats[index].canMuteDesk {
            guard let channelID = chats[index].slackChannelID else { continue }
            if mutedDesks.contains(channelID) {
                chats[index].isMuted = true
            } else if !isDeskMuteAnswerFresh {
                chats[index].isMuted = false
            }
        }
        let slackUnreadByPerson = Dictionary((slackDirectUnread ?? [:]).map { (identity.local($0.key), $0.value.count ?? 0) }, uniquingKeysWith: +)
        for index in chats.indices {
            guard let personID = chats[index].directPersonID else { continue }
            let slackUnread = (slackDirectUnread == nil ? earlierSlackUnread[chats[index].id] : slackUnreadByPerson[personID]) ?? 0
            guard slackUnread > 0 else { continue }
            chats[index].unread += slackUnread
            chats[index].slackUnread = slackUnread
            chats[index].badge += slackUnread
        }
        ownNames = Dictionary(people.map { ($0.id, $0.name) }, uniquingKeysWith: { first, _ in first })
        applyNicknames(settings.nicknames ?? [:])
    }

    func ownName(of personID: Int) -> String? {
        nicknames[personID] == nil ? nil : ownNames[personID]
    }

    func setNickname(_ nickname: String?, for personID: Int) async throws {
        let trimmed = nickname?.trimmingCharacters(in: .whitespacesAndNewlines)
        let saved = try await api.setNickname(userID: personID, nickname: trimmed?.isEmpty == false ? trimmed : nil)
        applyNicknames(saved)
    }

    private func applyNicknames(_ stored: [String: String]) {
        let fresh = Dictionary(stored.compactMap { key, value in Int(key).map { ($0, value) } }, uniquingKeysWith: { first, _ in first })
        let touched = Set(nicknames.keys).union(fresh.keys)
        nicknames = fresh
        for personID in touched {
            guard let ownName = ownNames[personID] else { continue }
            let shown = fresh[personID] ?? ownName
            if let index = people.firstIndex(where: { $0.id == personID }) {
                people[index].name = shown
            }
            for index in chats.indices {
                if case .direct(let otherID) = chats[index].kind, otherID == personID {
                    chats[index].title = shown
                }
            }
        }
    }

    func leaversWithChats() async throws -> [VerbaAPILeaverWithChats] {
        try await api.leaversWithChats()
    }

    func archiveChats(of leaver: VerbaAPILeaverWithChats) async throws {
        try await api.archiveLeaverChats(userID: leaver.id)
        await refresh()
    }

    func shownName(of leaver: VerbaAPILeaverWithChats) -> String {
        nicknames[leaver.id] ?? leaver.name
    }

    func shownName(for name: String) -> String {
        guard !nicknames.isEmpty else { return name }
        let owners = ownNames.filter { $0.value == name }.map(\.key)
        guard owners.count == 1, let nickname = nicknames[owners[0]] else { return name }
        return nickname
    }

    func shownNames(in names: String) -> String {
        guard !nicknames.isEmpty else { return names }
        return names.components(separatedBy: ", ").map(shownName(for:)).joined(separator: ", ")
    }

    private func remember(_ guests: [VerbaPerson]) {
        for guest in guests where person(guest.id) == nil {
            var known = guest
            known.isGuest = true
            known.name = nicknames[guest.id] ?? guest.name
            ownNames[guest.id] = guest.name
            people.append(known)
        }
    }

    private func verbaMessage(_ row: VerbaAPIMessage, identity: VerbaRemoteIdentity, participants: [VerbaAPIParticipant]) -> VerbaMessage {
        if let userID = row.userId, let name = row.userName, !name.isEmpty {
            remember([VerbaPerson(id: identity.local(userID), name: name, handle: VerbaRemote.handle(of: name), isOnline: false)])
        }
        var message = VerbaRemote.message(row, identity: identity, participants: participants)
        if let quote = message.quote, let userID = row.replyTo?.userId, let nickname = nicknames[userID] {
            message.quote = VerbaQuote(author: nickname, text: quote.text, messageID: quote.messageID)
        }
        return message
    }

    func openedChat(_ chatID: String) {
        openChatID = chatID
        threadsReadIn = nil
        VerbaPush.shared.clearDelivered(for: chatID)
    }

    func returnedToChat() {
        threadsReadIn = nil
    }

    func closedChat(_ chatID: String) {
        if openChatID == chatID {
            openChatID = nil
        }
    }

    func openedThread(of messageID: Int, in chatID: String) {
        openThreadChatID = chatID
        openThreadID = messageID
    }

    func closedThread(of messageID: Int, in chatID: String) {
        if openThreadChatID == chatID, openThreadID == messageID {
            openThreadChatID = nil
            openThreadID = nil
        }
    }

    func isThreadOnScreen(_ threadTS: String?, in chatID: String) -> Bool {
        guard let threadTS, openThreadChatID == chatID, let openThreadID else { return false }
        return slackTSByMessageID[openThreadID] == threadTS
    }

    func isOnScreen(_ chatID: String) -> Bool {
        openChatID == chatID || openThreadChatID == chatID
    }

    private func isLookedAt(_ chatID: String) -> Bool {
        openChatID == chatID && VerbaAppState.isInFront
    }

    func loadMessages(_ chatID: String) async {
        guard let chat = chat(chatID), let identity, !loadingChatIDs.contains(chatID) else { return }
        loadingChatIDs.insert(chatID)
        defer { loadingChatIDs.remove(chatID) }
        var isSlackHalfShown = !chat.sharesSlack
        if messages[chatID] == nil {
            await showSaved(chat, identity: identity)
        }
        do {
            if let channelID = chat.slackChannelID {
                let answer = try await api.slackMessages(channelID: channelID)
                var guests: [Int: VerbaPerson] = [:]
                let list = deskRows(answer.data ?? [], identity: identity, guests: &guests)
                remember(Array(guests.values))
                var history = VerbaHistory(cursor: answer.nextCursor, hasOlder: answer.nextCursor != nil, isSlackChat: true)
                history.oldestDate = (answer.data ?? []).compactMap { VerbaHistory.slackDate($0.ts) }.min()
                show(list, history: history, in: chatID)
                markFirstNew(in: chatID, after: answer.channel?.lastReadTs)
                deskCanWrite[chatID] = answer.channel?.write?.allowed ?? false
                keepWrite(answer.channel?.write, of: chatID)
                deskListed[chatID] = answer.channel?.isListed
                deskOptions[chatID] = answer.channel?.options
                deskTopics[chatID] = answer.channel?.topic ?? ""
                deskPurposes[chatID] = answer.channel?.purpose ?? ""
                deskWriteReasons[chatID] = answer.channel?.write?.standIn == true ? nil : answer.channel?.write?.reason
                deskInvitees[chatID] = (answer.channel?.write?.people ?? []).filter { !$0.id.hasPrefix("!") }.map { VerbaSlackInvitee(id: $0.id, name: $0.label ?? "") }
                directGaps[chatID] = answer.channel?.directGaps
                update(chatID) {
                    $0.topic = answer.channel?.topic ?? answer.channel?.purpose ?? $0.topic
                    $0.memberCount = answer.channel?.memberCount ?? $0.memberCount
                    $0.bookmarks = (answer.channel?.bookmarks ?? []).map(VerbaBookmark.init)
                    if let channel = answer.channel {
                        $0.wallpaper = VerbaChatWallpaper(channel.wallpaper, isSet: channel.wallpaperIsSet)
                    }
                }
                if let newest = (answer.data ?? []).compactMap(\.ts).max() {
                    latestSlackTS[chatID] = newest
                }
                keepSaved(desk: answer, of: chatID)
            } else if let ulid = chat.ulid, keptUnreadChatID == chatID, let loaded = messages[chatID], let newestID = loaded.filter({ !$0.isSlack && $0.id > 0 }).map(\.id).max() {
                let members = participants[ulid] ?? []
                let known = Set(loaded.map(\.id))
                let arrived = try await api.messages(ulid: ulid, afterID: newestID)
                    .filter { ($0.parentId == nil || $0.replyTo != nil) && !known.contains($0.id) }
                    .map { VerbaDatedMessage(date: VerbaRemote.date($0.createdAt), message: verbaMessage($0, identity: identity, participants: members)) }
                histories[chatID]?.remember(arrived)
                messages[chatID] = loaded + arrived.map(\.message)
            } else if let ulid = chat.ulid {
                let api = api
                async let slackAnswer = !chat.sharesSlack ? nil : try? api.directSlackMessages(ulid: ulid)
                let answer = try await api.messages(ulid: ulid)
                let members = participants[ulid] ?? []
                let slackPage = await slackAnswer
                isSlackHalfShown = slackPage != nil || !chat.sharesSlack
                let slackRows = directSlackRows(slackPage, in: chatID, identity: identity)
                var history = VerbaHistory(oldestID: answer.map(\.id).min(), hasOlder: answer.count >= VerbaHistory.pageSize)
                history.oldestDate = answer.compactMap { VerbaRemote.date($0.createdAt) }.min()
                history.recordSlack(slackPage)
                show(verbaRows(answer, identity: identity, participants: members) + slackRows, history: history, in: chatID)
                keepSaved(verba: answer, slack: slackPage, of: chatID)
            }
            savedOnlyChatIDs.remove(chatID)
            chatProblems[chatID] = nil
            if keptUnreadChatID != chatID, isLookedAt(chatID) {
                markSeen(chatID, includingSlack: isSlackHalfShown)
            }
            Task { await loadRecords(chatID) }
        } catch where error.isCancellation {
            return
        } catch {
            if VerbaRecentChats.isRefusal(error) {
                forgetSaved(chatID)
            }
            chatProblems[chatID] = error.localizedDescription
        }
    }

    private func show(_ page: [VerbaDatedMessage], history fresh: VerbaHistory, in chatID: String) {
        var history = fresh
        history.remember(page)
        var shown = page.map(\.message)
        if let earlier = histories[chatID], earlier.isExtended, let kept = earlier.olderThanPage(fresh, pageIDs: Set(shown.map(\.id)), in: messages[chatID] ?? []) {
            history = earlier
            history.remember(page)
            shown = kept + shown
        }
        histories[chatID] = history
        messages[chatID] = history.ordered(shown) + unsentRows(in: messages[chatID])
    }

    func sendingNote(in chatID: String, threadOf parentID: Int? = nil) -> String? {
        let list = parentID.map { threadReplies[$0] ?? [] } ?? messages[chatID] ?? []
        let sending = list.filter { $0.delivery == .sending && $0.id < 0 }.compactMap(\.attachment)
        return VerbaSendingNote.key(sending: sending).map(L10n.text)
    }

    private func unsentRows(in list: [VerbaMessage]?) -> [VerbaMessage] {
        (list ?? []).filter { outgoingByID[$0.id] != nil && ($0.delivery == .sending || $0.delivery == .failed) }
    }

    private func keepWrite(_ write: VerbaAPISlackWrite?, of chatID: String) {
        slackWrites[chatID] = write
        slackMentionables[chatID] = (write?.people ?? []).compactMap { person in
            guard let label = person.label, !label.isEmpty else { return nil }
            return VerbaMentionable(id: person.id, label: label)
        }
        slackChannelMentionables[chatID] = (write?.channels ?? []).compactMap { channel in
            guard let label = channel.label, !label.isEmpty, !channel.id.isEmpty else { return nil }
            return VerbaMentionable(id: VerbaSlackMentions.channelPrefix + channel.id, label: label)
        }
    }

    private func verbaRows(_ answer: [VerbaAPIMessage], identity: VerbaRemoteIdentity, participants: [VerbaAPIParticipant]) -> [VerbaDatedMessage] {
        answer.filter { $0.parentId == nil || $0.replyTo != nil }
            .map { VerbaDatedMessage(date: VerbaRemote.date($0.createdAt), message: verbaMessage($0, identity: identity, participants: participants)) }
    }

    private func deskRows(_ rows: [VerbaAPISlackMessage], identity: VerbaRemoteIdentity, guests: inout [Int: VerbaPerson]) -> [VerbaDatedMessage] {
        for row in rows {
            if let ts = row.ts {
                slackTSByMessageID[row.id] = ts
            }
        }
        var mapped: [VerbaDatedMessage] = []
        for row in rows.sorted(by: { ($0.ts ?? "", $0.id) < ($1.ts ?? "", $1.id) }) {
            if let message = VerbaRemote.slackMessage(row, identity: identity, people: &guests) {
                mapped.append(VerbaDatedMessage(date: VerbaHistory.slackDate(row.ts), message: message))
            }
        }
        return mapped
    }

    func startFromNewestPage(_ chatID: String) {
        histories[chatID]?.isExtended = false
        firstNewMessageIDs[chatID] = nil
    }

    func reveal(_ messageID: Int, in chatID: String) async -> Bool {
        for _ in 0..<50 where messages[chatID] == nil {
            try? await Task.sleep(for: .milliseconds(200))
        }
        var pages = 0
        while message(messageID, in: chatID) == nil, histories[chatID]?.canLoadOlder == true, pages < Self.pagesToFind {
            let loaded = messages[chatID]?.count ?? 0
            await loadOlderMessages(chatID)
            if (messages[chatID]?.count ?? 0) == loaded { break }
            pages += 1
        }
        return message(messageID, in: chatID) != nil
    }

    private static let pagesToFind = 40

    private func markFirstNew(in chatID: String, after lastReadTS: String?) {
        guard firstNewMessageIDs[chatID] == nil else { return }
        guard let lastReadTS, !lastReadTS.isEmpty else {
            firstNewMessageIDs[chatID] = 0
            return
        }
        let first = (messages[chatID] ?? []).first { row in
            row.authorID != Self.meID && (slackTSByMessageID[row.id] ?? "") > lastReadTS
        }
        firstNewMessageIDs[chatID] = first?.id ?? 0
    }

    private static let draftPrefix = "verba.desk-draft."

    func unsentWork(in place: VerbaWritingPlace) -> VerbaUnsentWork {
        if let kept = keptWork[place] { return kept }
        guard let userID = identity?.myUserID, userID > 0, let key = draftKey(place) else { return VerbaUnsentWork() }
        let defaults = UserDefaults.standard
        if let legacyText = defaults.string(forKey: key) {
            let legacyMentions = defaults.data(forKey: Self.mentionsKey(key)).flatMap { try? JSONDecoder().decode([VerbaMentionable].self, from: $0) } ?? []
            let work = VerbaUnsentWork(text: legacyText, mentions: legacyMentions)
            Self.storeDraft(work, key: key, userID: userID)
            return work
        }
        guard let sealedText = defaults.data(forKey: key),
              let textData = VerbaDraftSeal.opened(sealedText, for: userID) else { return VerbaUnsentWork() }
        let mentions = defaults.data(forKey: Self.mentionsKey(key))
            .flatMap { VerbaDraftSeal.opened($0, for: userID) }
            .flatMap { try? JSONDecoder().decode([VerbaMentionable].self, from: $0) }
        return VerbaUnsentWork(text: String(decoding: textData, as: UTF8.self), mentions: mentions ?? [])
    }

    func keepUnsentWork(_ work: VerbaUnsentWork, in place: VerbaWritingPlace) {
        keptWork[place] = work.isEmpty ? nil : work
        if work.hasText != draftPlaceKeys.contains(place.key) {
            if work.hasText {
                draftPlaceKeys.insert(place.key)
            } else {
                draftPlaceKeys.remove(place.key)
            }
        }
        guard let userID = identity?.myUserID, userID > 0, let key = draftKey(place) else { return }
        Self.storeDraft(work, key: key, userID: userID)
    }

    private static func storeDraft(_ work: VerbaUnsentWork, key: String, userID: Int) {
        let defaults = UserDefaults.standard
        if work.hasText, let sealedText = VerbaDraftSeal.sealed(Data(work.text.utf8), for: userID) {
            defaults.set(sealedText, forKey: key)
        } else {
            defaults.removeObject(forKey: key)
        }
        if work.hasText, !work.mentions.isEmpty, let mentions = try? JSONEncoder().encode(work.mentions), let sealedMentions = VerbaDraftSeal.sealed(mentions, for: userID) {
            defaults.set(sealedMentions, forKey: mentionsKey(key))
        } else {
            defaults.removeObject(forKey: mentionsKey(key))
        }
    }

    func hasDraft(in chat: VerbaChat) -> Bool {
        let key = VerbaWritingPlace.chat(chat.id).key
        return draftPlaceKeys.contains { $0 == key || $0.hasPrefix(key + ".thread.") }
    }

    var peopleWithDraft: Set<Int> {
        Set(chats.filter { !$0.isNotes && hasDraft(in: $0) }.compactMap { $0.directPersonID ?? ($0.kind == .slackDirect ? $0.otherPersonID : nil) })
    }

    func takeSlackDirectDraft(into chatID: String) {
        guard let personID = chat(chatID)?.directPersonID, let channelID = slackDirectChannelIDs[personID] else { return }
        let slackPlace = VerbaWritingPlace.chat("slack-\(channelID)")
        let left = unsentWork(in: slackPlace)
        guard left.hasText, !unsentWork(in: .chat(chatID)).hasText else { return }
        keepUnsentWork(VerbaUnsentWork(text: left.text, mentions: left.mentions), in: .chat(chatID))
        keepUnsentWork(VerbaUnsentWork(), in: slackPlace)
    }

    private static func savedDraftPlaceKeys(of userID: Int) -> Set<String> {
        let prefix = "\(draftPrefix)\(userID)."
        return Set(UserDefaults.standard.dictionaryRepresentation().keys
            .filter { $0.hasPrefix(prefix) && !$0.hasSuffix(".mentions") }
            .map { String($0.dropFirst(prefix.count)) })
    }

    private func draftKey(_ place: VerbaWritingPlace) -> String? {
        guard let userID = identity?.myUserID, userID > 0 else { return nil }
        return "\(Self.draftPrefix)\(userID).\(place.key)"
    }

    private static func mentionsKey(_ draftKey: String) -> String {
        draftKey + ".mentions"
    }

    func forgetSignedInWork() {
        isForgotten = true
        refreshTask?.cancel()
        keepingTask?.cancel()
        unchangedTask?.cancel()
        fetchAgainTasks.values.forEach { $0.cancel() }
        savedOnlyChatIDs = []
        lastSavedLists = nil
        let saved = savedChats
        Task { await saved.erase() }
        let defaults = UserDefaults.standard
        for key in defaults.dictionaryRepresentation().keys where key.hasPrefix(Self.draftPrefix) {
            defaults.removeObject(forKey: key)
        }
        VerbaDraftSeal.forgetAllKeys()
        keptWork = [:]
        draftPlaceKeys = []
        outgoingByID = [:]
        scheduleAttempt = nil
        everyoneQuestion = nil
        messages = [:]
        threadReplies = [:]
        threadCursors = [:]
        histories = [:]
        directSlack = [:]
        slackWrites = [:]
        slackMentionables = [:]
        slackChannelMentionables = [:]
        scheduled = []
        accountTimeZone = nil
        identity = nil
        chats = []
        people = [VerbaPerson(id: Self.meID, name: "", handle: "", isOnline: true)]
        nicknames = [:]
        ownNames = [:]
        teamIDs = []
        typists = [:]
        participants = [:]
        pinnedMessages = [:]
        activity = []
        calls = []
        searchResults = []
        stories = []
        recentPeopleIDs = []
        homeStarredPeopleIDs = []
        homePeopleChats = [:]
        listedDesks = []
        deskDirectory = []
        directGaps = [:]
        recordChips = [:]
        recordCards = [:]
        chatCategories = []
        myStatusEmoji = nil
        myStatusText = nil
        activityUnread = 0
        missedCalls = 0
        callSummariesUnread = 0
        slackLiveChannels = []
        hasLoaded = false
        hasLoadedHome = false
        hasLoadedActivity = false
        hasLoadedCalls = false
    }

    var scheduleTimeZone: TimeZone {
        accountTimeZone ?? .current
    }

    func goesToSlack(_ chatID: String, parentID: Int? = nil) -> Bool {
        guard let chat = chat(chatID) else { return false }
        if chat.isSlack { return true }
        return parentID == nil && chat.sharesSlack && directSlack[chatID]?.sendsToSlack == true
    }

    func mentionables(in chatID: String, parentID: Int? = nil) -> [VerbaMentionable]? {
        goesToSlack(chatID, parentID: parentID) ? slackMentionables[chatID] ?? [] : nil
    }

    func channelMentionables(in chatID: String, parentID: Int? = nil) -> [VerbaMentionable] {
        goesToSlack(chatID, parentID: parentID) ? slackChannelMentionables[chatID] ?? [] : []
    }

    func textLimit(in chatID: String, parentID: Int? = nil) -> VerbaTextLimit {
        goesToSlack(chatID, parentID: parentID) ? .slack : .verba
    }

    func fileCountLimit(in chatID: String, parentID: Int? = nil) -> Int {
        goesToSlack(chatID, parentID: parentID) ? VerbaUploadFile.slackFileCount : VerbaUploadFile.verbaFileCount
    }

    func sizeProblem(of file: VerbaPendingFile, in chatID: String, parentID: Int? = nil) -> String? {
        let limit = goesToSlack(chatID, parentID: parentID) ? slackByteLimit(in: chatID) : file.upload.verbaByteLimit
        guard file.upload.data.count > limit else { return nil }
        return L10n.format("%@ is too big to send. The limit is %lld MB.", file.upload.name, limit / 1_048_576)
    }

    func filesProblem(_ files: [VerbaPendingFile], in chatID: String, parentID: Int? = nil) -> String? {
        let limit = fileCountLimit(in: chatID, parentID: parentID)
        guard files.count <= limit else { return L10n.format("Up to %lld files in one message.", limit) }
        for file in files {
            if let problem = sizeProblem(of: file, in: chatID, parentID: parentID) { return problem }
        }
        return nil
    }

    func attach(_ files: [VerbaPendingFile], leftOut: Int, unreadable: Int, to work: inout VerbaUnsentWork, in chatID: String, parentID: Int? = nil) -> String? {
        let limit = fileCountLimit(in: chatID, parentID: parentID)
        var problems: [String] = []
        var missing = leftOut
        if unreadable > 0 {
            problems.append(L10n.format("Not added, could not be read: %lld.", unreadable))
        }
        for file in files {
            if let problem = sizeProblem(of: file, in: chatID, parentID: parentID) {
                problems.append(problem)
            } else if work.files.count < limit {
                work.files.append(file)
            } else {
                missing += 1
            }
        }
        if missing > 0 {
            problems.append(L10n.format("Not added: %lld. A message takes up to %lld files.", missing, limit))
        }
        return problems.isEmpty ? nil : problems.joined(separator: " ")
    }

    private func slackByteLimit(in chatID: String) -> Int {
        let write = slackWrites[chatID]
        return max(write?.maxFileBytes ?? VerbaUploadFile.slackFileBytes, write?.maxLargeFileBytes ?? 0)
    }

    func asksEveryone(_ outgoing: VerbaOutgoing, in chatID: String, parentID: Int? = nil) -> Bool {
        goesToSlack(chatID, parentID: parentID) && VerbaSlackMentions.asksEveryone(outgoing.slackText, memberCount: slackWrites[chatID]?.memberCount)
    }

    func loadOlderMessages(_ chatID: String) async {
        guard let chat = chat(chatID), let identity, !loadingOlderChatIDs.contains(chatID) else { return }
        loadingOlderChatIDs.insert(chatID)
        olderProblemChatIDs.remove(chatID)
        defer { loadingOlderChatIDs.remove(chatID) }
        while loadingChatIDs.contains(chatID) {
            try? await Task.sleep(for: .milliseconds(200))
        }
        guard let start = histories[chatID], start.canLoadOlder else { return }
        do {
            var next = start
            var rows: [VerbaDatedMessage] = []
            var guests: [Int: VerbaPerson] = [:]
            var olderVerba: [VerbaAPIMessage] = []
            var olderDesk: [VerbaAPISlackMessage] = []
            var olderSlack: [VerbaAPISlackMessage] = []
            let deskBefore = (messages[chatID] ?? []).compactMap { slackTSByMessageID[$0.id] }.min()
            if let channelID = chat.slackChannelID {
                let answer = try await api.slackMessages(channelID: channelID, cursor: start.cursor)
                olderDesk = answer.data ?? []
                rows = deskRows(answer.data ?? [], identity: identity, guests: &guests)
                next.cursor = answer.nextCursor
                next.hasOlder = answer.nextCursor != nil
            } else if let ulid = chat.ulid, start.loadsSlackNext {
                let page = try await api.directSlackMessages(ulid: ulid, beforeTS: start.slackOldestTS)
                olderSlack = page.messages ?? []
                rows = directSlackMessages(page.messages ?? [], identity: identity, guests: &guests)
                next.recordSlack(page)
            } else if let ulid = chat.ulid {
                let answer = try await api.messages(ulid: ulid, beforeID: start.oldestID)
                olderVerba = answer
                rows = verbaRows(answer, identity: identity, participants: participants[ulid] ?? [])
                next.oldestID = answer.map(\.id).min() ?? start.oldestID
                next.oldestDate = answer.compactMap { VerbaRemote.date($0.createdAt) }.min() ?? start.oldestDate
                next.hasOlder = answer.count >= VerbaHistory.pageSize
                if keptUnreadChatID == chatID {
                    _ = try? await api.markUnread(ulid: ulid, messageID: keptUnreadMessageID)
                }
            }
            guard let current = histories[chatID], start.startsWhere(current) else { return }
            remember(Array(guests.values))
            next.dates = current.dates
            next.remember(rows)
            next.isExtended = true
            let loaded = messages[chatID] ?? []
            let known = Set(loaded.map(\.id))
            let older = rows.map(\.message).filter { !known.contains($0.id) }
            histories[chatID] = next
            messages[chatID] = next.ordered(older + loaded)
            keepSavedOlder(verba: olderVerba, before: start.oldestID, desk: olderDesk, deskBefore: deskBefore, directSlack: olderSlack, slackBefore: start.slackOldestTS, of: chat)
            Task { await loadRecords(chatID, only: older) }
        } catch {
            if !error.isCancellation {
                olderProblemChatIDs.insert(chatID)
            }
        }
    }

    private func directSlackRows(_ page: VerbaAPIDirectSlackPage?, in chatID: String, identity: VerbaRemoteIdentity) -> [VerbaDatedMessage] {
        guard let page else { return [] }
        let rows = page.messages ?? []
        keepWrite(page.channel?.write, of: chatID)
        directSlack[chatID] = VerbaDirectSlack(
            channelID: page.channel?.id,
            sendsToSlack: page.sendsTo == "slack",
            canSend: page.channel?.write?.canSend ?? false,
            writeReason: page.channel?.write?.reason,
            lastReadTS: page.channel?.lastReadTs,
            newestTS: rows.compactMap(\.ts).max()
        )
        var guests: [Int: VerbaPerson] = [:]
        let mapped = directSlackMessages(rows, identity: identity, guests: &guests)
        remember(Array(guests.values))
        return mapped
    }

    private func directSlackMessages(_ rows: [VerbaAPISlackMessage], identity: VerbaRemoteIdentity, guests: inout [Int: VerbaPerson]) -> [VerbaDatedMessage] {
        var mapped: [VerbaDatedMessage] = []
        for row in rows {
            guard let slackMessage = VerbaRemote.slackMessage(row, identity: identity, people: &guests) else { continue }
            var message = slackMessage
            message = VerbaMessage(
                id: VerbaDirectSlack.messageID(row.id),
                authorID: message.authorID,
                day: message.day,
                time: message.time,
                body: message.body,
                attachment: message.attachment,
                reactions: message.reactions,
                note: message.note,
                isPinned: message.isPinned,
                isEdited: message.isEdited,
                imageURL: message.imageURL,
                fileURL: message.fileURL,
                voiceURL: message.voiceURL,
                isSlack: true
            )
            message.isGap = slackMessage.isGap
            message.isChangeable = slackMessage.isChangeable
            message.isSystem = slackMessage.isSystem
            message.hasAudioFile = slackMessage.hasAudioFile
            if let ts = row.ts {
                slackTSByMessageID[message.id] = ts
            }
            mapped.append(VerbaDatedMessage(date: VerbaRemote.date(row.sentAt), message: message))
        }
        return mapped
    }

    func isAboutDirectSlack(_ chatID: String, _ event: LiveEvent) -> Bool {
        guard let channelID = directSlack[chatID]?.channelID else { return false }
        return (VerbaLiveEvent.payload(event)["channel_id"] as? Int) == channelID
    }

    func needsListReload(for event: LiveEvent) -> Bool {
        guard event.event == VerbaLiveEvent.slackMessage else { return true }
        guard let myUserID = identity?.myUserID, let message = VerbaLiveSlackMessage(payload: VerbaLiveEvent.payload(event), myUserID: myUserID) else { return true }
        guard message.movesCounts else { return false }
        guard message.isNew, let index = chats.firstIndex(where: { $0.isDesk && $0.slackChannelID == message.channelID }) else { return true }
        guard !countedSlackMessageKeys.contains(message.key) else { return false }
        countedSlackMessageKeys.append(message.key)
        if countedSlackMessageKeys.count > VerbaLiveSlackCount.rememberedKeys {
            countedSlackMessageKeys.removeFirst(countedSlackMessageKeys.count - VerbaLiveSlackCount.rememberedKeys)
        }
        let chat = chats[index]
        let isBeingRead = isLookedAt(chat.id) && keptUnreadChatID != chat.id
        let counted = VerbaLiveSlackCount.counted(chat, message: message, myUserID: myUserID, isBeingRead: isBeingRead)
        if counted != chat {
            chats[index] = counted
        }
        return false
    }

    func recordChips(for messageID: Int, in chatID: String) -> [VerbaRecordChip] {
        recordChips[recordKey(messageID, in: chatID)] ?? []
    }

    func recordCards(for message: VerbaMessage, in chatID: String) -> [VerbaRecordCard] {
        let chipReferences = Set(recordChips(for: message.id, in: chatID).map(\.reference))
        var seen = Set<String>()
        let cards = VerbaRecordLinks.urls(in: message.body, webBase: VerbaRecordLinks.webBase)
            .compactMap { recordCards[$0] }
            .filter { !($0.isTicketOrTask && chipReferences.contains($0.title)) }
            .filter { seen.insert("\($0.kind):\($0.title)").inserted }
        return Array(cards.prefix(VerbaRecordLinks.cardsPerMessage))
    }

    func loadRecords(_ chatID: String, only: [VerbaMessage]? = nil) async {
        guard let chat = chat(chatID), let list = only ?? messages[chatID] else { return }
        let source = chat.isSlack ? "slack" : "verba"
        let base = VerbaRecordLinks.webBase
        var urls: [String] = []
        for message in list {
            for url in VerbaRecordLinks.urls(in: message.body, webBase: base) where !urls.contains(url) {
                urls.append(url)
            }
        }
        async let chips: Void = loadRecordChips(list.map(\.id).filter { $0 > 0 }, source: source, in: chatID)
        async let cards: Void = loadRecordCards(urls)
        _ = await (chips, cards)
    }

    private func loadRecordChips(_ ids: [Int], source: String, in chatID: String) async {
        let api = api
        for start in stride(from: 0, to: ids.count, by: VerbaRecordLinks.idsPerRequest) {
            let batch = Array(ids[start..<min(start + VerbaRecordLinks.idsPerRequest, ids.count)])
            guard let answer = try? await api.recordLinks(source: source, messageIDs: batch) else { return }
            for id in batch {
                recordChips[recordKey(id, in: chatID)] = (answer[id] ?? []).map(VerbaRemote.recordChip)
            }
        }
    }

    private func loadRecordCards(_ urls: [String]) async {
        let api = api
        for start in stride(from: 0, to: urls.count, by: VerbaRecordLinks.urlsPerRequest) {
            let batch = Array(urls[start..<min(start + VerbaRecordLinks.urlsPerRequest, urls.count)])
            guard let answer = try? await api.recordCards(urls: batch) else { return }
            for url in batch {
                recordCards[url] = answer[url].map { VerbaRemote.recordCard($0, url: url) }
            }
        }
    }

    private func recordKey(_ messageID: Int, in chatID: String) -> String {
        "\(chat(chatID)?.isSlack == true ? "slack" : "verba"):\(messageID)"
    }

    var liveChannels: [String] {
        guard let userID = identity?.myUserID, userID > 0 else { return [] }
        return [LiveChannelName.personal(userID: userID), "private-grp.slack-direct.\(userID)"] + slackLiveChannels
    }

    private var ulidToChatID: [String: String] {
        Dictionary(chats.compactMap { chat in chat.ulid.map { ($0, chat.id) } }, uniquingKeysWith: { first, _ in first })
    }

    func loadHome() async {
        guard let identity else { return }
        do {
            let answer = try await api.home()
            let map = ulidToChatID
            if case .array(let rows) = answer["stories"] ?? .null {
                stories = rows.compactMap { VerbaRemote.story($0, ulidToChatID: map) }
            } else {
                stories = []
            }
            if case .array(let rows) = answer["people"] ?? .null {
                recentPeopleIDs = rows.compactMap { $0["user_id"]?.int.map(identity.local) }
            } else {
                recentPeopleIDs = []
            }
            var chatsByPerson: [Int: String] = [:]
            var starredIDs: [Int] = []
            for key in ["people", "starred"] {
                guard case .array(let rows) = answer[key] ?? .null else { continue }
                for row in rows {
                    guard let userID = row["user_id"]?.int else { continue }
                    let personID = identity.local(userID)
                    if key == "starred" { starredIDs.append(personID) }
                    if let ulid = row["conversation_ulid"]?.string {
                        chatsByPerson[personID] = map[ulid] ?? ulid
                    }
                }
            }
            homeStarredPeopleIDs = starredIDs
            homePeopleChats = chatsByPerson
            homeProblem = nil
            hasLoadedHome = true
        } catch where error.isCancellation {
            return
        } catch {
            homeProblem = error.localizedDescription
        }
    }

    func loadActivity(kind: String? = nil) async {
        guard let identity else { return }
        if let kind, kind != activityKind {
            activityKind = kind
            activity = []
            nextActivityBefore = nil
            hasLoadedActivity = false
        }
        let asked = activityKind
        do {
            let page = try await api.activity(kind: asked)
            guard asked == activityKind else { return }
            let map = ulidToChatID
            let fresh = (page.items ?? []).enumerated().map { VerbaRemote.activity($1, index: $0, identity: identity, ulidToChatID: map) }
            let older = Self.rowsAfter(fresh.last?.key, in: activity, key: \.key)
            if page.nextBefore == nil || older.isEmpty {
                nextActivityBefore = page.nextBefore
                activity = fresh
            } else {
                activity = Self.renumbered(fresh + older, key: \.key, id: \.id)
            }
            activityProblem = nil
            hasLoadedActivity = true
            await loadCounts()
        } catch where error.isCancellation {
            return
        } catch {
            activityProblem = error.localizedDescription
        }
    }

    func loadMoreActivity(matching includes: (VerbaActivityItem) -> Bool) async {
        guard let identity, !isLoadingMoreActivity else { return }
        isLoadingMoreActivity = true
        loadMoreProblem = nil
        defer { isLoadingMoreActivity = false }
        let map = ulidToChatID
        var foundAny = false
        while !foundAny, let before = nextActivityBefore {
            do {
                let page = try await api.activity(kind: activityKind, before: before)
                guard nextActivityBefore == before else { return }
                let rows = (page.items ?? []).map { VerbaRemote.activity($0, index: 0, identity: identity, ulidToChatID: map) }
                foundAny = rows.contains(where: includes)
                activity = Self.renumbered(activity + rows, key: \.key, id: \.id)
                nextActivityBefore = page.nextBefore
            } catch {
                reportLoadMore(error)
                return
            }
        }
    }

    func loadMoreCalls() async {
        guard let identity, !isLoadingMoreCalls, let number = nextCallsPage else { return }
        isLoadingMoreCalls = true
        loadMoreProblem = nil
        defer { isLoadingMoreCalls = false }
        let query = callsQuery
        let missedOnly = callsMissedOnly
        do {
            let page = try await api.calls(page: number, query: query, missedOnly: missedOnly)
            guard nextCallsPage == number, query == callsQuery, missedOnly == callsMissedOnly else { return }
            let rows = (page.data ?? []).map { VerbaRemote.call($0, index: 0, identity: identity, nicknames: nicknames) }
            calls = Self.renumbered(calls + rows, key: \.callUlid, id: \.id)
            nextCallsPage = number < (page.meta?.lastPage ?? number) ? number + 1 : nil
        } catch {
            reportLoadMore(error)
        }
    }

    func filterCalls(query: String, missedOnly: Bool) async {
        let words = String(query.trimmingCharacters(in: .whitespacesAndNewlines).prefix(100))
        guard words != callsQuery || missedOnly != callsMissedOnly else { return }
        callsQuery = words
        callsMissedOnly = missedOnly
        calls = []
        nextCallsPage = nil
        hasLoadedCalls = false
        await loadCalls(markingSeen: false)
    }

    private func reportLoadMore(_ error: Error) {
        loadMoreProblem = error.isCancellation ? nil : error.localizedDescription
    }

    private static func rowsAfter<Row>(_ lastKey: String?, in rows: [Row], key: (Row) -> String?) -> [Row] {
        guard let lastKey, let index = rows.firstIndex(where: { key($0) == lastKey }) else { return [] }
        return Array(rows[(index + 1)...])
    }

    private static func renumbered<Row>(_ rows: [Row], key: (Row) -> String?, id: WritableKeyPath<Row, Int>) -> [Row] {
        var seen = Set<String>()
        return rows
            .filter { row in key(row).map { seen.insert($0).inserted } ?? true }
            .enumerated()
            .map { index, row in
                var numbered = row
                numbered[keyPath: id] = index
                return numbered
            }
    }

    func loadCounts() async {
        guard let counts = try? await api.unreadCounts() else { return }
        apply(counts: counts)
    }

    func applyCallSummaries(_ event: LiveEvent) {
        let payload = VerbaLiveEvent.payload(event)
        if let summaries = payload["call_summaries_unread"] as? Int {
            callSummariesUnread = summaries
        }
        if let unread = payload["activity_unread"] as? Int {
            activityUnread = unread
        }
    }

    private func apply(counts: VerbaAPIUnreadCounts) {
        activityUnread = counts.unread ?? 0
        callSummariesUnread = counts.callSummaries ?? 0
        missedCalls = counts.missedCalls ?? 0
    }

    func loadCalls(markingSeen: Bool = true) async {
        guard let identity else { return }
        guard callsEnabled else {
            calls = []
            callsProblem = nil
            hasLoadedCalls = true
            return
        }
        do {
            let query = callsQuery
            let missedOnly = callsMissedOnly
            let page = try await api.calls(query: query, missedOnly: missedOnly)
            guard query == callsQuery, missedOnly == callsMissedOnly else { return }
            let fresh = (page.data ?? []).enumerated().map { VerbaRemote.call($1, index: $0, identity: identity, nicknames: nicknames) }
            let older = Self.rowsAfter(fresh.last?.callUlid, in: calls, key: \.callUlid)
            let hasMore = (page.meta?.lastPage ?? 1) > 1
            if !hasMore || older.isEmpty {
                nextCallsPage = hasMore ? 2 : nil
                calls = fresh
            } else {
                calls = Self.renumbered(fresh + older, key: \.callUlid, id: \.id)
            }
            callsProblem = nil
            hasLoadedCalls = true
            guard markingSeen else { return }
            missedCalls = 0
            callSummariesUnread = 0
            run { try await $0.markCallsSeen() }
        } catch where error.isCancellation {
            return
        } catch {
            callsProblem = error.localizedDescription
        }
    }

    func search(_ query: String, filter: VerbaSearchFilter) async {
        let words = query.trimmingCharacters(in: .whitespacesAndNewlines)
        guard let identity, !VerbaSearchWords.isTooShort(words), words.count >= VerbaSearchWords.minimum || filter.hasAnyChoice else {
            searchResults = []
            return
        }
        var items: [URLQueryItem] = []
        if filter.isFromMe { items.append(URLQueryItem(name: "from_me", value: "1")) }
        if let personID = filter.personID { items.append(URLQueryItem(name: "from", value: String(identity.remote(personID)))) }
        if filter.hasFile { items.append(URLQueryItem(name: "has_file", value: "1")) }
        if filter.hasLink { items.append(URLQueryItem(name: "has_link", value: "1")) }
        if filter.mentionsMe { items.append(URLQueryItem(name: "mentions", value: String(identity.myUserID))) }
        if let ulid = filter.chatID.flatMap(chat)?.ulid { items.append(URLQueryItem(name: "conversation", value: ulid)) }
        if let day = filter.afterDay {
            items.append(URLQueryItem(name: "after", value: Self.isoDay(day)))
        } else if let days = filter.after.maxDaysAgo {
            items.append(URLQueryItem(name: "after", value: Self.isoDay(daysAgo: days)))
        }
        if let day = filter.beforeDay {
            items.append(URLQueryItem(name: "before", value: Self.isoDay(Calendar.current.date(byAdding: .day, value: 1, to: day) ?? day)))
        } else if let days = filter.before.minDaysAgo {
            items.append(URLQueryItem(name: "before", value: Self.isoDay(daysAgo: days - 1)))
        }
        let deskChannelID = filter.chatID.flatMap(chat)?.slackChannelID
        let searchesVerba = deskChannelID == nil
        var personSlackID: String?
        if let personID = filter.personID {
            personSlackID = await slackID(of: identity.remote(personID))
        }
        let searchesSlack = words.count >= VerbaSearchWords.minimum && !filter.isFromMe && !filter.hasLink && !filter.mentionsMe && (filter.personID == nil || personSlackID != nil) && (filter.chatID == nil || deskChannelID != nil)
        let chatULID = filter.chatID.flatMap(chat).flatMap { $0.isSlack ? nil : $0.ulid }
        let searchesInChat = words.count >= VerbaSearchWords.minimum && chatULID != nil && !filter.isFromMe && filter.personID == nil && !filter.hasFile && !filter.hasLink && !filter.mentionsMe && !filter.hasDates
        var slackItems: [URLQueryItem] = []
        if let deskChannelID { slackItems.append(URLQueryItem(name: "channel", value: String(deskChannelID))) }
        if let personSlackID { slackItems.append(URLQueryItem(name: "person", value: personSlackID)) }
        if filter.hasFile { slackItems.append(URLQueryItem(name: "has_file", value: "1")) }
        if let day = filter.afterDay {
            slackItems.append(URLQueryItem(name: "from", value: Self.isoDay(day)))
        } else if let days = filter.after.maxDaysAgo {
            slackItems.append(URLQueryItem(name: "from", value: Self.isoDay(daysAgo: days)))
        }
        if let day = filter.beforeDay {
            slackItems.append(URLQueryItem(name: "to", value: Self.isoDay(day) + " 23:59:59"))
        } else if let days = filter.before.minDaysAgo {
            slackItems.append(URLQueryItem(name: "to", value: Self.isoDay(daysAgo: days)))
        }
        deskSearch = nil
        isSearching = true
        defer { isSearching = false }
        do {
            let api = api
            async let verbaHits = searchesVerba ? api.search(query: words.count >= VerbaSearchWords.minimum ? words : "", filters: items) : []
            async let slackHits = searchesSlack ? api.slackSearch(query: words, filters: slackItems) : VerbaAPISlackHits()
            async let inChatHits = searchesInChat ? api.conversationSearch(ulid: chatULID ?? "", query: words) : []
            let map = ulidToChatID
            var found = try await verbaHits.compactMap { VerbaRemote.searchHit($0, identity: identity, ulidToChatID: map) }
            if let chatID = filter.chatID {
                let shownIDs = Set(found.map(\.message.id))
                for hit in (try? await inChatHits) ?? [] where !shownIDs.contains(hit.messageId) {
                    let sent = VerbaRemote.date(hit.sentAt)
                    found.append((chatID, VerbaMessage(
                        id: hit.messageId,
                        authorID: authorID(named: hit.author),
                        day: VerbaRemote.dayLabel(sent),
                        time: VerbaRemote.time(sent),
                        body: hit.text ?? ""
                    )))
                }
            }
            let deskAnswer = try? await slackHits
            found += deskResults(deskAnswer?.data ?? [])
            searchResults = found
            searchProblem = nil
            if let cursor = deskAnswer?.nextCursor {
                deskSearch = DeskSearch(query: words, filters: slackItems, cursor: cursor)
            }
        } catch where error.isCancellation {
            return
        } catch {
            searchProblem = error.localizedDescription
        }
    }

    func loadOlderDeskResults() async {
        guard let search = deskSearch, !isLoadingOlderDeskResults else { return }
        isLoadingOlderDeskResults = true
        defer { isLoadingOlderDeskResults = false }
        do {
            let answer = try await api.slackSearch(query: search.query, filters: search.filters, cursor: search.cursor)
            guard deskSearch == search else { return }
            let shownIDs = Set(searchResults.map(\.message.id))
            searchResults += deskResults(answer.data ?? []).filter { !shownIDs.contains($0.message.id) }
            deskSearch = answer.nextCursor.map { DeskSearch(query: search.query, filters: search.filters, cursor: $0) }
        } catch where error.isCancellation {
            return
        } catch {
            searchProblem = error.localizedDescription
        }
    }

    private func deskResults(_ hits: [VerbaAPISlackHit]) -> [(chatID: String, message: VerbaMessage)] {
        var found: [(chatID: String, message: VerbaMessage)] = []
        for hit in hits {
            guard let channelID = hit.channel?.id else { continue }
            let chatID = "slack-\(channelID)"
            guard chat(chatID) != nil else { continue }
            let name = hit.author?.name ?? "Slack"
            let authorID = hit.author?.userId.flatMap { userID in identity?.local(userID) } ?? Self.slackGuestID(for: hit.author?.name ?? "")
            remember([VerbaPerson(id: authorID, name: name, handle: name.lowercased().replacingOccurrences(of: " ", with: "."), isOnline: false, isApp: hit.author?.isBot == true)])
            let sent = VerbaRemote.date(hit.sentAt)
            found.append((chatID, VerbaMessage(
                id: hit.id,
                authorID: authorID,
                day: VerbaRemote.dayLabel(sent),
                time: VerbaRemote.time(sent),
                body: (hit.segments ?? []).compactMap(\.text).joined()
            )))
        }
        return found
    }

    private func slackID(of userID: Int) async -> String? {
        if slackIDByUserID == nil, let people = try? await api.slackPeople() {
            slackIDByUserID = Dictionary(people.compactMap { person in person.userId.map { ($0, person.slackId) } }, uniquingKeysWith: { first, _ in first })
        }
        return slackIDByUserID?[userID]
    }

    private func authorID(named name: String?) -> Int {
        guard let name, !name.isEmpty else { return Self.slackGuestID(for: "") }
        if let known = people.first(where: { ownNames[$0.id] == name || $0.name == name }) {
            return known.id
        }
        let guestID = Self.slackGuestID(for: name)
        remember([VerbaPerson(id: guestID, name: name, handle: VerbaRemote.handle(of: name), isOnline: false)])
        return guestID
    }

    private static func isoDay(daysAgo: Int) -> String {
        isoDay(Calendar.current.date(byAdding: .day, value: -daysAgo, to: Date()) ?? Date())
    }

    private static func isoDay(_ date: Date) -> String {
        let formatter = DateFormatter()
        formatter.locale = Locale(identifier: "en_US_POSIX")
        formatter.dateFormat = "yyyy-MM-dd"
        return formatter.string(from: date)
    }

    func directChat(with personID: Int) async -> String? {
        if let existing = chats.first(where: { $0.directPersonID == personID }) {
            return existing.id
        }
        return try? await startConversation(with: [personID])
    }

    func startChat(with personIDs: Set<Int>) async -> (chatID: String?, problem: String?) {
        let members = personIDs.union([Self.meID])
        let existing = chats.first { chat in
            if personIDs.count == 1 {
                return chat.directPersonID == personIDs.first
            }
            return chat.kind == .group && chat.title.isEmpty && Set(chat.memberIDs) == members
        }
        if let existing {
            return (existing.id, nil)
        }
        do {
            return (try await startConversation(with: personIDs.sorted()), nil)
        } catch {
            return (nil, error.localizedDescription)
        }
    }

    private func startConversation(with personIDs: [Int]) async throws -> String? {
        guard let identity else { return nil }
        let conversation = try await api.startConversation(userIDs: personIDs.map(identity.remote))
        participants[conversation.ulid] = conversation.participants ?? []
        guard let chat = VerbaRemote.chat(conversation, identity: identity, starred: Set(starredKeys)) else { return nil }
        if self.chat(chat.id) == nil {
            chats.insert(chat, at: 0)
        }
        return chat.id
    }

    private func runDesk(_ work: @escaping @Sendable (VerbaAPI) async throws -> Void, revert: @escaping @MainActor () -> Void) {
        let api = api
        Task {
            do {
                try await work(api)
            } catch {
                revert()
                writeProblem = VerbaWriteProblem(text: error.localizedDescription)
            }
        }
    }

    func editable(_ message: VerbaMessage, in chatID: String) async throws -> VerbaMessage {
        guard message.isSlack, message.slackText == nil, let target = slackTarget(message.id, in: chatID) else { return message }
        var filled = message
        filled.slackText = try await api.ownSlackText(channelID: target.channelID, ts: target.ts)
        return filled
    }

    func canDelete(_ message: VerbaMessage, in chatID: String) -> Bool {
        guard message.id > 0, message.authorID == Self.meID, message.isChangeable, !message.isDeleted, message.delivery != .sending, message.delivery != .failed, let chat = chat(chatID) else { return false }
        if message.isSlack {
            return slackTarget(message.id, in: chatID) != nil
        }
        return chat.ulid != nil && chat.kind != .ops && chat.kind != .alerts
    }

    func canEdit(_ message: VerbaMessage, in chatID: String) -> Bool {
        canDelete(message, in: chatID) && !message.isForwarded && !message.body.isEmpty
    }

    private func slackTarget(_ messageID: Int, in chatID: String) -> (channelID: Int, ts: String)? {
        guard let channelID = chat(chatID)?.slackChannelID, let ts = slackTSByMessageID[messageID] else { return nil }
        return (channelID, ts)
    }

    private func run(_ work: @escaping @Sendable (VerbaAPI) async throws -> Void, failure: (@MainActor () -> Void)? = nil) {
        let api = api
        Task {
            do {
                try await work(api)
            } catch {
                failure?()
            }
        }
    }

    func setMe(name: String) {
        guard !name.isEmpty, let index = people.firstIndex(where: { $0.id == Self.meID }) else { return }
        people[index].name = name
        people[index].statusEmoji = myStatusEmoji
        people[index].statusText = myStatusText
    }

    func person(_ id: Int) -> VerbaPerson? {
        people.first { $0.id == id }
    }

    var me: VerbaPerson {
        var me = person(Self.meID) ?? VerbaPerson(id: Self.meID, name: "", handle: "", isOnline: true)
        me.quietUntil = VerbaSettings.shared.quietUntil(in: scheduleTimeZone)
        return me
    }

    var coworkers: [VerbaPerson] {
        people.filter { $0.id > 0 && !$0.isApp && !$0.isGuest }
    }

    var team: [VerbaPerson] {
        coworkers.filter { teamIDs.contains($0.id) }
    }

    func askToBring(_ userID: Int, in chatID: String) async -> String? {
        guard let channelID = chat(chatID)?.slackChannelID else { return nil }
        do {
            try await api.askToBring(channelID: channelID, userID: userID)
            if let index = directGaps[chatID]?.others?.firstIndex(where: { $0.userId == userID }) {
                directGaps[chatID]?.others?[index].asked = true
            }
            return nil
        } catch {
            return error.localizedDescription
        }
    }

    func toggleTeam(_ personID: Int) async -> String? {
        guard let identity else { return nil }
        do {
            let isInTeam = try await api.toggleTeam(userID: identity.remote(personID))
            if isInTeam {
                teamIDs.insert(personID)
            } else {
                teamIDs.remove(personID)
            }
            return nil
        } catch {
            return error.localizedDescription
        }
    }

    func setListed(_ isListed: Bool, in chatID: String) async -> String? {
        guard let channelID = chat(chatID)?.slackChannelID else { return Self.notInSlack }
        do {
            try await api.setDeskListed(channelID: channelID, isListed: isListed)
            deskListed[chatID] = isListed
            return nil
        } catch {
            return error.localizedDescription
        }
    }

    func askToJoin(_ channelID: Int) async -> String? {
        do {
            _ = try await api.askToJoinDesk(channelID: channelID)
            if let index = listedDesks.firstIndex(where: { $0.id == channelID }) {
                listedDesks[index].requested = true
            }
            return nil
        } catch {
            return error.localizedDescription
        }
    }

    func saveBookmark(_ bookmarkID: Int?, title: String, link: String, emoji: String, in chatID: String) async -> String? {
        let typed = emoji.trimmingCharacters(in: .whitespacesAndNewlines)
        let emoji = typed.isEmpty ? nil : typed
        guard let channelID = chat(chatID)?.slackChannelID else { return Self.notInSlack }
        let title = title.trimmingCharacters(in: .whitespacesAndNewlines)
        let link = link.trimmingCharacters(in: .whitespacesAndNewlines)
        return await changeBookmarks(in: chatID) { api in
            if let bookmarkID {
                try await api.editBookmark(channelID: channelID, bookmarkID: bookmarkID, title: title, link: link, emoji: emoji)
            } else {
                try await api.addBookmark(channelID: channelID, title: title, link: link, emoji: emoji)
            }
        }
    }

    func removeBookmark(_ bookmarkID: Int, in chatID: String) async -> String? {
        guard let channelID = chat(chatID)?.slackChannelID else { return Self.notInSlack }
        return await changeBookmarks(in: chatID) { try await $0.removeBookmark(channelID: channelID, bookmarkID: bookmarkID) }
    }

    private func changeBookmarks(in chatID: String, _ work: (VerbaAPI) async throws -> [VerbaAPISlackBookmark]) async -> String? {
        do {
            let bookmarks = try await work(api)
            update(chatID) {
                $0.bookmarks = bookmarks.map(VerbaBookmark.init)
            }
            return nil
        } catch {
            return error.localizedDescription
        }
    }

    func chat(_ id: String) -> VerbaChat? {
        chats.first { $0.id == id }
    }

    func chatID(forULID ulid: String) -> String? {
        chats.first { $0.ulid == ulid }?.id
    }

    func chatID(forSlackChannel channelID: Int) -> String? {
        if let chat = chats.first(where: { $0.slackChannelID == channelID }) {
            return chat.id
        }
        guard let personID = slackDirectChannelIDs.first(where: { $0.value == channelID })?.key else { return nil }
        return chats.first { $0.directPersonID == personID }?.id
    }

    func chatID(for message: VerbaPushMessage) -> String? {
        message.conversationULID.flatMap(chatID(forULID:)) ?? message.slackChannelID.flatMap(chatID(forSlackChannel:))
    }

    func closedUntilJoined(_ chat: VerbaChat?) -> VerbaOpsJoin? {
        guard let chat, chat.isWorkChat, let opsJoin, opsJoin.isClosed else { return nil }
        return opsJoin
    }

    func directClosedUntilJoined(_ chat: VerbaChat?) -> VerbaDirectJoin? {
        chat?.isColleagueDirect == true ? directJoin : nil
    }

    func section(of chat: VerbaChat) -> VerbaSection {
        switch chat.kind {
        case .ops: .ops
        case .alerts: .alerts
        case .direct, .slackDirect: .verbs
        case .desk, .team: .desks
        case .group: chat.isNamedGroup ? .desks : .verbs
        }
    }

    private func isPlacedByHand(_ chat: VerbaChat) -> Bool {
        if chat.isStarred { return true }
        guard let key = categoryKey(of: chat) else { return false }
        return chatCategories.contains { $0.items.contains(key) }
    }

    private func isShownWhenArchived(_ chat: VerbaChat) -> Bool {
        chat.isSlack && chat.isDesk && isPlacedByHand(chat)
    }

    private func isListed(_ chat: VerbaChat) -> Bool {
        (!chat.isHidden && (chat.isInList || isPlacedByHand(chat))) || (!chat.isQuiet && (chat.unread > 0 || chat.hasMention)) || chat.id == openChatID
    }

    func chats(in section: VerbaSection) -> [VerbaChat] {
        chats.filter { chat in
            guard chat.isMember, !chat.isArchived || isShownWhenArchived(chat), isListed(chat) else { return false }
            return self.section(of: chat) == section || (section == .verbs && chat.kind == .alerts)
        }
    }

    func groups(in section: VerbaSection, filter: String, opsFilter: VerbaOpsFilter = .all, deskFilter: VerbaDeskFilter = .all) -> [(group: VerbaListGroup, chats: [VerbaChat])] {
        let query = filter.trimmingCharacters(in: .whitespaces)
        let matching = chats(in: section).filter { chat in
            (query.isEmpty || title(of: chat).localizedCaseInsensitiveContains(query)) && (section != .ops || opsFilter.keeps(chat)) && (section != .desks || deskFilter.keeps(chat))
        }
        let shown = VerbaListOrder.sorted(matching, isDeskSection: section == .desks)
        let sectionCategories = categories(in: section)
        let categoryByKey = Dictionary(sectionCategories.flatMap { category in category.items.map { ($0, category.id) } }, uniquingKeysWith: { first, _ in first })
        let categoryID: (VerbaChat) -> String? = { chat in
            guard section == .ops || !chat.isStarred, let key = self.categoryKey(of: chat) else { return nil }
            return categoryByKey[key]
        }
        let starred = shown.filter { $0.isStarred && categoryID($0) == nil }
        let rest = shown.filter { !$0.isStarred && categoryID($0) == nil }
        let categorised: [(VerbaListGroup, [VerbaChat])] = sectionCategories.map { category in
            let inside: [VerbaChat] = shown.filter { categoryID($0) == category.id }
            return (VerbaListGroup.category(category), inside)
        }
        var result: [(VerbaListGroup, [VerbaChat])] = []
        switch section {
        case .ops:
            result.append((.starred, starred))
            result.append(contentsOf: categorised)
            result.append((.work, rest))
        case .verbs:
            let alerts: [VerbaChat] = rest.filter { $0.kind == .alerts }
            let notes: [VerbaChat] = shown.filter(\.isNotes)
            let starredChats: [VerbaChat] = starred.filter { !$0.isNotes }
            let directs: [VerbaChat] = rest.filter { ($0.directPersonID != nil || $0.kind == .slackDirect) && !$0.isNotes }
            let groupChats: [VerbaChat] = rest.filter { $0.kind == .group }
            result.append((.alerts, alerts))
            result.append((.notes, notes))
            result.append((.starred, starredChats))
            result.append(contentsOf: categorised)
            result.append((.verbs, directs))
            result.append((.groups, groupChats))
        case .desks:
            let archived: [VerbaChat] = chats.filter { chat in
                guard chat.isArchived, chat.isSlack, chat.isDesk, !chat.isPrivateDesk, chat.isMember, !chat.isStarred else { return false }
                guard isListed(chat), categoryID(chat) == nil, deskFilter.keeps(chat) else { return false }
                return query.isEmpty || title(of: chat).localizedCaseInsensitiveContains(query)
            }
            let teams: [VerbaChat] = rest.filter { $0.kind == .team }
            let publicDesks: [VerbaChat] = rest.filter { $0.isDesk && !$0.isPrivateDesk }
            let joined: [VerbaChat] = publicDesks.filter { $0.isJoined == true || !$0.isSlack }
            let general: [VerbaChat] = publicDesks.filter { $0.isJoined != true && $0.isSlack }
            let privateDesks: [VerbaChat] = rest.filter { $0.isPrivateDesk || $0.isNamedGroup }
            result.append((.teams, teams))
            result.append((.starred, starred))
            result.append(contentsOf: categorised)
            result.append((.joined, joined))
            result.append((.general, general))
            result.append((.privateDesks, privateDesks))
            result.append((.archived, archived))
        default:
            break
        }
        return result.filter { entry in
            if case .category = entry.0 {
                return query.isEmpty || !entry.1.isEmpty
            }
            return !entry.1.isEmpty
        }.map { (group: $0.0, chats: $0.1) }
    }

    func listPreview(of chat: VerbaChat) -> String {
        let text: String
        if chat.isLastMessageVoice {
            text = L10n.text("Voice message")
        } else if let last = chat.lastMessage?.trimmingCharacters(in: .whitespacesAndNewlines), !last.isEmpty {
            text = last
        } else if chat.lastMessageAt != nil, !chat.isSlack {
            text = L10n.text("Attachment")
        } else {
            return ""
        }
        guard let authorID = chat.lastMessageAuthorID else { return text }
        if authorID == Self.meID { return L10n.format("You: %1$@", text) }
        guard chat.directPersonID == nil, let author = person(authorID) else { return text }
        return "\(author.firstName): \(text)"
    }

    func peopleFound(_ query: String, excluding shownPersonIDs: Set<Int>) -> [VerbaPerson] {
        let wanted = query.trimmingCharacters(in: .whitespaces)
        guard !wanted.isEmpty else { return [] }
        return coworkers.filter { person in
            !shownPersonIDs.contains(person.id) && person.id != Self.meID
                && (person.name.localizedCaseInsensitiveContains(wanted) || (ownNames[person.id] ?? "").localizedCaseInsensitiveContains(wanted))
        }
    }

    var onlineNow: [VerbaPerson] {
        coworkers.filter { $0.id != Self.meID && $0.isActive }
    }

    func hasUnread(in section: VerbaSection) -> Bool {
        unreadChats(in: section).contains { !$0.isQuiet }
    }

    func categoryKey(of chat: VerbaChat) -> String? {
        guard chat.kind != .alerts, chat.kind != .team, !chat.isNotes else { return nil }
        return chat.slackChannelID.map { "slack-\($0)" } ?? chat.ulid.map(VerbaRemote.starKey(ulid:))
    }

    func categories(in section: VerbaSection) -> [VerbaChatCategory] {
        chatCategories.filter { $0.section == section.rawValue }
    }

    func category(of chat: VerbaChat, in section: VerbaSection) -> VerbaChatCategory? {
        guard let key = categoryKey(of: chat) else { return nil }
        return categories(in: section).first { $0.items.contains(key) }
    }

    func canAddCategory(in section: VerbaSection) -> Bool {
        categories(in: section).count < VerbaChatCategory.perSection
    }

    @discardableResult
    func createCategory(in section: VerbaSection, name: String, chatID: String? = nil) -> Bool {
        let trimmed = VerbaChatCategory.cleanName(name)
        guard !trimmed.isEmpty, canAddCategory(in: section) else { return false }
        let key = chatID.flatMap { chat($0) }.flatMap(categoryKey(of:))
        let identifier = String(("c" + String(Int(Date().timeIntervalSince1970 * 1000), radix: 36) + String(Int.random(in: 0..<1_679_616), radix: 36)).prefix(24))
        saveCategories(categories(without: key) + [VerbaChatCategory(id: identifier, section: section.rawValue, name: trimmed, items: key.map { [$0] } ?? [])])
        return true
    }

    func renameCategory(_ id: String, to name: String) {
        let trimmed = VerbaChatCategory.cleanName(name)
        guard !trimmed.isEmpty, let index = chatCategories.firstIndex(where: { $0.id == id }), chatCategories[index].name != trimmed else { return }
        var next = chatCategories
        next[index].name = trimmed
        saveCategories(next)
    }

    func canMoveCategory(_ id: String, by step: Int) -> Bool {
        categoryNeighbour(of: id, by: step) != nil
    }

    func moveCategory(_ id: String, by step: Int) {
        guard let index = chatCategories.firstIndex(where: { $0.id == id }), let neighbour = categoryNeighbour(of: id, by: step) else { return }
        var next = chatCategories
        next.swapAt(index, neighbour)
        saveCategories(next)
    }

    func deleteCategory(_ id: String) {
        guard chatCategories.contains(where: { $0.id == id }) else { return }
        saveCategories(chatCategories.filter { $0.id != id })
    }

    func moveChat(_ chatID: String, toCategory id: String?) {
        guard let key = chat(chatID).flatMap(categoryKey(of:)) else { return }
        let current = chatCategories.first { $0.items.contains(key) }?.id
        guard current != id else { return }
        var next = categories(without: key)
        if let id {
            guard let index = next.firstIndex(where: { $0.id == id }) else { return }
            next[index].items.append(key)
        }
        saveCategories(next)
    }

    private func categoryNeighbour(of id: String, by step: Int) -> Int? {
        guard let index = chatCategories.firstIndex(where: { $0.id == id }) else { return nil }
        var neighbour = index + step
        while chatCategories.indices.contains(neighbour), chatCategories[neighbour].section != chatCategories[index].section {
            neighbour += step
        }
        return chatCategories.indices.contains(neighbour) ? neighbour : nil
    }

    private func categories(without key: String?) -> [VerbaChatCategory] {
        guard let key else { return chatCategories }
        return chatCategories.map { category in
            var kept = category
            kept.items.removeAll { $0 == key }
            return kept
        }
    }

    private func saveCategories(_ next: [VerbaChatCategory]) {
        chatCategories = next
        waitingCategorySaves += 1
        let previous = categoriesTask
        categoriesTask = Task {
            await previous?.value
            do {
                confirmedCategories = try await api.updateCategories(next).categories ?? next
            } catch {
                categoriesProblem = VerbaWriteProblem(text: error.localizedDescription)
            }
            waitingCategorySaves -= 1
            if waitingCategorySaves == 0 {
                chatCategories = confirmedCategories
            }
        }
    }

    var iconUnread: Int {
        chats.reduce(0) { $0 + $1.badgeCount }
    }

    var iconNumber: Int? {
        hasLoaded ? iconUnread : nil
    }

    var callsBadge: Int {
        callsEnabled ? missedCalls + callSummariesUnread : 0
    }

    var desksWithNew: Int {
        chats.filter { section(of: $0) == .desks && $0.hasNewToFollow }.count
    }

    func unreadCount(in section: VerbaSection) -> Int {
        switch section {
        case .ops, .verbs, .desks:
            chats.filter { self.section(of: $0) == section }.reduce(0) { $0 + $1.badgeCount }
        case .alerts:
            chat(Self.alertsChatID).map { $0.isMuted ? 0 : $0.unread } ?? 0
        case .home:
            0
        }
    }

    func title(of chat: VerbaChat) -> String {
        if let personID = chat.directPersonID, let person = person(personID) {
            return person.name
        }
        if chat.isNotes {
            return L10n.text("Personal notes")
        }
        if chat.kind == .slackDirect {
            return chat.otherPersonID.flatMap(person)?.name ?? shownNames(in: chat.title)
        }
        if chat.kind == .group, chat.title.isEmpty {
            return chat.memberIDs.filter { $0 != Self.meID }.compactMap { person($0)?.name }.joined(separator: ", ")
        }
        return chat.title
    }

    func toggleStar(_ chatID: String) {
        guard let chat = chat(chatID) else { return }
        update(chatID) { $0.isStarred.toggle() }
        let key = chat.slackChannelID.map { "slack-\($0)" } ?? chat.ulid.map(VerbaRemote.starKey(ulid:))
        guard let key else { return }
        if chat.isStarred {
            starredKeys.removeAll { $0 == key }
        } else if !starredKeys.contains(key) {
            starredKeys.append(key)
        }
        let keys = starredKeys
        run({ try await $0.updateStarred(keys) }, failure: { [weak self] in self?.update(chatID) { $0.isStarred = chat.isStarred } })
    }

    func toggleMute(_ chatID: String) {
        guard let chat = chat(chatID), chat.canMute, let ulid = chat.ulid else { return }
        let isMuted = !chat.isMuted
        update(chatID) { $0.isMuted = isMuted }
        let api = api
        Task {
            do {
                try await api.setMuted(ulid: ulid, isMuted: isMuted)
                await refreshAfterChange()
            } catch {
                update(chatID) { $0.isMuted = chat.isMuted }
            }
        }
    }

    func toggleDeskMute(_ chatID: String) async -> String? {
        guard let chat = chat(chatID), chat.canMuteDesk, let channelID = chat.slackChannelID else { return nil }
        let isMuted = !chat.isMuted
        mutedDeskIDs = mutedDeskIDs.filter { $0 != channelID } + (isMuted ? [channelID] : [])
        deskMuteChanges += 1
        let muted = mutedDeskIDs
        update(chatID) { $0.isMuted = isMuted }
        waitingDeskMuteSaves += 1
        let previous = deskMuteTask
        let api = api
        let saving = Task<String?, Never> {
            await previous?.value
            do {
                try await api.updateMutedDesks(muted)
                return nil
            } catch {
                return error.shownReason(orElse: L10n.text("Not saved, try again later"))
            }
        }
        deskMuteTask = Task { _ = await saving.value }
        let problem = await saving.value
        waitingDeskMuteSaves -= 1
        if problem != nil {
            mutedDeskIDs = mutedDeskIDs.filter { $0 != channelID } + (chat.isMuted ? [channelID] : [])
            deskMuteChanges += 1
            update(chatID) { $0.isMuted = chat.isMuted }
        }
        return problem
    }

    func toggleWatching(_ chatID: String) {
        guard let chat = chat(chatID), let ulid = chat.ulid else { return }
        let isWatching = !chat.isWatching
        update(chatID) { $0.isWatching = isWatching }
        run({ try await $0.setWatching(ulid: ulid, isWatching: isWatching) }, failure: { [weak self] in self?.update(chatID) { $0.isWatching = chat.isWatching } })
    }

    func archiveConversation(_ chatID: String) async -> String? {
        if let direct = chat(chatID), direct.kind == .slackDirect, direct.ulid == nil, let channelID = direct.slackChannelID {
            do {
                try await api.archiveSlackDirect(channelID: channelID)
            } catch {
                return error.shownReason(orElse: L10n.text("Not saved, try again later"))
            }
            update(chatID) {
                $0.unread = 0
                $0.hasMention = false
                $0.badge = 0
                $0.isHidden = true
            }
            return nil
        }
        guard let ulid = chat(chatID)?.ulid else { return nil }
        do {
            try await api.archive(ulid: ulid)
        } catch {
            return error.localizedDescription
        }
        update(chatID) { $0.isArchived = true }
        return nil
    }

    private func unreadChats(in section: VerbaSection) -> [VerbaChat] {
        let listed = Set(chats(in: section).map(\.id))
        return chats.filter { chat in
            (chat.unread > 0 || chat.hasMention) && (listed.contains(chat.id) || self.section(of: chat) == section)
        }
    }

    func markAllRead(in section: VerbaSection) async -> String? {
        let waiting = unreadChats(in: section)
        let publicDesks = waiting.filter { $0.isSlack && $0.isDesk && !$0.isPrivateDesk }
        var firstProblem: String?
        if !publicDesks.isEmpty {
            for desk in publicDesks {
                forgetKeptUnread(desk.id)
                showRead(desk.id)
            }
            do {
                try await api.markAllSlackRead()
            } catch {
                publicDesks.forEach(showUnreadAgain)
                firstProblem = error.localizedDescription
            }
        }
        for chat in waiting where !(chat.isSlack && chat.isDesk && !chat.isPrivateDesk) {
            if let problem = await markAsRead(chat.id) {
                firstProblem = firstProblem ?? problem
            }
        }
        return firstProblem
    }

    private func forgetKeptUnread(_ chatID: String) {
        unreadByHand.remove(chatID)
        if keptUnreadChatID == chatID {
            keptUnreadChatID = nil
        }
    }

    private func showRead(_ chatID: String, leaving slackUnread: Int = 0) {
        update(chatID) {
            $0.unread = slackUnread
            $0.slackUnread = slackUnread
            $0.badge = slackUnread
            $0.hasMention = false
        }
    }

    private func showUnreadAgain(_ earlier: VerbaChat) {
        update(earlier.id) {
            $0.unread = max($0.unread, earlier.unread)
            $0.slackUnread = max($0.slackUnread, earlier.slackUnread)
            $0.badge = max($0.badge, earlier.badge)
            $0.hasMention = $0.hasMention || earlier.hasMention
        }
    }

    /// A mention or a reply in the V-Desk on screen counts as read: its notification told about it.
    func noteDeskCounts(_ event: LiveEvent) {
        guard let channelID = VerbaLiveEvent.payload(event)["channel_id"] as? Int else { return }
        if let threadsReadIn, directSlack[threadsReadIn]?.channelID == channelID {
            self.threadsReadIn = nil
        }
        guard let chat = chats.first(where: { ($0.isDesk && $0.slackChannelID == channelID) || directSlack[$0.id]?.channelID == channelID }),
              isLookedAt(chat.id), keptUnreadChatID != chat.id
        else { return }
        Task { _ = await markAsRead(chat.id) }
    }

    func noteReadElsewhere(_ event: LiveEvent) {
        let payload = VerbaLiveEvent.payload(event)
        guard let identity, payload["user_id"] as? Int == identity.myUserID,
              let ulid = payload["conversation_ulid"] as? String, let chatID = ulidToChatID[ulid], let chat = chat(chatID),
              !chat.isSlackAttached, !unreadByHand.contains(chatID),
              let readAt = VerbaRemote.date(payload["last_read_at"] as? String) else { return }
        if let newest = chat.lastMessageAt, newest > readAt { return }
        showRead(chatID, leaving: chat.slackUnread)
    }

    func noteArrival(_ event: LiveEvent) {
        let payload = VerbaLiveEvent.payload(event)
        guard let identity, let ulid = payload["conversation_ulid"] as? String, let chatID = ulidToChatID[ulid] else { return }
        if let sentAt = VerbaRemote.date(payload["created_at"] as? String) {
            update(chatID) { $0.lastMessageAt = max(sentAt, $0.lastMessageAt ?? sentAt) }
        }
        guard payload["user_id"] as? Int != identity.myUserID, !isLookedAt(chatID) else { return }
        if let call = payload["call"] as? [String: Any], call["outcome"] as? String != "missed" { return }
        let mentionsMe = (payload["mentions"] as? [Int])?.contains(identity.myUserID) == true
        update(chatID) {
            $0.unread += 1
            if mentionsMe {
                $0.hasMention = true
            }
            if mentionsMe || $0.countsEveryMessage {
                $0.badge += 1
            }
        }
    }

    func typingLine(in chatID: String) -> String? {
        let now = Date()
        let names = (typists[chatID] ?? [:]).values.filter { $0.until > now }.map(\.name).sorted()
        switch names.count {
        case 0: return nil
        case 1: return L10n.format("%@ is typing…", names[0])
        case 2: return L10n.format("%@ and %@ are typing…", names[0], names[1])
        default: return L10n.text("Several people are typing…")
        }
    }

    func noteTyping(_ payload: [String: Any]) {
        guard let ulid = payload["conversation_ulid"] as? String, let chatID = ulidToChatID[ulid], let userID = payload["user_id"] as? Int, let identity else { return }
        let personID = identity.local(userID)
        guard personID != Self.meID else { return }
        let name = person(personID)?.name ?? (payload["user_name"] as? String) ?? ""
        typists[chatID, default: [:]][personID] = VerbaTypist(name: name, until: Date().addingTimeInterval(6))
    }

    func stopTyping(_ payload: [String: Any]) {
        guard let ulid = payload["conversation_ulid"] as? String, let chatID = ulidToChatID[ulid], let identity else { return }
        let userID = (payload["user_id"] as? Int) ?? ((payload["message"] as? [String: Any])?["user_id"] as? Int)
        guard let userID else {
            typists[chatID] = nil
            return
        }
        typists[chatID]?[identity.local(userID)] = nil
    }

    func expireTypists() {
        let now = Date()
        for (chatID, list) in typists {
            let alive = list.filter { $0.value.until > now }
            if alive.count != list.count {
                typists[chatID] = alive.isEmpty ? nil : alive
            }
        }
    }

    func sendTyping(in chatID: String) {
        guard let chat = chat(chatID), let ulid = chat.ulid, chat.slackChannelID == nil else { return }
        let now = Date()
        if let last = lastTypingSent[chatID], now.timeIntervalSince(last) < 4 { return }
        lastTypingSent[chatID] = now
        run { try await $0.sendTyping(ulid: ulid) }
    }

    func markAsRead(_ chatID: String) async -> String? {
        guard let chat = chat(chatID) else { return nil }
        forgetKeptUnread(chatID)
        showRead(chatID)
        do {
            if let ulid = chat.ulid {
                try await api.markRead(ulid: ulid)
                guard chat.slackUnread > 0 || chat.isSlackAttached else { return nil }
                if let channelID = try await slackHalfChannelID(of: chat, ulid: ulid) {
                    try await api.markSlackRead(channelID: channelID)
                } else {
                    showRead(chatID, leaving: chat.slackUnread)
                }
            } else if let channelID = chat.slackChannelID {
                try await api.markSlackRead(channelID: channelID)
            }
            return nil
        } catch {
            showUnreadAgain(chat)
            return error.localizedDescription
        }
    }

    private func slackHalfChannelID(of chat: VerbaChat, ulid: String) async throws -> Int? {
        if let channelID = directSlack[chat.id]?.channelID ?? chat.directPersonID.flatMap({ slackDirectChannelIDs[$0] }) {
            return channelID
        }
        return try await api.directSlackMessages(ulid: ulid).channel?.id
    }

    private func markSeen(_ chatID: String, includingSlack: Bool) {
        guard let chat = chat(chatID) else { return }
        forgetKeptUnread(chatID)
        if let ulid = chat.ulid {
            showRead(chatID, leaving: includingSlack ? 0 : chat.slackUnread)
            run({ try await $0.markRead(ulid: ulid) }, failure: { [weak self] in self?.showUnreadAgain(chat) })
            guard includingSlack, let slack = directSlack[chatID], let channelID = slack.channelID, let newest = slack.newestTS else { return }
            let isForThreads = chat.isSlackAttached && threadsReadIn != chatID
            guard isForThreads || newest > (slack.lastReadTS ?? "") else { return }
            if isForThreads { threadsReadIn = chatID }
            directSlack[chatID]?.lastReadTS = newest
            run({ try await $0.markSlackRead(channelID: channelID, ts: newest) }, failure: { [weak self] in
                self?.directSlack[chatID]?.lastReadTS = slack.lastReadTS
                if self?.threadsReadIn == chatID { self?.threadsReadIn = nil }
                self?.showUnreadAgain(chat)
            })
        } else if let channelID = chat.slackChannelID, let ts = latestSlackTS[chatID] {
            showRead(chatID)
            run({ try await $0.markSlackRead(channelID: channelID, ts: ts) }, failure: { [weak self] in self?.showUnreadAgain(chat) })
        }
    }

    func canMarkUnread(_ message: VerbaMessage, in chatID: String) -> Bool {
        guard message.id > 0, message.authorID != Self.meID, message.delivery != .failed, message.delivery != .sending, let chat = chat(chatID) else { return false }
        if chat.slackChannelID != nil {
            return slackTSByMessageID[message.id] != nil
        }
        return chat.ulid != nil && !message.isSlack
    }

    func markUnread(_ chatID: String, from messageID: Int? = nil, keepWhileOpen: Bool) async throws {
        guard let chat = chat(chatID) else { return }
        let api = api
        let answer: VerbaAPIMarkedUnread
        if let channelID = chat.slackChannelID {
            let ts = messageID.flatMap { slackTSByMessageID[$0] }
            answer = try await api.markSlackUnread(channelID: channelID, ts: ts)
        } else if let ulid = chat.ulid {
            answer = try await api.markUnread(ulid: ulid, messageID: messageID)
        } else {
            return
        }
        if keepWhileOpen {
            keptUnreadChatID = chatID
            keptUnreadMessageID = messageID
        }
        unreadByHand.insert(chatID)
        update(chatID) {
            $0.unread = answer.unreadCount.map { $0 + chat.slackUnread } ?? $0.unread
            $0.hasMention = answer.hasMention ?? ((answer.unreadMentions ?? 0) > 0)
            $0.badge = $0.countsEveryMessage ? $0.unread : answer.unreadMentions ?? ($0.hasMention ? 1 : 0)
        }
    }

    func releaseKeptUnread(_ chatID: String) {
        if keptUnreadChatID == chatID {
            keptUnreadChatID = nil
        }
    }

    func loadDeskDirectory() async {
        var openListings: [VerbaDeskListing] = deskDirectory.filter { $0.slackChannelID == nil }
        var openProblem: String?
        do {
            openListings = try await api.openChannels().map { channel in
                VerbaDeskListing(
                    chatID: channel.ulid,
                    ulid: channel.ulid,
                    title: channel.name ?? "",
                    topic: channel.purpose,
                    memberCount: channel.memberCount ?? 0,
                    isMember: false,
                    isTeam: channel.isTeam ?? false
                )
            }
        } catch where error.isCancellation {
            return
        } catch APIError.rejected(_, statusCode: 403), APIError.http(statusCode: 403) {
            openListings = []
        } catch {
            openProblem = error.localizedDescription
        }
        do {
            let slackListings = try await api.slackDirectory().map { desk in
                VerbaDeskListing(
                    chatID: "slack-\(desk.id)",
                    slackChannelID: desk.id,
                    title: desk.name ?? "",
                    topic: desk.topic,
                    memberCount: desk.memberCount ?? 0,
                    isMember: desk.isMine ?? false
                )
            }
            show(directory: slackListings + openListings)
            deskDirectoryProblem = openProblem
        } catch where error.isCancellation {
            return
        } catch APIError.rejected(_, statusCode: 403), APIError.http(statusCode: 403) {
            show(directory: openListings)
            deskDirectoryProblem = openProblem
        } catch {
            show(directory: deskDirectory.filter { $0.slackChannelID != nil } + openListings)
            deskDirectoryProblem = error.localizedDescription
        }
    }

    private func show(directory: [VerbaDeskListing]) {
        deskDirectory = directory.sorted { $0.title.localizedCaseInsensitiveCompare($1.title) == .orderedAscending }
    }

    func setWallpaper(of chatID: String, pattern: String?, colour: String?) async -> String? {
        guard let chat = chat(chatID) else { return nil }
        do {
            let answer = try await api.setChatWallpaper(conversationULID: chat.slackChannelID == nil ? chat.ulid : nil, slackChannelID: chat.slackChannelID, pattern: pattern, colour: colour)
            update(chatID) { $0.wallpaper = VerbaChatWallpaper(answer.wallpaper, isSet: answer.isSet) }
            return nil
        } catch {
            return error.localizedDescription
        }
    }

    func markWallpapersSeen() {
        guard !isWallpaperSeasonSeen, wallpaperPatterns.contains(where: { $0.isNew == true }) else { return }
        isWallpaperSeasonSeen = true
        let api = api
        Task { try? await api.markWallpapersSeen() }
    }

    func deskRoom(_ chatID: String) async -> VerbaDeskRoom? {
        guard let chat = chat(chatID), let ulid = chat.ulid, !chat.isSlack, let identity else { return nil }
        switch chat.kind {
        case .group, .desk(isPrivate: false): break
        default: return nil
        }
        guard let room = try? await api.deskRoom(ulid: ulid) else { return nil }
        return VerbaDeskRoom(messagesThisWeek: room.week?.messages ?? 0, peopleThisWeek: room.week?.people ?? 0, creatorID: room.creatorId.map(identity.local))
    }

    func slackMembers(_ chatID: String) async -> [VerbaPerson]? {
        guard let channelID = chat(chatID)?.slackChannelID, let identity else { return nil }
        guard let members = try? await api.slackMembers(channelID: channelID) else { return nil }
        return members.map { member in
            if let userID = member.userId, var known = person(identity.local(userID)) {
                known.isApp = known.isApp || member.isBot == true
                return known
            }
            let name = member.name ?? "Slack"
            let guestID = Self.slackGuestID(for: name)
            if let known = person(guestID) {
                return known
            }
            let guest = VerbaPerson(id: guestID, name: name, handle: name.lowercased().replacingOccurrences(of: " ", with: "."), isOnline: false, isApp: member.isBot == true)
            remember([guest])
            return guest
        }
    }

    func joinOpenChannel(ulid: String) async -> String? {
        do {
            _ = try await api.joinOpenChannel(ulid: ulid)
            await refreshAfterChange()
            deskDirectory.removeAll { $0.ulid == ulid }
            return nil
        } catch {
            return error.localizedDescription
        }
    }

    func leaveConversation(_ chatID: String) async -> String? {
        guard let leaving = chat(chatID) else { return nil }
        do {
            if let ulid = leaving.ulid {
                try await api.leaveConversation(ulid: ulid)
            } else if leaving.kind == .slackDirect, let channelID = leaving.slackChannelID {
                try await api.leaveSlackGroup(channelID: channelID)
            } else {
                return nil
            }
            chats.removeAll { $0.id == chatID }
            messages[chatID] = nil
            histories[chatID] = nil
            return nil
        } catch {
            return error.localizedDescription
        }
    }

    func addMembers(_ personIDs: [Int], to chatID: String) async -> (problem: String?, notice: String?) {
        guard let ulid = chat(chatID)?.ulid, let identity, !personIDs.isEmpty else { return (nil, nil) }
        do {
            let answer = try await api.addMembers(ulid: ulid, userIDs: personIDs.map(identity.remote))
            await refreshAfterChange()
            return (nil, answer.notInvited)
        } catch {
            return (error.localizedDescription, nil)
        }
    }

    func setAccess(of chatID: String, isOpen: Bool) async -> String? {
        guard let ulid = chat(chatID)?.ulid else { return nil }
        do {
            try await api.setAccess(ulid: ulid, isOpen: isOpen)
            await refreshAfterChange()
            return nil
        } catch {
            return error.localizedDescription
        }
    }

    func removeMember(_ personID: Int, from chatID: String) async -> String? {
        await changeAikuDesk(chatID) { api, ulid, identity in
            try await api.removeMember(ulid: ulid, userID: identity.remote(personID))
        }
    }

    func setMembersCanInvite(_ membersCanInvite: Bool, in chatID: String) async -> String? {
        await changeAikuDesk(chatID) { api, ulid, _ in
            try await api.setMembersCanInvite(ulid: ulid, membersCanInvite: membersCanInvite)
        }
    }

    func setDeskPhoto(_ photo: UploadFile, in chatID: String) async -> String? {
        await changeAikuDesk(chatID) { api, ulid, _ in
            try await api.setDeskPhoto(ulid: ulid, photo: photo)
        }
    }

    func removeDeskPhoto(in chatID: String) async -> String? {
        await changeAikuDesk(chatID) { api, ulid, _ in
            try await api.removeDeskPhoto(ulid: ulid)
        }
    }

    private func changeAikuDesk(_ chatID: String, change: (VerbaAPI, String, VerbaRemoteIdentity) async throws -> Void) async -> String? {
        guard let ulid = chat(chatID)?.ulid, let identity else { return nil }
        do {
            try await change(api, ulid, identity)
            await refreshAfterChange()
            return nil
        } catch {
            return error.localizedDescription
        }
    }

    func memberEventLine(_ event: VerbaMemberEvent) -> String? {
        guard let template = event.lineTemplate else { return nil }
        let someone = L10n.text("Someone")
        let who = event.whoID.flatMap { person($0)?.name } ?? event.who ?? someone
        guard event.hasSubject else { return L10n.format(template, who) }
        let subject = event.subjectID.flatMap { person($0)?.name } ?? event.subject ?? someone
        return L10n.format(template, who, subject)
    }

    func joinDesk(slackChannelID: Int) async -> String? {
        await changeDesk(slackChannelID, operation: "join") { $0.isMember = true }
    }

    static var notInSlack: String {
        L10n.text("This V·Desk is not in Slack.")
    }

    func leaveDesk(_ chatID: String) async -> String? {
        guard let channelID = chat(chatID)?.slackChannelID else { return Self.notInSlack }
        return await changeDesk(channelID, operation: "leave") {
            $0.isMember = false
            $0.isStarred = false
        }
    }

    func renameDesk(_ chatID: String, to name: String) async -> String? {
        let title = Self.deskName(name)
        guard !title.isEmpty else { return L10n.text("Give the V·Desk a name.") }
        guard let channelID = chat(chatID)?.slackChannelID else { return Self.notInSlack }
        return await changeDesk(channelID, operation: "rename", name: title) { $0.title = title }
    }

    func changeDeskTopic(_ chatID: String, to topic: String) async -> String? {
        let trimmed = topic.trimmingCharacters(in: .whitespacesAndNewlines)
        guard let channelID = chat(chatID)?.slackChannelID else { return Self.notInSlack }
        let failure = await changeDesk(channelID, operation: "topic", text: trimmed) { $0.topic = trimmed.isEmpty ? nil : trimmed }
        if failure == nil { deskTopics[chatID] = trimmed }
        return failure
    }

    func changeDeskPurpose(_ chatID: String, to purpose: String) async -> String? {
        let trimmed = purpose.trimmingCharacters(in: .whitespacesAndNewlines)
        guard let channelID = chat(chatID)?.slackChannelID else { return Self.notInSlack }
        let hasTopic = !(deskTopics[chatID] ?? "").isEmpty
        let failure = await changeDesk(channelID, operation: "purpose", text: trimmed) { if !hasTopic { $0.topic = trimmed.isEmpty ? nil : trimmed } }
        if failure == nil { deskPurposes[chatID] = trimmed }
        return failure
    }

    func inviteToDesk(_ chatID: String, slackUserIDs: [String]) async -> String? {
        guard let channelID = chat(chatID)?.slackChannelID else { return Self.notInSlack }
        return await changeDesk(channelID, operation: "invite", slackUserIDs: slackUserIDs) { _ in }
    }

    static func slackChannelName(_ text: String) -> String {
        let plain = text.folding(options: .diacriticInsensitive, locale: nil).lowercased()
        let dashed = plain.replacingOccurrences(of: "[^a-z0-9_-]+", with: "-", options: .regularExpression)
        return String(dashed.trimmingCharacters(in: CharacterSet(charactersIn: "-")).prefix(80))
    }

    func canDetach(_ chat: VerbaChat) -> Bool {
        canCreateDesks && chat.slackChannelID != nil && chat.ulid == nil && chat.isDesk && !chat.isPrivateDesk && !chat.isArchived
    }

    func attachToSlack(_ chatID: String, name: String) async -> String? {
        guard let ulid = chat(chatID)?.ulid else { return nil }
        do {
            try await api.attachSlack(ulid: ulid, name: name)
        } catch {
            return error.localizedDescription
        }
        update(chatID) { $0.canAttachSlack = false }
        await refreshAfterChange()
        return nil
    }

    func detachPreview(_ chatID: String) async throws -> VerbaAPIDetachPreview {
        guard let channelID = chat(chatID)?.slackChannelID else { throw CancellationError() }
        return try await api.detachPreview(slackChannelID: channelID)
    }

    func detachFromSlack(_ chatID: String) async -> String? {
        guard let channelID = chat(chatID)?.slackChannelID else { return Self.notInSlack }
        do {
            try await api.detach(slackChannelID: channelID)
            return nil
        } catch {
            return error.localizedDescription
        }
    }

    func archiveDesk(_ chatID: String) async -> String? {
        guard let channelID = chat(chatID)?.slackChannelID else { return Self.notInSlack }
        return await changeDesk(channelID, operation: "archive") { $0.isArchived = true }
    }

    func createDesk(name: String, topic: String, isPrivate: Bool, personIDs: [Int]) async -> VerbaDeskCreation {
        let title = Self.deskName(name)
        let trimmedTopic = topic.trimmingCharacters(in: .whitespacesAndNewlines)
        do {
            if isPrivate {
                let identity = identity
                let typed = String(name.trimmingCharacters(in: .whitespacesAndNewlines).prefix(80))
                let conversation = try await api.createPrivateDesk(name: typed, purpose: trimmedTopic.isEmpty ? nil : String(trimmedTopic.prefix(500)), userIDs: personIDs.map { identity?.remote($0) ?? $0 })
                await refreshAfterChange()
                return VerbaDeskCreation(chatID: chatID(forULID: conversation.ulid), problem: nil, warning: nil)
            }
            let created = try await api.createPublicDesk(name: title, description: trimmedTopic.isEmpty ? nil : trimmedTopic)
            await refreshAfterChange()
            return VerbaDeskCreation(chatID: "slack-\(created.id)", problem: nil, warning: created.warning)
        } catch {
            if !isPrivate, error.isForbidden {
                return VerbaDeskCreation(chatID: nil, problem: nil, warning: nil, needsSlackOnWeb: true)
            }
            return VerbaDeskCreation(chatID: nil, problem: error.localizedDescription, warning: nil)
        }
    }

    private func changeDesk(_ channelID: Int, operation: String, name: String? = nil, text: String? = nil, slackUserIDs: [String]? = nil, apply: (inout VerbaChat) -> Void) async -> String? {
        do {
            try await api.updateSlackChannel(channelID, operation: operation, name: name, text: text, slackUserIDs: slackUserIDs)
        } catch {
            return error.localizedDescription
        }
        let chatID = "slack-\(channelID)"
        update(chatID, apply)
        if let index = deskDirectory.firstIndex(where: { $0.slackChannelID == channelID }) {
            switch operation {
            case "join": deskDirectory[index].isMember = true
            case "leave": deskDirectory[index].isMember = false
            case "archive": deskDirectory.remove(at: index)
            default: break
            }
        }
        await refreshAfterChange()
        return nil
    }

    static func deskName(_ name: String) -> String {
        name.trimmingCharacters(in: .whitespacesAndNewlines)
            .lowercased()
            .replacingOccurrences(of: "#", with: "")
            .split(whereSeparator: { $0.isWhitespace })
            .joined(separator: "-")
    }

    func edit(_ messageID: Int, in chatID: String, to text: String, mentions: [VerbaMentionable] = [], notifiesEveryone: Bool = false) async -> VerbaWriteOutcome {
        let body = text.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !body.isEmpty, chat(chatID) != nil else { return .refused(L10n.text("Not saved, try again later")) }
        do {
            if let target = slackTarget(messageID, in: chatID) {
                let slackText = VerbaSlackMentions.encoded(body, chosen: mentions)
                if !notifiesEveryone, addsEveryone(slackText, to: messageID, in: chatID) { return .asksEveryone }
                try await api.editSlack(channelID: target.channelID, ts: target.ts, text: slackText, notifiesEveryone: notifiesEveryone)
            } else {
                try await api.edit(messageID: messageID, body: body)
            }
        } catch {
            return error.asksEveryone ? .asksEveryone : .refused(error.shownReason(orElse: L10n.text("Not saved, try again later")))
        }
        changeMessage(messageID, in: chatID) {
            $0.earlierVersions.insert($0.body, at: 0)
            $0.body = body
            $0.slackText = nil
            $0.slackNodes = nil
            $0.isEdited = true
            $0.translation = nil
        }
        if chat(chatID)?.isSlack == true {
            Task { await loadMessages(chatID) }
        }
        return .done
    }

    private func addsEveryone(_ slackText: String, to messageID: Int, in chatID: String) -> Bool {
        guard VerbaSlackMentions.asksEveryone(slackText, memberCount: slackWrites[chatID]?.memberCount) else { return false }
        let before = message(messageID, in: chatID)?.slackText ?? ""
        return !before.contains("<!here>") && !before.contains("<!channel>")
    }

    func delete(_ messageID: Int, in chatID: String) async -> String? {
        do {
            if let target = slackTarget(messageID, in: chatID) {
                try await api.deleteSlack(channelID: target.channelID, ts: target.ts)
            } else {
                try await api.delete(messageID: messageID)
            }
        } catch {
            return error.shownReason(orElse: L10n.text("Not deleted, try again later"))
        }
        changeMessage(messageID, in: chatID) {
            $0.isDeleted = true
            $0.body = ""
            $0.attachment = nil
            $0.moreFiles = []
            $0.reactions = []
            $0.isPinned = false
        }
        return nil
    }

    func togglePin(_ messageID: Int, in chatID: String) {
        guard let current = message(messageID, in: chatID) ?? pinnedMessages[chatID]?.first(where: { $0.id == messageID }) ?? threadReplies.values.lazy.compactMap({ $0.first { $0.id == messageID } }).first else { return }
        let isPinned = !current.isPinned
        setPinned(isPinned, messageID, in: chatID)
        if let target = slackTarget(messageID, in: chatID) {
            runDesk({ try await $0.pinSlack(channelID: target.channelID, ts: target.ts, pinned: isPinned) }, revert: { [weak self] in
                self?.setPinned(!isPinned, messageID, in: chatID)
            })
            return
        }
        guard chat(chatID)?.ulid != nil else { return }
        update(chatID) { $0.pinnedCount = max(0, $0.pinnedCount + (isPinned ? 1 : -1)) }
        let api = api
        Task {
            do {
                if let count = try await api.pin(messageID: messageID, pinned: isPinned) {
                    update(chatID) { $0.pinnedCount = count }
                }
            } catch {
                setPinned(!isPinned, messageID, in: chatID)
                update(chatID) { $0.pinnedCount = max(0, $0.pinnedCount + (isPinned ? -1 : 1)) }
                writeProblem = VerbaWriteProblem(text: error.localizedDescription)
            }
        }
    }

    private func setPinned(_ isPinned: Bool, _ messageID: Int, in chatID: String) {
        if let at = messages[chatID]?.firstIndex(where: { $0.id == messageID }) {
            messages[chatID]?[at].isPinned = isPinned
        }
        if let at = pinnedMessages[chatID]?.firstIndex(where: { $0.id == messageID }) {
            pinnedMessages[chatID]?[at].isPinned = isPinned
        }
        for (parentID, replies) in threadReplies {
            if let at = replies.firstIndex(where: { $0.id == messageID }) {
                threadReplies[parentID]?[at].isPinned = isPinned
            }
        }
    }

    func pinned(in chatID: String) -> [VerbaMessage] {
        let loaded = messages[chatID] ?? []
        let fromServer = (pinnedMessages[chatID] ?? []).map { pin in loaded.first { $0.id == pin.id } ?? pin }
        let pinnedHere = loaded.filter { message in !fromServer.contains { $0.id == message.id } }
        return (fromServer + pinnedHere).filter { $0.isPinned && !$0.isDeleted }
    }

    func loadPinned(in chatID: String) async {
        guard let chat = chat(chatID), let identity else { return }
        do {
            if let channelID = chat.slackChannelID {
                let rows = try await api.slackPins(channelID: channelID)
                var guests: [Int: VerbaPerson] = [:]
                let list = rows.compactMap { VerbaRemote.slackMessage($0, identity: identity, people: &guests) }
                remember(Array(guests.values))
                for row in rows {
                    if let ts = row.ts {
                        slackTSByMessageID[row.id] = ts
                    }
                }
                pinnedMessages[chatID] = list.map { message in
                    var pinned = message
                    pinned.isPinned = true
                    return pinned
                }
            } else if let ulid = chat.ulid {
                let members = participants[ulid] ?? []
                pinnedMessages[chatID] = try await api.pins(ulid: ulid).map { verbaMessage($0, identity: identity, participants: members) }
            }
            pinnedProblems[chatID] = nil
        } catch where error.isCancellation {
            return
        } catch {
            pinnedProblems[chatID] = error.localizedDescription
        }
    }

    func markAllActivityRead() {
        for index in activity.indices {
            activity[index].isUnread = false
        }
        let api = api
        Task {
            try? await api.markActivitySeen()
            await loadCounts()
        }
    }

    func openActivity(_ itemID: Int) {
        guard let index = activity.firstIndex(where: { $0.id == itemID }) else { return }
        let key = activity[index].isUnread ? activity[index].readKey : nil
        activity[index].isUnread = false
        if let key {
            let api = api
            Task {
                try? await api.markActivityRead(key: key)
                await loadCounts()
            }
        }
    }

    func send(_ outgoing: VerbaOutgoing, to chatID: String) {
        guard !outgoing.isEmpty else { return }
        post(pendingMessage(outgoing, quote: outgoing.quote), outgoing, to: chatID)
    }

    private func pendingMessage(_ outgoing: VerbaOutgoing, quote: VerbaQuote?) -> VerbaMessage {
        VerbaMessage(
            id: takeLocalID(),
            authorID: Self.meID,
            day: "Today",
            time: Self.nowTime(),
            body: outgoing.gifURL == nil ? outgoing.text : "",
            quote: quote,
            attachment: outgoing.attachment,
            delivery: .sending,
            imageURL: outgoing.gifURL
        )
    }

    private func slackChannelForSending(in chatID: String, parentID: Int?) async throws -> Int? {
        guard let chat = chat(chatID) else { return nil }
        if let channelID = chat.slackChannelID {
            return channelID
        }
        guard parentID == nil, chat.sharesSlack, let ulid = chat.ulid else { return nil }
        guard let identity else { throw VerbaSendBlocked(reason: nil) }
        if directSlack[chatID] == nil {
            _ = directSlackRows(try await api.directSlackMessages(ulid: ulid), in: chatID, identity: identity)
        }
        if let slack = directSlack[chatID], slack.sendsToSlack, slack.channelID == nil {
            _ = directSlackRows(try await api.openSlackDirect(ulid: ulid), in: chatID, identity: identity)
        } else if let slack = directSlack[chatID], slack.sendsToSlack, !slack.canSend {
            _ = directSlackRows(try await api.directSlackMessages(ulid: ulid), in: chatID, identity: identity)
        }
        guard let slack = directSlack[chatID] else { throw VerbaSendBlocked(reason: nil) }
        guard slack.sendsToSlack else { return nil }
        guard slack.canSend, let channelID = slack.channelID else { throw VerbaSendBlocked(reason: slack.writeReason) }
        return channelID
    }

    func directSlackNote(of chatID: String) -> String? {
        guard let slack = directSlack[chatID], slack.sendsToSlack else { return nil }
        if !slack.canSend, let reason = slack.writeReason {
            return reason
        }
        return slack.canSend ? L10n.text("Messages you send here go to Slack.") : nil
    }

    static func slackVoiceFileName(at date: Date = Date()) -> String {
        let formatter = DateFormatter()
        formatter.locale = Locale(identifier: "en_US_POSIX")
        formatter.dateFormat = "yyyy-MM-dd-HHmmss"
        return "voice-message-\(formatter.string(from: date)).m4a"
    }

    func openContext(_ ask: VerbaRecordAsk) async -> String? {
        guard let identity else { return nil }
        do {
            let conversation = try await api.openContext(type: ask.contextType, id: ask.contextID, audience: ask.audience)
            participants[conversation.ulid] = conversation.participants ?? []
            guard let chat = VerbaRemote.chat(conversation, identity: identity, starred: Set(starredKeys)) else { return nil }
            if self.chat(chat.id) == nil {
                chats.insert(chat, at: 0)
            }
            return chat.id
        } catch {
            writeProblem = VerbaWriteProblem(text: error.localizedDescription)
            return nil
        }
    }

    func markVoiceListened(_ message: VerbaMessage) {
        guard message.id > 0, message.authorID != Self.meID else { return }
        let messageID = message.id
        if message.isSlack {
            run { try await $0.markSlackVoiceListened(messageID: messageID) }
            return
        }
        run { try await $0.markVoiceListened(messageID: messageID) }
    }

    func retry(_ messageID: Int, in chatID: String, notifiesEveryone: Bool = false) {
        guard let unsent = message(messageID, in: chatID), unsent.delivery == .failed, var again = outgoingByID[messageID] else { return }
        discardUnsent(messageID, in: chatID)
        again.notifiesEveryone = again.notifiesEveryone || notifiesEveryone
        send(again, to: chatID)
    }

    func discardUnsent(_ messageID: Int, in chatID: String) {
        messages[chatID]?.removeAll { $0.id == messageID && $0.delivery == .failed }
        outgoingByID[messageID] = nil
    }

    func retryReply(_ replyID: Int, to parentID: Int, in chatID: String, notifiesEveryone: Bool = false) {
        guard let unsent = threadReplies[parentID]?.first(where: { $0.id == replyID }), unsent.delivery == .failed, var again = outgoingByID[replyID] else { return }
        discardUnsentReply(replyID, to: parentID)
        again.notifiesEveryone = again.notifiesEveryone || notifiesEveryone
        reply(again, to: parentID, in: chatID)
    }

    func discardUnsentReply(_ replyID: Int, to parentID: Int) {
        threadReplies[parentID]?.removeAll { $0.id == replyID && $0.delivery == .failed }
        outgoingByID[replyID] = nil
    }

    private func takeLocalID() -> Int {
        nextMessageID -= 1
        return nextMessageID
    }

    private func post(_ pending: VerbaMessage, _ outgoing: VerbaOutgoing, to chatID: String) {
        guard let chat = chat(chatID) else { return }
        let parentID = outgoing.quote?.messageID
        let localID = pending.id
        messages[chatID, default: []].append(pending)
        outgoingByID[localID] = outgoing
        let api = api
        Task {
            do {
                if let channelID = try await slackChannelForSending(in: chatID, parentID: parentID) {
                    try await sendToSlack(outgoing, channelID: channelID, threadTS: nil, in: chatID)
                    setDelivery(.sent, of: localID, in: chatID)
                    outgoingByID[localID] = nil
                    await loadMessages(chatID)
                } else if let ulid = chat.ulid {
                    let sent: VerbaAPIMessage
                    if let voice = outgoing.voice {
                        sent = try await api.sendVoice(ulid: ulid, voice: voice, parentID: parentID, key: outgoing.key)
                    } else {
                        sent = try await api.send(ulid: ulid, body: outgoing.text, parentID: parentID, files: outgoing.files.map(\.upload), key: outgoing.key)
                    }
                    outgoingByID[localID] = nil
                    replace(localID, in: chatID, with: sent)
                }
            } catch {
                setDelivery(.failed, of: localID, in: chatID)
                noteUnsent(error, messageID: localID, in: chatID, files: outgoing.files)
                if error.isMovedToSlack, parentID == nil {
                    await reloadRoute(of: chatID)
                }
                if error.isForbidden {
                    await refreshAfterChange()
                }
            }
        }
    }

    private func reloadRoute(of chatID: String) async {
        guard let chat = chat(chatID), chat.sharesSlack, let ulid = chat.ulid, let identity, let page = try? await api.directSlackMessages(ulid: ulid) else { return }
        _ = directSlackRows(page, in: chatID, identity: identity)
    }

    private func sendToSlack(_ outgoing: VerbaOutgoing, channelID: Int, threadTS: String?, in chatID: String) async throws {
        let maxFileBytes = slackWrites[chatID]?.maxFileBytes
        if let voice = outgoing.voice {
            let transcript = ((try? await api.transcribeVoice(voice)) ?? "").trimmingCharacters(in: .whitespacesAndNewlines)
            let words = transcript.isEmpty ? L10n.text("Voice message") : transcript
            let file = VerbaUploadFile(name: Self.slackVoiceFileName(), mimeType: "audio/mp4", data: voice.data)
            try await api.sendSlackFiles(channelID: channelID, text: "🎤 \(words)", files: [file], key: outgoing.key, threadTS: threadTS, maxFileBytes: maxFileBytes)
        } else if !outgoing.files.isEmpty {
            try await api.sendSlackFiles(channelID: channelID, text: outgoing.slackText, files: outgoing.files.map(\.upload), key: outgoing.key, threadTS: threadTS, notifiesEveryone: outgoing.notifiesEveryone, maxFileBytes: maxFileBytes)
        } else {
            try await api.sendSlack(channelID: channelID, text: outgoing.slackText, key: outgoing.key, threadTS: threadTS, alsoToChannel: outgoing.alsoToChannel, notifiesEveryone: outgoing.notifiesEveryone)
        }
    }

    private func noteUnsent(_ error: Error, messageID: Int, in chatID: String, threadID: Int? = nil, files: [VerbaPendingFile] = []) {
        if error.asksEveryone {
            everyoneQuestion = VerbaEveryoneQuestion(messageID: messageID, chatID: chatID, threadID: threadID)
        } else if error.isTooLarge, let largest = files.max(by: { $0.upload.data.count < $1.upload.data.count }) {
            let limit = goesToSlack(chatID, parentID: threadID) ? slackByteLimit(in: chatID) : largest.upload.verbaByteLimit
            writeProblem = VerbaWriteProblem(text: L10n.format("%@ is too big to send. The limit is %lld MB.", largest.upload.name, limit / 1_048_576))
        } else if !error.isCancellation {
            writeProblem = VerbaWriteProblem(text: error.shownReason(orElse: L10n.text("The message was not sent.")))
        }
    }

    private func setDelivery(_ delivery: VerbaDelivery, of messageID: Int, in chatID: String) {
        guard let index = messages[chatID]?.firstIndex(where: { $0.id == messageID }) else { return }
        messages[chatID]?[index].delivery = delivery
    }

    private func replace(_ localID: Int, in chatID: String, with sent: VerbaAPIMessage) {
        guard let identity, let index = messages[chatID]?.firstIndex(where: { $0.id == localID }) else { return }
        let members = chat(chatID)?.ulid.flatMap { participants[$0] } ?? []
        var message = verbaMessage(sent, identity: identity, participants: members)
        if message.attachment == nil {
            message.attachment = messages[chatID]?[index].attachment
        }
        if messages[chatID]?.contains(where: { $0.id == sent.id }) == true {
            messages[chatID]?.remove(at: index)
        } else {
            messages[chatID]?[index] = message
        }
        Task { await loadRecords(chatID, only: [message]) }
    }

    func remind(about messageID: Int, in chatID: String, at date: Date) async -> String? {
        guard messageID > 0, let chat = chat(chatID) else { return L10n.text("This message cannot have a reminder yet.") }
        let remindAt = serverSendAt(date)
        do {
            if let channelID = chat.slackChannelID {
                guard let ts = slackTSByMessageID[messageID] else { return L10n.text("This message cannot have a reminder yet.") }
                try await api.remind(slackChannelID: channelID, ts: ts, remindAt: remindAt)
            } else {
                try await api.remind(messageID: messageID, remindAt: remindAt)
            }
            return nil
        } catch {
            return error.localizedDescription
        }
    }

    private func recordSource(of chatID: String) -> String {
        chat(chatID)?.slackChannelID == nil ? "verba" : "slack"
    }

    func messageDraft(of messageID: Int, in chatID: String) async throws -> VerbaAPIMessageDraft {
        try await api.messageDraft(source: recordSource(of: chatID), messageID: messageID)
    }

    func raiseTicket(_ fields: VerbaTicketFields, from messageID: Int, in chatID: String) async throws -> String {
        try await api.raiseTicket(source: recordSource(of: chatID), messageID: messageID, fields: fields)
    }

    func taskOptions() async throws -> VerbaAPITaskOptions {
        try await api.taskOptions()
    }

    func createTask(_ draft: VerbaTaskDraft, from messageID: Int, in chatID: String) async throws -> String {
        guard let identity else { throw CancellationError() }
        var fields: [String: Any] = [
            "subject": draft.subject,
            "description": draft.description,
            "priority": draft.priority,
        ]
        if let dueDay = draft.dueDay {
            fields["due_at"] = dueDay
        }
        if let assigneeID = draft.assigneeID {
            fields["assignee_id"] = identity.remote(assigneeID)
        }
        if draft.confirmsCopy {
            fields["confirm_copy"] = true
        }
        if let department = draft.department {
            fields["department"] = department
        }
        fields[recordSource(of: chatID) == "slack" ? "source_slack_message_id" : "source_message_id"] = messageID
        return try await api.createTask(fields)
    }

    func addToTicket(_ reference: String, messageID: Int, in chatID: String, wholeThread: Bool, confirmsCopy: Bool) async throws -> String {
        try await api.addToTicket(source: recordSource(of: chatID), messageID: messageID, reference: reference, wholeThread: wholeThread, confirmsCopy: confirmsCopy)
    }

    func searchTickets(_ search: String) async throws -> [VerbaTicket] {
        try await api.searchTickets(search).compactMap { row in
            guard let reference = row["reference"]?.string else { return nil }
            return VerbaTicket(id: reference, subject: row["subject"]?.string ?? "", status: row["status_label"]?.string ?? "")
        }
    }

    func takeAlert(_ messageID: Int, in chatID: String) {
        changeAlert(messageID, in: chatID) { api, id in try await api.acknowledgeAlert(id: id) }
    }

    func resolveAlert(_ messageID: Int, in chatID: String) {
        changeAlert(messageID, in: chatID) { api, id in try await api.resolveAlert(id: id) }
    }

    private func changeAlert(_ messageID: Int, in chatID: String, _ call: @escaping @Sendable (VerbaAPI, Int) async throws -> VerbaAPIAlert) {
        guard let alert = message(messageID, in: chatID)?.alert, alert.status != .resolved, !workingCards.contains(messageID) else { return }
        workingCards.insert(messageID)
        let api = api
        Task {
            do {
                let answer = try await call(api, alert.id)
                changeMessage(messageID, in: chatID) { $0.alert = VerbaRemote.alert(answer) }
            } catch {
                writeProblem = VerbaWriteProblem(text: error.localizedDescription)
            }
            workingCards.remove(messageID)
        }
    }

    private func changeMessage(_ messageID: Int, in chatID: String, _ change: (inout VerbaMessage) -> Void) {
        if var list = messages[chatID], let index = list.firstIndex(where: { $0.id == messageID }) {
            change(&list[index])
            messages[chatID] = list
        }
        for (parentID, replies) in threadReplies {
            guard let index = replies.firstIndex(where: { $0.id == messageID }) else { continue }
            var list = replies
            change(&list[index])
            threadReplies[parentID] = list
        }
    }

    func place(of chatID: String) -> String {
        guard let chat = chat(chatID) else { return "" }
        return chat.isDesk ? "#\(chat.title)" : title(of: chat)
    }

    var forwardTargets: [VerbaChat] {
        chats.filter { $0.kind != .alerts && $0.ulid != nil && $0.isMember && !$0.isArchived }
    }

    func forward(_ message: VerbaMessage, from sourceChatID: String, to chatID: String, key: String) async -> String? {
        let refusal = L10n.text("The message was not forwarded")
        guard let ulid = chat(chatID)?.ulid else { return refusal }
        do {
            if message.isSlack {
                guard canForwardSlack(message, in: sourceChatID), let source = slackForwardSource(message.id, in: sourceChatID) else { return refusal }
                try await api.forwardSlack(channelID: source.channelID, ts: source.ts, to: ulid, key: key)
            } else {
                guard message.id > 0 else { return refusal }
                try await api.forward(messageID: message.id, to: ulid, key: key)
            }
            return nil
        } catch {
            return error.shownReason(orElse: refusal)
        }
    }

    func canForwardSlack(_ message: VerbaMessage, in chatID: String) -> Bool {
        guard message.isSlack, !message.isDeleted, !message.isSystem, !message.isGap else { return false }
        guard message.delivery != .sending, message.delivery != .failed else { return false }
        guard message.voiceURL == nil, !message.hasAudioFile else { return false }
        let hasTextOrFiles = !message.body.isEmpty || message.attachment != nil || !message.moreFiles.isEmpty
        return hasTextOrFiles && slackForwardSource(message.id, in: chatID) != nil
    }

    private func slackForwardSource(_ messageID: Int, in chatID: String) -> (channelID: Int, ts: String)? {
        if let target = slackTarget(messageID, in: chatID) {
            return target
        }
        guard let channelID = directSlack[chatID]?.channelID, let ts = slackTSByMessageID[messageID] else { return nil }
        return (channelID, ts)
    }

    func loadScheduled() async {
        do {
            let answer = try await api.scheduled()
            let map = ulidToChatID
            if case .array(let rows) = answer["data"] ?? .null {
                scheduled = rows.compactMap { VerbaRemote.scheduled($0, ulidToChatID: map) }
                if accountTimeZone == nil {
                    accountTimeZone = rows.first?["timezone"]?.string.flatMap(TimeZone.init(identifier:))
                }
            }
            scheduledProblem = nil
        } catch where error.isCancellation {
            return
        } catch {
            scheduledProblem = error.localizedDescription
        }
    }

    func schedule(_ outgoing: VerbaOutgoing, to chatID: String, at date: Date, threadID: Int? = nil) async -> VerbaWriteOutcome {
        let refusal = L10n.text("The message was not sent.")
        guard !outgoing.text.isEmpty, let chat = chat(chatID) else { return .refused(refusal) }
        if let threadID, chat.isSlack, slackTSByMessageID[threadID] == nil { return .refused(refusal) }
        let parentID = threadID ?? outgoing.quote?.messageID
        if !outgoing.notifiesEveryone, asksEveryone(outgoing, in: chatID, parentID: parentID) { return .asksEveryone }
        let attempted = [chatID, parentID.map(String.init) ?? "", outgoing.slackText, String(outgoing.alsoToChannel)]
        let key = scheduleAttempt.flatMap { $0.message == attempted ? $0.key : nil } ?? outgoing.key
        scheduleAttempt = (attempted, key)
        do {
            let channelID = try await slackChannelForSending(in: chatID, parentID: parentID)
            try await api.schedule(
                ulid: chat.ulid,
                slackChannelID: channelID,
                text: channelID == nil ? outgoing.text : outgoing.slackText,
                sendAt: serverSendAt(date),
                key: key,
                parentID: parentID,
                threadTS: threadID.flatMap { slackTSByMessageID[$0] },
                alsoToChannel: outgoing.alsoToChannel,
                notifiesEveryone: outgoing.notifiesEveryone
            )
        } catch {
            if error.isForbidden {
                Task { await refreshAfterChange() }
            }
            return error.asksEveryone ? .asksEveryone : .refused(error.shownReason(orElse: refusal))
        }
        scheduleAttempt = nil
        await loadScheduled()
        return .done
    }

    func scheduledMessage(_ id: Int) -> VerbaScheduledMessage? {
        scheduled.first { $0.id == id }
    }

    var scheduledByTime: [VerbaScheduledMessage] {
        scheduled.sorted { ($0.failure != nil ? 0 : 1, $0.sendAt) < ($1.failure != nil ? 0 : 1, $1.sendAt) }
    }

    func nextScheduled(in chatID: String) -> VerbaScheduledMessage? {
        scheduledByTime.first { $0.chatID == chatID && $0.failure == nil }
    }

    @discardableResult
    func sendScheduledNow(_ id: Int) async -> Bool {
        let chatID = scheduledMessage(id)?.chatID ?? ""
        let isDone = await changeScheduled { try await self.api.sendScheduledNow(id: id) }
        if !chatID.isEmpty {
            await loadMessages(chatID)
        }
        return isDone
    }

    @discardableResult
    func reschedule(_ id: Int, to date: Date) async -> Bool {
        let sendAt = serverSendAt(date)
        return await changeScheduled { try await self.api.reschedule(id: id, sendAt: sendAt) }
    }

    func changeScheduledText(_ id: Int, to text: String) async -> String? {
        let refusal = L10n.text("Not saved, try again later")
        guard let waiting = scheduledMessage(id) else { return refusal }
        do {
            try await api.reschedule(id: id, sendAt: serverSendAt(waiting.sendAt), text: text)
        } catch {
            return error.shownReason(orElse: refusal)
        }
        await loadScheduled()
        return nil
    }

    @discardableResult
    func deleteScheduled(_ id: Int) async -> Bool {
        await changeScheduled { try await self.api.cancelScheduled(id: id) }
    }

    @discardableResult
    private func changeScheduled(_ work: @escaping () async throws -> Void) async -> Bool {
        var isDone = false
        do {
            try await work()
            scheduledProblem = nil
            isDone = true
        } catch {
            scheduledProblem = error.localizedDescription
        }
        await loadScheduled()
        return isDone
    }

    private func serverSendAt(_ date: Date) -> String {
        let formatter = DateFormatter()
        formatter.locale = Locale(identifier: "en_US_POSIX")
        formatter.timeZone = scheduleTimeZone
        formatter.dateFormat = "yyyy-MM-dd HH:mm"
        return formatter.string(from: date)
    }

    func message(_ messageID: Int, in chatID: String) -> VerbaMessage? {
        messages[chatID]?.first { $0.id == messageID } ?? threadParents[messageID]
    }

    private func loadedThreadParent(_ threadTS: String, in chatID: String) -> VerbaMessage? {
        messages[chatID]?.first { slackTSByMessageID[$0.id] == threadTS } ?? threadParents.values.first { slackTSByMessageID[$0.id] == threadTS }
    }

    func threadParentPreview(of message: VerbaMessage, in chatID: String) -> String? {
        guard let threadTS = message.threadParentTS, let parent = loadedThreadParent(threadTS, in: chatID) else { return nil }
        let preview = VerbaRemote.threadPreview(parent.body)
        return preview.isEmpty ? nil : preview
    }

    func threadParentID(of message: VerbaMessage, in chatID: String) async -> Int? {
        guard let threadTS = message.threadParentTS else { return nil }
        if let parent = loadedThreadParent(threadTS, in: chatID) { return parent.id }
        guard let identity, let channelID = chat(chatID)?.slackChannelID,
              let row = try? await api.slackThread(channelID: channelID, ts: threadTS).parent, let ts = row.ts else { return nil }
        var guests: [Int: VerbaPerson] = [:]
        guard let parent = VerbaRemote.slackMessage(row, identity: identity, people: &guests) else { return nil }
        remember(Array(guests.values))
        slackTSByMessageID[parent.id] = ts
        threadParents[parent.id] = parent
        return parent.id
    }

    func replies(to messageID: Int) -> [VerbaMessage] {
        threadReplies[messageID] ?? []
    }

    @discardableResult
    func reply(_ outgoing: VerbaOutgoing, to messageID: Int, in chatID: String) -> Bool {
        guard !outgoing.isEmpty, let parent = message(messageID, in: chatID) else { return false }
        guard let target = slackTarget(messageID, in: chatID) else {
            guard chat(chatID)?.isSlack != true else { return false }
            var quoted = outgoing
            quoted.quote = VerbaQuote(author: person(parent.authorID)?.name ?? "", text: parent.body, messageID: messageID)
            send(quoted, to: chatID)
            return true
        }
        let pending = pendingMessage(outgoing, quote: nil)
        threadReplies[messageID, default: []].append(pending)
        outgoingByID[pending.id] = outgoing
        Task {
            do {
                try await sendToSlack(outgoing, channelID: target.channelID, threadTS: target.ts, in: chatID)
                setReplyDelivery(.sent, of: pending.id, to: messageID)
                outgoingByID[pending.id] = nil
                await loadThread(of: messageID, in: chatID)
                if outgoing.alsoToChannel {
                    await loadMessages(chatID)
                }
            } catch {
                setReplyDelivery(.failed, of: pending.id, to: messageID)
                noteUnsent(error, messageID: pending.id, in: chatID, threadID: messageID, files: outgoing.files)
            }
        }
        return true
    }

    private func setReplyDelivery(_ delivery: VerbaDelivery, of replyID: Int, to messageID: Int) {
        guard let at = threadReplies[messageID]?.firstIndex(where: { $0.id == replyID }) else { return }
        threadReplies[messageID]?[at].delivery = delivery
    }

    func loadThread(of messageID: Int, in chatID: String, more: Bool = false) async {
        guard let identity, let target = slackTarget(messageID, in: chatID) else { return }
        let cursor = more ? threadCursors[messageID] : nil
        if more, cursor == nil { return }
        do {
            let answer = try await api.slackThread(channelID: target.channelID, ts: target.ts, cursor: cursor)
            var guests: [Int: VerbaPerson] = [:]
            let rows = answer.replies ?? []
            let replies = rows.compactMap { VerbaRemote.slackMessage($0, identity: identity, people: &guests) }
            remember(Array(guests.values))
            for row in rows {
                if let ts = row.ts {
                    slackTSByMessageID[row.id] = ts
                }
            }
            let shown = threadReplies[messageID] ?? []
            let unsent = unsentRows(in: shown)
            var sent = replies
            if more {
                let unsentIDs = Set(unsent.map(\.id))
                let earlier = shown.filter { !unsentIDs.contains($0.id) }
                let known = Set(earlier.map(\.id))
                sent = earlier + replies.filter { !known.contains($0.id) }
            }
            threadReplies[messageID] = sent + unsent
            threadCursors[messageID] = answer.nextCursor
            threadProblems[messageID] = nil
            if answer.nextCursor == nil, let at = messages[chatID]?.firstIndex(where: { $0.id == messageID }) {
                messages[chatID]?[at].replyCount = sent.count
            }
        } catch where error.isCancellation {
            return
        } catch {
            threadProblems[messageID] = error.localizedDescription
        }
    }

    func isDeskThread(_ messageID: Int, in chatID: String) -> Bool {
        slackTarget(messageID, in: chatID) != nil
    }

    private static func nowTime() -> String {
        Date.now.formatted(.dateTime.hour(.twoDigits(amPM: .omitted)).minute(.twoDigits))
    }

    func toggleReaction(_ emoji: String, on messageID: Int, in chatID: String) {
        guard var list = messages[chatID], let index = list.firstIndex(where: { $0.id == messageID }) else { return }
        let before = list[index].reactions
        list[index].reactions = Self.toggled(emoji, in: before)
        messages[chatID] = list
        if let target = slackTarget(messageID, in: chatID) {
            let existing = before.first { $0.emoji == emoji }
            let adds = existing?.isMine != true
            runDesk({ try await $0.reactSlack(channelID: target.channelID, ts: target.ts, name: existing?.slackName ?? VerbaCustomEmoji.pictureName(of: emoji) ?? VerbaEmojiCatalogue.slackName(of: emoji), emoji: emoji, add: adds) }, revert: { [weak self] in
                guard let at = self?.messages[chatID]?.firstIndex(where: { $0.id == messageID }) else { return }
                self?.messages[chatID]?[at].reactions = before
            })
            return
        }
        guard messageID > 0, chat(chatID)?.ulid != nil else { return }
        run({ try await $0.react(messageID: messageID, emoji: emoji) }, failure: { [weak self] in
            guard let self, let at = self.messages[chatID]?.firstIndex(where: { $0.id == messageID }) else { return }
            self.messages[chatID]?[at].reactions = before
        })
    }

    func toggleReplyReaction(_ emoji: String, on replyID: Int, parentID: Int, in chatID: String) {
        guard var list = threadReplies[parentID], let index = list.firstIndex(where: { $0.id == replyID }) else { return }
        let before = list[index].reactions
        list[index].reactions = Self.toggled(emoji, in: before)
        threadReplies[parentID] = list
        guard let target = slackTarget(replyID, in: chatID) else { return }
        let existing = before.first { $0.emoji == emoji }
        let adds = existing?.isMine != true
        runDesk({ try await $0.reactSlack(channelID: target.channelID, ts: target.ts, name: existing?.slackName ?? VerbaCustomEmoji.pictureName(of: emoji) ?? VerbaEmojiCatalogue.slackName(of: emoji), emoji: emoji, add: adds) }, revert: { [weak self] in
            guard let at = self?.threadReplies[parentID]?.firstIndex(where: { $0.id == replyID }) else { return }
            self?.threadReplies[parentID]?[at].reactions = before
        })
    }

    private static func toggled(_ emoji: String, in current: [VerbaReaction]) -> [VerbaReaction] {
        var reactions = current
        if let existing = reactions.firstIndex(where: { $0.emoji == emoji }) {
            if reactions[existing].isMine {
                reactions[existing].count -= 1
                reactions[existing].isMine = false
                reactions[existing].personIDs.removeAll { $0 == meID }
                if reactions[existing].count <= 0 {
                    reactions.remove(at: existing)
                }
            } else {
                reactions[existing].count += 1
                reactions[existing].isMine = true
                if !reactions[existing].personIDs.isEmpty {
                    reactions[existing].personIDs.append(meID)
                }
            }
        } else {
            reactions.append(VerbaReaction(emoji: emoji, count: 1, isMine: true, personIDs: [meID]))
        }
        return reactions
    }

    func reactorNames(of reaction: VerbaReaction) -> [String] {
        guard reaction.slackName == nil || reaction.slackPeople.isEmpty else { return reaction.slackPeople }
        return reaction.personIDs.compactMap { personID in
            personID == Self.meID ? L10n.text("You") : person(personID)?.name
        }
    }

    func callSummary(callUlid: String) async throws -> [VerbaAPICallSummary.Recording] {
        let answer = try await api.callSummary(callUlid: callUlid)
        for index in calls.indices where calls[index].callUlid == callUlid {
            calls[index].hasUnreadSummary = false
        }
        return answer.recordings ?? []
    }

    func translateRecording(_ recording: VerbaAPICallSummary.Recording, into language: String) async throws -> VerbaRecordingTranslation {
        let api = api
        let ulid = recording.ulid
        async let summary = api.translateRecording(ulid: ulid, part: "summary", language: language)
        async let decisions = api.translateRecording(ulid: ulid, part: "decisions", language: language)
        async let actionItems = api.translateRecording(ulid: ulid, part: "action_items", language: language)
        async let transcript = api.translateRecording(ulid: ulid, part: "transcript", language: language)
        return try await VerbaRecordingTranslation(
            summary: summary.text,
            decisions: decisions.items ?? [],
            actionItems: actionItems.items ?? [],
            transcript: transcript.lines ?? []
        )
    }

    func profileCard(of personID: Int) async throws -> VerbaAPIProfileCard? {
        guard personID > 0, person(personID)?.isApp != true, let identity else { return nil }
        return try await api.profileCard(userID: identity.remote(personID))
    }

    func editedVersions(of messageID: Int, in chatID: String) async throws -> [VerbaEditedVersion] {
        guard let channelID = chat(chatID)?.slackChannelID, let ts = slackTSByMessageID[messageID] else {
            return (message(messageID, in: chatID)?.earlierVersions ?? []).map { VerbaEditedVersion(text: $0, replacedAt: nil) }
        }
        let answer = try await api.slackVersions(channelID: channelID, ts: ts)
        return (answer.versions ?? []).map {
            VerbaEditedVersion(text: $0.nodes?.plainText.trimmingCharacters(in: .whitespacesAndNewlines) ?? "", replacedAt: VerbaRemote.date($0.replacedAt))
        }
    }

    func polish(_ text: String) async throws -> VerbaAPIPolish {
        try await api.polish(text)
    }

    func shareAnswer(of messageID: Int, in chatID: String) {
        guard let ulid = message(messageID, in: chatID)?.assistant?.shareULID, !workingCards.contains(messageID) else { return }
        workingCards.insert(messageID)
        let api = api
        Task {
            do {
                if try await api.shareAnswer(questionULID: ulid) {
                    changeMessage(messageID, in: chatID) { $0.assistant?.shareULID = nil }
                    await loadMessages(chatID)
                } else {
                    writeProblem = VerbaWriteProblem(text: L10n.text("It was not shared. Try again."))
                }
            } catch {
                writeProblem = VerbaWriteProblem(text: L10n.text("It was not shared. Try again."))
            }
            workingCards.remove(messageID)
        }
    }

    func decideApproval(of messageID: Int, in chatID: String, approve: Bool) {
        guard let approval = message(messageID, in: chatID)?.approval, approval.status == .pending, !workingCards.contains(messageID) else { return }
        workingCards.insert(messageID)
        let api = api
        Task {
            do {
                let status = try await api.decideApproval(ulid: approval.ulid, approve: approve)
                let decided = VerbaApproval.Status(rawValue: status ?? "").flatMap { $0 == .pending ? nil : $0 } ?? .expired
                changeMessage(messageID, in: chatID) { $0.approval?.status = decided }
            } catch {
                writeProblem = VerbaWriteProblem(text: error.localizedDescription)
            }
            workingCards.remove(messageID)
        }
    }

    func setStatus(emoji: String?, text: String?, clearAfter: VerbaClearAfter, pickedUntil: Date? = nil, isDurationPicked: Bool = true) async -> String? {
        do {
            let presence: VerbaAPIPresence?
            if emoji == nil && text == nil {
                presence = try await api.clearStatus()
            } else {
                let until = clearAfter.statusUntil(isDurationPicked: isDurationPicked, currentUntil: myStatusUntil, pickedUntil: pickedUntil)
                presence = try await api.updateStatus(emoji: emoji, text: text, until: until, clearAfter: clearAfter.serverKey)
            }
            applyMyStatus(presence?.staffStatus)
            return nil
        } catch {
            return error.localizedDescription
        }
    }

    func setDoNotDisturb(_ choice: VerbaDoNotDisturb) async -> String? {
        let previous = VerbaSettings.shared.doNotDisturb
        do {
            VerbaSettings.shared.doNotDisturb = choice
            applyPresence(try await api.updateFocus(minutes: choice.focusMinutes))
            return nil
        } catch {
            VerbaSettings.shared.doNotDisturb = previous
            return error.localizedDescription
        }
    }

    func setQuietHours(fromMinutes: Int?, toMinutes: Int?) async -> String? {
        do {
            let presence = try await api.updateQuietHours(from: fromMinutes.map(VerbaSettings.clock), to: toMinutes.map(VerbaSettings.clock))
            applyPresence(presence)
            return nil
        } catch {
            return error.localizedDescription
        }
    }

    var myStatusClearAfter: VerbaClearAfter?
    var myStatusUntil: Date?

    private func applyPresence(_ presence: VerbaAPIPresence?) {
        guard let presence, !isForgotten else { return }
        applyMyStatus(presence.staffStatus)
        VerbaSettings.shared.applyFocus(until: presence.focusUntil.flatMap { ISO8601DateFormatter().date(from: $0) })
        VerbaSettings.shared.applyQuietHours(from: presence.quietHours?.from, to: presence.quietHours?.to)
    }

    private func applyMyStatus(_ status: VerbaAPIPresence.Status?) {
        myStatusEmoji = status?.emoji
        myStatusText = status?.text
        myStatusUntil = VerbaRemote.date(status?.until)
        myStatusClearAfter = VerbaClearAfter(serverKey: status?.clearAfter) ?? (myStatusUntil == nil ? nil : .pick)
        guard let index = people.firstIndex(where: { $0.id == Self.meID }) else { return }
        people[index].statusEmoji = myStatusEmoji
        people[index].statusText = myStatusText
    }

    private func update(_ chatID: String, _ change: (inout VerbaChat) -> Void) {
        guard let index = chats.firstIndex(where: { $0.id == chatID }) else { return }
        change(&chats[index])
    }
}

struct VerbaDeskListing: Identifiable, Hashable, Sendable {
    var id: String { chatID }
    let chatID: String
    var slackChannelID: Int?
    var ulid: String?
    var title: String
    var topic: String?
    var memberCount: Int
    var isMember: Bool
    var isTeam = false
}

struct VerbaDeskCreation: Sendable {
    let chatID: String?
    let problem: String?
    let warning: String?
    var needsSlackOnWeb = false
}

struct VerbaWriteProblem: Identifiable, Equatable, Sendable {
    let id = UUID()
    let text: String
}
