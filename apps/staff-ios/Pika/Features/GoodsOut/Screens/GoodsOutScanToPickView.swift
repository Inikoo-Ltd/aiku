import SwiftUI

struct GoodsOutScanToPickView: View {
    let reference: String
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    @State private var log: [GoodsOutScanLogEntry] = []
    @State private var focusLine: GoodsOutLine.ID?
    @State private var amount = 1
    @State private var scannedCounts: [String: Int] = [:]
    @State private var isCameraOn = false
    @AppStorage(ScanSettingsKey.inputMode) private var inputMode = ScanInputMode.automatic
    private let store = GoodsOutStore.shared

    var body: some View {
        if !store.isRemote {
            GoodsOutNoWarehouseScreen(title: "Scan to pick")
        } else if let note = store.note(reference) {
            AppScreen(title: "Scan to pick", kicker: L10n.format("Delivery note %@ · %lld / %lld picked", note.reference, note.pickedUnits, note.units)) {
                content(note)
            } footer: {
                panel(note)
            }
            .hardwareScanner(isEnabled: note.state == .picking) { code in
                if let current = store.note(reference) {
                    scan(code, in: current)
                }
            }
            .onAppear {
                if inputMode == .camera, DispatchBarcodeCamera.isSupported {
                    isCameraOn = true
                }
            }
        }
    }

    private func currentLine(_ note: GoodsOutDeliveryNote) -> GoodsOutLine? {
        if let focusLine, let line = note.line(focusLine), !line.isHandled {
            return line
        }
        return note.nextLineToPick
    }

    @ViewBuilder
    private func content(_ note: GoodsOutDeliveryNote) -> some View {
        if note.state != .picking {
            InlineAlert(tone: .warn, icon: .warning, title: L10n.format("%@ is %@", note.reference, note.state.title.lowercased()), message: "Scanning picks only while the delivery note is being picked.")
        } else if let line = currentLine(note) {
            GoodsOutScanPromptCard(
                title: "Listening · camera or Bluetooth scanner",
                location: line.pickLocation,
                detail: listeningDetail(line, in: note)
            )
            .accessibilityIdentifier("goodsOut.scanToPick.listening")
        }
        if note.state == .picking, DispatchBarcodeCamera.isSupported {
            camera
        }
        GoodsOutSectionTitle(title: "Scanned")
        if log.isEmpty {
            HelperText("Nothing scanned yet.")
        } else {
            Card {
                ForEach(Array(log.prefix(20).enumerated()), id: \.element.id) { index, entry in
                    if index > 0 {
                        RowDivider()
                    }
                    ListRow(entry.sko, subtitle: entry.detail, chips: [entry.chip]) {
                        ProductThumb(size: 48, label: L10n.format("Product photo of %@", entry.sko))
                    } trailing: {
                        EmptyView()
                    }
                }
            }
        }
        HelperText("A Bluetooth scanner types the code and Enter; the screen captures it without tapping a field, like the web. No on-screen keyboard is needed.")
    }

    @ViewBuilder
    private func panel(_ note: GoodsOutDeliveryNote) -> some View {
        if note.state == .picking, let line = currentLine(note) {
            let mostToPick = min(max(1, line.remaining), max(1, Int(line.pickLimit(at: line.defaultStockLocation).rounded(.up))))
            let pickAmount = min(max(1, amount), mostToPick)
            let sentAmount = min(Double(pickAmount), line.pickLimit(at: line.defaultStockLocation))
            let picksTheRest = Double(pickAmount) > line.remainingQuantity && sentAmount == line.remainingQuantity
            let sentText = FractionGlyphs.apply(StockFraction.label(sentAmount, packedIn: nil))
            HStack(spacing: 12) {
                ProductThumb(size: 56, label: L10n.format("Product photo of %@", line.sko), url: line.imageURL)
                VStack(alignment: .leading, spacing: 2) {
                    HStack(spacing: 8) {
                        Text(line.sko)
                            .font(.aiku(16, .bold))
                            .foregroundStyle(AikuColor.text)
                        if let count = scannedCounts[line.sko], count > 0 {
                            StatusChip(L10n.format("Picked %lld", count), tone: .success)
                        }
                    }
                    Text("\(line.pickLocation) · \(line.name)")
                        .font(.aiku(13))
                        .foregroundStyle(AikuColor.text3)
                        .lineLimit(2)
                    Text(line.leftText)
                        .font(.aiku(14, .bold))
                        .foregroundStyle(AikuColor.warn)
                }
                .frame(maxWidth: .infinity, alignment: .leading)
            }
            AikuButton(line.pickAllTitle, icon: .checkDouble, kind: .secondary, isLoading: store.isWorking(on: note.reference)) {
                amount = 1
                guard let lineID = line.apiID else { return }
                GoodsOutRun.action(.pickAll(line: lineID, locationOrgStockID: line.defaultStockLocation?.locationOrgStockID), on: note.reference, fallback: line.pickedAllToast, toasts: toasts)
            }
            .accessibilityIdentifier("goodsOut.scan.pickAll")
            HStack(spacing: 6) {
                stepButton("−", label: "Less", isEnabled: pickAmount > 1) { amount = pickAmount - 1 }
                Text("\(pickAmount)")
                    .font(.aiku(22, .bold))
                    .foregroundStyle(AikuColor.text)
                    .monospacedDigit()
                    .frame(maxWidth: .infinity)
                    .accessibilityLabel("Amount \(pickAmount)")
                stepButton("+", label: "More", isEnabled: pickAmount < mostToPick) { amount = pickAmount + 1 }
                AikuButton(L10n.format("Pick %@", picksTheRest ? line.remainingText : sentText), kind: .primary, size: .regular) {
                    amount = 1
                    guard line.apiID != nil else { return }
                    guard let action = line.defaultStockLocation.flatMap({ line.pickAction(adding: sentAmount, from: $0) }) else {
                        toasts.show(L10n.format("No location of %@ holds stock", line.sko), tone: .warn)
                        return
                    }
                    GoodsOutRun.action(action, on: note.reference, fallback: picksTheRest ? line.pickedAllToast : L10n.format("%@ picked ×%lld", line.sko, pickAmount), toasts: toasts)
                }
                .frame(maxWidth: .infinity)
                .layoutPriority(1)
            }
            Text("Keep scanning to count one by one · the panel updates in place")
                .font(.aiku(11))
                .foregroundStyle(AikuColor.text4)
                .multilineTextAlignment(.center)
                .frame(maxWidth: .infinity)
        } else {
            GoodsOutFooterStatus(
                title: note.state == .picking ? "Every line handled" : "Nothing to pick",
                detail: "Go back to the delivery note to carry on."
            )
            AikuButton("Back to delivery note", kind: .tertiary) {
                router.back()
            }
        }
    }

    private func listeningDetail(_ line: GoodsOutLine, in note: GoodsOutDeliveryNote) -> String {
        var parts = [line.sko, line.leftText]
        let queued = store.queuedScanCount(on: note.reference)
        if queued > 0 {
            parts.append(L10n.format("%lld queued", queued))
        }
        return parts.joined(separator: " · ")
    }

    @ViewBuilder
    private var camera: some View {
        AikuButton(isCameraOn ? "Hide the camera" : "Use the camera", icon: .scan, kind: isCameraOn ? .tertiary : .scan) {
            isCameraOn.toggle()
        }
        .accessibilityIdentifier("goodsOut.scanToPick.camera")
        if isCameraOn {
            DispatchInlineCamera { code in
                if let current = store.note(reference) {
                    scan(code, in: current)
                }
            }
        }
    }

    private func stepButton(_ symbol: String, label: LocalizedStringKey, isEnabled: Bool, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Text(symbol)
                .font(.aiku(22))
                .foregroundStyle(isEnabled ? AikuColor.text : AikuColor.faint)
                .frame(width: 52, height: 48)
                .background(AikuColor.surface, in: RoundedRectangle(cornerRadius: 10))
                .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(AikuColor.borderStrong))
                .contentShape(RoundedRectangle(cornerRadius: 10))
        }
        .buttonStyle(.plain)
        .disabled(!isEnabled)
        .accessibilityLabel(label)
    }

    private func scan(_ code: String, in note: GoodsOutDeliveryNote) {
        let queued = store.queueScanToPick(note.reference, code: code)
        Task {
            let result = await queued.value
            record(result.outcome, code: code, in: note, message: result.message)
            if let warning = result.warning {
                toasts.show(warning, tone: .warn)
            }
            if case .picked(let sko, _) = result.outcome, let updated = store.note(note.reference) {
                focusLine = updated.lines.first { $0.sko == sko }?.id
            }
        }
    }

    private func record(_ outcome: GoodsOutScanOutcome, code: String, in note: GoodsOutDeliveryNote, message: String?) {
        if let message {
            switch outcome {
            case .picked:
                toasts.show(message, sticky: false)
            case .lineComplete, .notPicking:
                toasts.show(message, tone: .warn)
            case .nothingChanged:
                toasts.show(message, tone: .info, sticky: false)
            case .notOnNote, .failed:
                toasts.show(message, tone: .danger, sticky: false)
            }
            log.insert(GoodsOutScanLogEntry(code: code, time: store.now(), outcome: outcome, message: message), at: 0)
            if case .picked(let sko, _) = outcome {
                scannedCounts[sko, default: 0] += 1
            }
            return
        }
        log.insert(GoodsOutScanLogEntry(code: code, time: store.now(), outcome: outcome), at: 0)
        switch outcome {
        case .picked(let sko, _):
            scannedCounts[sko, default: 0] += 1
            focusLine = sko
        case .lineComplete(let sko):
            toasts.show(L10n.format("%@ is already picked", sko), tone: .warn)
        case .notOnNote(let code):
            toasts.show(L10n.format("%@ is not on this delivery note", code), tone: .danger, sticky: false)
        case .notPicking:
            toasts.show(L10n.format("%@ is not being picked", note.reference), tone: .warn)
        case .nothingChanged:
            toasts.show("Nothing changed", tone: .info, sticky: false)
        case .failed:
            toasts.show("Could not pick", tone: .danger, sticky: false)
        }
    }
}
