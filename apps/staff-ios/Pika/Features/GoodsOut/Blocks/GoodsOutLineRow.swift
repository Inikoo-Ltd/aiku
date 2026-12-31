import SwiftUI

struct GoodsOutLineRow: View {
    let line: GoodsOutLine
    var detail: String?
    var showsLocationStock = false
    var showsChip = true
    var action: (() -> Void)?
    var showsBoxes = false

    var body: some View {
        if let action {
            Button(action: action) { content }
                .buttonStyle(.plain)
                .accessibilityHint("Opens the line actions")
        } else {
            content
        }
    }

    private var shownChip: Chip? {
        line.apiID == nil ? line.status.chip : line.remoteChip
    }

    private var quantityColor: Color {
        switch line.status {
        case .toPick: AikuColor.text
        case .partlyPicked: AikuColor.ink
        case .picked: AikuColor.success
        case .notPicked: AikuColor.danger
        case .waiting: AikuColor.warn
        }
    }

    private var content: some View {
        HStack(spacing: 12) {
            ProductThumb(size: 48, label: L10n.format("Product photo of %@", line.sko), url: line.imageURL)
            VStack(alignment: .leading, spacing: 3) {
                FlowLayout(spacing: 8, lineSpacing: 4) {
                    Text(line.sko)
                        .font(.aiku(15, .bold))
                        .foregroundStyle(AikuColor.text)
                    if showsChip, let chip = shownChip {
                        StatusChip(chip)
                    }
                }
                Text(detail ?? line.detailText(showsLocationStock: showsLocationStock))
                    .font(.aiku(13))
                    .foregroundStyle(AikuColor.text3)
                    .multilineTextAlignment(.leading)
                    .fixedSize(horizontal: false, vertical: true)
                ForEach(Array(line.pickingTexts(showsBoxes: showsBoxes).enumerated()), id: \.offset) { _, text in
                    Text(text)
                        .font(.aiku(12))
                        .foregroundStyle(AikuColor.text3)
                        .fixedSize(horizontal: false, vertical: true)
                }
                ForEach(Array(line.noticeTexts.enumerated()), id: \.offset) { _, text in
                    Text(text)
                        .font(.aiku(12))
                        .foregroundStyle(AikuColor.warnInk)
                        .fixedSize(horizontal: false, vertical: true)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            (Text(verbatim: line.pickedText)
                .font(.aiku(16, .bold))
                .foregroundStyle(quantityColor)
                + Text(verbatim: " / \(line.requiredText)")
                .font(.aiku(13, .medium))
                .foregroundStyle(AikuColor.text3))
                .monospacedDigit()
                .lineLimit(1)
                .accessibilityLabel(line.progressText)
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 10)
        .frame(minHeight: 60)
        .contentShape(Rectangle())
    }
}

struct GoodsOutLinesCard: View {
    let lines: [GoodsOutLine]
    var showsLocationStock = false
    var showsChip = true
    var detail: ((GoodsOutLine) -> String?)?
    var onTap: ((GoodsOutLine) -> Void)?
    var showsBoxes = false
    var canTap: (GoodsOutLine) -> Bool = { _ in true }

    var body: some View {
        Card {
            ForEach(Array(lines.enumerated()), id: \.element.id) { index, line in
                if index > 0 {
                    RowDivider()
                }
                GoodsOutLineRow(
                    line: line,
                    detail: detail?(line),
                    showsLocationStock: showsLocationStock,
                    showsChip: showsChip,
                    action: canTap(line) ? onTap.map { tap in { tap(line) } } : nil,
                    showsBoxes: showsBoxes
                )
            }
        }
    }
}
