import Foundation
import Testing
@testable import Verba

struct VerbaCopyImageTests {
    private func message(attachment: VerbaAttachment? = nil, fileURL: String? = nil, more: [VerbaExtraFile] = []) -> VerbaMessage {
        var message = VerbaMessage(id: 1, authorID: 2, day: "Today", time: "10:00", body: "", attachment: attachment)
        message.fileURL = fileURL
        message.moreFiles = more
        return message
    }

    private func extra(_ name: String, isImage: Bool) -> VerbaExtraFile {
        VerbaExtraFile(name: name, kind: isImage ? "Image" : "PDF", size: "1 KB", isImage: isImage, imageURL: isImage ? "https://x.test/\(name)" : nil, fileURL: "https://x.test/\(name)")
    }

    @Test func aMessageWithOnePictureOffersThatPicture() {
        #expect(VerbaPickerItems.pictureToCopy(in: message(attachment: .photo(label: "a.jpg"), fileURL: "https://x.test/a.jpg")) == "https://x.test/a.jpg")
    }

    @Test func aPictureBesideAFileIsStillTheOnlyPicture() {
        let withFile = message(attachment: .file(name: "list.pdf", kind: "PDF", size: "1 KB"), fileURL: "https://x.test/list.pdf", more: [extra("b.png", isImage: true)])

        #expect(VerbaPickerItems.pictureToCopy(in: withFile) == "https://x.test/b.png")
    }

    @Test func twoPicturesOfferNone() {
        let two = message(attachment: .photo(label: "a.jpg"), fileURL: "https://x.test/a.jpg", more: [extra("b.png", isImage: true)])

        #expect(VerbaPickerItems.pictureToCopy(in: two) == nil)
    }

    @Test func aMessageWithoutAPictureOffersNone() {
        #expect(VerbaPickerItems.pictureToCopy(in: message()) == nil)
        #expect(VerbaPickerItems.pictureToCopy(in: message(attachment: .file(name: "list.pdf", kind: "PDF", size: "1 KB"), fileURL: "https://x.test/list.pdf")) == nil)
    }
}
