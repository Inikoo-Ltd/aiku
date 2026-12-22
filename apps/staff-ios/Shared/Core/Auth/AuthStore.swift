import Foundation
import Observation

struct AuthService: Sendable {
    var login: @Sendable (MobileLoginRequest) async throws -> MobileLoginResponse
    var fetchProfile: @Sendable () async throws -> MobileProfileResponse
    var logout: @Sendable () async throws -> Void
    var changePassword: @Sendable (PasswordChangeBody) async throws -> Void = { _ in }
    var sendResetCode: @Sendable (String) async throws -> Void = { _ in }
    var resetPassword: @Sendable (PasswordResetBody) async throws -> Void = { _ in }

    static func live(_ client: APIClient) -> AuthService {
        AuthService(
            login: { try await client.login($0) },
            fetchProfile: { try await client.fetchMobileProfile() },
            logout: { try await client.logout() },
            changePassword: { try await client.changePassword($0) },
            sendResetCode: { try await client.sendPasswordResetCode(login: $0) },
            resetPassword: { try await client.resetPassword($0) }
        )
    }
}

enum DeviceName {
    static func make(model: String, systemName: String, systemVersion: String, app: String) -> String {
        String("\(model) · \(systemName) \(systemVersion) · \(app)".prefix(100))
    }
}

struct AccountLanguageAnswer: Equatable, Sendable {
    let code: String?
    let revision: Int
    let askedAt: Date
}

@MainActor
@Observable
final class AuthStore {
    private(set) var isSignedIn: Bool
    private(set) var sessionExpired = false
    private(set) var profile: ProfileResponse?
    private(set) var mobileProfile: MobileProfileResponse?
    private(set) var isRefreshingProfile = false
    private(set) var lastProfileError: String?
    private(set) var accountLanguage: AccountLanguageAnswer?

    @ObservationIgnored private let service: AuthService
    @ObservationIgnored private let tokens: TokenStoring
    @ObservationIgnored private let deviceName: String
    @ObservationIgnored private let profileCache: ProfileCaching
    @ObservationIgnored private let sharedSignIn: SharedSignInStoring
    @ObservationIgnored private let appName: String

    init(
        service: AuthService,
        tokens: TokenStoring,
        deviceName: String,
        profileCache: ProfileCaching = NoProfileCache(),
        sharedSignIn: SharedSignInStoring = NoSharedSignIn(),
        appName: String = AppBrand.name
    ) {
        self.service = service
        self.tokens = tokens
        self.deviceName = deviceName
        self.profileCache = profileCache
        self.sharedSignIn = sharedSignIn
        self.appName = appName
        isSignedIn = tokens.load() != nil
        if isSignedIn {
            mobileProfile = profileCache.load()
        } else {
            profileCache.clear()
        }
    }

    func signIn(
        username: String,
        password: String,
        remember: Bool,
        oneTimePassword: String? = nil,
        twoFactorSetupToken: String? = nil
    ) async throws(LoginFailure) {
        let request = MobileLoginRequest(
            username: username,
            password: password,
            deviceName: deviceName,
            oneTimePassword: oneTimePassword,
            twoFactorSetupToken: twoFactorSetupToken
        )
        do {
            let response = try await service.login(request)
            tokens.save(response.token, persist: remember)
            if mobileProfile?.id != response.user.id {
                mobileProfile = nil
                profileCache.clear()
            }
            profile = response.user
            lastProfileError = nil
            isSignedIn = true
            sessionExpired = false
        } catch let rejection as LoginRejection {
            throw LoginFailure(rejection)
        } catch let error as APIError {
            throw LoginFailure(error)
        } catch {
            throw .server(message: error.localizedDescription)
        }
    }

    func refreshProfile() async {
        guard isSignedIn, !isRefreshingProfile else { return }
        isRefreshingProfile = true
        defer { isRefreshingProfile = false }
        let askedAt = Date.now
        do {
            let fresh = try await service.fetchProfile()
            mobileProfile = fresh
            accountLanguage = AccountLanguageAnswer(code: fresh.language?.code, revision: (accountLanguage?.revision ?? 0) + 1, askedAt: askedAt)
            lastProfileError = nil
            try? profileCache.save(fresh)
            shareSignIn(fresh)
        } catch APIError.unauthorized {
            endSession(expired: true)
        } catch where error.isCancellation {
            return
        } catch {
            lastProfileError = error.localizedDescription
        }
    }

    var offeredSignIn: SharedSignIn? {
        guard !isSignedIn else { return nil }
        return sharedSignIn.load()
    }

    func continueAs(_ offered: SharedSignIn) async throws(LoginFailure) {
        guard !isSignedIn else { return }
        tokens.save(offered.token, persist: true)
        do {
            let fresh = try await service.fetchProfile()
            guard fresh.id == offered.userID else {
                tokens.clear()
                sharedSignIn.clear()
                throw APIError.unauthorized
            }
            mobileProfile = fresh
            profile = nil
            lastProfileError = nil
            try? profileCache.save(fresh)
            isSignedIn = true
            sessionExpired = false
        } catch APIError.unauthorized {
            tokens.clear()
            sharedSignIn.clear()
            throw .server(message: L10n.formatInSavedLanguage("That sign-in has ended. Sign in to %@ with your username and password.", appName))
        } catch let error as APIError {
            tokens.clear()
            throw LoginFailure(error)
        } catch {
            tokens.clear()
            throw .server(message: error.localizedDescription)
        }
    }

    private func shareSignIn(_ fresh: MobileProfileResponse) {
        guard tokens.isPersisted, let token = tokens.load() else { return }
        let current = sharedSignIn.load()
        let source = current?.token == token ? current?.appName ?? appName : appName
        let signIn = SharedSignIn(
            token: token,
            userID: fresh.id,
            name: fresh.name ?? fresh.username,
            organisation: fresh.organisation?.name,
            appName: source
        )
        if current != signIn {
            sharedSignIn.save(signIn)
        }
    }

    func signOut() async {
        if isSignedIn {
            try? await service.logout()
        }
        endSession()
    }

    func dismissSessionExpired() {
        sessionExpired = false
    }

    func endSession(expired: Bool = false) {
        sessionExpired = expired && isSignedIn
        if let token = tokens.load(), sharedSignIn.load()?.token == token {
            sharedSignIn.clear()
        }
        tokens.clear()
        profileCache.clear()
        profile = nil
        mobileProfile = nil
        accountLanguage = nil
        lastProfileError = nil
        isSignedIn = false
    }

    var userID: Int? { mobileProfile?.id ?? profile?.id }

    func changePassword(current: String, password: String, confirmation: String) async -> PasswordFormError? {
        if let error = PasswordRules.changeErrors(current: current, password: password, confirmation: confirmation) {
            return error
        }
        do {
            try await service.changePassword(PasswordChangeBody(currentPassword: current, password: password, passwordConfirmation: confirmation))
            return nil
        } catch APIError.unauthorized {
            endSession(expired: true)
            return PasswordFormError(message: "Your session has ended. Sign in again.")
        } catch {
            return PasswordFormError(error, offlineMessage: "Changing your password needs internet — check Wi-Fi and try again.")
        }
    }

    func sendPasswordResetCode(login: String) async -> PasswordFormError? {
        if let error = PasswordRules.loginError(login) {
            return error
        }
        do {
            try await service.sendResetCode(login.trimmingCharacters(in: .whitespacesAndNewlines))
            return nil
        } catch {
            return PasswordFormError(error, offlineMessage: "Resetting your password needs internet — check Wi-Fi and try again.")
        }
    }

    func resetPassword(login: String, code: String, password: String, confirmation: String) async -> PasswordFormError? {
        if let error = PasswordRules.resetErrors(code: code, password: password, confirmation: confirmation) {
            return error
        }
        do {
            try await service.resetPassword(PasswordResetBody(
                login: login.trimmingCharacters(in: .whitespacesAndNewlines),
                code: code.trimmingCharacters(in: .whitespacesAndNewlines),
                password: password,
                passwordConfirmation: confirmation
            ))
            return nil
        } catch {
            return PasswordFormError(error, offlineMessage: "Resetting your password needs internet — check Wi-Fi and try again.")
        }
    }
}
