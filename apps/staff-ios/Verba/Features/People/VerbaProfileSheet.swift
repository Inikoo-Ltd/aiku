import SwiftUI
import UIKit

struct VerbaProfileSheet: View {
    let personID: Int
    @Environment(AppRouter.self) private var router
    @Environment(VerbaTabs.self) private var tabs
    @Environment(ToastCenter.self) private var toasts
    private let store = VerbaStore.shared
    @State private var card: VerbaAPIProfileCard?
    @State private var isEditingNickname = false
    @State private var nicknameDraft = ""
    @State private var nicknameProblem: String?
    @State private var isSavingNickname = false

    var body: some View {
        if let person = store.person(personID) {
            VStack(alignment: .leading, spacing: 14) {
                identity(person)
                if let status = person.shownStatus {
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
                    teamButton(person)
                    if isEditingNickname {
                        nicknameEditor(person)
                    }
                }
                details(person)
            }
            .padding(.horizontal, 20)
            .padding(.top, 28)
            .padding(.bottom, 16)
            .task(id: personID) {
                card = try? await store.profileCard(of: personID)
            }
        }
    }

    private var organisation: VerbaAPIProfileCard.Organisation? {
        card?.organisations?.first
    }

    private var timeZone: TimeZone? {
        card?.timezone.flatMap(TimeZone.init(identifier:))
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
                    } else if !person.isApp {
                        Button {
                            startNickname()
                        } label: {
                            Image(systemName: "pencil")
                                .font(.system(size: 13))
                                .foregroundStyle(VerbaColor.muted)
                                .frame(width: 28, height: 28)
                        }
                        .buttonStyle(.plain)
                        .accessibilityLabel("Set a nickname")
                    }
                }
                if let ownName = store.ownName(of: personID) {
                    Text(verbatim: ownName)
                        .font(.system(size: 13))
                        .foregroundStyle(VerbaColor.textSoft)
                }
                if let organisation {
                    HStack(spacing: 6) {
                        if let code = organisation.code {
                            Text(verbatim: code.uppercased())
                                .font(.system(size: 10, weight: .bold))
                                .foregroundStyle(VerbaColor.textSoft)
                                .padding(.horizontal, 5)
                                .padding(.vertical, 1)
                                .background(VerbaColor.accentSoft, in: RoundedRectangle(cornerRadius: 3))
                        }
                        if let name = organisation.name {
                            Text(verbatim: name)
                                .font(.system(size: 13))
                                .foregroundStyle(VerbaColor.textSoft)
                        }
                    }
                }
                Text(verbatim: person.presenceLabel)
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(person.isQuiet ? VerbaColor.quiet : person.isOnline ? VerbaColor.online : VerbaColor.muted)
            }
            Spacer(minLength: 0)
        }
    }

    private func teamButton(_ person: VerbaPerson) -> some View {
        let isInTeam = store.teamIDs.contains(person.id)
        return VerbaSecondaryButton(title: isInTeam ? "Remove from my team" : "Add to my team", systemImage: isInTeam ? "person.badge.minus" : "person.badge.plus") {
            Task {
                if let problem = await store.toggleTeam(person.id) {
                    toasts.show(problem, tone: .danger)
                } else {
                    toasts.show(store.teamIDs.contains(person.id) ? "Added to my team" : "Removed from my team")
                }
            }
        }
        .frame(maxWidth: .infinity, alignment: .leading)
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
            if let timeZone {
                detailRow(systemImage: "clock", title: "Local time") {
                    HStack(spacing: 6) {
                        Text(verbatim: localTime(in: timeZone))
                            .font(.system(size: 14, weight: .semibold))
                        Text(verbatim: offsetLabel(timeZone))
                            .font(.system(size: 10, weight: .bold))
                            .padding(.horizontal, 4)
                            .padding(.vertical, 1)
                            .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 3))
                    }
                    .foregroundStyle(VerbaColor.text)
                    if card?.isOutsideHours == true {
                        Text("Outside working hours")
                            .font(.system(size: 12))
                            .foregroundStyle(VerbaColor.muted)
                    }
                    if let difference = differenceText(timeZone) {
                        Text(verbatim: difference)
                            .font(.system(size: 12))
                            .foregroundStyle(VerbaColor.muted)
                    }
                }
            }
            if let workplace = card?.workplace, let place = workplace.name ?? workplace.locality {
                detailRow(systemImage: "mappin.and.ellipse", title: "Office") {
                    Text(verbatim: place)
                        .font(.system(size: 14, weight: .semibold))
                        .foregroundStyle(VerbaColor.text)
                    if let whereabouts = whereabouts(of: workplace) {
                        Text(verbatim: whereabouts)
                            .font(.system(size: 12))
                            .foregroundStyle(VerbaColor.muted)
                    }
                }
            }
            if let until = leaveUntil {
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

    private func nicknameEditor(_ person: VerbaPerson) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            Text("Nickname (only you see it)")
                .font(.system(size: 12, weight: .semibold))
                .foregroundStyle(VerbaColor.textSoft)
            HStack(spacing: 8) {
                TextField(store.ownName(of: personID) ?? person.name, text: $nicknameDraft)
                    .font(.system(size: 15))
                    .autocorrectionDisabled()
                    .submitLabel(.done)
                    .onSubmit { saveNickname(nicknameDraft) }
                    .onChange(of: nicknameDraft) { _, value in
                        if value.count > 40 {
                            nicknameDraft = String(value.prefix(40))
                        }
                    }
                    .padding(.horizontal, 12)
                    .frame(height: 42)
                    .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(nicknameProblem == nil ? VerbaColor.lineStrong : VerbaColor.badge))
                    .accessibilityIdentifier("verba.profile.nickname")
                VerbaPrimaryButton(title: "Save", isCompact: true) { saveNickname(nicknameDraft) }
                    .disabled(isSavingNickname)
            }
            HStack(spacing: 12) {
                if store.ownName(of: personID) != nil {
                    Button("Use their own name") { saveNickname(nil) }
                        .font(.system(size: 13, weight: .semibold))
                        .foregroundStyle(VerbaColor.accent)
                        .disabled(isSavingNickname)
                }
                Button("Cancel") { isEditingNickname = false }
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(VerbaColor.textSoft)
            }
            if let nicknameProblem {
                Text(verbatim: nicknameProblem)
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.badge)
            }
        }
    }

    private func startNickname() {
        nicknameDraft = store.nicknames[personID] ?? ""
        nicknameProblem = nil
        isEditingNickname = true
    }

    private func saveNickname(_ nickname: String?) {
        guard !isSavingNickname else { return }
        isSavingNickname = true
        nicknameProblem = nil
        Task {
            defer { isSavingNickname = false }
            do {
                try await store.setNickname(nickname, for: personID)
                isEditingNickname = false
            } catch {
                nicknameProblem = L10n.text("Could not save the nickname. Try again.")
            }
        }
    }

    private func startCall(isVideo: Bool) {
        tabs.profile = nil
        VerbaCallCenter.shared.call(personID, isVideo: isVideo)
    }

    private var leaveUntil: String? {
        guard let text = card?.leaveUntil else { return nil }
        let parser = DateFormatter()
        parser.locale = Locale(identifier: "en_US_POSIX")
        parser.dateFormat = "yyyy-MM-dd"
        guard let day = VerbaRemote.date(text) ?? parser.date(from: String(text.prefix(10))) else { return text }
        let formatter = DateFormatter()
        formatter.locale = L10n.formatLocale
        formatter.setLocalizedDateFormatFromTemplate("d MMM")
        return formatter.string(from: day)
    }

    private func whereabouts(of workplace: VerbaAPIProfileCard.Workplace) -> String? {
        var parts = [workplace.locality, workplace.area].compactMap { $0 }.filter { !$0.isEmpty }
        if workplace.name == nil || workplace.name == workplace.locality {
            parts.removeAll { $0 == workplace.locality }
        }
        if let code = workplace.countryCode, let country = L10n.formatLocale.localizedString(forRegionCode: code) {
            parts.append(country)
        }
        return parts.isEmpty ? nil : parts.joined(separator: ", ")
    }

    private func localTime(in zone: TimeZone) -> String {
        var style = Date.FormatStyle.dateTime.hour(.twoDigits(amPM: .omitted)).minute(.twoDigits)
        style.timeZone = zone
        return Date.now.formatted(style)
    }

    private func offsetLabel(_ zone: TimeZone) -> String {
        let seconds = zone.secondsFromGMT()
        let hours = seconds / 3600
        let minutes = abs(seconds % 3600) / 60
        let sign = seconds >= 0 ? "+" : "-"
        return minutes == 0 ? "UTC\(sign)\(abs(hours))" : String(format: "UTC%@%d:%02d", sign, abs(hours), minutes)
    }

    private func differenceText(_ zone: TimeZone) -> String? {
        let difference = (zone.secondsFromGMT() - TimeZone.current.secondsFromGMT()) / 3600
        if difference == 0 { return L10n.text("Same time as you") }
        return difference < 0
            ? L10n.format("%lld h behind you", -difference)
            : L10n.format("%lld h ahead of you", difference)
    }
}
