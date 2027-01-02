import Foundation

struct LoginForm: Equatable {
    var username = ""
    var password = ""

    var trimmedUsername: String {
        username.trimmingCharacters(in: .whitespacesAndNewlines)
    }

    var usernameError: String? {
        if trimmedUsername.isEmpty {
            return "Enter your username."
        }
        if trimmedUsername.contains(where: \.isWhitespace) || trimmedUsername.hasSuffix("@") {
            return "Enter a valid username."
        }
        return nil
    }

    var passwordError: String? {
        password.isEmpty ? "Enter your password." : nil
    }

    var canSubmit: Bool {
        usernameError == nil && passwordError == nil
    }
}

extension LoginRejection {
    static let passkeyNeedsCodeApp = "passkey_account_needs_code_app"
}

enum LoginFailure: Error, Equatable, Sendable {
    case invalidCredentials(message: String)
    case passwordNotEnough(message: String)
    case otpRequired(message: String)
    case twoFactorSetupRequired(TwoFactorSetup)
    case codeRejected(message: String)
    case tooManyAttempts(message: String)
    case offline
    case appKeyRejected
    case server(message: String)

    init(_ error: APIError) {
        switch error {
        case .validation(let message, let code, _):
            if code == LoginRejection.codeRequired {
                self = .otpRequired(message: message)
            } else if code == LoginRejection.setupRequired {
                self = .server(message: message)
            } else if code == LoginRejection.passkeyNeedsCodeApp {
                self = .passwordNotEnough(message: message)
            } else {
                self = .invalidCredentials(message: message)
            }
        case .tooManyAttempts(let message):
            self = .tooManyAttempts(message: message)
        case .rejected(_, .some(404)), .http(404):
            self = .appKeyRejected
        case .rejected(let message, _):
            self = .server(message: message)
        case .offline:
            self = .offline
        case .unauthorized, .invalidResponse, .http, .unexpectedBody:
            self = .server(message: error.localizedDescription)
        }
    }

    init(_ rejection: LoginRejection) {
        let codeError = rejection.fieldErrors[LoginRejection.codeField]
        if rejection.code == LoginRejection.setupRequired {
            if let setup = rejection.twoFactorSetup, setup.isUsable {
                self = .twoFactorSetupRequired(setup)
            } else {
                self = .server(message: rejection.message)
            }
        } else if rejection.code == LoginRejection.codeRequired {
            self = .otpRequired(message: codeError ?? rejection.message)
        } else if rejection.code == LoginRejection.passkeyNeedsCodeApp {
            self = .passwordNotEnough(message: rejection.message)
        } else if let codeError {
            self = .codeRejected(message: codeError)
        } else {
            self = .invalidCredentials(message: rejection.fieldErrors[LoginRejection.usernameField] ?? rejection.message)
        }
    }

    var title: String {
        switch self {
        case .invalidCredentials: "Incorrect username or password"
        case .passwordNotEnough: "Password is not enough"
        case .otpRequired: "Two-factor code needed"
        case .twoFactorSetupRequired: "Set up two-factor authentication"
        case .codeRejected: "Code not accepted"
        case .tooManyAttempts: "Too many attempts"
        case .offline: "No connection"
        case .appKeyRejected: "This app can’t connect to aiku"
        case .server: "Couldn’t sign in"
        }
    }

    var message: String {
        switch self {
        case .invalidCredentials(let message): message.isEmpty ? "Check your details and try again." : message
        case .passwordNotEnough(let message), .otpRequired(let message), .codeRejected(let message), .tooManyAttempts(let message), .server(let message): message
        case .twoFactorSetupRequired: TwoFactorCopy.setupDescription
        case .offline: "Sign in needs internet — check Wi-Fi and try again."
        case .appKeyRejected: "Its app key wasn’t accepted. Ask your administrator to check the app’s set-up."
        }
    }
}

enum LoginState: Equatable, Sendable {
    case idle
    case signingIn
    case failed(LoginFailure)

    var isSigningIn: Bool { self == .signingIn }

    var failure: LoginFailure? {
        if case .failed(let failure) = self { return failure }
        return nil
    }
}

enum AuthTagline {
    static let text = "a box packed well is a promise kept."
}
