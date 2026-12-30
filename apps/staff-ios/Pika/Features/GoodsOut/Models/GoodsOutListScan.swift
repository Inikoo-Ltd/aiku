import Foundation

enum GoodsOutListScanOutcome: Equatable, Sendable {
    case open(id: Int, reference: String)
    case noDeliveryNote(code: String)
    case failed(message: String)

    static func of(_ result: MobileScanResult, code: String) -> GoodsOutListScanOutcome {
        guard result.scanType == .deliveryNote, let note = result.deliveryNote else { return .noDeliveryNote(code: code) }
        return .open(id: note.id, reference: note.reference)
    }
}

extension GoodsOutStore {
    func lookUpScan(_ code: String) async -> GoodsOutListScanOutcome? {
        let scanned = code.trimmingCharacters(in: .whitespacesAndNewlines)
        guard isRemote, let warehouseID, !scanned.isEmpty, let scan = service.scan else { return nil }
        do {
            let outcome = GoodsOutListScanOutcome.of(try await scan(warehouseID, scanned), code: scanned)
            if case .open(let id, let reference) = outcome {
                remember(id: id, reference: reference)
            }
            return outcome
        } catch where error.isCancellation {
            return nil
        } catch APIError.http(404) {
            return .noDeliveryNote(code: scanned)
        } catch {
            return .failed(message: GoodsInText.scanProblem(code: scanned, error: error))
        }
    }

    func previewTotal(for query: GoodsOutListQuery) async -> Int? {
        guard isRemote, let warehouseID, let preview = service.preview else { return nil }
        let request = GoodsOutMapper.listRequest(for: query, page: 1, perPage: 1, today: now())
        do {
            return try await preview(warehouseID, request)
        } catch {
            return nil
        }
    }
}
