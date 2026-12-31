import Foundation

extension GoodsOutStore {
    func configure(userID: Int?, warehouse: MobileWarehouse?, currentUser name: String) {
        guard let userID, userID > 0, let warehouse else {
            leaveWarehouse()
            return
        }
        let abilities = warehouse.can
        rights = GoodsOutRights(
            isDispatchingSupervisor: abilities.superviseGoodsOut,
            canEditStock: abilities.moveStock,
            canScanToPick: abilities.pickAndPack,
            canEditOrders: false,
            canViewInventory: abilities.viewInventory,
            canViewLocations: abilities.viewLocations
        )
        if !name.isEmpty {
            currentUser = name
        }
        startFollowingOfflineWork()
        guard !isRemote || self.userID != userID || warehouseID != warehouse.id else { return }
        GoodsOutOfflineCopies.shared.reset()
        enterRemote(userID: userID, warehouseID: warehouse.id)
    }

    func leaveWarehouse() {
        guard isRemote else { return }
        GoodsOutOfflineCopies.shared.reset()
        leaveRemote()
        notes = []
        currentUser = ""
        rights = GoodsOutRights()
        trolleys = []
        pickedBays = []
        pickers = []
        listQuery = GoodsOutListQuery()
        clearSessionSelection()
    }

    func loadList() async {
        guard isRemote, let warehouseID else { return }
        let generation = beginListLoad()
        let request = GoodsOutMapper.listRequest(for: listQuery, page: 1, today: now())
        do {
            let page = try await service.deliveryNotes(warehouseID, request)
            guard isCurrentList(generation) else { return }
            applyListPage(page, replacing: true)
        } catch where error.isCancellation {
            finishListLoad(generation, error: nil)
        } catch {
            if error as? APIError == .offline, let saved = savedDeliveryNotes(warehouseID: warehouseID) {
                showSavedList(saved, generation: generation)
            } else {
                finishListLoad(generation, error: LoadProblem(error, GoodsOutMapper.message(for: error)))
            }
        }
    }

    func savedDeliveryNotes(warehouseID: Int) -> SavedRows<GoodsOutDeliveryNoteRowDTO>? {
        guard let reader = savedListUserID() ?? userID else { return nil }
        return savedLists.rows(GoodsOutDeliveryNoteRowDTO.self, userID: reader, warehouseID: warehouseID, kind: .deliveryNotes)
    }

    var hasMoreList: Bool { isRemote && listPage > 0 && listPage < listLastPage }

    func loadMoreList() async {
        guard isRemote, let warehouseID, hasMoreList, !isLoadingList else { return }
        let generation = beginListLoad()
        let request = GoodsOutMapper.listRequest(for: listQuery, page: listPage + 1, today: now())
        do {
            let page = try await service.deliveryNotes(warehouseID, request)
            guard isCurrentList(generation) else { return }
            applyListPage(page, replacing: false)
        } catch where error.isCancellation {
            finishListLoad(generation, error: nil)
        } catch {
            finishListLoad(generation, error: LoadProblem(error, GoodsOutMapper.message(for: error)))
        }
    }

    func loadCounts() async {
        guard isRemote, let warehouseID else { return }
        let request = GoodsOutMapper.listRequest(for: listQuery, page: 1, today: now()).countsRequest
        setCountsLoading(true)
        do {
            let loaded = try await service.counts(warehouseID, request)
            setCounts(loaded, error: nil)
        } catch where error.isCancellation {
            setCountsLoading(false)
        } catch {
            setCounts(counts, error: LoadProblem(error, GoodsOutMapper.message(for: error)))
        }
    }

    func loadBacklogCounts() async {
        guard isRemote, let warehouseID else { return }
        setCountsLoading(true)
        do {
            setCounts(try await service.counts(warehouseID, GoodsOutCountsRequest()), error: nil)
        } catch where error.isCancellation {
            setCountsLoading(false)
        } catch {
            setCounts(counts, error: LoadProblem(error, GoodsOutMapper.message(for: error)))
        }
    }

    @discardableResult
    func loadNote(reference: String) async -> GoodsOutDeliveryNote? {
        guard isRemote else { return note(reference) }
        guard let id = noteID(for: reference) else {
            setNoteError(LoadProblem("This delivery note is not in the selected warehouse.", code: .notFound), for: reference)
            return nil
        }
        return await loadNote(id: id, errorKey: reference)
    }

    @discardableResult
    func loadNote(id: Int) async -> GoodsOutDeliveryNote? {
        await loadNote(id: id, errorKey: Self.errorKey(id: id))
    }

    static func errorKey(id: Int) -> String { "id:\(id)" }

    func noteError(reference: String) -> LoadProblem? { noteErrors[reference] }

    func noteError(id: Int) -> LoadProblem? { noteErrors[Self.errorKey(id: id)] }

    func isLoadingNote(id: Int?) -> Bool {
        id.map { loadingNoteIDs.contains($0) } ?? false
    }

    func perform(_ action: GoodsOutNoteAction, on reference: String) async -> GoodsOutActionOutcome {
        await performForResult(action, on: reference).outcome
    }

    func performForResult(_ action: GoodsOutNoteAction, on reference: String) async -> (outcome: GoodsOutActionOutcome, result: GoodsOutActionResponseDTO.Result?) {
        guard isRemote else { return (.failed(message: "Sign in and choose a warehouse to work on delivery notes."), nil) }
        guard let id = noteID(for: reference) else { return (.failed(message: "This delivery note is not in the selected warehouse."), nil) }
        guard !isWorking(on: reference) else { return (.failed(message: "Still working on the last action."), nil) }
        let queued = queueOffline(action, noteID: id)
        if requestsOnlineOnly(for: action, queued: queued, on: reference) { return (.failed(message: ""), nil) }
        if let queued { return (queued, nil) }
        if let unsettled = await settleOfflineWork(before: action, noteID: id) { return (unsettled, nil) }
        setWorking(reference, true)
        defer { setWorking(reference, false) }
        do {
            let response = try await service.perform(id, action)
            store(response.data)
            let message = response.result?.message.flatMap(GoodsOutMapper.nonEmpty)
            return (response.isNothingChanged ? .nothingChanged(message: message) : .done(message: message), response.result)
        } catch {
            if error.isCancellation { return (.failed(message: ""), nil) }
            if error as? APIError == .offline, let queued = queueOffline(action, noteID: id, force: true) { return (queued, nil) }
            await reloadIfPlatformUnanswered(action, error: error, noteID: id)
            return (.failed(message: GoodsOutMapper.message(for: error)), nil)
        }
    }

    func requestsOnlineOnly(for action: GoodsOutNoteAction, queued: GoodsOutActionOutcome?, on reference: String) -> Bool {
        guard GoodsOutOnlineOnly.opensScreen(isOnline: offlineWork.isOnline, method: action.method, queued: queued) else { return false }
        onlineOnlyReference = reference
        return true
    }

    func reloadIfPlatformUnanswered(_ action: GoodsOutNoteAction, error: Error, noteID: Int) async {
        guard action.waitsForPlatform, error as? APIError == .offline else { return }
        await loadNote(id: noteID)
    }

    func scanToPick(_ reference: String, code: String) async -> GoodsOutScanReply {
        await queueScanToPick(reference, code: code).value
    }

    func queueScanToPick(_ reference: String, code: String) -> Task<GoodsOutScanReply, Never> {
        let scanned = code.trimmingCharacters(in: .whitespacesAndNewlines)
        let action = GoodsOutNoteAction.scanPick(barcode: scanned)
        return enqueueScan(on: reference) {
            await self.pickByScan(action, code: scanned, on: reference)
        }
    }

    func pickScanned(_ reference: String, amount: Int?) -> Task<GoodsOutScanReply, Never>? {
        guard let target = scanTarget(on: reference), !target.isPacking else { return nil }
        if let amount, amount <= 0 { return nil }
        let action = GoodsOutNoteAction.scanPick(
            barcode: target.barcode,
            quantity: amount.map(Double.init),
            lineID: target.lineID,
            locationOrgStockID: target.locationOrgStockID
        )
        return enqueueScan(on: reference) {
            await self.pickByScan(action, code: target.barcode, on: reference)
        }
    }

    func packScanned(_ reference: String, amount: Int?) -> Task<GoodsOutPackScanResult, Never>? {
        guard let target = scanTarget(on: reference), target.isPacking else { return nil }
        if let amount, amount <= 0 { return nil }
        let action = GoodsOutNoteAction.scanPack(barcode: target.barcode, quantity: amount.map(Double.init), lineID: target.lineID)
        return enqueueScan(on: reference) {
            await self.packByScan(action, code: target.barcode, on: reference)
        }
    }

    func pickingScreenScan(_ reference: String, code: String) -> Task<GoodsOutScanReply, Never>? {
        guard let note = self.note(reference) else { return nil }
        switch note.pickingScanRoute(canScanToPick: rights.canScanToPick) {
        case .scanToPick:
            return queueScanToPick(reference, code: code)
        case .ignored:
            return nil
        }
    }

    func pickByScan(_ action: GoodsOutNoteAction, code: String, on reference: String) async -> GoodsOutScanReply {
        if action.body?["delivery_note_item_id"] == nil, let id = noteID(for: reference), let offlineScan = offlineScanToPick(noteID: id, code: code) {
            if case .picked = offlineScan.outcome {} else {
                scanMissed()
            }
            return offlineScan
        }
        switch await sendScan(action, on: reference, through: service.perform) {
        case .failed(let message):
            return GoodsOutScanReply(.failed(code: code), message.isEmpty ? nil : message)
        case .answered(let response):
            let item = response.result?.item
            let sko = item?.code.flatMap(GoodsOutMapper.nonEmpty) ?? code
            let message = response.result?.message.flatMap(GoodsOutMapper.nonEmpty)
            let status = response.result?.status
            setScanTarget(
                GoodsOutScanTarget.after(scanTarget(on: reference), status: status, item: item, barcode: code, isPacking: false),
                on: reference
            )
            if let status, status != "picked", !response.isNothingChanged {
                scanMissed()
            }
            switch status {
            case "picked":
                return GoodsOutScanReply(.picked(sko: sko, left: GoodsOutMapper.quantity(item?.quantityToPick)), message, warning: GoodsOutMapper.nonEmpty(response.result?.warning))
            case "nothing_changed":
                return GoodsOutScanReply(.nothingChanged(code: sko), message)
            case "already_picked":
                return GoodsOutScanReply(.lineComplete(sko: sko), message)
            case "wrong_state":
                return GoodsOutScanReply(.notPicking, message)
            case "not_found":
                return GoodsOutScanReply(.notOnNote(code: code), message)
            default:
                return GoodsOutScanReply(.failed(code: code), message)
            }
        }
    }

    func sendScan(
        _ action: GoodsOutNoteAction,
        on reference: String,
        through send: @escaping @Sendable (Int, GoodsOutNoteAction) async throws -> GoodsOutActionResponseDTO
    ) async -> GoodsOutScanSent {
        guard isRemote else { return .failed(message: "Sign in and choose a warehouse to work on delivery notes.") }
        guard let id = noteID(for: reference) else { return .failed(message: "This delivery note is not in the selected warehouse.") }
        let unsettled = await settleOfflineWork(before: action, noteID: id)
        if case .failed(let message)? = unsettled {
            return .failed(message: message)
        }
        do {
            let response = try await GoodsOutRetry.onceIfUnreachable { try await send(id, action) }
            store(response.data)
            return .answered(response)
        } catch {
            if error.isCancellation { return .failed(message: "") }
            return .failed(message: GoodsOutMapper.message(for: error))
        }
    }

    func perform(_ actions: [GoodsOutNoteAction], on reference: String) async -> GoodsOutWriteResult {
        var last = GoodsOutWriteResult(outcome: .nothingChanged(message: nil))
        for action in actions {
            let answer = await performForResult(action, on: reference)
            last.outcome = answer.outcome
            last.warning = GoodsOutMapper.nonEmpty(answer.result?.warning) ?? last.warning
            if case .failed = last.outcome { return last }
        }
        return last
    }

    func loadTrolleys() async {
        guard isRemote, let warehouseID else { return }
        await loadResource { [service] in
            await GoodsOutMapper.trolleys(try await service.trolleys(warehouseID))
        } apply: { $0.trolleys = $1 }
    }

    func loadPickedBays() async {
        guard isRemote, let warehouseID else { return }
        await loadResource { [service] in
            GoodsOutMapper.pickedBays(try await service.pickedBays(warehouseID))
        } apply: { $0.pickedBays = $1 }
    }

    func loadPickers() async {
        guard isRemote, let warehouseID else { return }
        let userID = userID, name = currentUser
        await loadResource { [service] in
            await GoodsOutMapper.pickers(try await service.pickers(warehouseID), currentUserID: userID, currentUser: name)
        } apply: { $0.pickers = $1 }
    }

    func loadPersonnel() async {
        guard isRemote, let warehouseID else { return }
        do {
            async let pickers = service.dispatchPersonnel(warehouseID, .pickers)
            async let packers = service.dispatchPersonnel(warehouseID, .packers)
            let (pickerPeople, packerPeople) = try await (pickers, packers)
            setPersonnel(
                pickers: GoodsOutMapper.activities(pickerPeople, role: .pickers),
                packers: GoodsOutMapper.activities(packerPeople, role: .packers),
                error: nil
            )
        } catch where error.isCancellation {
            return
        } catch {
            setPersonnel(pickers: pickersNow, packers: packersNow, error: LoadProblem(error, GoodsOutMapper.message(for: error)))
        }
    }

    func trolleyID(named code: String?) -> Int? {
        guard let code else { return nil }
        return trolleys.first { $0.code == code }?.apiID
    }

    func pickedBayID(named code: String?) -> Int? {
        guard let code else { return nil }
        return pickedBays.first { $0.name == code }?.apiID
    }
}

struct GoodsOutScanReply: Equatable, Sendable {
    let outcome: GoodsOutScanOutcome
    let message: String?
    let warning: String?

    init(_ outcome: GoodsOutScanOutcome, _ message: String?, warning: String? = nil) {
        self.outcome = outcome
        self.message = message
        self.warning = warning
    }
}

enum GoodsOutScanSent: Equatable, Sendable {
    case answered(GoodsOutActionResponseDTO)
    case failed(message: String)
}

@MainActor
enum GoodsOutRetry {
    static func onceIfUnreachable<Value: Sendable>(_ call: @MainActor () async throws -> Value) async throws -> Value {
        do {
            return try await call()
        } catch let error as APIError where error == .offline {
            return try await call()
        }
    }
}

extension GoodsOutNoteAction {
    private static let pathsRetriedOnce: Set<String> = ["scan-pick", "scan-pack", "shipments"]

    var clientRequestID: String? {
        body?[Self.clientRequestKey]?.textValue
    }

    var retriesOnceWhenUnreachable: Bool {
        method == .post && Self.pathsRetriedOnce.contains(path) && clientRequestID != nil
    }
}
