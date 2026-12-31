import SwiftUI

struct LocationsStockEditView: View {
    let sko: String
    let locationCode: String
    @Environment(AppRouter.self) private var router
    @State private var store = LocationsStore.shared
    @Environment(\.apiClient) private var apiClient
    @State private var lookedUpCode: String?

    var body: some View {
        content
            .task(id: locationCode) {
                if !isLoaded {
                    await store.loadLocation(code: locationCode, apiClient: apiClient)
                }
                lookedUpCode = locationCode
            }
            .screenRefreshable { await store.loadLocation(code: locationCode, apiClient: apiClient) }
            .reloadOnReturnToApp { await store.loadLocation(code: locationCode, apiClient: apiClient) }
    }

    private var isLoaded: Bool {
        store.warehouse.location(code: locationCode).map { !store.isWaitingForSkos(in: $0) } ?? false
    }

    @ViewBuilder
    private var content: some View {
        if let context = resolved {
            LocationsStockEditForm(location: context.location, slot: context.slot, store: store)
                .id("\(context.location.code)|\(context.slot.skoReference)")
        } else if lookedUpCode != locationCode {
            AppScreen(title: L10n.format("%@ in %@", sko, locationCode), kicker: "SKO in location") {
                SkeletonRow()
                SkeletonRow()
            }
        } else {
            AppScreen(title: L10n.format("%@ in %@", sko, locationCode), kicker: "SKO in location") {
                EmptyState(
                    icon: .sko,
                    title: L10n.format("%@ is no longer in %@", sko, locationCode),
                    message: "It was moved or removed from this location.",
                    actionTitle: "Back to location"
                ) {
                    router.back()
                }
            }
        }
    }

    private var resolved: (location: LocationsLocation, slot: LocationsSlot)? {
        if let location = store.warehouse.location(code: locationCode) {
            return location.slot(sko).map { (location, $0) }
        }
        guard store.source == .sample, let fallback = store.warehouse.locations.first(where: { !$0.slots.isEmpty }), let slot = fallback.slots.first else { return nil }
        return (fallback, slot)
    }
}

private enum LocationsStockEditSheet: String, Identifiable {
    case audit
    case move

    var id: String { rawValue }
}

private struct LocationsStockEditForm: View {
    let location: LocationsLocation
    let slot: LocationsSlot
    let store: LocationsStore
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    @Environment(\.apiClient) private var apiClient
    @State private var settings: LocationsSlotSettings
    @State private var isSaving = false
    @State private var sheet: LocationsStockEditSheet?
    @State private var fieldErrors: [String: [String]] = [:]
    @State private var levelTexts: [String: String]
    @State private var invalidLevels: Set<String> = []

    init(location: LocationsLocation, slot: LocationsSlot, store: LocationsStore) {
        self.location = location
        self.slot = slot
        self.store = store
        _settings = State(initialValue: slot.settings)
        _levelTexts = State(initialValue: [
            LocationsSlotField.minStock: LocationsLevelText.text(slot.minStock),
            LocationsSlotField.maxStock: LocationsLevelText.text(slot.maxStock),
            LocationsSlotField.replenishment: LocationsLevelText.text(slot.replenishment),
        ])
    }

    private var canEditStocks: Bool { store.canEditStocks(in: location.code) }
    private var canMove: Bool { store.canEditLocations(in: location.code) && slot.quantity > 0 }

    var body: some View {
        AppScreen(
            title: L10n.format("%@ in %@", slot.skoReference, location.code),
            kicker: "SKO in location",
            showsFooter: canEditStocks || canMove
        ) {
            OfflineRecordNotices(queue: store.offlineQueue(code: location.code), operations: OfflineOperation.stock, copyAt: store.copyDates[location.code]) { entry in
                StockOfflineText.summary(entry, names: store.offlineNames(code: location.code))
            }
            skoCard
            if canEditStocks {
                editableSettings
            } else {
                readOnlySettings
            }
            HelperText("Storing locations have a replenishment quantity instead of min and max. Needs stock edit rights.")
        } footer: {
            HStack(spacing: 8) {
                if canEditStocks {
                    AikuButton("Audit", kind: .tertiary) { sheet = .audit }
                        .accessibilityIdentifier("locations.stockEdit.audit")
                }
                if canMove {
                    AikuButton("Move", kind: .tertiary) { sheet = .move }
                        .accessibilityIdentifier("locations.stockEdit.move")
                }
                if canEditStocks {
                    AikuButton("Save", icon: .check) { save() }
                        .disabled(isSaving)
                        .accessibilityIdentifier("locations.stockEdit.save")
                }
            }
        }
        .onChange(of: settings) {
            fieldErrors = [:]
        }
        .onChange(of: levelTexts) {
            fieldErrors = [:]
            invalidLevels = []
        }
        .aikuSheet(item: $sheet) { kind in
            switch kind {
            case .audit:
                LocationsAuditSheet(
                    location: location,
                    onlySko: slot.skoReference,
                    reasons: LocationsAuditText.reasons(store: store, apiClient: apiClient),
                    reloadsAfterRefusal: store.auditReloadsAfterRefusal
                ) { counts, isWarningConfirmed in
                    try await audit(counts, isWarningConfirmed: isWarningConfirmed)
                } onCancel: {
                    sheet = nil
                }
            case .move:
                LocationsMoveSheet(
                    source: location,
                    warehouse: store.warehouse,
                    startsWithSome: true,
                    preselected: slot.skoReference,
                    isRemote: store.isRemote,
                    searchTargets: { query in await store.searchMoveTargets(query, apiClient: apiClient) },
                    resolveScan: { code in await store.scannedMoveTarget(code, apiClient: apiClient) }
                ) { plan in
                    sheet = nil
                    move(plan)
                } onCancel: {
                    sheet = nil
                }
            }
        }
    }

    @ViewBuilder
    private var skoCard: some View {
        if store.canViewInventory {
            Button {
                router.open(slot.remoteOrgStockID.map { InventoryRoute.skoID(id: $0) } ?? InventoryRoute.sko(reference: slot.skoReference))
            } label: {
                skoSummary(showsChevron: true)
            }
            .buttonStyle(.plain)
            .accessibilityIdentifier("locations.stockEdit.sko")
        } else {
            skoSummary(showsChevron: false)
                .accessibilityElement(children: .combine)
                .accessibilityIdentifier("locations.stockEdit.sko")
        }
    }

    private func skoSummary(showsChevron: Bool) -> some View {
        HStack(spacing: 12) {
            LocationsSlotThumb(reference: slot.skoReference, imageURL: slot.imageURL, size: 64)
            VStack(alignment: .leading, spacing: 2) {
                Text(slot.skoReference)
                    .font(.aiku(16, .bold))
                    .foregroundStyle(AikuColor.text)
                Text("\(slot.name) · \(slot.quantityText) in location")
                    .font(.aiku(13))
                    .foregroundStyle(AikuColor.text3)
                    .multilineTextAlignment(.leading)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            if showsChevron {
                AppIcon.chevronRight.image
                    .font(.system(size: 14, weight: .semibold))
                    .foregroundStyle(AikuColor.faint)
                    .accessibilityHidden(true)
            }
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 12)
        .cardSurface()
        .contentShape(Rectangle())
    }

    @ViewBuilder
    private var editableSettings: some View {
        SectionHeading("Type")
        RadioCard("Picking", subtitle: "The SKO’s other picking location becomes storing", isSelected: settings.type == .picking) {
            settings.type = .picking
        }
        .accessibilityIdentifier("locations.stockEdit.picking")
        RadioCard("Storing", isSelected: settings.type == .storing) {
            settings.type = .storing
        }
        .accessibilityIdentifier("locations.stockEdit.storing")

        SectionHeading("Active picking location")
        HStack(alignment: .top, spacing: 8) {
            ForEach(LocationsPickingRole.allCases, id: \.self) { role in
                RadioCard(role.title, subtitle: roleDetail(role), isSelected: settings.roles.contains(role)) {
                    if slot.roles.contains(role) {
                        settings.roles.insert(role)
                    } else {
                        settings.roles.formSymmetricDifference([role])
                    }
                }
                .accessibilityIdentifier("locations.stockEdit.role.\(role.rawValue)")
            }
        }
        if settings.type == .picking {
            levelField("Min stock", field: LocationsSlotField.minStock)
            levelField("Max stock", field: LocationsSlotField.maxStock)
        } else {
            levelField("Replenishment quantity", field: LocationsSlotField.replenishment)
        }

        AikuTextArea("Note", text: $settings.note, placeholder: "Top shelf, behind the gift sets", minHeight: 60)
        fieldError(LocationsSlotField.notes)
        ForEach(LocationsSlotField.otherErrors(fieldErrors), id: \.self) { message in
            FieldError(message)
        }
        HelperText("An active picking location stays active until another location of this SKO is made the active one, as on the web.")
    }

    private func levelField(_ label: String, field: String) -> some View {
        AikuTextField(
            label,
            text: Binding {
                levelTexts[field] ?? ""
            } set: { newValue in
                levelTexts[field] = newValue
            },
            error: levelError(field),
            keyboard: .decimalPad
        )
        .accessibilityIdentifier("locations.stockEdit.\(field)")
    }

    private func levelError(_ field: String) -> String? {
        if let message = fieldErrors[field]?.first {
            return message
        }
        return invalidLevels.contains(field) ? L10n.text("Enter a number of 0 or more") : nil
    }

    private var readOnlySettings: some View {
        Card {
            KeyValueRow("Type", L10n.text(slot.type.title))
            if !slot.roles.isEmpty {
                RowDivider()
                KeyValueRow("Active picking location", activeRolesText)
            }
            if slot.type == .picking {
                RowDivider()
                KeyValueRow("Min stock", levelValue(slot.minStock))
                RowDivider()
                KeyValueRow("Max stock", levelValue(slot.maxStock))
            } else {
                RowDivider()
                KeyValueRow("Replenishment quantity", levelValue(slot.replenishment))
            }
            if !slot.note.isEmpty {
                RowDivider()
                KeyValueRow("Note", slot.note)
            }
        }
        .accessibilityIdentifier("locations.stockEdit.readOnly")
    }

    private var activeRolesText: String {
        let titles = LocationsPickingRole.allCases.filter(slot.roles.contains).map { L10n.text($0.title) }
        return titles.isEmpty ? L10n.text("Not set") : titles.joined(separator: ", ")
    }

    private func levelValue(_ value: Double?) -> String {
        value.map(\.grouped) ?? L10n.text("None")
    }

    @ViewBuilder
    private func fieldError(_ field: String) -> some View {
        if let message = fieldErrors[field]?.first {
            FieldError(message)
        }
    }

    private func roleDetail(_ role: LocationsPickingRole) -> String {
        if let current = slot.pickingDetail(for: role) ?? store.warehouse.otherLocation(holding: role, sko: slot.skoReference, excluding: location.code) {
            return L10n.format("Currently %@", current)
        }
        return role.activeDetail
    }

    private func save() {
        let parsed = LocationsLevelText.apply(levelTexts, to: settings)
        guard parsed.invalid.isEmpty else {
            invalidLevels = parsed.invalid
            return
        }
        let settings = parsed.settings
        guard store.isRemote else {
            store.update(sko: slot.skoReference, in: location.code, settings: settings)
            toasts.show(L10n.format("%@ in %@ saved", slot.skoReference, location.code))
            router.back()
            return
        }
        guard LocationsRemoteUpdate.body(from: slot, to: settings) != nil else {
            router.back()
            return
        }
        isSaving = true
        Task {
            defer { isSaving = false }
            do {
                try await store.updateRemotely(sko: slot.skoReference, in: location.code, settings: settings, apiClient: apiClient)
                toasts.show(L10n.format("%@ in %@ saved", slot.skoReference, location.code))
                router.back()
            } catch APIError.validation(_, _, let fields) where !fields.isEmpty {
                fieldErrors = fields
            } catch {
                toasts.show(L10n.format("Not saved: %@", error.localizedDescription), tone: .danger)
            }
        }
    }

    private func audit(_ counts: [LocationsAuditCount], isWarningConfirmed: Bool) async throws {
        guard store.isRemote else {
            sheet = nil
            let differences = store.audit(location: location.code, counts: counts)
            toasts.show(LocationsToastText.audit(location: location.code, differences: Int(differences)))
            return
        }
        do {
            let outcome = try await store.auditRemotely(location: location.code, counts: counts, isWarningConfirmed: isWarningConfirmed, apiClient: apiClient)
            sheet = nil
            LocationsToastText.showAudit(outcome, location: location.code, toasts: toasts)
        } catch {
            if sheet == nil {
                toasts.show(L10n.format("Audit not saved: %@", InventoryLive.message(for: error)), tone: .danger)
            }
            throw error
        }
    }

    private func move(_ plan: LocationsMovePlan) {
        guard store.isRemote else {
            let result = store.move(from: location.code, to: plan.target, quantities: plan.quantities, removing: plan.removing)
            LocationsToastText.showMove(result, target: plan.target, store: store, toasts: toasts)
            return
        }
        Task {
            do {
                let outcome = try await store.moveRemotely(from: location.code, to: plan.target, quantities: plan.quantities, removing: plan.removing, movesEverything: false, apiClient: apiClient)
                LocationsToastText.showMove(outcome, target: plan.target, toasts: toasts)
            } catch {
                toasts.show(L10n.format("Move not saved: %@", error.localizedDescription), tone: .danger)
            }
        }
    }
}

enum LocationsSlotField {
    static let minStock = "min_stock"
    static let maxStock = "max_stock"
    static let replenishment = "replenishment_stock"
    static let notes = "notes"

    static func otherErrors(_ errors: [String: [String]]) -> [String] {
        let shown: Set<String> = [minStock, maxStock, replenishment, notes]
        return errors.keys.sorted().filter { !shown.contains($0) }.compactMap { errors[$0]?.first }
    }
}
