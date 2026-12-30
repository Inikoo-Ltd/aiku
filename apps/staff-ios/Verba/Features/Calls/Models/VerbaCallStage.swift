import CoreGraphics
import Foundation

enum VerbaCallGrid {
    static func perPage(isLandscape: Bool) -> Int {
        isLandscape ? 6 : 4
    }

    static func pageCount(people: Int, perPage: Int) -> Int {
        guard people > 0, perPage > 0 else { return 1 }
        return (people + perPage - 1) / perPage
    }

    static func columns(people: Int, isLandscape: Bool) -> Int {
        if people <= 2, !isLandscape { return 1 }
        if isLandscape, people > 4 { return 3 }
        return 2
    }

    static func page<Item>(_ index: Int, of items: [Item], perPage: Int) -> [Item] {
        guard index >= 0, perPage > 0 else { return [] }
        return Array(items.dropFirst(index * perPage).prefix(perPage))
    }
}

struct VerbaCallZoom: Hashable, Sendable {
    static let maxScale: CGFloat = 5
    static let doubleTapScale: CGFloat = 2.5

    var scale: CGFloat = 1
    var offset: CGSize = .zero

    var isZoomed: Bool { scale > 1 }

    func zoomed(by factor: CGFloat, pan: CGSize, in size: CGSize) -> VerbaCallZoom {
        let newScale = min(max(scale * factor, 1), Self.maxScale)
        guard newScale > 1 else { return VerbaCallZoom() }
        let limitX = (newScale - 1) * size.width / 2
        let limitY = (newScale - 1) * size.height / 2
        return VerbaCallZoom(
            scale: newScale,
            offset: CGSize(
                width: min(max(offset.width + pan.width, -limitX), limitX),
                height: min(max(offset.height + pan.height, -limitY), limitY)
            )
        )
    }

    func doubleTapped() -> VerbaCallZoom {
        isZoomed ? VerbaCallZoom() : VerbaCallZoom(scale: Self.doubleTapScale)
    }
}
