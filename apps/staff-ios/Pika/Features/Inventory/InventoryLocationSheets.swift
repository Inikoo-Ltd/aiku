import SwiftUI

struct InventoryAddLocationSheet: View {
    let sko: InventorySko
    let options: (String) async throws -> [InventoryLocationOption]
    var scanLocation: (String) async -> InventoryScannedLocation = { .notALocation(code: $0) }
    let onCancel: () -> Void
    let onSave: (InventoryLocationOption, InventoryLocationType) async throws -> String
    let onDone: (String) -> Void
    @State private var search = ""
    @State private var matches: [InventoryLocationOption] = []
    @State private var isSearching = false
    @State private var selection: InventoryLocationOption?
    @State private var type: InventoryLocationType = .storing
    @State private var error: String?
    @State private var isSaving = false
    @State private var isCameraOn = false
    @State private var lookingUp: String?
    @State private var notALocation: String?
    @FocusState private var isSearchFocused: Bool

    var body: some View {
        SheetScaffold(title: L10n.format("Add location · %@", sko.reference), subtitle: "Scan or search a location") {
            InventorySearchField(
                text: $search,
                placeholder: "Location code",
                isFocused: $isSearchFocused,
                onScan: { isCameraOn.toggle() },
                onSubmit: { pickTyped() }
            )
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
            if let selection, !matches.contains(selection) {
                RadioCard(selection.code, subtitle: selection.detail, isSelected: true) {}
            }
            if isSearching, matches.isEmpty {
                ProgressView()
                    .frame(maxWidth: .infinity, minHeight: 44)
                    .accessibilityLabel("Looking for locations")
            } else if matches.isEmpty, selection == nil {
                HelperText(search.trimmingCharacters(in: .whitespaces).isEmpty ? "Type a location code to find it." : L10n.format("No free location matches “%@”.", search))
            } else {
                ForEach(matches) { option in
                    RadioCard(option.code, subtitle: option.detail, isSelected: option.code == selection?.code) {
                        selection = option
                        error = nil
                    }
                }
            }
            SheetSectionLabel("Type")
            RadioCard(InventoryLocationType.storing.title, isSelected: type == .storing) {
                type = .storing
            }
            RadioCard(InventoryLocationType.picking.title, subtitle: pickingHint, isSelected: type == .picking) {
                type = .picking
            }
            if let error {
                FieldError(error)
            }
        } footer: {
            AikuButton(isSaving ? "Adding…" : selection.map { L10n.format("Add %@", $0.code) } ?? "Add location", look: AikuButtonLook(.primary, icon: .plus)) {
                save()
            }
            .disabled(selection == nil || isSaving)
            .accessibilityIdentifier("inventory.addLocation.save")
            AikuButton("Cancel", kind: .tertiary, action: onCancel)
        }
        .hardwareScanner(isEnabled: lookingUp == nil && !isSaving) { code in
            resolve(code)
        }
        .onChange(of: search) {
            notALocation = nil
        }
        .task(id: search) {
            if !matches.isEmpty || !search.isEmpty {
                try? await Task.sleep(for: .milliseconds(300))
                guard !Task.isCancelled else { return }
            }
            isSearching = true
            defer { isSearching = false }
            do {
                matches = Array(try await options(search).prefix(4))
            } catch where error.isCancellation {
                return
            } catch {
                matches = []
                self.error = InventoryLive.message(for: error)
            }
        }
    }

    private var pickingHint: String {
        let current = sko.locations.filter { $0.type == .picking }.map(\.code)
        guard !current.isEmpty, sko.live != nil else { return "Its other picking location becomes storing" }
        return L10n.format("%@, its picking location now, becomes storing", current.joined(separator: ", "))
    }

    private func pickTyped() {
        let typed = search.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !typed.isEmpty else { return }
        let exact = matches.first { $0.code.caseInsensitiveCompare(typed) == .orderedSame }
        if let option = exact ?? (matches.count == 1 ? matches.first : nil) {
            pick(option)
        } else {
            resolve(typed)
        }
    }

    private func pick(_ option: InventoryLocationOption) {
        search = option.code
        selection = option
        error = nil
        isSearchFocused = false
    }

    private func resolve(_ code: String) {
        let scanned = code.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !scanned.isEmpty, lookingUp == nil else { return }
        isCameraOn = false
        lookingUp = scanned
        notALocation = nil
        error = nil
        Task {
            let found = await scanLocation(scanned)
            lookingUp = nil
            switch found {
            case .found(let option):
                pick(option)
            case .notALocation(let code):
                ScanFeedback.shared.rejected()
                notALocation = code
            case .failed(let message):
                error = message
            }
        }
    }

    private func save() {
        guard let selection else { return }
        isSaving = true
        Task {
            defer { isSaving = false }
            do {
                onDone(try await onSave(selection, type))
            } catch {
                self.error = InventoryLive.message(for: error)
            }
        }
    }
}

struct InventoryLocationMenuSheet: View {
    let sko: InventorySko
    let location: InventorySkoLocation
    let onAudit: (() -> Void)?
    let onOpen: (() -> Void)?
    let onRemove: (() -> Void)?
    let onCancel: () -> Void
    @State private var isConfirmingRemove = false

    var body: some View {
        SheetScaffold(title: location.code, subtitle: L10n.format("%@ in location", location.quantityText)) {
            EmptyView()
        } footer: {
            if let onAudit {
                AikuButton("Audit", look: AikuButtonLook(.tertiary, icon: .audit), action: onAudit)
                    .accessibilityIdentifier("inventory.locationMenu.audit")
            }
            if let onOpen {
                AikuButton("Open location", look: AikuButtonLook(.tertiary, icon: .locations), action: onOpen)
                    .accessibilityIdentifier("inventory.locationMenu.open")
            }
            if onRemove != nil {
                AikuButton("Remove location", look: AikuButtonLook(.danger, icon: .trash)) {
                    isConfirmingRemove = true
                }
                .accessibilityIdentifier("inventory.locationMenu.remove")
            }
            AikuButton("Cancel", kind: .tertiary, action: onCancel)
        }
        .aikuConfirm(
            StockConfirmText.removeTitle(location),
            isPresented: $isConfirmingRemove,
            message: StockConfirmText.removeMessage(location, skoReference: sko.reference),
            confirmTitle: "Remove",
            isDestructive: true
        ) {
            onRemove?()
        }
    }
}
