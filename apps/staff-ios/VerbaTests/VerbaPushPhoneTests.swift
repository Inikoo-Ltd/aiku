import Testing
@testable import Verba

struct VerbaPushPhoneTests {
    @Test func messagePushesShowOnlyWhileThisPhoneHasThemOn() {
        let message = VerbaPushMessage(userInfo: ["type": "verba", "conversation": "01JCRMCONVERSATION0000000A", "message_id": "12"])
        #expect(VerbaPush.mayShowMessage(message, isPhonePushOn: true))
        #expect(!VerbaPush.mayShowMessage(message, isPhonePushOn: false))
    }

    @Test func callPushesAreNeverBannersInTheOpenApp() {
        let call = VerbaPushMessage(userInfo: ["type": "verba_call", "kind": "call", "call": "01JCALL"])
        #expect(!VerbaPush.mayShowMessage(call, isPhonePushOn: true))
        #expect(!VerbaPush.mayShowMessage(VerbaPushMessage(userInfo: ["type": "work"]), isPhonePushOn: true))
    }

    @Test func aMessagePushKeepsItsMessageToOpenAt() {
        let message = VerbaPushMessage(userInfo: ["type": "verba", "conversation": "01JCRMCONVERSATION0000000A", "message_id": "812"])
        #expect(message.messageID == 812)
        #expect(message.conversationULID == "01JCRMCONVERSATION0000000A")
    }
}
