import Foundation
import Testing
@testable import Verba

@MainActor
struct VerbaTicketFilesTests {
    private func picked(_ name: String, bytes: Int = 10) -> VerbaPendingFile {
        VerbaPendingFile(attachment: .photo(label: name), upload: VerbaUploadFile(name: name, mimeType: "image/jpeg", data: Data(count: bytes)))
    }

    @Test func aTicketTakesUpToFivePicturesOrFiles() {
        let five = (1...4).map { picked("p\($0).jpg") }
        let added = VerbaTicketFiles.adding([picked("p5.jpg"), picked("p6.jpg")], leftOut: 0, unreadable: 0, to: five)

        #expect(added.files.map(\.upload.name) == ["p1.jpg", "p2.jpg", "p3.jpg", "p4.jpg", "p5.jpg"])
        #expect(added.problem != nil)
    }

    @Test func aFileAboveFiftyMegabytesIsLeftOutWithItsName() {
        let added = VerbaTicketFiles.adding([picked("big.mov", bytes: VerbaTicketFiles.bytes + 1), picked("small.jpg")], leftOut: 0, unreadable: 0, to: [])

        #expect(added.files.map(\.upload.name) == ["small.jpg"])
        #expect(added.problem?.contains("big.mov") == true)
    }

    @Test func nothingLeftOutSaysNothing() {
        #expect(VerbaTicketFiles.adding([picked("a.jpg")], leftOut: 0, unreadable: 0, to: []).problem == nil)
    }

    @Test func theTicketSaysWhetherToMuteItForMe() {
        var fields = VerbaTicketFields(subject: "Printer", description: "Jammed")

        #expect(fields.formFields.first { $0.name == "reporter_muted" }?.value == "0")

        fields.isMutedForMe = true
        fields.confirmsCopy = true

        #expect(fields.formFields.first { $0.name == "reporter_muted" }?.value == "1")
        #expect(fields.formFields.first { $0.name == "confirm_copy" }?.value == "1")
    }
}
