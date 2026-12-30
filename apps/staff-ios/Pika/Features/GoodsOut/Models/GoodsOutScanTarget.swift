import Foundation

struct GoodsOutScanTarget: Equatable, Sendable {
    let lineID: Int
    let barcode: String
    var locationCode: String?
    var locationOrgStockID: Int?
    var isPacking = false

    static let statusesKeepingTarget: Set<String> = ["not_found", "wrong_state"]

    static func after(_ current: GoodsOutScanTarget?, status: String?, item: GoodsOutActionItemDTO?, barcode: String, isPacking: Bool) -> GoodsOutScanTarget? {
        if let status, statusesKeepingTarget.contains(status) { return current }
        guard let item else { return nil }
        let left = isPacking ? item.quantityToPack : item.quantityToPick
        guard (left ?? 0) > 0 else { return nil }
        return GoodsOutScanTarget(
            lineID: item.id,
            barcode: barcode,
            locationCode: isPacking ? nil : item.locationCode,
            locationOrgStockID: isPacking ? nil : item.locationOrgStockId,
            isPacking: isPacking
        )
    }
}

extension GoodsOutDeliveryNote {
    func line(apiID: Int) -> GoodsOutLine? {
        lines.first { $0.apiID == apiID }
    }
}
