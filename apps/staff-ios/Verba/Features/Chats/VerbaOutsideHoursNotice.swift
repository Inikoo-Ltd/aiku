import SwiftUI

struct VerbaOutsideHoursNotice: View {
    let personID: Int
    let name: String
    var showsLeave = true

    @State private var card: VerbaAPIProfileCard?
    @State private var now = Date.now
    private let store = VerbaStore.shared

    private static let tick: Duration = .seconds(30)
    private static let reloadAfter: TimeInterval = 5 * 60

    var body: some View {
        Group {
            if let notice {
                Text(verbatim: notice)
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                    .frame(maxWidth: .infinity, alignment: .leading)
                    .padding(.horizontal, 16)
                    .padding(.bottom, 2)
                    .accessibilityAddTraits(.updatesFrequently)
            } else {
                Color.clear.frame(width: 0, height: 0)
            }
        }
        .task(id: personID) {
            card = nil
            var loadedAt = Date.distantPast
            while !Task.isCancelled {
                now = .now
                if now.timeIntervalSince(loadedAt) >= Self.reloadAfter {
                    loadedAt = now
                    let loaded = try? await store.profileCard(of: personID)
                    if !Task.isCancelled { card = loaded }
                }
                try? await Task.sleep(for: Self.tick)
            }
        }
    }

    private var leaveLabel: String? {
        store.person(personID)?.leaveLabel
    }

    private var timeThere: String? {
        guard leaveLabel == nil, card?.isOutsideHours == true, let zone = card?.timezone.flatMap(TimeZone.init(identifier:)) else { return nil }
        let formatter = DateFormatter()
        formatter.locale = L10n.formatLocale
        formatter.timeZone = zone
        formatter.dateFormat = "HH:mm"
        return formatter.string(from: now)
    }

    private var notice: String? {
        if let leaveLabel {
            return showsLeave ? "🌴 \(name): \(leaveLabel)" : nil
        }
        return timeThere.map { L10n.format("It is %1$@ for %2$@, outside their working hours.", $0, name) }
    }
}
