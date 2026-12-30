import SwiftUI

struct HiruHomeView: View {
    @Environment(AppRouter.self) private var router
    @Environment(Session.self) private var session
    @Environment(AuthStore.self) private var authStore
    @Environment(HiruTabs.self) private var tabs
    private let clocking = ClockingStore.shared
    private let appVersions = AppVersionStore.shared
    private let inbox = ShellInboxStore.shared

    var body: some View {
        ScreenScaffold(spacing: 20) {
            HeaderContainer {
                header
            }
        } content: {
            if case .available(_, let latestVersionName, let updateURL) = appVersions.banner {
                AppUpdateBanner(latestVersionName: latestVersionName, updateURL: updateURL) {
                    appVersions.dismissBanner()
                }
            }
            clockingCard
            ProfileSettingsLink()
                .accessibilityIdentifier("hiru.home.profileSettings")
        } footer: {
            EmptyView()
        }
        .task {
            await clocking.load()
        }
        .screenRefreshable {
            if authStore.mobileProfile == nil {
                await authStore.refreshProfile()
            }
            await clocking.load()
        }
    }

    private var header: some View {
        HStack(spacing: 12) {
            Button {
                router.open(ShellRoute.profile)
            } label: {
                if session.hasProfile {
                    Avatar(session.profile.initials, size: 44)
                        .overlay(Circle().strokeBorder(Color.white.opacity(0.25), lineWidth: 2))
                } else {
                    SkeletonBlock(width: 44, height: 44, radius: 22, color: AikuColor.onNav.opacity(0.25))
                }
            }
            .buttonStyle(.plain)
            .accessibilityLabel("Your profile and settings")
            .accessibilityIdentifier("hiru.home.profile")
            VStack(alignment: .leading, spacing: 2) {
                Text(session.profile.organisation.isEmpty ? L10n.text("Hiru") : session.profile.organisation)
                    .font(.aiku(12))
                    .foregroundStyle(AikuColor.onNav2)
                    .lineLimit(1)
                if session.hasProfile {
                    Text(Greeting.text(hour: Calendar.current.component(.hour, from: .now), firstName: session.profile.firstName))
                        .font(.aiku(20, .bold))
                        .foregroundStyle(AikuColor.onNav)
                        .lineLimit(1)
                        .minimumScaleFactor(0.75)
                        .accessibilityAddTraits(.isHeader)
                } else {
                    SkeletonBlock(width: 200, height: 20, radius: 6, color: AikuColor.onNav.opacity(0.25))
                        .padding(.vertical, 4)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            inboxButton
        }
        .padding(.top, 4)
        .padding(.bottom, 8)
    }

    private var inboxButton: some View {
        Button {
            tabs.select(.inbox, router: router)
        } label: {
            AppIcon.bell.image
                .font(.system(size: 20, weight: .medium))
                .foregroundStyle(AikuColor.onNav)
                .frame(width: 44, height: 44)
                .overlay(alignment: .topTrailing) {
                    if inbox.unreadCount > 0 {
                        CountBadge(count: inbox.unreadCount).offset(x: -2, y: 4)
                    }
                }
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(L10n.text("Inbox"))
        .accessibilityValue(InboxFormat.kicker(unread: inbox.unreadCount))
        .accessibilityIdentifier("hiru.home.inbox")
    }

    private var clockingCard: some View {
        TimelineView(.everyMinute) { _ in
            clockingCardContent(HiruHomeContent.clockStatus(clocking))
        }
    }

    private func clockingCardContent(_ status: HiruClockStatus?) -> some View {
        let isClockedIn = status?.isClockedIn == true
        return ButtonBesideOrBelow(minimumMainWidth: clockingMinimumMainWidth(status)) {
            HStack(spacing: 14) {
                clockingIcon(isClockedIn: isClockedIn)
                clockingTexts(status)
                    .frame(maxWidth: .infinity, alignment: .leading)
            }
            clockingButton
        }
        .padding(16)
        .cardSurface()
        .accessibilityElement(children: .contain)
        .accessibilityLabel("Clocking")
    }

    private func clockingMinimumMainWidth(_ status: HiruClockStatus?) -> CGFloat {
        guard let status else { return 0 }
        let smallTexts = [status.detail, HiruHomeContent.weekTotal(clocking).map { L10n.format("This week %@", $0) }]
            .compactMap { $0 }
        let lastUpdatedTexts = [clocking.lastUpdated.map { LastUpdatedText.label(for: $0) }].compactMap { $0 }
        let longestWord = max(
            LongestWord.width(of: [status.title], fontSize: 16, weight: .bold),
            LongestWord.width(of: smallTexts, fontSize: 13, weight: .regular),
            LongestWord.width(of: lastUpdatedTexts, fontSize: 12, weight: .regular)
        )
        return 44 + 14 + longestWord
    }

    private func clockingIcon(isClockedIn: Bool) -> some View {
        AppIcon.faUserClock.image
            .font(.system(size: 20))
            .foregroundStyle(isClockedIn ? AikuColor.success : AikuColor.text3)
            .frame(width: 44, height: 44)
            .background(isClockedIn ? AikuColor.successSoft : AikuColor.bg, in: Circle())
            .accessibilityHidden(true)
    }

    private var clockingButton: some View {
        AikuButton("Clocking", size: .small) {
            tabs.select(.clocking, router: router)
        }
        .accessibilityIdentifier("hiru.home.clocking")
    }

    private func clockingTexts(_ status: HiruClockStatus?) -> some View {
        VStack(alignment: .leading, spacing: status == nil ? 8 : 2) {
            if let status {
                Text(status.title)
                    .font(.aiku(16, .bold))
                    .foregroundStyle(AikuColor.text)
                Text(status.detail)
                    .font(.aiku(13))
                    .foregroundStyle(AikuColor.text3)
                if let weekTotal = HiruHomeContent.weekTotal(clocking) {
                    Text("This week \(weekTotal)")
                        .font(.aiku(13))
                        .foregroundStyle(AikuColor.text3)
                }
                if let lastUpdated = clocking.lastUpdated {
                    Text(LastUpdatedText.label(for: lastUpdated))
                        .font(.aiku(12))
                        .foregroundStyle(AikuColor.text3)
                }
            } else {
                SkeletonBlock(width: 150, height: 14)
                SkeletonBlock(width: 110, height: 11)
            }
        }
    }
}
