import SwiftUI

struct GoodsOutHandlerNoticeCard: View {
    let notice: GoodsOutHandlerNotice

    var body: some View {
        HStack(spacing: 12) {
            IconTile(.lock, tone: .warn)
            VStack(alignment: .leading, spacing: 2) {
                Text(notice.title)
                    .font(.aiku(15, .bold))
                    .foregroundStyle(AikuColor.text)
                Text(notice.detail)
                    .font(.aiku(13))
                    .foregroundStyle(AikuColor.warnInk)
                    .fixedSize(horizontal: false, vertical: true)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 12)
        .background(AikuColor.warnSoft, in: RoundedRectangle(cornerRadius: 12))
        .overlay(RoundedRectangle(cornerRadius: 12).strokeBorder(AikuColor.warnBd))
        .accessibilityElement(children: .combine)
    }
}
