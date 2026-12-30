import SwiftUI

struct GoodsOutDetailRow: Identifiable, Hashable {
    let icon: AppIcon
    let text: String

    var id: String { "\(icon.rawValue)-\(text)" }
}

struct GoodsOutDetailCard: View {
    let title: String
    let rows: [GoodsOutDetailRow]
    var linkTitle: String?
    var onLink: (() -> Void)?

    var body: some View {
        VStack(alignment: .leading, spacing: 4) {
            Text(L10n.text(title))
                .font(.aiku(13, .bold))
                .foregroundStyle(AikuColor.text)
            ForEach(rows) { row in
                HStack(spacing: 10) {
                    row.icon.image
                        .font(.system(size: 14))
                        .foregroundStyle(AikuColor.text3)
                        .frame(width: 18)
                        .accessibilityHidden(true)
                    Text(row.text)
                        .font(.aiku(14))
                        .foregroundStyle(AikuColor.text2)
                        .fixedSize(horizontal: false, vertical: true)
                        .frame(maxWidth: .infinity, alignment: .leading)
                }
                .frame(minHeight: 28)
            }
            if let linkTitle, let onLink {
                LinkButton(linkTitle, size: 13, action: onLink)
            }
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 12)
        .frame(maxWidth: .infinity, alignment: .leading)
        .cardSurface()
    }
}

struct GoodsOutOrderCards: View {
    let note: GoodsOutDeliveryNote
    var onEditAddress: (() -> Void)?
    var editAddressTitle: String?

    var body: some View {
        GoodsOutDetailCard(title: "Order", rows: orderRows)
        GoodsOutDetailCard(
            title: note.isCollection ? "Collection" : "Shipping",
            rows: shippingRows,
            linkTitle: onEditAddress == nil ? nil : (editAddressTitle ?? "Edit delivery address"),
            onLink: onEditAddress
        )
        GoodsOutDetailCard(title: "Delivery note", rows: [
            GoodsOutDetailRow(icon: .sko, text: note.itemsSummary),
            GoodsOutDetailRow(icon: .history, text: note.estimate),
            GoodsOutDetailRow(icon: .weight, text: note.weightText)
        ])
    }

    private var orderRows: [GoodsOutDetailRow] {
        guard note.isRemote else {
            return [
                GoodsOutDetailRow(icon: .order, text: L10n.format("%@ · order", note.reference)),
                GoodsOutDetailRow(icon: .person, text: "\(note.customer) (\(note.customerNumber))"),
                GoodsOutDetailRow(icon: .person, text: note.contactName),
                GoodsOutDetailRow(icon: .email, text: note.email),
                GoodsOutDetailRow(icon: .phone, text: note.phone)
            ]
        }
        let reference = note.remote?.orderReference ?? note.reference
        var rows = [GoodsOutDetailRow(
            icon: .order,
            text: note.remote?.isReplacement == true ? "\(reference) · \(L10n.text("Replacement"))" : L10n.format("%@ · order", reference)
        )]
        if !note.customer.isEmpty {
            rows.append(GoodsOutDetailRow(icon: .person, text: note.customerNumber.isEmpty ? note.customer : "\(note.customer) (\(note.customerNumber))"))
        }
        if !note.contactName.isEmpty, note.contactName != note.customer {
            rows.append(GoodsOutDetailRow(icon: .person, text: note.contactName))
        }
        if !note.email.isEmpty {
            rows.append(GoodsOutDetailRow(icon: .email, text: note.email))
        }
        if !note.phone.isEmpty {
            rows.append(GoodsOutDetailRow(icon: .phone, text: note.phone))
        }
        return rows
    }

    private var shippingRows: [GoodsOutDetailRow] {
        guard note.isRemote else { return [GoodsOutDetailRow(icon: .locations, text: note.address)] }
        var rows: [GoodsOutDetailRow] = []
        if note.isCollection {
            rows.append(GoodsOutDetailRow(icon: .warehouse, text: L10n.text("The customer collects it from the warehouse. No shipping, no shipment.")))
        } else if let address = note.addressText {
            rows.append(GoodsOutDetailRow(icon: .locations, text: address))
        } else {
            rows.append(GoodsOutDetailRow(icon: .locations, text: L10n.text("No delivery address")))
        }
        if let engine = note.remote?.externalEngineLabel {
            rows.append(GoodsOutDetailRow(icon: .deliveryNote, text: L10n.format("The label comes from %@, not from our shippers.", engine)))
        }
        return rows
    }
}
