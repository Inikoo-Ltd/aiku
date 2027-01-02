import Foundation
import Testing
@testable import Pika

struct LoginFormTests {
    @Test func emptyFormShowsBothErrors() {
        let form = LoginForm()

        #expect(form.canSubmit == false)
        #expect(form.usernameError == "Enter your username.")
        #expect(form.passwordError == "Enter your password.")
    }

    @Test func blankUsernameIsMissing() {
        #expect(LoginForm(username: "   ", password: "secret").usernameError == "Enter your username.")
    }

    @Test func unfinishedEmailIsNotAValidUsername() {
        #expect(LoginForm(username: "alex@", password: "secret").usernameError == "Enter a valid username.")
        #expect(LoginForm(username: "alex morgan", password: "secret").canSubmit == false)
    }

    @Test func canSubmitWithUsernameAndPassword() {
        let form = LoginForm(username: " artha ", password: "secret")

        #expect(form.canSubmit)
        #expect(form.trimmedUsername == "artha")
    }

    @Test func failureMessagesMatchTheDesign() {
        #expect(LoginFailure.invalidCredentials(message: "x").title == "Incorrect username or password")
        #expect(LoginFailure.offline.message.contains("Sign in needs internet"))
        #expect(LoginFailure.invalidCredentials(message: "").message == "Check your details and try again.")
        #expect(LoginFailure.invalidCredentials(message: "Too many login attempts. Please try again in 42 seconds.").message == "Too many login attempts. Please try again in 42 seconds.")
        #expect(LoginFailure.codeRejected(message: "Invalid OTP").title == "Code not accepted")
        #expect(LoginState.failed(.offline).failure == .offline)
        #expect(LoginState.signingIn.isSigningIn)
    }

    @Test func aPasskeyAccountWithoutACodeAppIsToldThePasswordIsNotEnough() throws {
        let message = "Your account has a passkey, so a password alone is not enough."
        let body = #"{"message":"\#(message)","code":"passkey_account_needs_code_app","errors":{"username":["\#(message)"]}}"#

        let failure = LoginFailure(try #require(LoginRejection(data: Data(body.utf8))))

        #expect(failure == .passwordNotEnough(message: message))
        #expect(failure.title == "Password is not enough")
        #expect(failure.message == message)
        #expect(LoginFailure(.validation(message: message, code: "passkey_account_needs_code_app")) == failure)
        #expect(LoginFailure(.validation(message: "No match", code: nil)).title == "Incorrect username or password")
    }

    @Test func fiveWrongResetCodesOfferANewCodeUntilOneIsSent() {
        var tries = ResetCodeTries()
        let wrongCode = PasswordFormError(fields: [PasswordField.code: "The code is wrong."])
        let wrongPassword = PasswordFormError(fields: [PasswordField.password: "Too short."])

        #expect(ResetCodeTries.maximum == 5)
        for _ in 1...4 { tries.rejected(wrongCode) }
        tries.rejected(wrongPassword)
        #expect(!tries.isUsedUp)
        tries.rejected(wrongCode)
        #expect(tries.isUsedUp)
        tries.newCodeSent()
        #expect(!tries.isUsedUp)
        #expect(tries.wrongCodes == 0)
    }

    @Test func theSignInTaglineIsAndroidsFixedLine() {
        #expect(AuthTagline.text == "a box packed well is a promise kept.")
    }
}
