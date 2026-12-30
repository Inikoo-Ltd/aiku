import SwiftUI

struct LocationsMoveSheet: View {
    let source: LocationsLocation
    let warehouse: LocationsWarehouse
    let isRemote: Bool
    let onMove: (LocationsMovePlan) -> Void
    let onCancel: () -> Void
    let searchTargets: (String) async -> Void
    let resolveScan: (String) async -> LocationsScannedTarget
    private let offline = OfflineWork.shared
    @State private var isSome: Bool
    @State private var query = ""
    @State private var targetCode: String?
    @State private var removesAll = false
    @State private var removing: Set<String> = []
    @State private var picked: Set<String>
    @State private var quantities: [String: Double]
    @State private var isCameraOn = false
    @State private var lookingUp: String?
    @State private var notALocation: String?
    @State private var scanProblem: String?

    init(
        source: LocationsLocation,
        warehouse: LocationsWarehouse,
        startsWithSome: Bool,
        preselected: String? = nil,
        isRemote: Bool = false,
        searchTargets: @escaping (String) async -> Void = { _ in },
        resolveScan: @escaping (String) async -> LocationsScannedTarget = { .notALocation(code: $0) },
        onMove: @escaping (LocationsMovePlan) -> Void,
        onCancel: @escaping () -> Void
    ) {
        self.source = source
        self.warehouse = warehouse
        self.isRemote = isRemote
        self.searchTargets = searchTargets
        self.resolveScan = resolveScan
        self.onMove = onMove
        self.onCancel = onCancel
        _isSome = State(initialValue: startsWithSome)
        _picked = State(initialValue: preselected.map { [$0] } ?? [])
        _quantities = State(initialValue: Dictionary(source.slots.map { ($0.skoReference, max($0.quantity, 0)) }, uniquingKeysWith: { first, _ in first }))
        _targetCode = State(initialValue: isRemote ? nil : warehouse.moveTargets(from: source.code, query: "").first?.code)
    }

    private var movableSlots: [LocationsSlot] {
        source.slots.filter { $0.quantity > 0 }
    }

    private var targets: [LocationsLocation] {
        Array(warehouse.moveTargets(from: source.code, query: query).prefix(4))
    }

    private var plannedQuantities: [String: Double] {
        if isSome {
            return quantities.filter { picked.contains($0.key) && $0.value > 0 }
        }
        return warehouse.allQuantities(of: source.code).filter { $0.value > 0 }
    }

    private var plannedUnits: Double {
        plannedQuantities.values.reduce(0, +)
    }

    private var chosenTarget: String? {
        guard let targetCode else { return nil }
        if isOffline {
            return offlineTargets.first { $0.code.caseInsensitiveCompare(targetCode) == .orderedSame }?.code
        }
        return warehouse.moveTargets(from: source.code, query: targetCode).first { $0.code.caseInsensitiveCompare(targetCode) == .orderedSame }?.code
    }

    private var offersRemoval: Bool {
        LocationsStore.offersRemovalAfterMove(isRemote: isRemote, isOnline: offline.isOnline)
    }

    private var isOffline: Bool {
        isRemote && !offline.isOnline
    }

    private var offlineTargets: [LocationsPlace] {
        source.knownMoveTargets
    }

    private var plannedRemovals: Set<String> {
        guard offersRemoval else { return [] }
        if isSome {
            return removing.intersection(plannedQuantities.keys)
        }
        return removesAll ? Set(source.slots.map(\.skoReference)) : []
    }

    var body: some View {
        SheetScaffold(
            title: isSome ? L10n.format("Move SKOs from %@", source.code) : L10n.format("Move all SKOs from %@", source.code),
            subtitle: isSome ? "Choose the SKOs and quantities to move" : "Or choose some SKOs and quantities to move"
        ) {
            LinkButton(isSome ? "Move all SKOs instead" : "Choose some SKOs") {
                isSome.toggle()
            }
            .accessibilityIdentifier("locations.move.mode")
            if isOffline {
                offlineTargetChoice
            } else {
                onlineTargetChoice
            }
            if isSome {
                SheetSectionLabel("SKOs to move")
                ForEach(movableSlots) { slot in
                    someRow(slot)
                }
            } else if offersRemoval {
                CheckboxRow(L10n.format("Remove %@ from these SKOs after moving", source.code), isOn: $removesAll)
                    .accessibilityIdentifier("locations.move.removeFromSource")
            }
            RadioCard("Warehouse transfer", subtitle: "Reason", isSelected: true) {}
            if let warning = capacityWarning {
                InlineAlert(tone: .warn, title: warning)
            }
        } footer: {
            AikuButton(primaryTitle, icon: .next) {
                if let chosenTarget {
                    onMove(LocationsMovePlan(target: chosenTarget, quantities: plannedQuantities, removing: plannedRemovals, movesEverything: !isSome))
                }
            }
            .disabled(chosenTarget == nil || plannedUnits == 0)
            .accessibilityIdentifier("locations.move.confirm")
            AikuButton("Cancel", kind: .tertiary, action: onCancel)
        }
        .task(id: query) {
            guard isRemote, !isOffline else { return }
            try? await Task.sleep(for: .milliseconds(300))
            guard !Task.isCancelled else { return }
            await searchTargets(query)
        }
        .hardwareScanner(isEnabled: lookingUp == nil) { code in
            resolve(code)
        }
        .onChange(of: query) {
            notALocation = nil
            scanProblem = nil
        }
        .onChange(of: offersRemoval) { _, offers in
            if !offers {
                removesAll = false
                removing = []
            }
        }
    }

    @ViewBuilder
    private var onlineTargetChoice: some View {
        SearchField(text: $query, placeholder: "Target location code", onScan: { isCameraOn.toggle() }) {
            resolve(query)
        }
        .accessibilityIdentifier("locations.move.search")
        if isCameraOn {
            InlineScanCamera(hint: "Point at the location label") { code in
                resolve(code)
            }
        }
        if let lookingUp {
            Text(L10n.format("Looking up %@…", lookingUp))
                .font(.aiku(13))
                .foregroundStyle(AikuColor.text3)
        }
        if let notALocation {
            FieldError(L10n.format("%@ is not a location in this warehouse", notALocation))
        }
        if let scanProblem {
            FieldError(scanProblem)
        }
        if targets.isEmpty {
            HelperText(L10n.format("No operational stock location starts with “%@”.", query))
        }
        ForEach(targets) { target in
            RadioCard(target.code, subtitle: target.shortSubtitle, isSelected: chosenTarget == target.code) {
                targetCode = target.code
            }
            .accessibilityIdentifier("locations.move.target.\(target.code)")
        }
    }

    @ViewBuilder
    private var offlineTargetChoice: some View {
        if offlineTargets.isEmpty {
            InlineAlert(tone: .warn, title: "Choosing another location needs a connection.")
        } else {
            HelperText("Offline you can move to the picking locations Aiku knows for these SKOs.")
            ForEach(offlineTargets, id: \.id) { place in
                RadioCard(place.code, isSelected: chosenTarget == place.code) {
                    targetCode = place.code
                }
                .accessibilityIdentifier("locations.move.offlineTarget.\(place.code)")
            }
        }
    }

    private func resolve(_ code: String) {
        let scanned = code.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !scanned.isEmpty, lookingUp == nil else { return }
        if isOffline {
            if let known = offlineTargets.first(where: { $0.code.caseInsensitiveCompare(scanned) == .orderedSame }) {
                targetCode = known.code
            } else {
                ScanFeedback.shared.rejected()
            }
            return
        }
        isCameraOn = false
        lookingUp = scanned
        notALocation = nil
        scanProblem = nil
        Task {
            let found = await resolveScan(scanned)
            lookingUp = nil
            switch found {
            case .location(let code):
                query = code
                targetCode = code
            case .notALocation(let code):
                ScanFeedback.shared.rejected()
                notALocation = code
            case .failed(let message):
                scanProblem = message
            }
        }
    }

    private var primaryTitle: String {
        guard let targetCode = chosenTarget else { return "Choose a target location" }
        if isSome {
            if plannedUnits == plannedUnits.rounded() {
                return L10n.format("Move %lld units to %@", Int(plannedUnits), targetCode)
            }
            return L10n.format("Move %@", FractionGlyphs.apply(StockFraction.label(plannedUnits, packedIn: nil)))
        }
        return L10n.format("Move all to %@", targetCode)
    }

    private var capacityWarning: String? {
        guard let targetCode = chosenTarget, let target = warehouse.location(code: targetCode) else { return nil }
        let weight = warehouse.movedWeight(from: source.code, quantities: plannedQuantities)
        let volume = warehouse.movedVolume(from: source.code, quantities: plannedQuantities)
        if target.exceedsWeight(adding: weight), let max = target.maxWeightKg {
            return L10n.format("Over the %@ kg limit of %@ (%@ kg)", LocationsFormat.number(max), target.code, LocationsFormat.number(target.usedWeightKg + weight))
        }
        if target.exceedsVolume(adding: volume), let max = target.maxVolumeM3 {
            return L10n.format("Over the %@ m³ limit of %@ (%@ m³)", LocationsFormat.number(max), target.code, LocationsFormat.number(target.usedVolumeM3 + volume))
        }
        return nil
    }

    private func someRow(_ slot: LocationsSlot) -> some View {
        let isPicked = picked.contains(slot.skoReference)
        return VStack(alignment: .leading, spacing: 8) {
            CheckboxRow(
                slot.skoReference,
                subtitle: L10n.format("%@ · %@ in location", slot.name, slot.quantityText),
                isOn: Binding(
                    get: { isPicked },
                    set: { isOn in
                        if isOn {
                            picked.insert(slot.skoReference)
                        } else {
                            picked.remove(slot.skoReference)
                        }
                    }
                )
            )
            .accessibilityIdentifier("locations.move.sko.\(slot.skoReference)")
            if isPicked {
                let moving = min(max(quantities[slot.skoReference] ?? slot.quantity, 0), slot.quantity)
                DecimalQuantityStepper(
                    value: Binding(
                        get: { moving },
                        set: { quantities[slot.skoReference] = $0 }
                    ),
                    valueText: FractionGlyphs.apply(StockFraction.label(moving, packedIn: slot.packedIn)),
                    range: 0...max(slot.quantity, 0),
                    packedIn: slot.packedIn
                )
                if offersRemoval {
                    CheckboxRow(
                        L10n.format("Remove %@ from this SKO after moving", source.code),
                        isOn: Binding(
                            get: { removing.contains(slot.skoReference) },
                            set: { isOn in
                                if isOn {
                                    removing.insert(slot.skoReference)
                                } else {
                                    removing.remove(slot.skoReference)
                                }
                            }
                        )
                    )
                    .accessibilityIdentifier("locations.move.remove.\(slot.skoReference)")
                }
            }
        }
    }
}
