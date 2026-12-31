import SwiftUI

struct InventoryMoveSheet: View {
    let sko: InventorySko
    var showsReasons = true
    let onCancel: () -> Void
    let onSave: (String, [InventoryMoveTarget], InventoryMoveReason) async throws -> String
    let onDone: (String) -> Void
    @State private var source: String
    @State private var chosen: [InventoryMoveTarget]
    @State private var pending: [InventoryMoveTarget] = []
    @State private var reason: InventoryMoveReason = .warehouseTransfer
    @State private var error: String?
    @State private var isSaving = false
    @State private var isConfirming = false

    init(
        sko: InventorySko,
        showsReasons: Bool = true,
        onCancel: @escaping () -> Void,
        onSave: @escaping (String, [InventoryMoveTarget], InventoryMoveReason) async throws -> String,
        onDone: @escaping (String) -> Void
    ) {
        self.sko = sko
        self.showsReasons = showsReasons
        self.onCancel = onCancel
        self.onSave = onSave
        self.onDone = onDone
        let from = sko.locations.first { $0.quantity > 0 }
        _source = State(initialValue: from?.code ?? "")
        _chosen = State(initialValue: from.map { Self.onlyTarget(of: $0, in: sko) } ?? [])
    }

    var body: some View {
        SheetScaffold(title: L10n.format("Move stock · %@", sko.reference), subtitle: "Between its locations") {
            SheetSectionLabel("From")
            if sources.isEmpty {
                HelperText("No location of this SKO has stock to move.")
            }
            ForEach(sources) { location in
                RadioCard(L10n.format("From %@", location.code), subtitle: L10n.format("%@ in location", location.quantityText), isSelected: location.code == source) {
                    selectSource(location)
                }
            }
            SheetSectionLabel(destinations.count > 1 ? "To (one or more)" : "To")
            ForEach(destinations) { location in
                destinationRow(location)
            }
            if showsReasons {
                SheetSectionLabel("Reason")
                ForEach(InventoryMoveReason.allCases, id: \.self) { option in
                    RadioCard(option.title, isSelected: option == reason) {
                        reason = option
                    }
                }
            }
            if let error {
                FieldError(error)
            }
        } footer: {
            AikuButton(isSaving ? "Moving…" : moveTitle(moves), icon: .next) {
                pending = moves
                isConfirming = true
            }
            .disabled(!canSave || isSaving)
            .accessibilityIdentifier("inventory.move.save")
            AikuButton("Cancel", kind: .tertiary, action: onCancel)
        }
        .aikuConfirm(
            "Move this stock?",
            isPresented: $isConfirming,
            message: StockConfirmText.moveSummary(pending, from: source, packedIn: sko.packedIn),
            confirmTitle: moveTitle(pending)
        ) {
            save()
        }
    }

    @ViewBuilder
    private func destinationRow(_ location: InventorySkoLocation) -> some View {
        let target = quantities.first { $0.code == location.code }
        let left = InventoryMoveSplit.left(quantities, except: location.code, inSource: available)
        RadioCard(L10n.format("To %@", location.code), subtitle: L10n.format("%@ in location", location.quantityText), isSelected: target != nil) {
            toggle(location, left: left)
        }
        if let target {
            InventoryQuantityField(title: "Quantity", value: quantityBinding(target), range: 0...left, packedIn: sko.packedIn)
            HelperText(L10n.format("up to %@", StockConfirmText.quantityLabel(left, packedIn: sko.packedIn)))
            if quantities.count == 1, left > 0, target.quantity != left {
                LinkButton(L10n.format("Move all %@", StockConfirmText.quantityLabel(left, packedIn: sko.packedIn))) {
                    setQuantity(left, for: location.code)
                }
                .frame(minHeight: 44)
            }
        }
    }

    private func quantityBinding(_ target: InventoryMoveTarget) -> Binding<Double> {
        Binding {
            target.quantity
        } set: { newValue in
            setQuantity(newValue, for: target.code)
        }
    }

    private func setQuantity(_ quantity: Double, for code: String) {
        chosen = quantities.map { $0.code == code ? InventoryMoveTarget(code: code, quantity: quantity) : $0 }
        error = nil
    }

    private func toggle(_ location: InventorySkoLocation, left: Double) {
        if quantities.contains(where: { $0.code == location.code }) {
            chosen = quantities.filter { $0.code != location.code }
        } else {
            chosen = quantities + [InventoryMoveTarget(code: location.code, quantity: min(1, left))]
        }
        error = nil
    }

    private static func onlyTarget(of source: InventorySkoLocation, in sko: InventorySko) -> [InventoryMoveTarget] {
        let others = sko.locations.filter { $0.code != source.code }
        guard others.count == 1, let only = others.first else { return [] }
        return [InventoryMoveTarget(code: only.code, quantity: min(1, max(0, source.quantity)))]
    }

    private func moveTitle(_ targets: [InventoryMoveTarget]) -> String {
        let total = targets.reduce(0) { $0 + $1.quantity }
        return L10n.format("Move %@", StockConfirmText.quantityLabel(DecimalQuantityStepper.clean(total), packedIn: sko.packedIn))
    }

    private var sources: [InventorySkoLocation] {
        sko.locations.filter { $0.quantity > 0 }
    }

    private var destinations: [InventorySkoLocation] {
        sko.locations.filter { $0.code != source }
    }

    private var quantities: [InventoryMoveTarget] {
        let known = Set(destinations.map(\.code))
        return InventoryMoveSplit.fitted(chosen.filter { known.contains($0.code) }, inSource: available)
    }

    private var moves: [InventoryMoveTarget] {
        InventoryMoveSplit.exact(quantities, inSource: available, packedIn: sko.packedIn)
    }

    private var available: Double {
        max(0, sko.location(source)?.quantity ?? 0)
    }

    private var canSave: Bool {
        !moves.isEmpty && moves.allSatisfy { $0.quantity > 0 }
    }

    private func selectSource(_ location: InventorySkoLocation) {
        source = location.code
        chosen = chosen.filter { $0.code != location.code }
        if chosen.isEmpty {
            chosen = Self.onlyTarget(of: location, in: sko)
        }
        error = nil
    }

    private func save() {
        let targets = pending
        isSaving = true
        Task {
            defer { isSaving = false }
            do {
                onDone(try await onSave(source, targets, reason))
            } catch {
                self.error = InventoryLive.message(for: error)
            }
        }
    }
}
