import Foundation

struct ShellShortcut: Identifiable, Hashable, Sendable {
    let id: String
    let title: String
    let icon: AppIcon
    var badge: Int?
    let requirement: ShellAccessRequirement
    var link: ShellLink

    func opening(for modules: ModuleAccess) -> ShellShortcut {
        guard id == "goodsIn", !modules.goodsIn, modules.returns else { return self }
        var shortcut = self
        shortcut.link = .goodsIn(.returns)
        return shortcut
    }
}

struct ShellHomeModule: Identifiable, Hashable, Sendable {
    let id: String
    let title: String
    let subtitle: String
    let icon: AppIcon
    let link: ShellLink
}

enum ShellHomeContent {
    static let staffWorkplace = "Customer services"

    static let shortcuts: [ShellShortcut] = [
        ShellShortcut(id: "goodsOut", title: "Goods out", icon: .faArrowFromLeft, requirement: .goodsOut, link: .goodsOut(.backlog)),
        ShellShortcut(id: "goodsIn", title: "Goods in", icon: .faArrowToBottom, requirement: .goodsInModule, link: .goodsIn(.backlog)),
        ShellShortcut(id: "inventory", title: "Inventory", icon: .faPalletAlt, requirement: .inventory, link: .inventory(.dashboard)),
        ShellShortcut(id: "locations", title: "Locations", icon: .faInventory, requirement: .locations, link: .locations(.warehouse))
    ]

    static func shortcuts(for modules: ModuleAccess, goodsOutUnassigned: Int = 0) -> [ShellShortcut] {
        shortcuts.filter { $0.requirement.isMet(by: modules) }.map { shortcut in
            var shortcut = shortcut.opening(for: modules)
            if shortcut.id == "goodsOut", goodsOutUnassigned > 0 {
                shortcut.badge = goodsOutUnassigned
            }
            return shortcut
        }
    }

    @MainActor
    static func greeting(hour: Int, firstName: String) -> String {
        Greeting.text(hour: hour, firstName: firstName)
    }

    static func modules(hasWarehouseAccess: Bool, warehouseLabel: String) -> [ShellHomeModule] {
        guard hasWarehouseAccess else { return [] }
        return [ShellHomeModule(id: "warehouse", title: "Warehouse dashboard", subtitle: warehouseLabel, icon: .faWarehouse, link: .shell(.warehouseDashboard))]
    }

    @MainActor
    static func conflictsText(needsYou: Int) -> String {
        L10n.format("%lld need you", needsYou)
    }

    @MainActor
    static func context(hasWarehouseAccess: Bool, organisation: String, warehouseName: String) -> String? {
        guard !organisation.isEmpty else { return nil }
        if hasWarehouseAccess {
            return warehouseName.isEmpty ? nil : "\(organisation) · \(warehouseName)"
        }
        return "\(organisation) · \(L10n.text(staffWorkplace))"
    }
}
