import SwiftUI

struct GoodsOutScanPanel: View {
    let code: String
    var subtitle: String?
    var imageURL: String?
    let countLabel: String
    let remainingLabel: String
    let allLabel: String
    let amountLabel: @MainActor (Int) -> String
    let maximum: Int
    var isWorking = false
    let onAll: () -> Void
    let onAmount: (Int) -> Void
    let onClose: () -> Void
    @State private var amount = 1

    private var shownAmount: Int { min(max(1, amount), max(1, maximum)) }

    var body: some View {
        VStack(alignment: .leading, spacing: 10) {
            HStack(spacing: 12) {
                ProductThumb(size: 56, label: L10n.format("Product photo of %@", code), url: imageURL)
                VStack(alignment: .leading, spacing: 2) {
                    HStack(spacing: 8) {
                        Text(code)
                            .font(.aiku(16, .bold))
                            .foregroundStyle(AikuColor.text)
                            .lineLimit(1)
                        StatusChip(countLabel, tone: .success)
                    }
                    if let subtitle, !subtitle.isEmpty {
                        Text(subtitle)
                            .font(.aiku(13))
                            .foregroundStyle(AikuColor.text3)
                            .lineLimit(1)
                    }
                    Text(remainingLabel)
                        .font(.aiku(14, .bold))
                        .foregroundStyle(AikuColor.warn)
                }
                .frame(maxWidth: .infinity, alignment: .leading)
                IconButton(.close, label: L10n.text("Close the scan panel"), tint: AikuColor.text3, action: onClose)
            }
            AikuButton(allLabel, icon: .checkDouble, kind: .secondary, isLoading: isWorking, action: onAll)
                .accessibilityIdentifier("goodsOut.scanPanel.all")
            HStack(spacing: 6) {
                stepButton("−", label: "Decrease", isEnabled: shownAmount > 1) { amount = shownAmount - 1 }
                Text("\(shownAmount)")
                    .font(.aiku(22, .bold))
                    .foregroundStyle(AikuColor.text)
                    .monospacedDigit()
                    .frame(maxWidth: .infinity)
                    .accessibilityLabel(L10n.format("Amount %lld", shownAmount))
                stepButton("+", label: "Increase", isEnabled: shownAmount < maximum) { amount = shownAmount + 1 }
                AikuButton(amountLabel(shownAmount), kind: .primary, size: .regular) {
                    let chosen = shownAmount
                    amount = 1
                    onAmount(chosen)
                }
                .frame(maxWidth: .infinity)
                .layoutPriority(1)
                .accessibilityIdentifier("goodsOut.scanPanel.amount")
            }
            Text("Keep scanning to count one by one · the panel updates in place")
                .font(.aiku(11))
                .foregroundStyle(AikuColor.text4)
                .multilineTextAlignment(.center)
                .frame(maxWidth: .infinity)
        }
        .onChange(of: code) { _, _ in amount = 1 }
    }

    private func stepButton(_ symbol: String, label: String, isEnabled: Bool, action: @escaping () -> Void) -> some View {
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
        .accessibilityLabel(L10n.text(label))
    }
}

struct GoodsOutNoteScanPanel: View {
    let note: GoodsOutDeliveryNote
    let target: GoodsOutScanTarget
    @Environment(ToastCenter.self) private var toasts
    private let store = GoodsOutStore.shared

    var body: some View {
        if let line = note.line(apiID: target.lineID) {
            if target.isPacking {
                packPanel(line)
            } else {
                pickPanel(line)
            }
        }
    }

    private var isWorking: Bool { store.queuedScanCount(on: note.reference) > 0 }

    private func pickPanel(_ line: GoodsOutLine) -> some View {
        let location = line.stockLocations.first { $0.locationOrgStockID != nil && $0.locationOrgStockID == target.locationOrgStockID } ?? line.defaultStockLocation
        return GoodsOutScanPanel(
            code: line.sko,
            subtitle: [target.locationCode ?? line.defaultStockLocation?.code, line.name].compactMap { $0 }.filter { !$0.isEmpty }.joined(separator: " · "),
            imageURL: line.imageURL,
            countLabel: L10n.format("Picked %@", line.pickedLabel ?? GoodsOutLine.decimal(line.pickedQuantity ?? Double(line.picked))),
            remainingLabel: line.leftText,
            allLabel: L10n.format("Pick all %@", line.remainingText),
            amountLabel: { L10n.format("Pick %lld", $0) },
            maximum: line.wholePickLimit(at: location),
            isWorking: isWorking,
            onAll: { pick(nil) },
            onAmount: { pick($0) },
            onClose: { store.closeScanPanel(on: note.reference) }
        )
    }

    private func packPanel(_ line: GoodsOutLine) -> some View {
        let packing = line.packing ?? GoodsOutLinePacking()
        return GoodsOutScanPanel(
            code: line.sko,
            subtitle: line.name,
            imageURL: line.imageURL,
            countLabel: L10n.format("Packed %@", packing.packedText),
            remainingLabel: L10n.format("%@ left to pack on this item", packing.toPackText),
            allLabel: L10n.format("Pack all %@", packing.toPackText),
            amountLabel: { L10n.format("Pack %lld", $0) },
            maximum: max(1, Int(packing.quantityToPack.rounded(.down))),
            isWorking: isWorking,
            onAll: { pack(nil) },
            onAmount: { pack($0) },
            onClose: { store.closeScanPanel(on: note.reference) }
        )
    }

    private func pick(_ amount: Int?) {
        let reference = note.reference
        guard let queued = store.pickScanned(reference, amount: amount) else { return }
        Task {
            GoodsOutScanFeedback.show(await queued.value, reference: reference, toasts: toasts)
        }
    }

    private func pack(_ amount: Int?) {
        guard let queued = store.packScanned(note.reference, amount: amount) else { return }
        Task {
            GoodsOutPackScanFeedback.show(await queued.value, toasts: toasts)
        }
    }
}

@MainActor
enum GoodsOutPackScanFeedback {
    static func show(_ result: GoodsOutPackScanResult, toasts: ToastCenter) {
        switch result {
        case .packed(let sko, let message, let lineDone):
            toasts.show(message ?? (lineDone ? L10n.format("%@ · line packed", sko) : "\(sko) +1"), sticky: false)
        case .nothingChanged(let message):
            toasts.show(message, tone: .info, sticky: false)
        case .refused(let message):
            toasts.show(message, tone: .danger, sticky: false)
        }
    }
}
