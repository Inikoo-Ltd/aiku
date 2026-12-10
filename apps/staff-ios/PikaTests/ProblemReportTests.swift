import Foundation
import Testing
@testable import Pika

@MainActor
struct ProblemReportTests {
    private let serverError = ProblemReportContext(category: .appError, errorCode: .serverError)

    @Test func aReportCarriesWhatTheScreenKnows() async {
        let photo = UploadFile(name: "photo.jpg", mimeType: "image/jpeg", data: Data("jpeg".utf8))
        let form = ProblemReportForm(context: serverError, screen: "goodsOut(backlog)", supportReference: "7f3a")
        form.details = "  It stopped  "
        form.category = .wrongStock
        form.images = [photo]
        var sent: ProblemReport?

        let reference = await form.send(warehouseID: 1) { report in
            sent = report
            return SentProblemReport(reference: "HELP-5001")
        }

        #expect(reference == "HELP-5001")
        #expect(sent == ProblemReport(category: .wrongStock, details: "It stopped", screen: "goodsOut(backlog)", errorCode: .serverError, supportReference: "7f3a", lastScan: nil, warehouseID: 1, images: [photo]))
        #expect(form.addedText == "AIKU-APP-002 · 7f3a")
        #expect(form.isSending == false)
    }

    @Test func theSupportReferenceGoesOnlyWithAServerError() {
        let unknown = ProblemReportForm(context: ProblemReportContext(category: .unknownBarcode, errorCode: .barcodeUnknown, lastScan: "506"), screen: nil, supportReference: "7f3a")
        #expect(unknown.supportReference == nil)
        #expect(unknown.addedText == "AIKU-APP-009")
        #expect(ProblemReportForm(context: ProblemReportContext(), screen: nil, supportReference: "7f3a").addedText == nil)
    }

    @Test func anEmptyReportIsNotSent() async {
        let form = ProblemReportForm(context: ProblemReportContext(), screen: nil, supportReference: nil)
        form.details = "   "
        var calls = 0

        #expect(await form.send(warehouseID: nil) { _ in calls += 1; return SentProblemReport(reference: "") } == nil)
        #expect(calls == 0)
        #expect(form.problem == "Tell us what happened.")
        form.details = "It stopped"
        #expect(form.problem == nil)
    }

    @Test func aReportThatCouldNotBeSentStaysAndSaysWhy() async {
        let expected: [(APIError, String)] = [
            (.offline, "No connection. Your report is still here; send it again when you are back online."),
            (.unauthorized, "You are signed out. Sign in again to send the report."),
            (.tooManyAttempts(message: "Too many"), "You sent several reports in a short time. Try again in a few minutes."),
            (.validation(message: "The images.0 must be an image.", code: nil), "The images.0 must be an image."),
            (.http(statusCode: 500), "The report could not be sent. Try again in a moment."),
        ]
        for (failure, message) in expected {
            let form = ProblemReportForm(context: serverError, screen: nil, supportReference: nil)
            form.details = "It stopped"
            #expect(await form.send(warehouseID: nil) { _ in throw failure } == nil)
            #expect(form.problem == message)
            #expect(form.details == "It stopped")
        }
    }

    @Test func theTicketIsSentAsAFormTheServerReads() throws {
        let report = ProblemReport(
            category: .unknownBarcode,
            details: "Not found",
            screen: String(repeating: "s", count: 200),
            errorCode: .barcodeUnknown,
            lastScan: "5060123",
            warehouseID: 4,
            images: [UploadFile(name: "a.png", mimeType: "image/png", data: Data("png".utf8))]
        )
        let fields = Dictionary(uniqueKeysWithValues: report.form.fields)

        #expect(fields["category"] == "unknown_barcode")
        #expect(fields["details"] == "Not found")
        #expect(fields["screen"]?.count == 120)
        #expect(fields["error_code"] == "AIKU-APP-009")
        #expect(fields["last_scan"] == "5060123")
        #expect(fields["warehouse_id"] == "4")
        #expect(fields["support_reference"] == nil)
        #expect(report.form.files.map(\.0) == ["images[]"])
    }
}
