import Foundation
import Testing
@testable import Verba

struct VerbaSettingsThemeTests {
    @Test func everyThemeShowsWhenTheServerOffersNone() {
        #expect(VerbaSidebarTheme.offered([]) == VerbaSidebarTheme.allCases)
    }

    @Test func onlyTheOfferedThemesShowInTheirOwnOrder() {
        #expect(VerbaSidebarTheme.offered(["nord", "classic", "unknown"]) == [.classic, .nord])
    }
}
