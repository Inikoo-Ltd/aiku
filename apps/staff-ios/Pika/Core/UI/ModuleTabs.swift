import SwiftUI

struct ModuleTabs: View {
    @Environment(AppRouter.self) private var router
    @Environment(Session.self) private var session
    let module: AppModule
    let current: SectionID

    init(_ module: AppModule, current: SectionID) {
        self.module = module
        self.current = current
    }

    var body: some View {
        let sections = module.sections(for: session.visibleModules)
        PillTabs(sections.map { PillTab(id: $0.id.rawValue, title: $0.title) }, selectedID: current.rawValue) { tab in
            guard tab.id != current.rawValue, let section = sections.first(where: { $0.id.rawValue == tab.id }) else { return }
            section.show(router, true)
        }
    }
}
