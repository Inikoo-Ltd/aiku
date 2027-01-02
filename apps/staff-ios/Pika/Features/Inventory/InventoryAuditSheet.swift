import SwiftUI

struct InventoryAuditSheet: View {
    let sko: InventorySko
    var onlyLocation: String?
    let reasonChoices: (Double) -> [InventoryReasonChoice]
    let reasonsError: String?
    let onRetryReasons: () async -> Void
    let reloadsAfterRefusal: Int
    let onCancel: () -> Void
    let onSave: ([String: Double], [String: String], String, [String: InventoryLocationLink], Bool) async throws -> String
    let onDone: (String) -> Void
    @State private var seenLocations: [InventorySkoLocation]
    @State private var counts: [String: Double] = [:]
    @State private var reasons: [String: String] = [:]
    @State private var note = ""
    @State private var error: String?
    @State private var isSaving = false
    @State private var isConfirming = false
    @State private var countWarning: String?
    @State private var showsNothingCounted = false

    init(
        sko: InventorySko,
        onlyLocation: String? = nil,
        reasonChoices: @escaping (Double) -> [InventoryReasonChoice],
        reasonsError: String? = nil,
        onRetryReasons: @escaping () async -> Void = {},
        reloadsAfterRefusal: Int = 0,
        onCancel: @escaping () -> Void,
        onSave: @escaping ([String: Double], [String: String], String, [String: InventoryLocationLink], Bool) async throws -> String,
        onDone: @escaping (String) -> Void
    ) {
        self.sko = sko
        self.onlyLocation = onlyLocation
        self.reasonChoices = reasonChoices
        self.reasonsError = reasonsError
        self.onRetryReasons = onRetryReasons
        self.reloadsAfterRefusal = reloadsAfterRefusal
        self.onCancel = onCancel
        self.onSave = onSave
        self.onDone = onDone
        _seenLocations = State(initialValue: sko.locations)
    }

    var body: some View {
        SheetScaffold(title: L10n.format("Audit stock · %@", sko.reference), subtitle: subtitle) {
            Card {
                ForEach(Array(auditedLocations.enumerated()), id: \.element.id) { index, location in
                    if index > 0 {
                        RowDivider()
                    }
                    locationRow(location)
                }
            }
            ForEach(changedLocations) { location in
                reasonSection(location)
            }
            AikuTextField("Note (optional)", text: $note, placeholder: "Broken in box")
                .accessibilityIdentifier("inventory.audit.note")
            if let error {
                FieldError(error)
            }
        } footer: {
            if showsNothingCounted, countedLocations.isEmpty {
                InlineAlert(tone: .warn, title: "Count at least one location first.")
            }
            AikuButton(isSaving ? "Saving…" : "Save audit", look: AikuButtonLook(.primary, icon: .check)) {
                askToSave()
            }
            .disabled(!canSave || isSaving)
            .accessibilityIdentifier("inventory.audit.save")
            AikuButton("Cancel", kind: .tertiary, action: onCancel)
        }
        .aikuConfirm(
            "Save this count?",
            isPresented: $isConfirming,
            message: StockConfirmText.auditSummary(seenSko, counts: countedValues),
            confirmTitle: "Save audit"
        ) {
            save()
        }
        .aikuConfirm(
            "Check this count before saving",
            isPresented: isAskingAboutWarning,
            message: countWarning ?? "",
            confirmTitle: "Save"
        ) {
            save(isWarningConfirmed: true)
        }
        .onChange(of: sko.locations) { _, live in
            follow(live)
        }
        .onChange(of: reloadsAfterRefusal) {
            seenLocations = sko.locations
        }
    }

    private var isAskingAboutWarning: Binding<Bool> {
        Binding { countWarning != nil } set: { if !$0 { countWarning = nil } }
    }

    private var seenSko: InventorySko {
        var seen = sko
        seen.locations = seenLocations
        return seen
    }

    private func follow(_ live: [InventorySkoLocation]) {
        seenLocations = live.map { location in
            guard counts[location.code] != nil else { return location }
            return seenLocations.first { $0.code == location.code } ?? location
        }
    }

    private var subtitle: String {
        if let onlyLocation, auditedLocations.count == 1 {
            return L10n.format("%@ · count %@", sko.name, onlyLocation)
        }
        return L10n.format("%@ · count each location", sko.name)
    }

    private var auditedLocations: [InventorySkoLocation] {
        guard let onlyLocation else { return seenLocations }
        return seenLocations.filter { $0.code == onlyLocation }
    }

    private var countedLocations: [InventorySkoLocation] {
        auditedLocations.filter { isCounted($0) }
    }

    private func isCounted(_ location: InventorySkoLocation) -> Bool {
        counts[location.code] != nil || auditedLocations.count == 1
    }

    private var countedValues: [String: Double] {
        Dictionary(countedLocations.map { ($0.code, counted($0)) }, uniquingKeysWith: { first, _ in first })
    }

    private func counted(_ location: InventorySkoLocation) -> Double {
        counts[location.code] ?? max(location.quantity, 0)
    }

    private func change(_ location: InventorySkoLocation) -> Double {
        counted(location) - location.quantity
    }

    private var changedLocations: [InventorySkoLocation] {
        countedLocations.filter { change($0) != 0 }
    }

    private func validReason(_ location: InventorySkoLocation) -> String? {
        guard let reason = reasons[location.code], reasonChoices(change(location)).contains(where: { $0.id == reason }) else { return nil }
        return reason
    }

    private var canSave: Bool {
        !auditedLocations.isEmpty && changedLocations.allSatisfy { validReason($0) != nil }
    }

    private func countedText(_ location: InventorySkoLocation) -> String {
        StockConfirmText.countedText(counted(location), was: location.quantity, wasText: location.quantityText, packedIn: sko.packedIn)
    }

    private func locationRow(_ location: InventorySkoLocation) -> some View {
        let change = change(location)
        let isCounted = isCounted(location)
        return VStack(alignment: .leading, spacing: 10) {
            HStack(spacing: 12) {
                VStack(alignment: .leading, spacing: 3) {
                    Text(location.code)
                        .font(.aiku(15, .bold))
                        .foregroundStyle(AikuColor.text)
                    Text(isCounted ? L10n.format("was %@ · counted %@", location.quantityText, countedText(location)) : L10n.format("was %@", location.quantityText))
                        .font(.aiku(13))
                        .foregroundStyle(AikuColor.text3)
                }
                .frame(maxWidth: .infinity, alignment: .leading)
                if !isCounted {
                    StatusChip("To count")
                } else if change == 0 {
                    StatusChip("no change", tone: .success)
                } else {
                    StatusChip(InventoryStockMovement.signed(change), tone: change < 0 ? .warn : .success)
                }
            }
            DecimalQuantityStepper(value: countBinding(location), valueText: StockConfirmText.quantityLabel(counted(location), packedIn: sko.packedIn), packedIn: sko.packedIn)
                .accessibilityLabel(L10n.format("Counted in %@", location.code))
            if !isCounted {
                AikuButton(L10n.format("Done: %@", countedText(location)), icon: .check, kind: .secondary) {
                    counts[location.code] = counted(location)
                }
                .accessibilityIdentifier("inventory.audit.done.\(location.code)")
            }
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 10)
    }

    private func reasonSection(_ location: InventorySkoLocation) -> some View {
        let change = change(location)
        return VStack(alignment: .leading, spacing: 8) {
            SheetSectionLabel(change < 0 ? L10n.format("Reason for %@ (decrease)", location.code) : L10n.format("Reason for %@ (increase)", location.code))
            let choices = reasonChoices(change)
            if !choices.isEmpty {
                ForEach(choices) { reason in
                    RadioCard(reason.title, isSelected: validReason(location) == reason.id) {
                        reasons[location.code] = reason.id
                        error = nil
                    }
                }
            } else if let reasonsError {
                InlineAlert(tone: .warn, title: "Couldn’t load the reasons", message: reasonsError) {
                    LinkButton("Try again", size: 13) {
                        Task { await onRetryReasons() }
                    }
                    .frame(minHeight: 44, alignment: .leading)
                }
            } else {
                ProgressView()
                    .frame(maxWidth: .infinity, minHeight: 44)
                    .accessibilityLabel(L10n.text("Loading"))
            }
        }
    }

    private func countBinding(_ location: InventorySkoLocation) -> Binding<Double> {
        Binding {
            counted(location)
        } set: { newValue in
            counts[location.code] = newValue
            error = nil
        }
    }

    private func askToSave() {
        guard !countedLocations.isEmpty else {
            showsNothingCounted = true
            return
        }
        if let missing = changedLocations.first(where: { validReason($0) == nil }) {
            error = InventoryStockError.missingReason(missing.code).message
            return
        }
        counts.merge(countedValues) { typed, _ in typed }
        isConfirming = true
    }

    private func save(isWarningConfirmed: Bool = false) {
        let audited = countedValues
        let chosen = reasons.filter { audited[$0.key] != nil }
        let typedNote = note
        let seen = Dictionary(countedLocations.compactMap { location in location.link.map { (location.code, $0) } }, uniquingKeysWith: { first, _ in first })
        isSaving = true
        Task {
            defer { isSaving = false }
            do {
                onDone(try await onSave(audited, chosen, typedNote, seen, isWarningConfirmed))
            } catch {
                countWarning = (error as? APIError)?.countWarning
                self.error = countWarning == nil ? InventoryLive.message(for: error) : nil
            }
        }
    }
}
