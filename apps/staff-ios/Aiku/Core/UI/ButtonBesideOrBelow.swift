import SwiftUI
import UIKit

struct ButtonBesideOrBelow: Layout {
    static let minimumTextBesideButton: CGFloat = 150

    var minimumMainWidth: CGFloat
    var besideSpacing: CGFloat = 14
    var belowSpacing: CGFloat = 14

    func sizeThatFits(proposal: ProposedViewSize, subviews: Subviews, cache: inout ()) -> CGSize {
        arrangement(width: proposal.width, subviews: subviews).size
    }

    func placeSubviews(in bounds: CGRect, proposal: ProposedViewSize, subviews: Subviews, cache: inout ()) {
        let arrangement = arrangement(width: bounds.width, subviews: subviews)
        guard subviews.count == 2 else { return }
        subviews[0].place(
            at: CGPoint(x: bounds.minX + arrangement.main.minX, y: bounds.minY + arrangement.main.minY),
            proposal: ProposedViewSize(arrangement.main.size)
        )
        subviews[1].place(
            at: CGPoint(x: bounds.minX + arrangement.button.minX, y: bounds.minY + arrangement.button.minY),
            proposal: ProposedViewSize(arrangement.button.size)
        )
    }

    private struct Arrangement {
        var size: CGSize
        var main: CGRect
        var button: CGRect
    }

    private func arrangement(width proposedWidth: CGFloat?, subviews: Subviews) -> Arrangement {
        guard subviews.count == 2 else {
            return Arrangement(size: .zero, main: .zero, button: .zero)
        }
        let main = subviews[0]
        let button = subviews[1]
        let buttonBesideSize = button.sizeThatFits(.unspecified)
        let width = proposedWidth ?? (main.sizeThatFits(.unspecified).width + besideSpacing + buttonBesideSize.width)
        let besideWidth = width - buttonBesideSize.width - besideSpacing

        if besideWidth >= max(minimumMainWidth, Self.minimumTextBesideButton) {
            let mainSize = main.sizeThatFits(ProposedViewSize(width: besideWidth, height: nil))
            let height = max(mainSize.height, buttonBesideSize.height)
            return Arrangement(
                size: CGSize(width: width, height: height),
                main: CGRect(x: 0, y: (height - mainSize.height) / 2, width: besideWidth, height: mainSize.height),
                button: CGRect(
                    x: width - buttonBesideSize.width,
                    y: (height - buttonBesideSize.height) / 2,
                    width: buttonBesideSize.width,
                    height: buttonBesideSize.height
                )
            )
        }

        let mainSize = main.sizeThatFits(ProposedViewSize(width: width, height: nil))
        let buttonBelowSize = button.sizeThatFits(ProposedViewSize(width: width, height: nil))
        return Arrangement(
            size: CGSize(width: width, height: mainSize.height + belowSpacing + buttonBelowSize.height),
            main: CGRect(x: 0, y: 0, width: width, height: mainSize.height),
            button: CGRect(x: 0, y: mainSize.height + belowSpacing, width: width, height: buttonBelowSize.height)
        )
    }
}

enum LongestWord {
    static func width(of texts: [String], fontSize: CGFloat, weight: UIFont.Weight) -> CGFloat {
        let font = UIFont.systemFont(ofSize: fontSize, weight: weight)
        return texts
            .flatMap { $0.split(whereSeparator: \.isWhitespace) }
            .map { (String($0) as NSString).size(withAttributes: [.font: font]).width.rounded(.up) }
            .max() ?? 0
    }
}
