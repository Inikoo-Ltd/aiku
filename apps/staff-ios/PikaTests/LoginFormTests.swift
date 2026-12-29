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

    @Test func quoteIsStableWithinADay() {
        let calendar = Calendar(identifier: .gregorian)
        let date = Date(timeIntervalSince1970: 1_800_000_000)

        #expect(AuthQuotes.line(for: date, calendar: calendar) == AuthQuotes.line(for: date.addingTimeInterval(60), calendar: calendar))
        #expect(AuthQuotes.lines.contains("a box packed well is a promise kept."))
    }
}
