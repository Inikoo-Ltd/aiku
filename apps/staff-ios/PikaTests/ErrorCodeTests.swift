import Foundation
import Testing
@testable import Pika

@MainActor
struct ErrorCodeTests {
    private struct Transport: HTTPTransport {
        let status: Int
        let body: String

        func data(for request: URLRequest) async throws -> (Data, URLResponse) {
            (Data(body.utf8), HTTPURLResponse(url: request.url!, statusCode: status, httpVersion: nil, headerFields: nil)!)
        }
    }

    private func error(status: Int, body: String = "{}") async -> Error? {
        let client = APIClient(configuration: AppConfiguration(apiBaseURL: URL(string: "http://localhost/app/api")!), transport: Transport(status: status, body: body))
        do {
            _ = try await client.send(.ping)
            return nil
        } catch {
            return error
        }
    }

    @Test func everyServerAnswerHasItsFixedCode() async throws {
        let expected: [(Int, ErrorCode)] = [(401, .sessionExpired), (403, .noAccess), (404, .notFound), (500, .serverError), (502, .unavailable), (503, .unavailable), (504, .unavailable)]
        for (status, code) in expected {
            #expect(ErrorCode(try #require(await error(status: status))) == code, "\(status)")
        }
        #expect(ErrorCode(APIError.offline) == .unreachable)
        #expect(ErrorCode(APIError.unexpectedBody) == .serverError)
    }

    @Test func aRefusalWithAMessageKeepsTheMessageAndItsCode() async throws {
        let forbidden = try #require(await error(status: 403, body: #"{"message":"You can not book in pallets in this warehouse."}"#))
        #expect(forbidden.localizedDescription == "You can not book in pallets in this warehouse.")
        #expect(ErrorCode(forbidden) == .noAccess)

        let invalid = try #require(await error(status: 422, body: #"{"message":"Check it","errors":{"a":["Check it"]}}"#))
        #expect(ErrorCode(invalid) == nil)
        #expect(ErrorCode(CancellationError()) == nil)
    }

    @Test func codesAreUniqueAndOpenTheirHelpPage() {
        let codes = ErrorCode.allCases.map(\.rawValue)
        #expect(Set(codes).count == codes.count)
        #expect(codes.allSatisfy { $0.wholeMatch(of: /AIKU-(APP|CLK|SYNC)-\d{3}/) != nil })
        #expect(ErrorCode.unreachable.docsURL(language: "en")?.absoluteString == "https://aiku.io/docs/aiku-app-001")
        #expect(ErrorCode.unreachable.docsURL(language: "es")?.absoluteString == "https://aiku.io/docs/aiku-app-001-es")
        #expect(ErrorCode.syncInvalid.docsURL(language: "sk")?.absoluteString == "https://aiku.io/docs/aiku-sync-018-sk")
        #expect(ErrorCode.syncInvalid.docsURL(language: "id")?.absoluteString == "https://aiku.io/docs/aiku-sync-018")
    }

    @Test func aConflictReasonHasItsCode() {
        #expect(ErrorCode.forSyncReason("not_enough_stock") == .syncNotEnoughStock)
        #expect(ErrorCode.forSyncReason("something_new") == nil)
        #expect(ErrorCode.forSyncReason(nil) == nil)
    }

    @Test func onlyAServerErrorGivesASupportReference() {
        let body = Data(#"{"message":"Server Error","reference":" 7f3a2c19 "}"#.utf8)
        #expect(SupportReference.read(statusCode: 500, data: body) == "7f3a2c19")
        #expect(SupportReference.read(statusCode: 404, data: body) == nil)
        #expect(SupportReference.read(statusCode: 500, data: Data(#"{"reference":""}"#.utf8)) == nil)
        #expect(SupportReference.read(statusCode: 502, data: Data("<html>".utf8)) == nil)
    }

    @Test func aSupportReferenceIsShownForTenMinutes() {
        let references = SupportReferences()
        let now = Date(timeIntervalSince1970: 1_800_000_000)
        #expect(references.recent(now: now) == nil)
        references.record(SupportReference(reference: "7f3a", at: now))
        #expect(references.recent(now: now.addingTimeInterval(599)) == "7f3a")
        #expect(references.recent(now: now.addingTimeInterval(601)) == nil)
        references.clear()
        #expect(references.recent(now: now) == nil)
    }

    @Test func theHelpPageShowsItsFailedStateWhenThePageCannotLoad() {
        #expect(HelpPage.failsToLoad(after: URLError(.notConnectedToInternet)))
        #expect(HelpPage.failsToLoad(after: URLError(.timedOut)))
        #expect(HelpPage.failsToLoad(after: NSError(domain: "WebKitErrorDomain", code: 102)))
        #expect(!HelpPage.failsToLoad(after: URLError(.cancelled)))
    }
}
