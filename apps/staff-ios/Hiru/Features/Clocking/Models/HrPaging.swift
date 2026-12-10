import Foundation

struct HrPagination: Decodable, Equatable, Sendable {
    let currentPage: Int
    let lastPage: Int

    var hasMore: Bool { currentPage < lastPage }
    var nextPage: Int { currentPage + 1 }
}

enum HrPaging {
    static let perPage = 25

    static func queryItems(page: Int) -> [URLQueryItem] {
        [URLQueryItem(name: "page", value: String(page)), URLQueryItem(name: "per_page", value: String(perPage))]
    }

    static func appending<Item: Identifiable>(_ newItems: [Item], to items: [Item]) -> [Item] {
        let known = Set(items.map(\.id))
        return items + newItems.filter { !known.contains($0.id) }
    }
}
