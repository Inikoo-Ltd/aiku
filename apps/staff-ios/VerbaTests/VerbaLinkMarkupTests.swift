import Testing
@testable import Verba

struct VerbaLinkMarkupTests {
    @Test func anAddressWithoutSchemeGetsHttps() {
        #expect(VerbaLinkMarkup.webAddress(of: " www.example.com ") == "https://www.example.com")
        #expect(VerbaLinkMarkup.webAddress(of: "HTTP://Example.com/Path") == "http://Example.com/Path")
    }

    @Test func somethingThatIsNotAnAddressIsRefused() {
        #expect(VerbaLinkMarkup.webAddress(of: "") == nil)
        #expect(VerbaLinkMarkup.webAddress(of: "example") == nil)
        #expect(VerbaLinkMarkup.webAddress(of: "two words.com") == nil)
    }

    @Test func bracketsInTheAddressAreEscaped() {
        #expect(VerbaLinkMarkup.webAddress(of: "en.wikipedia.org/wiki/Lamp_(light)") == "https://en.wikipedia.org/wiki/Lamp_%28light%29")
    }

    @Test func theTextBecomesTheLabel() {
        #expect(VerbaLinkMarkup.markup(text: " Our  [returns] page ", address: "https://aiku.io") == "[Our returns page](https://aiku.io)")
    }

    @Test func withoutTextOrWithTheAddressAsTextOnlyTheAddressGoesIn() {
        #expect(VerbaLinkMarkup.markup(text: "  ", address: "https://aiku.io") == "https://aiku.io")
        #expect(VerbaLinkMarkup.markup(text: "https://aiku.io", address: "https://aiku.io") == "https://aiku.io")
    }

    @Test func theLinkIsAddedAfterASpace() {
        #expect(VerbaLinkMarkup.appending("[a](https://b.io)", to: "") == "[a](https://b.io)")
        #expect(VerbaLinkMarkup.appending("[a](https://b.io)", to: "See") == "See [a](https://b.io)")
        #expect(VerbaLinkMarkup.appending("[a](https://b.io)", to: "See\n") == "See\n[a](https://b.io)")
    }
}
