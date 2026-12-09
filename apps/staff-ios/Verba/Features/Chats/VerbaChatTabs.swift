import SwiftUI

struct VerbaChatFilesView: View {
    @State private var filter = "All"
    private let filters = ["All", "Media", "Files", "Links"]

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 14) {
                HStack(spacing: 6) {
                    ForEach(filters, id: \.self) { name in
                        Button {
                            filter = name
                        } label: {
                            Text(L10n.text(name))
                                .font(.system(size: 13, weight: .semibold))
                                .foregroundStyle(filter == name ? .white : VerbaColor.textSoft)
                                .padding(.horizontal, 12)
                                .frame(minHeight: 30)
                                .background(filter == name ? VerbaColor.accent : VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 6))
                        }
                        .buttonStyle(.plain)
                    }
                }
                if filter == "All" || filter == "Media" {
                    heading("Media")
                    HStack(spacing: 8) {
                        ForEach(0..<3, id: \.self) { index in
                            RoundedRectangle(cornerRadius: 8)
                                .fill([VerbaColor.accentSoft, VerbaColor.mentionSoft, VerbaColor.cautionSoft][index])
                                .aspectRatio(1, contentMode: .fit)
                        }
                    }
                }
                if filter == "All" || filter == "Files" {
                    heading("Files")
                    fileRow("Carrier-cutoffs-2026.pdf", detail: "Sarah K. · Today · 482 KB")
                    fileRow("December-stock.xlsx", detail: "Louis Perez · Yesterday · 1.2 MB")
                }
                if filter == "All" || filter == "Links" {
                    heading("Links")
                    HStack(spacing: 10) {
                        Image(systemName: "link")
                            .foregroundStyle(VerbaColor.link)
                            .frame(width: 36, height: 36)
                            .background(VerbaColor.mentionSoft, in: RoundedRectangle(cornerRadius: 6))
                        VStack(alignment: .leading, spacing: 2) {
                            Text(verbatim: "Royal Mail Christmas dates").font(.system(size: 14, weight: .bold))
                            Text(verbatim: "royalmail.com · Sarah K. · Today").font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
                        }
                        Spacer()
                    }
                    .padding(10)
                    .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
                }
            }
            .padding(16)
        }
    }

    private func heading(_ title: String) -> some View {
        Text(L10n.text(title).uppercased())
            .font(.system(size: 11, weight: .bold))
            .foregroundStyle(VerbaColor.muted)
    }

    private func fileRow(_ name: String, detail: String) -> some View {
        HStack(spacing: 10) {
            Image(systemName: "doc")
                .foregroundStyle(VerbaColor.muted)
                .frame(width: 36, height: 36)
                .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 6))
            VStack(alignment: .leading, spacing: 2) {
                Text(verbatim: name).font(.system(size: 14, weight: .bold)).foregroundStyle(VerbaColor.text)
                Text(verbatim: detail).font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
            }
            Spacer()
            Image(systemName: "arrow.down.to.line").foregroundStyle(VerbaColor.muted)
                .accessibilityLabel("Save to the phone")
        }
        .padding(10)
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
    }
}

struct VerbaChatStatsView: View {
    @State private var range = "30 days"
    private let ranges = ["7 days", "30 days", "All time"]

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 12) {
                HStack(spacing: 6) {
                    ForEach(ranges, id: \.self) { name in
                        Button {
                            range = name
                        } label: {
                            Text(L10n.text(name))
                                .font(.system(size: 13, weight: .semibold))
                                .foregroundStyle(range == name ? .white : VerbaColor.textSoft)
                                .padding(.horizontal, 12)
                                .frame(minHeight: 30)
                                .background(range == name ? VerbaColor.accent : VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 6))
                        }
                        .buttonStyle(.plain)
                    }
                }
                LazyVGrid(columns: [GridItem(.flexible()), GridItem(.flexible())], spacing: 10) {
                    statCard("Messages", value: "412")
                    statCard("Words", value: "3,980")
                    statCard("Active days", value: "21")
                    statCard("Streak", value: "6", note: "best 11")
                    statCard("Busiest day", value: "Tuesday")
                }
                Text("Who writes most")
                    .font(.system(size: 14, weight: .bold))
                    .foregroundStyle(VerbaColor.text)
                    .padding(.top, 6)
                writerBar("Sarah K.", count: 248, share: 1)
                writerBar("Louis Perez", count: 164, share: 0.66)
            }
            .padding(16)
        }
    }

    private func statCard(_ title: String, value: String, note: String? = nil) -> some View {
        VStack(alignment: .leading, spacing: 4) {
            Text(L10n.text(title)).font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
            HStack(alignment: .firstTextBaseline, spacing: 4) {
                Text(verbatim: value).font(.system(size: 22, weight: .heavy)).foregroundStyle(VerbaColor.text)
                if let note {
                    Text(verbatim: note).font(.system(size: 11)).foregroundStyle(VerbaColor.muted)
                }
            }
        }
        .padding(12)
        .frame(maxWidth: .infinity, alignment: .leading)
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
    }

    private func writerBar(_ name: String, count: Int, share: CGFloat) -> some View {
        HStack(spacing: 10) {
            Text(verbatim: name).font(.system(size: 13)).frame(width: 90, alignment: .leading)
            GeometryReader { proxy in
                Capsule().fill(VerbaColor.accent).frame(width: proxy.size.width * share, height: 8)
                    .frame(maxHeight: .infinity, alignment: .center)
            }
            .frame(height: 16)
            Text(verbatim: "\(count)").font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
        }
        .foregroundStyle(VerbaColor.text)
    }
}

struct VerbaChatPeopleView: View {
    let people: [VerbaPerson]
    let onOpen: (VerbaPerson) -> Void

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 8) {
                Text(L10n.format("%lld people · %lld online", people.count, people.filter(\.isOnline).count))
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                ForEach(people) { person in
                    Button {
                        onOpen(person)
                    } label: {
                        row(person)
                    }
                    .buttonStyle(.plain)
                    .disabled(person.isApp)
                }
            }
            .padding(16)
        }
    }

    private func row(_ person: VerbaPerson) -> some View {
        HStack(spacing: 12) {
            VerbaAvatar(person, size: 40)
            VStack(alignment: .leading, spacing: 2) {
                Text(verbatim: person.id == VerbaStore.meID ? "\(person.name) (\(L10n.text("you")))" : person.name)
                    .font(.system(size: 15, weight: .bold))
                    .foregroundStyle(VerbaColor.text)
                Text(verbatim: "@\(person.handle)")
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                if let status = person.status {
                    Text(verbatim: status).font(.system(size: 12)).foregroundStyle(VerbaColor.textSoft)
                }
            }
            Spacer()
        }
        .padding(12)
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
        .contentShape(Rectangle())
    }
}
