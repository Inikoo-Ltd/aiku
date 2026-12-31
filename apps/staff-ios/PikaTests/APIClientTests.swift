import Foundation
import os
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

private final class HeaderTransport: HTTPTransport, @unchecked Sendable {
    private let lock = NSLock()
    private var recorded: [URLRequest] = []
    var statusCode = 502
    var requests: [URLRequest] { lock.withLock { recorded } }

    func data(for request: URLRequest) async throws -> (Data, URLResponse) {
        lock.withLock { recorded.append(request) }
        return (Data("{}".utf8), HTTPURLResponse(url: request.url!, statusCode: statusCode, httpVersion: nil, headerFields: nil)!)
    }
}

struct APIClientTests {
    private let configuration = AppConfiguration(apiBaseURL: URL(string: "https://example.test/app/api")!)

    @Test func aWriteSentAgainWithoutAnAnswerKeepsItsCode() {
        let codes = WriteRequestCodes()
        func pick(_ quantity: Int, requestID: String) -> Endpoint {
            Endpoint(path: "mobile/notes/5/pick", method: .post, body: Data(#"{"client_request_id":"\#(requestID)","quantity":\#(quantity)}"#.utf8), contentType: "application/json")
        }

        let first = codes.code(for: pick(3, requestID: "a"))
        codes.answered(pick(3, requestID: "a"), statusCode: 502)
        #expect(codes.code(for: pick(3, requestID: "b")) == first)
        codes.answered(pick(3, requestID: "b"), statusCode: 502)
        #expect(codes.code(for: pick(4, requestID: "c")) != first)

        codes.answered(pick(4, requestID: "c"), statusCode: 200)
        #expect(codes.code(for: pick(3, requestID: "d")) != first)
    }

    @Test func aSecondTapSendsTheSameCodeOnTheWireAndAnAnswerEndsIt() async throws {
        let transport = HeaderTransport()
        let identity = APIClientIdentity(deviceID: { "device" }, appVersion: "1.0 (1)", phoneID: { "phone" })
        let client = APIClient(configuration: configuration, transport: transport, clientIdentity: identity, requestCodes: WriteRequestCodes())
        let taps: [() async -> Void] = [
            { _ = try? await client.goodsOutWrite(noteID: 5, .pick(line: 7, locationOrgStockID: 3, quantity: 2)) },
            { try? await client.changePassword(PasswordChangeBody(currentPassword: "a", password: "b", passwordConfirmation: "b")) },
            { _ = try? await client.reportProblem(ProblemReport(category: ProblemCategory.allCases[0], details: "x", images: [UploadFile(name: "a.jpg", mimeType: "image/jpeg", data: Data([1, 2]))])) },
        ]

        for tap in taps {
            let start = transport.requests.count
            transport.statusCode = 502
            await tap()
            transport.statusCode = 200
            await tap()
            await tap()

            let sent = transport.requests.dropFirst(start)
            let codes = sent.map { $0.value(forHTTPHeaderField: WriteRequestCodes.header) }
            #expect(codes.count == 3)
            let first = try #require(codes.compactMap { $0 }.first)
            #expect(codes[1] == first)
            #expect(codes[2] != nil && codes[2] != first)
            #expect(sent.allSatisfy { $0.value(forHTTPHeaderField: "X-Aiku-Phone") == "phone" })
            #expect(!sent.contains { String(decoding: $0.httpBody ?? Data(), as: UTF8.self).contains(first) })
        }

        _ = try? await client.perform(Endpoint(path: "mobile/profile"))
        #expect(transport.requests.last?.value(forHTTPHeaderField: WriteRequestCodes.header) == nil)

        var own = Endpoint(path: "mobile/clocking/qr", method: .post)
        own.headers[WriteRequestCodes.header] = "own"
        _ = try? await client.perform(own)
        #expect(transport.requests.last?.value(forHTTPHeaderField: WriteRequestCodes.header) == "own")
    }

    @Test func scanningTheSameBarcodeAgainIsANewActionButItsRetryIsNot() {
        let codes = WriteRequestCodes()
        func scan(_ requestID: String) -> Endpoint {
            Endpoint(path: "mobile/delivery-notes/5/scan-pick", method: .post, body: Data(#"{"barcode":"501","quantity":1,"client_request_id":"\#(requestID)"}"#.utf8), contentType: "application/json")
        }

        let first = codes.code(for: scan("a"))
        #expect(codes.code(for: scan("a")) == first)
        #expect(codes.code(for: scan("b")) != first)
    }

    @Test func anUndoOrAnotherPersonStartsANewCode() {
        let codes = WriteRequestCodes()
        let pick = Endpoint(path: "mobile/delivery-notes/5/items/7/pick", method: .post)
        let first = codes.code(for: pick, user: "Bearer a")
        #expect(codes.code(for: pick, user: "Bearer b") != first)

        codes.answered(Endpoint(path: "mobile/delivery-notes/5/items/7/pickings/3", method: .delete), statusCode: 200, user: "Bearer a")
        #expect(codes.code(for: pick, user: "Bearer a") != first)
    }

    private func write(_ path: String, _ body: String = "{}", method: HTTPMethod = .post) -> Endpoint {
        Endpoint(path: path, method: method, body: Data(body.utf8), contentType: "application/json")
    }

    @Test func freshDataThatShowsTheLostWriteMakesTheSameWriteANewAction() {
        let codes = WriteRequestCodes()
        let note = Endpoint(path: "mobile/delivery-notes/5")
        let pack = write("mobile/delivery-notes/5/items/7/pack", #"{"quantity":2}"#)
        codes.read(note, body: Data("before".utf8), sentAt: codes.now())
        let first = codes.code(for: pack)
        codes.lost(pack)
        codes.read(note, body: Data("before".utf8), sentAt: codes.now())
        #expect(codes.code(for: pack) == first)

        codes.lost(pack)
        codes.read(Endpoint(path: "mobile/delivery-notes/6"), body: Data("other".utf8), sentAt: codes.now())
        #expect(codes.code(for: pack) == first)

        codes.lost(pack)
        codes.read(note, body: Data("packed".utf8), sentAt: codes.now())
        #expect(codes.code(for: pack) != first)
    }

    @Test func aPageThatAlreadyShowedTheWriteBeforeItsAnswerWasLostCounts() {
        let codes = WriteRequestCodes()
        let note = Endpoint(path: "mobile/delivery-notes/5")
        let pack = write("mobile/delivery-notes/5/items/7/pack", #"{"quantity":2}"#)
        codes.read(note, body: Data("before".utf8), sentAt: codes.now())
        let first = codes.code(for: pack)
        codes.read(note, body: Data("packed".utf8), sentAt: codes.now())
        codes.lost(pack)

        codes.read(note, body: Data("packed".utf8), sentAt: codes.now())

        #expect(codes.code(for: pack) != first)
    }

    @Test func aRefusalEndsOnlyItsOwnAction() {
        let codes = WriteRequestCodes()
        let consume = write("mobile/location-org-stocks/55/consume", #"{"quantity":2}"#)
        let first = codes.code(for: consume)
        codes.lost(consume)
        codes.answered(write("mobile/location-org-stocks/55/move"), statusCode: 422)

        #expect(codes.code(for: consume) == first)
    }

    @Test func aPageOfAnotherKindCountsOnlyWhenItShowsTheRecord() {
        let codes = WriteRequestCodes()
        let move = write("mobile/location-org-stocks/55/move", #"{"targets":[]}"#)
        let first = codes.code(for: move)
        codes.lost(move)
        codes.read(Endpoint(path: "mobile/warehouses/4/org-stocks/9"), body: Data(#"{"locations":[{"id":551}]}"#.utf8), sentAt: codes.now())
        #expect(codes.code(for: move) == first)

        codes.lost(move)
        codes.read(Endpoint(path: "mobile/warehouses/4/org-stocks/9"), body: Data(#"{"locations":[{"id":55}]}"#.utf8), sentAt: codes.now())
        #expect(codes.code(for: move) != first)
    }

    @Test func anotherRequestInBetweenDoesNotEndALostOne() {
        let codes = WriteRequestCodes()
        let overtime = write("mobile/clocking/overtime-requests", #"{"minutes":60}"#)
        let ticket = write("mobile/tickets", #"{"details":"x"}"#)
        let firstOvertime = codes.code(for: overtime)
        let firstTicket = codes.code(for: ticket)
        codes.lost(overtime)
        codes.lost(ticket)

        codes.answered(write("mobile/clocking/leaves"), statusCode: 200)
        codes.answered(write("mobile/clocking/overtime-requests", #"{"minutes":30}"#), statusCode: 200)
        codes.answered(write("mobile/clocking/leaves/3", method: .delete), statusCode: 200)
        codes.answered(write("mobile/clocking/overtime-requests/8", method: .patch), statusCode: 200)
        codes.answered(write("mobile/password"), statusCode: 200)
        codes.read(Endpoint(path: "mobile/clocking"), body: Data("status".utf8), sentAt: codes.now())

        #expect(codes.code(for: overtime) == firstOvertime)
        #expect(codes.code(for: ticket) == firstTicket)
    }

    @Test func aLostWriteKeepsItsCodeAfterARestartUntilTheOfflineQueueTakesIt() throws {
        let suite = UUID().uuidString
        let storage = try #require(UserDefaults(suiteName: suite))
        defer { storage.removePersistentDomain(forName: suite) }
        let pick = write("mobile/delivery-notes/5/items/7/pick", #"{"quantity":2,"client_request_id":"a"}"#)
        let first = WriteRequestCodes(storage: storage).code(for: pick)

        let restarted = WriteRequestCodes(storage: storage)
        #expect(restarted.code(for: pick) == first)
        restarted.handedOver(clientRequestID: "a")

        #expect(restarted.code(for: pick) != first)
    }

    @Test func anOldUnansweredWriteIsANewAction() {
        let now = OSAllocatedUnfairLock(initialState: Date(timeIntervalSince1970: 0))
        let codes = WriteRequestCodes(clock: { now.withLock { $0 } })
        let write = Endpoint(path: "mobile/notes/5/start", method: .post)
        let first = codes.code(for: write)

        now.withLock { $0 = Date(timeIntervalSince1970: WriteRequestCodes.keptFor + 1) }

        #expect(codes.code(for: write) != first)
    }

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
