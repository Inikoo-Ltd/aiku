import Foundation
import Testing
@testable import Pika

struct StartupSplashTests {
    @Test func theDestinationWaitsForTheProfileAndTheWarehouses() {
        let problem = LoadProblem("Offline", code: .unreachable)
        #expect(StartupDestination.resolve(isUpdateRequired: true, isSignedIn: true, isWaitingForProfile: true, warehouseGate: .loading) == .updateRequired)
        #expect(StartupDestination.resolve(isUpdateRequired: false, isSignedIn: false, isWaitingForProfile: false, warehouseGate: nil) == .signIn)
        #expect(StartupDestination.resolve(isUpdateRequired: false, isSignedIn: true, isWaitingForProfile: true, warehouseGate: nil) == .undecided)
        #expect(StartupDestination.resolve(isUpdateRequired: false, isSignedIn: true, isWaitingForProfile: false, warehouseGate: .loading) == .undecided)
        #expect(StartupDestination.resolve(isUpdateRequired: false, isSignedIn: true, isWaitingForProfile: false, warehouseGate: .ready) == .signedIn)
        #expect(StartupDestination.resolve(isUpdateRequired: false, isSignedIn: true, isWaitingForProfile: false, warehouseGate: .offline) == .signedIn)
        #expect(StartupDestination.resolve(isUpdateRequired: false, isSignedIn: true, isWaitingForProfile: false, warehouseGate: .failed(problem)) == .signedIn)
        #expect(StartupDestination.resolve(isUpdateRequired: false, isSignedIn: true, isWaitingForProfile: false, warehouseGate: nil) == .signedIn)
    }

    @Test func theSplashStaysForTheMinimumTimeEvenWhenTheDestinationIsKnown() {
        var splash = StartupSplashState()
        splash.reached(.signIn)
        #expect(splash.isVisible)
        splash.minimumVisibleTimePassed()
        #expect(!splash.isVisible)
        #expect(!splash.showsProgress)
    }

    @Test func theSplashStaysUntilTheDestinationIsKnown() {
        var splash = StartupSplashState()
        splash.minimumVisibleTimePassed()
        #expect(splash.isVisible)
        splash.reached(.undecided)
        #expect(splash.isVisible)
        splash.reached(.signedIn)
        #expect(!splash.isVisible)
    }

    @Test func theProgressRingShowsOnlyWhileTheSplashIsStillUpAfterTheDelay() {
        #expect(StartupSplashState.minimumVisible == .milliseconds(400))
        #expect(StartupSplashState.progressDelay == .milliseconds(1_500))

        var slow = StartupSplashState()
        slow.minimumVisibleTimePassed()
        #expect(!slow.showsProgress)
        slow.progressDelayPassed()
        #expect(slow.isVisible)
        #expect(slow.showsProgress)

        var quick = StartupSplashState()
        quick.minimumVisibleTimePassed()
        quick.reached(.signedIn)
        quick.progressDelayPassed()
        #expect(!quick.isVisible)
        #expect(!quick.showsProgress)
    }

    @Test func theLogoTakesFortyTwoPercentOfTheShorterSideAndTheRingSitsUnderIt() {
        let portrait = StartupSplashLayout.logoSide(screen: CGSize(width: 390, height: 844))
        let landscape = StartupSplashLayout.logoSide(screen: CGSize(width: 844, height: 390))

        #expect(portrait == 390 * 0.42)
        #expect(landscape == portrait)
        #expect(StartupSplashLayout.progressOffset(logoSide: 100) == 50 + 32 + 12)
        #expect(StartupSplashState.crossfade == 0.25)
    }

    @Test func hiruAndVerbaDecideWithoutAWarehouseGate() {
        #expect(StartupDestination.resolve(isUpdateRequired: false, isSignedIn: true, isWaitingForProfile: true, warehouseGate: nil) == .undecided)
        #expect(StartupDestination.resolve(isUpdateRequired: false, isSignedIn: true, isWaitingForProfile: false, warehouseGate: nil) == .signedIn)
        #expect(StartupDestination.resolve(isUpdateRequired: true, isSignedIn: false, isWaitingForProfile: false, warehouseGate: nil) == .updateRequired)
    }

    @Test func aDestinationThatTurnsUndecidedAgainBeforeTheMinimumTimeKeepsTheSplash() {
        var splash = StartupSplashState()
        splash.reached(.signedIn)
        splash.reached(.undecided)
        splash.minimumVisibleTimePassed()
        #expect(splash.isVisible)
    }
}
