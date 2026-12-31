import Foundation
import SwiftUI

enum HTTPMethod: String, Sendable {
    case get = "GET"
    case post = "POST"
    case put = "PUT"
    case patch = "PATCH"
    case delete = "DELETE"
}

struct Endpoint: Sendable {
    let path: String
    var method: HTTPMethod = .get
    var queryItems: [URLQueryItem] = []
    var body: Data?
    var contentType: String?
    var timeout: TimeInterval?
    var headers: [String: String] = [:]

    static let ping = Endpoint(path: "ping")
    static let profile = Endpoint(path: "profile")
    static let mobilePermissions = Endpoint(path: "mobile/permissions")
}

enum APIError: LocalizedError, Equatable {
    case invalidResponse
    case unauthorized
    case http(statusCode: Int)
    case validation(message: String, code: String?, fields: [String: [String]] = [:])
    case tooManyAttempts(message: String)
    case rejected(message: String, statusCode: Int? = nil)
    case offline
    case unexpectedBody

    var countWarning: String? {
        guard case .validation(_, _, let fields) = self, let warnings = fields["count_warning"], !warnings.isEmpty else { return nil }
        return warnings.joined(separator: "\n\n")
    }

    var errorDescription: String? {
        switch self {
        case .invalidResponse: L10n.formatInSavedLanguage("Invalid server response")
        case .unauthorized: L10n.formatInSavedLanguage("Not signed in")
        case .http(let statusCode): L10n.formatInSavedLanguage("Server error (%lld)", statusCode)
        case .validation(let message, _, _): message
        case .tooManyAttempts(let message): message
        case .rejected(let message, _): message
        case .offline: L10n.formatInSavedLanguage("No connection")
        case .unexpectedBody: L10n.formatInSavedLanguage("Unexpected server response")
        }
    }
}

protocol HTTPTransport: Sendable {
    func data(for request: URLRequest) async throws -> (Data, URLResponse)
}

extension URLSession: HTTPTransport {}

extension URLSession {
    static let withoutURLCache: URLSession = {
        let configuration = URLSessionConfiguration.default
        configuration.urlCache = nil
        return URLSession(configuration: configuration)
    }()
}

extension URLCache {
    private static let clearedStartsKey = "io.aiku.url-cache-cleared-starts"
    static let startsThatClearSavedAPIResponses = 3

    /// iOS clears the file in the background, so an app killed right after the update clears it again on its next starts.
    func removeSavedAPIResponsesAfterUpdate(defaults: UserDefaults = .standard) {
        let starts = defaults.integer(forKey: Self.clearedStartsKey)
        guard starts < Self.startsThatClearSavedAPIResponses else { return }
        removeAllCachedResponses()
        defaults.set(starts + 1, forKey: Self.clearedStartsKey)
    }
}

final class APIClient: Sendable {
    static let shared: APIClient = {
        URLCache.shared.removeSavedAPIResponsesAfterUpdate()
        return APIClient(
            configuration: .current,
            tokenProvider: { KeychainTokenStore.shared.load() },
            languageProvider: { LanguageStore.acceptLanguageID() },
            clientIdentity: .current,
            responseObserver: OfflineNetworkObserver.shared,
            supportReferences: .shared,
            requestCodes: AikuStaffApp.current == .verba ? nil : WriteRequestCodes(storage: .standard)
        )
    }()

    private let configuration: AppConfiguration
    let transport: HTTPTransport
    private let tokenProvider: @Sendable () -> String?
    private let languageProvider: @Sendable () -> String?
    private let clientIdentity: APIClientIdentity?
    private let responseObserver: (any APIResponseObserving)?
    private let supportReferences: SupportReferences?
    private let requestCodes: WriteRequestCodes?

    init(
        configuration: AppConfiguration,
        transport: HTTPTransport = URLSession.withoutURLCache,
        tokenProvider: @escaping @Sendable () -> String? = { nil },
        languageProvider: @escaping @Sendable () -> String? = { nil },
        clientIdentity: APIClientIdentity? = nil,
        responseObserver: (any APIResponseObserving)? = nil,
        supportReferences: SupportReferences? = nil,
        requestCodes: WriteRequestCodes? = nil
    ) {
        self.configuration = configuration
        self.transport = transport
        self.tokenProvider = tokenProvider
        self.languageProvider = languageProvider
        self.clientIdentity = clientIdentity
        self.responseObserver = responseObserver
        self.supportReferences = supportReferences
        self.requestCodes = requestCodes
    }

    func makeRequest(for endpoint: Endpoint) -> URLRequest {
        var components = URLComponents(
            url: configuration.apiBaseURL.appending(path: endpoint.path),
            resolvingAgainstBaseURL: false
        )!
        if !endpoint.queryItems.isEmpty {
            components.queryItems = endpoint.queryItems
            components.percentEncodedQuery = components.percentEncodedQuery?.replacingOccurrences(of: "+", with: "%2B")
        }

        var request = URLRequest(url: components.url!)
        request.httpMethod = endpoint.method.rawValue
        if let timeout = endpoint.timeout {
            request.timeoutInterval = timeout
        }
        request.setValue("application/json", forHTTPHeaderField: "Accept")
        if let language = languageProvider() {
            request.setValue(language, forHTTPHeaderField: "Accept-Language")
        }
        if let mobileAppKey = configuration.mobileAppKey {
            request.setValue(mobileAppKey, forHTTPHeaderField: "X-Aiku-App-Key")
        }
        if let clientIdentity {
            request.setValue(clientIdentity.deviceID(), forHTTPHeaderField: APIClientIdentity.deviceHeader)
            request.setValue(APIClientIdentity.platform, forHTTPHeaderField: APIClientIdentity.platformHeader)
            request.setValue(clientIdentity.appVersion, forHTTPHeaderField: APIClientIdentity.appVersionHeader)
            request.setValue(clientIdentity.operatingSystem, forHTTPHeaderField: APIClientIdentity.operatingSystemHeader)
            if let phoneID = clientIdentity.phoneID() {
                request.setValue(phoneID, forHTTPHeaderField: APIClientIdentity.phoneHeader)
            }
        }
        if let app = AikuStaffApp.current {
            request.setValue(app.rawValue, forHTTPHeaderField: APIClientIdentity.appHeader)
        }
        for (field, value) in endpoint.headers {
            request.setValue(value, forHTTPHeaderField: field)
        }
        if let body = endpoint.body {
            request.httpBody = body
            request.setValue(endpoint.contentType ?? "application/json", forHTTPHeaderField: "Content-Type")
        }
        if let authorization = authorization() {
            request.setValue(authorization, forHTTPHeaderField: "Authorization")
        }
        return request
    }

    private func authorization() -> String? {
        tokenProvider().map { "Bearer \($0)" }
    }

    func send(_ endpoint: Endpoint) async throws -> Data {
        let (data, response) = try await perform(endpoint)
        try check(response, data: data)
        return data
    }

    func perform(_ endpoint: Endpoint) async throws -> (Data, HTTPURLResponse) {
        let data: Data
        let response: URLResponse
        var request = makeRequest(for: endpoint)
        if let requestCodes, endpoint.method != .get, endpoint.headers[WriteRequestCodes.header] == nil {
            request.setValue(requestCodes.code(for: endpoint, user: request.value(forHTTPHeaderField: "Authorization")), forHTTPHeaderField: WriteRequestCodes.header)
        }
        let user = request.value(forHTTPHeaderField: "Authorization")
        let sentAt = requestCodes?.now() ?? .now
        do {
            (data, response) = try await transport.data(for: request)
        } catch {
            if endpoint.method != .get {
                requestCodes?.lost(endpoint, user: user)
            }
            if let error = error as? URLError { throw APIError.offline.unlessCancelled(error) }
            throw error
        }
        guard let httpResponse = response as? HTTPURLResponse else {
            throw APIError.invalidResponse
        }
        if httpResponse.statusCode == 401, request.value(forHTTPHeaderField: "Authorization") != authorization() {
            throw CancellationError()
        }
        if endpoint.method == .get {
            if (200..<300).contains(httpResponse.statusCode) {
                requestCodes?.read(endpoint, body: data, sentAt: sentAt)
            }
        } else if endpoint.headers[WriteRequestCodes.header] == nil {
            requestCodes?.answered(endpoint, statusCode: httpResponse.statusCode, user: user, sentAt: sentAt)
        }
        responseObserver?.observe(request: request, response: httpResponse, data: data)
        supportReferences?.observe(statusCode: httpResponse.statusCode, data: data)
        return (data, httpResponse)
    }

    func handedToOfflineQueue(clientRequestID: String) {
        requestCodes?.handedOver(clientRequestID: clientRequestID)
    }

    func check(_ httpResponse: HTTPURLResponse, data: Data) throws {
        switch httpResponse.statusCode {
        case 200..<300:
            return
        case 401:
            throw APIError.unauthorized
        case 422:
            let body = try? JSONDecoder().decode(APIValidationBody.self, from: data)
            throw APIError.validation(message: body?.firstError ?? "Check your details and try again.", code: body?.code, fields: body?.errors ?? [:])
        case 429:
            let body = try? JSONDecoder().decode(APIValidationBody.self, from: data)
            throw APIError.tooManyAttempts(message: body?.firstError ?? "Too many attempts. Try again in a minute.")
        default:
            if (400..<500).contains(httpResponse.statusCode),
               let message = (try? JSONDecoder().decode(APIValidationBody.self, from: data))?.message,
               !message.isEmpty {
                throw APIError.rejected(message: message, statusCode: httpResponse.statusCode)
            }
            throw APIError.http(statusCode: httpResponse.statusCode)
        }
    }

    func send<Response: Decodable>(_ endpoint: Endpoint, as type: Response.Type) async throws -> Response {
        let data = try await send(endpoint)
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        return try decoder.decode(Response.self, from: data)
    }

    func fetchPermissions() async throws -> UserPermissions {
        let response = try await send(.mobilePermissions, as: MobilePermissionsResponse.self)
        return UserPermissions(userID: response.userId, permissions: Set(response.permissions), roles: response.roles, fetchedAt: .now)
    }

    func ping() async throws {
        let data = try await send(.ping)
        guard String(decoding: data, as: UTF8.self).contains("pong") else {
            throw APIError.unexpectedBody
        }
    }
}

struct APIClientIdentity: Sendable {
    let deviceID: @Sendable () -> String
    let appVersion: String
    var operatingSystem = APIClientIdentity.installedOperatingSystem()
    var phoneID: @Sendable () -> String? = { nil }

    static let deviceHeader = "X-Aiku-Device"
    static let phoneHeader = "X-Aiku-Phone"
    static let platformHeader = "X-Aiku-Platform"
    static let appVersionHeader = "X-Aiku-App-Version"
    static let appHeader = "X-Aiku-App"
    static let operatingSystemHeader = "X-Aiku-Os"
    static let platform = "ios"

    static let current: APIClientIdentity = {
        let installed = InstalledAppVersion.current()
        return APIClientIdentity(deviceID: { OfflineDevice.shared.deviceID }, appVersion: "\(installed.name) (\(installed.code))", phoneID: { SharedPhoneID.shared.value })
    }()

    static func installedOperatingSystem(_ version: OperatingSystemVersion = ProcessInfo.processInfo.operatingSystemVersion) -> String {
        let parts = [version.majorVersion, version.minorVersion, version.patchVersion]
        let shown = version.patchVersion == 0 ? Array(parts.prefix(2)) : parts
        return "iOS " + shown.map(String.init).joined(separator: ".")
    }
}

extension APIError {
    func unlessCancelled(_ error: URLError) -> Error {
        error.code == .cancelled ? error : self
    }
}

extension EnvironmentValues {
    @Entry var apiClient = APIClient.shared
}

extension Error {
    var isCancellation: Bool {
        if self is CancellationError { return true }
        if let urlError = self as? URLError, urlError.code == .cancelled { return true }
        return false
    }
}

extension Endpoint {
    static func jsonBody<Body: Encodable>(_ path: String, method: HTTPMethod, _ body: Body) -> Endpoint {
        let encoder = JSONEncoder()
        encoder.keyEncodingStrategy = .convertToSnakeCase
        return Endpoint(path: path, method: method, body: try? encoder.encode(body))
    }
}
