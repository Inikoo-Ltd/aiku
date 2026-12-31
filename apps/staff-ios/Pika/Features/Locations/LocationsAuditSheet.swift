import SwiftUI

struct LocationsAuditReasons {
    var choices: (Double) -> [InventoryReasonChoice]
    var error: String?
    var load: () async -> Void
}

struct LocationsAuditSheet: View {
    let location: LocationsLocation
    var onlySko: String?
    var onFindSko: ((String) async -> LocationsFoundSko)?
    let reasons: LocationsAuditReasons
    let reloadsAfterRefusal: Int
    let onSave: ([LocationsAuditCount], Bool) async throws -> Void
    let onCancel: () -> Void
    @State private var onlySlots: [LocationsSlot]

    init(
        location: LocationsLocation,
        onlySko: String? = nil,
        onFindSko: ((String) async -> LocationsFoundSko)? = nil,
        reasons: LocationsAuditReasons,
        reloadsAfterRefusal: Int = 0,
        onSave: @escaping ([LocationsAuditCount], Bool) async throws -> Void,
        onCancel: @escaping () -> Void
    ) {
        self.location = location
        self.onlySko = onlySko
        self.onFindSko = onFindSko
        self.reasons = reasons
        self.reloadsAfterRefusal = reloadsAfterRefusal
        self.onSave = onSave
        self.onCancel = onCancel
        _onlySlots = State(initialValue: location.slots.filter { $0.skoReference == onlySko })
    }

    var body: some View {
        if let onlySko {
            LocationsAuditReviewSheet(
                slots: onlySlots,
                counted: Dictionary(onlySlots.map { ($0.skoReference, max($0.quantity, 0)) }, uniquingKeysWith: { first, _ in first }),
                title: L10n.format("Audit %@ in %@", onlySko, location.code),
                subtitle: "Count this SKO in the location",
                cancelTitle: "Cancel",
                reasonOptions: reasons,
                onSave: onSave,
                onCancel: onCancel
            )
            .onChange(of: reloadsAfterRefusal) {
                onlySlots = location.slots.filter { $0.skoReference == onlySko }
            }
        } else {
            LocationsBlindAuditSheet(location: location, onFindSko: onFindSko, reasons: reasons, reloadsAfterRefusal: reloadsAfterRefusal, onSave: onSave, onCancel: onCancel)
        }
    }
}

private struct LocationsBlindAuditSheet: View {
    let location: LocationsLocation
    let onFindSko: ((String) async -> LocationsFoundSko)?
    let reasons: LocationsAuditReasons
    let reloadsAfterRefusal: Int
    let onSave: ([LocationsAuditCount], Bool) async throws -> Void
    let onCancel: () -> Void
    @State private var counted: [String: Double] = [:]
    @State private var seen: [String: LocationsSlot] = [:]
    @State private var editing: String?
    @State private var isSummary = false
    @State private var isScanning = false
    @State private var showsNothingCounted = false
    @State private var findingSko: String?
    @State private var scanProblem: String?
    @State private var lastRefusedCode: String?
    @State private var typedCode = ""

    private var slots: [LocationsSlot] { location.slots.map { seen[$0.skoReference] ?? $0 } }

    private var leftToCount: Int {
        slots.filter { counted[$0.skoReference] == nil }.count
    }

    var body: some View {
        Group {
            if isSummary {
                summary
            } else {
                counting
            }
        }
        .onChange(of: reloadsAfterRefusal) {
            seen = Dictionary(
                location.slots.filter { counted[$0.skoReference] != nil }.map { ($0.skoReference, $0) },
                uniquingKeysWith: { first, _ in first }
            )
        }
    }

    private var summary: some View {
        LocationsAuditReviewSheet(
            slots: slots.filter { counted[$0.skoReference] != nil },
            counted: counted,
            title: L10n.format("%@: counted vs Aiku", location.code),
            subtitle: "Check each difference, give its reason, then save.",
            cancelTitle: "Back",
            reasonOptions: reasons,
            onSave: onSave,
            onCancel: { isSummary = false }
        )
    }

    private func count(_ slot: LocationsSlot, as quantity: Double) {
        if seen[slot.skoReference] == nil {
            seen[slot.skoReference] = slot
        }
        counted[slot.skoReference] = quantity
    }

    private var counting: some View {
        SheetScaffold(
            title: L10n.format("Audit %@", location.code),
            subtitle: "Count what is on the shelf. Aiku’s quantities show when you complete."
        ) {
            if !slots.isEmpty {
                Card {
                    ForEach(Array(slots.enumerated()), id: \.element.id) { index, slot in
                        if index > 0 {
                            RowDivider()
                        }
                        countRow(slot)
                    }
                }
            }
            if onFindSko != nil {
                AikuButton("SKO found here (scan)", icon: .plus, kind: .secondary) {
                    isScanning.toggle()
                }
                .accessibilityIdentifier("locations.audit.foundSko")
                if isScanning {
                    scanner
                }
                if let findingSko {
                    Text(L10n.format("Looking up %@…", findingSko))
                        .font(.aiku(13))
                        .foregroundStyle(AikuColor.text3)
                }
                if let scanProblem {
                    FieldError(scanProblem)
                }
            }
        } footer: {
            if showsNothingCounted, counted.isEmpty {
                InlineAlert(tone: .warn, title: "Count at least one SKO first.")
            }
            AikuButton(completeTitle, look: AikuButtonLook(.primary, icon: .check)) {
                complete()
            }
            .accessibilityIdentifier("locations.audit.complete")
            AikuButton("Cancel", kind: .tertiary, action: onCancel)
        }
        .hardwareScanner(isEnabled: onFindSko != nil && findingSko == nil) { code in
            find(code)
        }
    }

    private var completeTitle: String {
        leftToCount > 0 ? L10n.format("Complete audit · %lld left", leftToCount) : L10n.text("Complete audit")
    }

    @ViewBuilder
    private var scanner: some View {
        InlineScanCamera(hint: "Point at the item barcode") { code in
            find(code)
        }
        SearchField(text: $typedCode, placeholder: "Barcode or SKO code", onSubmit: {
            lastRefusedCode = nil
            find(typedCode)
        })
        .accessibilityIdentifier("locations.audit.typeCode")
    }

    private func countRow(_ slot: LocationsSlot) -> some View {
        let value = counted[slot.skoReference]
        let isEditing = editing == slot.skoReference
        return VStack(alignment: .leading, spacing: 10) {
            Button {
                editing = isEditing ? nil : slot.skoReference
            } label: {
                HStack(spacing: 12) {
                    LocationsSlotThumb(reference: slot.skoReference, imageURL: slot.imageURL)
                    VStack(alignment: .leading, spacing: 3) {
                        Text(slot.skoReference)
                            .font(.aiku(15, .bold))
                            .foregroundStyle(AikuColor.text)
                        if !slot.name.isEmpty {
                            Text(slot.name)
                                .font(.aiku(13))
                                .foregroundStyle(AikuColor.text3)
                                .lineLimit(2)
                                .multilineTextAlignment(.leading)
                        }
                    }
                    .frame(maxWidth: .infinity, alignment: .leading)
                    if let value {
                        StatusChip(L10n.format("Counted %@", quantityText(value, slot: slot)), tone: .success)
                    } else {
                        StatusChip("To count")
                    }
                }
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityIdentifier("locations.audit.row.\(slot.skoReference)")
            if isEditing {
                DecimalQuantityStepper(value: countBinding(slot), valueText: quantityText(value ?? 0, slot: slot), packedIn: slot.packedIn)
                    .accessibilityLabel(L10n.format("Counted in %@", slot.skoReference))
                AikuButton(L10n.format("Done: %@", quantityText(value ?? 0, slot: slot)), icon: .check, kind: .secondary) {
                    count(slot, as: value ?? 0)
                    editing = nil
                }
                .accessibilityIdentifier("locations.audit.done")
            }
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 10)
        .frame(minHeight: 60)
    }

    private func quantityText(_ value: Double, slot: LocationsSlot) -> String {
        StockConfirmText.quantityLabel(value, packedIn: slot.packedIn)
    }

    private func countBinding(_ slot: LocationsSlot) -> Binding<Double> {
        Binding {
            counted[slot.skoReference] ?? 0
        } set: { newValue in
            count(slot, as: newValue)
            showsNothingCounted = false
        }
    }

    private func complete() {
        guard !counted.isEmpty else {
            showsNothingCounted = true
            return
        }
        editing = nil
        isSummary = true
    }

    private func find(_ code: String) {
        let scanned = code.trimmingCharacters(in: .whitespacesAndNewlines)
        guard let onFindSko, findingSko == nil, !scanned.isEmpty, scanned != lastRefusedCode else { return }
        findingSko = scanned
        scanProblem = nil
        Task {
            let found = await onFindSko(scanned)
            findingSko = nil
            switch found {
            case .here(let reference):
                isScanning = false
                typedCode = ""
                lastRefusedCode = nil
                editing = reference
            case .notSko(let code):
                ScanFeedback.shared.rejected()
                lastRefusedCode = code
                scanProblem = L10n.format("%@ is not an SKO", code)
            case .refused(let message):
                ScanFeedback.shared.rejected()
                lastRefusedCode = scanned
                scanProblem = message
            }
        }
    }
}

private struct LocationsAuditReviewSheet: View {
    let slots: [LocationsSlot]
    let title: String
    let subtitle: String
    let cancelTitle: String
    let reasonOptions: LocationsAuditReasons
    let onSave: ([LocationsAuditCount], Bool) async throws -> Void
    let onCancel: () -> Void
    @State private var counted: [String: Double]
    @State private var reasons: [String: String] = [:]
    @State private var note = ""
    @State private var isConfirming = false
    @State private var countWarning: String?
    @State private var isSaving = false
    @State private var error: String?

    init(
        slots: [LocationsSlot],
        counted: [String: Double],
        title: String,
        subtitle: String,
        cancelTitle: String,
        reasonOptions: LocationsAuditReasons,
        onSave: @escaping ([LocationsAuditCount], Bool) async throws -> Void,
        onCancel: @escaping () -> Void
    ) {
        self.slots = slots
        self.title = title
        self.subtitle = subtitle
        self.cancelTitle = cancelTitle
        self.reasonOptions = reasonOptions
        self.onSave = onSave
        self.onCancel = onCancel
        _counted = State(initialValue: counted)
    }

    private func change(for slot: LocationsSlot) -> Double {
        countedValue(slot) - slot.quantity
    }

    private var missingReasons: Int {
        slots.filter { slot in
            let difference = change(for: slot)
            guard difference != 0 else { return false }
            guard let reason = reasons[slot.skoReference] else { return true }
            return !reasonOptions.choices(difference).contains { $0.id == reason }
        }.count
    }

    private var hasDifferences: Bool {
        slots.contains { change(for: $0) != 0 }
    }

    var body: some View {
        SheetScaffold(title: title, subtitle: subtitle) {
            Card {
                ForEach(Array(slots.enumerated()), id: \.element.id) { index, slot in
                    if index > 0 {
                        RowDivider()
                    }
                    row(slot)
                }
            }
            if let reasonsError = reasonOptions.error, hasDifferences {
                FieldError(reasonsError)
                LinkButton("Try again") {
                    Task { await reasonOptions.load() }
                }
                .frame(maxWidth: .infinity, alignment: .leading)
            }
            HelperText("Each difference needs a reason: decreases such as Count shortage or Damaged stock, increases such as Count gain (stock found). A note is optional.")
            AikuTextField("Note (optional)", text: $note, placeholder: "Broken in box")
            if let error {
                FieldError(error)
            }
        } footer: {
            AikuButton(saveTitle, look: AikuButtonLook(.primary, icon: .check)) {
                isConfirming = true
            }
            .disabled(slots.isEmpty || missingReasons > 0 || isSaving)
            .accessibilityIdentifier("locations.audit.save")
            AikuButton(cancelTitle, kind: .tertiary, action: onCancel)
                .disabled(isSaving)
                .accessibilityIdentifier("locations.audit.cancel")
        }
        .onChange(of: counted) {
            error = nil
        }
        .onChange(of: reasons) {
            error = nil
        }
        .aikuConfirm("Save this count?", isPresented: $isConfirming, message: auditSummary, confirmTitle: "Save audit") {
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
        .task {
            await reasonOptions.load()
        }
    }

    private var isAskingAboutWarning: Binding<Bool> {
        Binding { countWarning != nil } set: { if !$0 { countWarning = nil } }
    }

    private var saveTitle: String {
        if isSaving { return "Saving…" }
        return missingReasons > 0 ? "Choose a reason for each difference" : "Save audit"
    }

    private var auditSummary: String {
        slots.map { slot in
            StockConfirmText.auditLine(slot.skoReference, wasText: slot.quantityText, counted: countedValue(slot), was: slot.quantity, packedIn: slot.packedIn)
        }
        .joined(separator: "\n")
    }

    private func countedValue(_ slot: LocationsSlot) -> Double {
        counted[slot.skoReference] ?? slot.quantity
    }

    private func countedText(_ slot: LocationsSlot) -> String {
        StockConfirmText.countedText(countedValue(slot), was: slot.quantity, wasText: slot.quantityText, packedIn: slot.packedIn)
    }

    private func save(isWarningConfirmed: Bool = false) {
        let counts = slots.map {
            LocationsAuditCount(
                skoReference: $0.skoReference,
                counted: countedValue($0),
                reason: reasons[$0.skoReference],
                note: note.trimmingCharacters(in: .whitespacesAndNewlines),
                seen: $0.quantity
            )
        }
        isSaving = true
        error = nil
        Task {
            defer { isSaving = false }
            do {
                try await onSave(counts, isWarningConfirmed)
            } catch {
                countWarning = (error as? APIError)?.countWarning
                self.error = countWarning == nil ? InventoryLive.message(for: error) : nil
            }
        }
    }

    private func row(_ slot: LocationsSlot) -> some View {
        let difference = change(for: slot)
        let options = difference == 0 ? [] : reasonOptions.choices(difference)
        return VStack(alignment: .leading, spacing: 8) {
            HStack(spacing: 12) {
                LocationsSlotThumb(reference: slot.skoReference, imageURL: slot.imageURL)
                VStack(alignment: .leading, spacing: 3) {
                    Text(slot.skoReference)
                        .font(.aiku(15, .bold))
                        .foregroundStyle(AikuColor.text)
                    Text(difference == 0 ? L10n.format("was %@", slot.quantityText) : L10n.format("was %@ · %@", slot.quantityText, difference.signedChange))
                        .font(.aiku(13))
                        .foregroundStyle(difference == 0 ? AikuColor.text3 : (difference < 0 ? AikuColor.danger : AikuColor.success))
                }
                .frame(maxWidth: .infinity, alignment: .leading)
                counter(slot)
            }
            PartQuantityStepper(value: countedValue(slot), packedIn: slot.packedIn) { counted[slot.skoReference] = $0 }
            if !options.isEmpty {
                FlowLayout(spacing: 8, lineSpacing: 8) {
                    ForEach(options) { reason in
                        FilterChip(reason.title, isSelected: reasons[slot.skoReference] == reason.id) {
                            reasons[slot.skoReference] = reason.id
                        }
                    }
                }
            }
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 10)
        .frame(minHeight: 60)
    }

    private func counter(_ slot: LocationsSlot) -> some View {
        let value = countedValue(slot)
        let valueText = countedText(slot)
        return HStack(spacing: 0) {
            stepButton("−", label: L10n.format("Decrease %@", slot.skoReference), isEnabled: value > 0) {
                counted[slot.skoReference] = DecimalQuantityStepper.clean(max(value - 1, 0))
            }
            Text(valueText)
                .font(.aiku(16, .bold))
                .foregroundStyle(AikuColor.text)
                .monospacedDigit()
                .lineLimit(1)
                .minimumScaleFactor(0.7)
                .frame(minWidth: 40)
                .accessibilityLabel(L10n.format("%@ counted %@", slot.skoReference, valueText))
            stepButton("+", label: L10n.format("Increase %@", slot.skoReference), isEnabled: true) {
                counted[slot.skoReference] = DecimalQuantityStepper.clean(value + 1)
            }
        }
        .frame(height: 44)
        .background(AikuColor.surface, in: RoundedRectangle(cornerRadius: 8))
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(AikuColor.borderStrong))
    }

    private func stepButton(_ symbol: String, label: String, isEnabled: Bool, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Text(symbol)
                .font(.aiku(20))
                .foregroundStyle(isEnabled ? AikuColor.text2 : AikuColor.faint)
                .frame(width: 40, height: 44)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .disabled(!isEnabled)
        .accessibilityLabel(label)
    }
}
