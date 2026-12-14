import Foundation

struct VerbaRecordChip: Hashable, Sendable {
    let reference: String
    let statusLabel: String?
    let subject: String?
    let url: URL?
    let isTicket: Bool
}

struct VerbaRecordAsk: Hashable, Sendable {
    let audience: String
    let contextType: String
    let contextID: Int

    var title: String {
        audience == "warehouse" ? "Ask warehouse" : "Ask CRM"
    }
}

struct VerbaRecordFigure: Hashable, Sendable {
    let label: String
    let value: Double?
}

struct VerbaRecordCard: Hashable, Sendable {
    let url: String
    let kind: String
    let title: String
    let subtitle: String?
    let context: String?
    let status: String?
    let amount: Double?
    let currency: String?
    let date: Date?
    let figures: [VerbaRecordFigure]
    var asks: [VerbaRecordAsk] = []

    var isTicketOrTask: Bool {
        kind == "ticket" || kind == "task"
    }

    var systemImage: String {
        switch kind {
        case "order": "cart"
        case "customer": "person"
        case "product": "shippingbox"
        case "org_stock": "cube.box"
        case "purchase_order": "doc.text"
        case "ticket": "ticket"
        case "task": "checklist"
        default: "link"
        }
    }
}

enum VerbaRecordLinks {
    static let cardsPerMessage = 3
    static let urlsPerRequest = 20
    static let idsPerRequest = 200

    private static let urlPattern = try? NSRegularExpression(pattern: #"https?://[^\s<>"'`|]+"#, options: [.caseInsensitive])
    private static let referencePattern = try? NSRegularExpression(pattern: #"(^|[^\p{L}\p{N}_/-])((HELP|INI|CUS|PRE|MER|TASK)-\d{1,7})(?![\p{L}\p{N}_]|-[\p{L}\p{N}])"#)

    static var webBase: URL? {
        var parts = URLComponents()
        let api = AppConfiguration.current.apiBaseURL
        parts.scheme = api.scheme
        parts.host = api.host
        parts.port = api.port
        return parts.url
    }

    static func urls(in text: String, webBase: URL?) -> [String] {
        guard let webBase, let host = webBase.host?.lowercased() else { return [] }
        let range = NSRange(text.startIndex..., in: text)
        var found: [String] = []
        for match in urlPattern?.matches(in: text, range: range) ?? [] {
            guard let matched = Range(match.range, in: text) else { continue }
            let trimmed = String(text[matched]).replacingOccurrences(of: #"[.,;:!?)\]}>*_~]+$"#, with: "", options: .regularExpression)
            if let url = URL(string: trimmed), url.host?.lowercased() == host, url.path.count > 1 {
                found.append(trimmed)
            }
        }
        for match in referencePattern?.matches(in: text, range: range) ?? [] {
            guard let matched = Range(match.range(at: 2), in: text), let kind = Range(match.range(at: 3), in: text) else { continue }
            let reference = String(text[matched])
            let section = text[kind] == "TASK" ? "tasks" : "tickets"
            found.append(webBase.appendingPathComponent(section).appendingPathComponent(reference).absoluteString)
        }
        var seen = Set<String>()
        return found.filter { seen.insert($0).inserted }
    }
}

extension VerbaRemote {
    static func recordChip(_ chip: VerbaAPIRecordChip) -> VerbaRecordChip {
        VerbaRecordChip(reference: chip.reference, statusLabel: chip.statusLabel, subject: chip.subject, url: chip.url.flatMap(URL.init(string:)), isTicket: chip.isTicket ?? false)
    }

    static func recordCard(_ card: VerbaAPIRecordCard, url: String) -> VerbaRecordCard {
        VerbaRecordCard(
            url: url,
            kind: card.kind,
            title: card.title ?? "",
            subtitle: card.subtitle,
            context: card.context,
            status: card.status,
            amount: card.amount?.value,
            currency: card.amount?.currency,
            date: date(card.date),
            figures: (card.figures ?? []).map { VerbaRecordFigure(label: $0.label, value: $0.value) },
            asks: (card.actions ?? []).compactMap { action in
                guard action.key == "ask", let audience = action.audience, let type = action.contextType, let id = action.contextId else { return nil }
                return VerbaRecordAsk(audience: audience, contextType: type, contextID: id)
            }
        )
    }
}
