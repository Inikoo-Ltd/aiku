import SwiftUI
import UIKit

struct VerbaProfileSheet: View {
    let personID: Int
    @Environment(AppRouter.self) private var router
    @Environment(VerbaTabs.self) private var tabs
    @Environment(ToastCenter.self) private var toasts
    private let store = VerbaStore.shared

    var body: some View {
        if let person = store.person(personID) {
            VStack(alignment: .leading, spacing: 14) {
                identity(person)
                if let status = person.status {
                    Text(verbatim: status)
                        .font(.system(size: 14))
                        .foregroundStyle(VerbaColor.text)
                        .frame(maxWidth: .infinity, alignment: .leading)
                        .padding(.horizontal, 12)
                        .frame(minHeight: 38)
                        .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 8))
                }
                if isMe {
                    VerbaSecondaryButton(title: "Set a status", systemImage: "face.smiling") {
                        tabs.profile = nil
                        tabs.showsStatus = true
                    }
                } else {
                    actions(person)
                }
                details(person)
            }
            .padding(.horizontal, 20)
            .padding(.top, 28)
            .padding(.bottom, 16)
        }
    }

    private var isMe: Bool { personID == VerbaStore.meID }

    private func identity(_ person: VerbaPerson) -> some View {
        HStack(alignment: .top, spacing: 14) {
            VerbaAvatar(person, size: 72)
            VStack(alignment: .leading, spacing: 4) {
                HStack(spacing: 6) {
                    Text(verbatim: person.name)
                        .font(.system(size: 20, weight: .bold))
                        .foregroundStyle(VerbaColor.text)
                    if isMe {
                        Button {
                            tabs.profile = nil
                            tabs.showsStatus = true
                        } label: {
                            Image(systemName: "pencil")
                                .font(.system(size: 13))
                                .foregroundStyle(VerbaColor.muted)
                                .frame(width: 28, height: 28)
                        }
                        .buttonStyle(.plain)
                        .accessibilityLabel("Edit your status")
                    }
                }
                HStack(spacing: 6) {
                    Text(verbatim: person.organisationCode)
                        .font(.system(size: 10, weight: .bold))
                        .foregroundStyle(VerbaColor.textSoft)
                        .padding(.horizontal, 5)
                        .padding(.vertical, 1)
                        .background(VerbaColor.accentSoft, in: RoundedRectangle(cornerRadius: 3))
                    Text(verbatim: person.organisationName)
                        .font(.system(size: 13))
                        .foregroundStyle(VerbaColor.textSoft)
                }
                Text(person.isOnline ? "Active now" : "Away")
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(person.isOnline ? VerbaColor.online : VerbaColor.muted)
            }
            Spacer(minLength: 0)
        }
    }

    private func actions(_ person: VerbaPerson) -> some View {
        HStack(spacing: 8) {
            Button {
                Task {
                    guard let chatID = await store.directChat(with: person.id) else { return }
                    tabs.profile = nil
                    if tabs.visibleChatID != chatID {
                        router.open(VerbaRoute.chat(id: chatID))
                    }
                }
            } label: {
                Label("Message", systemImage: "text.bubble")
                    .font(.system(size: 15, weight: .bold))
                    .foregroundStyle(.white)
                    .frame(maxWidth: .infinity, minHeight: 44)
                    .background(VerbaColor.primary, in: RoundedRectangle(cornerRadius: 8))
            }
            .buttonStyle(.plain)
            HStack(spacing: 0) {
                Button {
                    startCall(isVideo: false)
                } label: {
                    Label("Call", systemImage: "phone")
                        .font(.system(size: 15, weight: .semibold))
                        .foregroundStyle(VerbaColor.text)
                        .frame(maxWidth: .infinity, minHeight: 44)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                Rectangle().fill(VerbaColor.lineStrong).frame(width: 1, height: 44)
                Menu {
                    Button("Voice call", systemImage: "phone") { startCall(isVideo: false) }
                    Button("Video call", systemImage: "video") { startCall(isVideo: true) }
                    Button("Copy call link", systemImage: "link") {
                        UIPasteboard.general.string = "https://aiku.io/vx/meet/\(person.handle)"
                        tabs.profile = nil
                        toasts.show("Link copied")
                    }
                } label: {
                    Image(systemName: "chevron.down")
                        .font(.system(size: 12, weight: .semibold))
                        .foregroundStyle(VerbaColor.muted)
                        .frame(width: 40, height: 44)
                        .contentShape(Rectangle())
                }
                .accessibilityLabel("More ways to call")
            }
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
            .frame(maxWidth: .infinity)
        }
    }

    private func details(_ person: VerbaPerson) -> some View {
        VStack(spacing: 0) {
            if let offset = person.utcOffsetHours {
                detailRow(systemImage: "clock", title: "Local time") {
                    HStack(spacing: 6) {
                        Text(verbatim: localTime(offsetHours: offset))
                            .font(.system(size: 14, weight: .semibold))
                        Text(verbatim: offsetLabel(offset))
                            .font(.system(size: 10, weight: .bold))
                            .padding(.horizontal, 4)
                            .padding(.vertical, 1)
                            .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 3))
                    }
                    .foregroundStyle(VerbaColor.text)
                    if let difference = differenceText(offsetHours: offset) {
                        Text(verbatim: difference)
                            .font(.system(size: 12))
                            .foregroundStyle(VerbaColor.muted)
                    }
                }
            }
            if let city = person.officeCity {
                detailRow(systemImage: "mappin.and.ellipse", title: "Office") {
                    Text(verbatim: city)
                        .font(.system(size: 14, weight: .semibold))
                        .foregroundStyle(VerbaColor.text)
                    if let country = person.officeCountry {
                        Text(verbatim: country)
                            .font(.system(size: 12))
                            .foregroundStyle(VerbaColor.muted)
                    }
                }
            }
            if let until = person.onLeaveUntil {
                detailRow(systemImage: "calendar", title: "On leave") {
                    Text(L10n.format("Until %@", until))
                        .font(.system(size: 14, weight: .semibold))
                        .foregroundStyle(VerbaColor.text)
                }
            }
        }
    }

    private func detailRow<Value: View>(systemImage: String, title: String, @ViewBuilder value: () -> Value) -> some View {
        HStack(alignment: .firstTextBaseline, spacing: 10) {
            Image(systemName: systemImage)
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.muted)
                .frame(width: 20)
            Text(L10n.text(title))
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.textSoft)
                .frame(width: 96, alignment: .leading)
            VStack(alignment: .leading, spacing: 2) {
                value()
            }
            Spacer(minLength: 0)
        }
        .padding(.vertical, 12)
        .overlay(alignment: .top) {
            Rectangle().fill(VerbaColor.line).frame(height: 1)
        }
        .accessibilityElement(children: .combine)
    }

    private func startCall(isVideo: Bool) {
        tabs.profile = nil
        VerbaCallCenter.shared.call(personID, isVideo: isVideo)
    }

    private func localTime(offsetHours: Int) -> String {
        var style = Date.FormatStyle.dateTime.hour(.twoDigits(amPM: .omitted)).minute(.twoDigits)
        style.timeZone = TimeZone(secondsFromGMT: offsetHours * 3600) ?? .gmt
        return Date.now.formatted(style)
    }

    private func offsetLabel(_ hours: Int) -> String {
        hours >= 0 ? "UTC+\(hours)" : "UTC\(hours)"
    }

    private func differenceText(offsetHours: Int) -> String? {
        let mine = TimeZone.current.secondsFromGMT() / 3600
        let difference = offsetHours - mine
        if difference == 0 { return L10n.text("Same time as you") }
        return difference < 0
            ? L10n.format("%lld h behind you", -difference)
            : L10n.format("%lld h ahead of you", difference)
    }
}
