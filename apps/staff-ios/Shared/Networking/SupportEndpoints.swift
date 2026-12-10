import Foundation

enum ProblemCategory: String, CaseIterable, Hashable, Sendable {
    case unknownBarcode = "unknown_barcode"
    case wrongStock = "wrong_stock"
    case dataProblem = "data_problem"
    case appError = "app_error"
    case other

    var title: String {
        switch self {
        case .unknownBarcode: "Unknown barcode"
        case .wrongStock: "Wrong stock"
        case .dataProblem: "Data problem"
        case .appError: "App error"
        case .other: "Other"
        }
    }
}

struct ProblemReport: Equatable, Sendable {
    static let maxScreenLength = 120

    let category: ProblemCategory
    let details: String
    var screen: String?
    var errorCode: ErrorCode?
    var supportReference: String?
    var lastScan: String?
    var warehouseID: Int?
    var images: [UploadFile] = []

    var form: MultipartForm {
        var form = MultipartForm()
        form.add("category", category.rawValue)
        form.add("details", details)
        form.add("screen", screen.map { String($0.prefix(Self.maxScreenLength)) })
        form.add("error_code", errorCode?.rawValue)
        form.add("support_reference", supportReference)
        form.add("last_scan", lastScan)
        form.add("warehouse_id", warehouseID.map(String.init))
        form.add(files: images, as: "images[]")
        return form
    }
}

struct SentProblemReport: Decodable, Equatable, Sendable {
    let reference: String
}

extension APIClient {
    func reportProblem(_ report: ProblemReport) async throws -> SentProblemReport {
        try await send(report.form.endpoint("mobile/tickets"), as: DataEnvelope<SentProblemReport>.self).value
    }
}
