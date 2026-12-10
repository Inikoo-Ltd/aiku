import SwiftUI

struct MenuProfileCard: View {
    @Environment(AppRouter.self) private var router
    @Environment(Session.self) private var session

    var body: some View {
        Button {
            router.open(ShellRoute.profile)
        } label: {
            HStack(spacing: 12) {
                if session.hasProfile {
                    Avatar(session.profile.initials, size: 44)
                } else {
                    SkeletonBlock(width: 44, height: 44, radius: 22)
                }
                VStack(alignment: .leading, spacing: 2) {
                    if session.hasProfile {
                        Text(session.profile.name)
                            .font(.aiku(16, .bold))
                            .foregroundStyle(AikuColor.text)
                    } else {
                        SkeletonBlock(width: 160, height: 16)
                            .padding(.vertical, 2)
                    }
                    Text("Profile & settings")
                        .font(.aiku(13))
                        .foregroundStyle(AikuColor.text3)
                }
                .frame(maxWidth: .infinity, alignment: .leading)
                AppIcon.chevronRight.image
                    .font(.system(size: 14, weight: .semibold))
                    .foregroundStyle(AikuColor.faint)
                    .accessibilityHidden(true)
            }
            .padding(.horizontal, 14)
            .padding(.vertical, 12)
            .cardSurface()
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }
}

struct ProfileSettingsLink: View {
    @Environment(AppRouter.self) private var router

    var body: some View {
        Button {
            router.open(ShellRoute.profile)
        } label: {
            HStack(spacing: 12) {
                Text("Profile & settings")
                    .font(.aiku(15, .semibold))
                    .foregroundStyle(AikuColor.text)
                    .frame(maxWidth: .infinity, alignment: .leading)
                AppIcon.chevronRight.image
                    .font(.system(size: 14, weight: .semibold))
                    .foregroundStyle(AikuColor.faint)
                    .accessibilityHidden(true)
            }
            .padding(.horizontal, 14)
            .frame(minHeight: 56)
            .cardSurface()
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }
}
