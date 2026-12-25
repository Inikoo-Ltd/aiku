import Foundation
import Testing
@testable import Pika

struct StubTransport: HTTPTransport {
    let statusCode: Int
    let body: String

    func data(for request: URLRequest) async throws -> (Data, URLResponse) {
        let response = HTTPURLResponse(url: request.url!, statusCode: statusCode, httpVersion: nil, headerFields: nil)!
        return (Data(body.utf8), response)
    }
}

struct SignedInMeanwhileTransport: HTTPTransport {
    let tokens: InMemoryTokenStore
    var next: String? = "next person"

    func data(for request: URLRequest) async throws -> (Data, URLResponse) {
        if let next {
            tokens.save(next, persist: false)
        } else {
            tokens.clear()
        }
        return (Data(), HTTPURLResponse(url: request.url!, statusCode: 401, httpVersion: nil, headerFields: nil)!)
    }
}

final class CountingURLCache: URLCache, @unchecked Sendable {
    private(set) var clears = 0

    override func removeAllCachedResponses() {
        clears += 1
    }
}

struct APIClientTests {
    private let configuration = AppConfiguration(apiBaseURL: URL(string: "https://example.test/app/api")!)

    @Test func buildsRequestAgainstBaseURL() {
        let client = APIClient(configuration: configuration, tokenProvider: { "secret" })
        let request = client.makeRequest(for: Endpoint(path: "shops", queryItems: [URLQueryItem(name: "page", value: "2")]))

        #expect(request.url?.absoluteString == "https://example.test/app/api/shops?page=2")
        #expect(request.httpMethod == "GET")
        #expect(request.value(forHTTPHeaderField: "Accept") == "application/json")
        #expect(request.value(forHTTPHeaderField: "Authorization") == "Bearer secret")
    }

    @Test func appliesTheEndpointTimeoutOnlyWhenSet() {
        let client = APIClient(configuration: configuration)

        #expect(client.makeRequest(for: Endpoint(path: "slow", timeout: 120)).timeoutInterval == 120)
        #expect(client.makeRequest(for: .profile).timeoutInterval == URLRequest(url: URL(string: "https://example.test")!).timeoutInterval)
    }

    @Test func asksForTheAppLanguage() {
        let chosen = APIClient(configuration: configuration, languageProvider: { "de" }).makeRequest(for: .profile)
        let unset = APIClient(configuration: configuration).makeRequest(for: .profile)

        #expect(chosen.value(forHTTPHeaderField: "Accept-Language") == "de")
        #expect(unset.value(forHTTPHeaderField: "Accept-Language") == nil)
    }

    @Test func omitsAuthorizationWithoutToken() {
        let request = APIClient(configuration: configuration).makeRequest(for: .profile)

        #expect(request.value(forHTTPHeaderField: "Authorization") == nil)
    }

    @Test func pingSucceedsOnPong() async throws {
        let client = APIClient(configuration: configuration, transport: StubTransport(statusCode: 200, body: "pong"))

        try await client.ping()
    }

    @Test func mapsUnauthorizedStatus() async {
        let client = APIClient(configuration: configuration, transport: StubTransport(statusCode: 401, body: ""))

        await #expect(throws: APIError.unauthorized) {
            try await client.send(.profile)
        }
    }

    @Test func decodesSnakeCaseJSON() async throws {
        struct Profile: Decodable { let userName: String }
        let client = APIClient(configuration: configuration, transport: StubTransport(statusCode: 200, body: #"{"user_name":"artha"}"#))

        let profile = try await client.send(.profile, as: Profile.self)

        #expect(profile.userName == "artha")
    }

    @Test func apiAnswersAreNeverSavedInTheURLCacheAndTheOldOnesAreRemovedAfterTheUpdate() throws {
        #expect(URLSession.withoutURLCache.configuration.urlCache == nil)
        #expect(APIClient(configuration: configuration).transport as? URLSession === URLSession.withoutURLCache)
        #expect(APIClient.shared.transport as? URLSession === URLSession.withoutURLCache)

        let suite = "api-client-tests-\(UUID().uuidString)"
        let defaults = try #require(UserDefaults(suiteName: suite))
        defer { defaults.removePersistentDomain(forName: suite) }
        let cache = CountingURLCache()
        for _ in 0..<(URLCache.startsThatClearSavedAPIResponses + 2) {
            cache.removeSavedAPIResponsesAfterUpdate(defaults: defaults)
        }

        #expect(cache.clears == URLCache.startsThatClearSavedAPIResponses)
    }

    @Test func readsBaseURLFromInfoPlist() {
        #expect(AppConfiguration.current.apiBaseURL.path() == "/app/api")
    }

    @Test func anUnauthorisedAnswerForTheCurrentTokenIsUnauthorised() async {
        let tokens = InMemoryTokenStore(token: "current")
        let client = APIClient(configuration: configuration, transport: StubTransport(statusCode: 401, body: ""), tokenProvider: { tokens.load() })

        await #expect(throws: APIError.unauthorized) { try await client.send(.ping) }
    }

    @Test func anUnauthorisedAnswerForATokenThatWasReplacedMeanwhileEndsNoSession() async {
        let tokens = InMemoryTokenStore(token: "previous person")
        let client = APIClient(configuration: configuration, transport: SignedInMeanwhileTransport(tokens: tokens), tokenProvider: { tokens.load() })

        await #expect(throws: CancellationError.self) { try await client.send(.ping) }
    }

    @Test func anUnauthorisedAnswerAfterSigningOutEndsNoSession() async {
        let tokens = InMemoryTokenStore(token: "previous person")
        let client = APIClient(configuration: configuration, transport: SignedInMeanwhileTransport(tokens: tokens, next: nil), tokenProvider: { tokens.load() })

        await #expect(throws: CancellationError.self) { try await client.send(.ping) }
    }
}
