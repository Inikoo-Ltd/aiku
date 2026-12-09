import Foundation

@MainActor
enum Greeting {
    static func text(hour: Int, firstName: String) -> String {
        switch hour {
        case 5..<12: L10n.format("Good morning, %@", firstName)
        case 12..<18: L10n.format("Good afternoon, %@", firstName)
        default: L10n.format("Good evening, %@", firstName)
        }
    }
}
