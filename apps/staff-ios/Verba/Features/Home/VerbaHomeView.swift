import SwiftUI

struct VerbaHomeView: View {
    @Environment(AppRouter.self) private var router
    @Environment(VerbaTabs.self) private var tabs
    @State private var category = "All"
    @State private var peopleQuery = ""
    @State private var showsNewChat = false
    @State private var showsBrowseDesks = false
    private let store = VerbaStore.shared
    private let categories = ["All", "Announcements", "Operations", "People"]

    var body: some View {
        VStack(spacing: 0) {
            VerbaHeaderBar {
                HStack(spacing: 10) {
                    VerbaMeButton()
                    Text("Home")
                        .font(.system(size: 18, weight: .bold))
                        .foregroundStyle(VerbaColor.sidebarStrong)
                        .accessibilityAddTraits(.isHeader)
                }
            } trailing: {
                VerbaIconButton(systemName: "magnifyingglass", label: "Search Verba") {
                    router.open(VerbaRoute.search)
                }
            }
            ScrollView {
                VStack(alignment: .leading, spacing: 16) {
                    Text(L10n.format("%@, %@", greeting, store.me.firstName))
                        .font(.system(size: 24, weight: .heavy))
                        .foregroundStyle(VerbaColor.text)
                    HStack(spacing: 10) {
                        homeAction("New Verb", systemImage: "square.and.pencil") { showsNewChat = true }
                        homeAction("Browse V-Desks", systemImage: "number") { showsBrowseDesks = true }
                    }
                    highlights
                    updates
                    celebrations
                    peopleCard
                }
                .padding(16)
            }
            .background(VerbaColor.canvas)
            .safeAreaInset(edge: .bottom, spacing: 0) {
                VerbaUpdateCard()
            }
        }
        .verbaStatusBar(onDarkHeader: true)
        .verbaSheet(isPresented: $showsBrowseDesks) {
            VerbaBrowseDesksSheet { chatID in
                showsBrowseDesks = false
                router.open(VerbaRoute.chat(id: chatID))
            }
        }
        .verbaSheet(isPresented: $showsNewChat) {
            VerbaNewChatSheet { chatID in
                showsNewChat = false
                router.open(VerbaRoute.chat(id: chatID))
            }
        }
    }

    private var greeting: String {
        let hour = Calendar.current.component(.hour, from: .now)
        switch hour {
        case 5..<12: return L10n.text("Good morning")
        case 12..<18: return L10n.text("Good afternoon")
        default: return L10n.text("Good evening")
        }
    }

    private func homeAction(_ title: String, systemImage: String, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Label(L10n.text(title), systemImage: systemImage)
                .font(.system(size: 14, weight: .semibold))
                .foregroundStyle(VerbaColor.text)
                .frame(maxWidth: .infinity, minHeight: 40)
                .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 8))
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
        }
        .buttonStyle(.plain)
    }

    private var highlights: some View {
        VStack(alignment: .leading, spacing: 10) {
            Text("Highlights")
                .font(.system(size: 16, weight: .bold))
                .foregroundStyle(VerbaColor.text)
            ScrollView(.horizontal, showsIndicators: false) {
                HStack(spacing: 6) {
                    ForEach(categories, id: \.self) { name in
                        Button {
                            category = name
                        } label: {
                            Text(L10n.text(name))
                                .font(.system(size: 13, weight: .semibold))
                                .foregroundStyle(category == name ? .white : VerbaColor.textSoft)
                                .padding(.horizontal, 12)
                                .frame(minHeight: 30)
                                .background(category == name ? VerbaColor.sidebar : VerbaColor.surface, in: Capsule())
                                .overlay(Capsule().strokeBorder(category == name ? .clear : VerbaColor.lineStrong))
                        }
                        .buttonStyle(.plain)
                    }
                }
            }
            let shown = store.stories.filter { category == "All" || $0.category == category }
            if shown.isEmpty {
                Text("Nothing new this week yet.")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                    .padding(.vertical, 8)
            }
            ForEach(shown) { story in
                storyCard(story)
            }
        }
    }

    private func storyCard(_ story: VerbaStory) -> some View {
        VStack(alignment: .leading, spacing: 6) {
            if story.hasPicture {
                RoundedRectangle(cornerRadius: 8)
                    .fill(VerbaColor.accentSoft)
                    .frame(height: 130)
                    .overlay(Text(verbatim: "[story picture]").font(.system(size: 12)).foregroundStyle(VerbaColor.muted))
                    .padding(.bottom, 4)
            }
            Text(verbatim: "\(story.category) · \(story.day)")
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.muted)
            Text(verbatim: story.headline)
                .font(.system(size: 15, weight: .bold))
                .foregroundStyle(VerbaColor.text)
            Text(verbatim: story.blurb)
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.textSoft)
            Text(verbatim: "\(story.author) · \(story.place)")
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.muted)
        }
        .padding(12)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 10))
        .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(VerbaColor.line))
    }

    private var updates: some View {
        VStack(spacing: 12) {
            ForEach(store.updates) { update in
                HStack(alignment: .top, spacing: 10) {
                    VerbaAvatar(initials: update.initials, colourSeed: update.colourSeed, size: 28)
                    (Text(verbatim: update.lead).bold() + Text(verbatim: " \(update.rest)"))
                        .font(.system(size: 14))
                        .foregroundStyle(VerbaColor.text)
                        .frame(maxWidth: .infinity, alignment: .leading)
                    Text(L10n.text(update.day))
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.muted)
                }
            }
        }
        .padding(.horizontal, 4)
    }

    private var celebrations: some View {
        VStack(alignment: .leading, spacing: 6) {
            Text("Celebrations")
                .font(.system(size: 15, weight: .bold))
                .foregroundStyle(VerbaColor.text)
            (Text(verbatim: "Ana has been with us 5 years").bold() + Text(verbatim: " She started in goods in at Europa Drive."))
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.text)
        }
        .padding(12)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 10))
        .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(VerbaColor.line))
    }

    private var peopleCard: some View {
        let query = peopleQuery.trimmingCharacters(in: .whitespaces)
        let starred = store.chats.filter { $0.isStarred }.compactMap(\.directPersonID).compactMap(store.person)
        let recent = [3, 4].compactMap(store.person)
        let found = store.coworkers.filter { $0.name.localizedCaseInsensitiveContains(query) }
        return VStack(alignment: .leading, spacing: 10) {
            Label("People", systemImage: "person.2")
                .font(.system(size: 15, weight: .bold))
                .foregroundStyle(VerbaColor.text)
            TextField(L10n.text("Find someone"), text: $peopleQuery)
                .font(.system(size: 14))
                .padding(.horizontal, 10)
                .frame(height: 36)
                .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(VerbaColor.lineStrong))
            if query.isEmpty {
                peopleGroup("Starred", systemImage: "star.fill", people: starred)
                peopleGroup("Recent", systemImage: nil, people: recent)
            } else {
                peopleGroup(nil, systemImage: nil, people: found)
            }
        }
        .padding(12)
        .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 10))
        .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(VerbaColor.line))
    }

    @ViewBuilder
    private func peopleGroup(_ title: String?, systemImage: String?, people: [VerbaPerson]) -> some View {
        if let title {
            HStack(spacing: 4) {
                if let systemImage {
                    Image(systemName: systemImage).font(.system(size: 10))
                }
                Text(L10n.text(title))
            }
            .font(.system(size: 12, weight: .semibold))
            .foregroundStyle(VerbaColor.muted)
        }
        ForEach(people) { person in
            Button {
                if let chat = store.chats.first(where: { $0.directPersonID == person.id }) {
                    router.open(VerbaRoute.chat(id: chat.id))
                }
            } label: {
                HStack(spacing: 10) {
                    VerbaAvatar(person, size: 26, showsPresence: false)
                    Text(verbatim: person.name)
                        .font(.system(size: 14, weight: .semibold))
                        .foregroundStyle(VerbaColor.text)
                    Spacer()
                    Circle()
                        .fill(person.isOnline ? VerbaColor.online : VerbaColor.lineStrong)
                        .frame(width: 8, height: 8)
                }
                .frame(minHeight: 36)
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
        }
    }
}
