import Foundation
import Observation

@MainActor
@Observable
final class ThemeStore {
    static let shared = ThemeStore()

    private enum Key {
        static let theme = "appearance.theme"
        static let mode = "appearance.mode"
        static let colourPerOrganisation = "appearance.colourPerOrganisation"

        static func theme(organisationID: Int) -> String {
            "appearance.theme.organisation.\(organisationID)"
        }
    }

    @ObservationIgnored private let defaults: UserDefaults
    private var sharedTheme: ThemeID
    private var organisationTheme: ThemeID?
    private var organisationID: Int?

    var theme: ThemeID {
        get { organisationTheme ?? sharedTheme }
        set {
            if colourPerOrganisation, let organisationID {
                defaults.set(newValue.rawValue, forKey: Key.theme(organisationID: organisationID))
                organisationTheme = newValue
            } else {
                defaults.set(newValue.rawValue, forKey: Key.theme)
                sharedTheme = newValue
            }
            rebuild()
        }
    }

    var mode: AppearanceMode {
        didSet {
            defaults.set(mode.rawValue, forKey: Key.mode)
            rebuild()
        }
    }

    var systemIsDark = false {
        didSet { rebuild() }
    }

    var colourPerOrganisation: Bool {
        didSet {
            defaults.set(colourPerOrganisation, forKey: Key.colourPerOrganisation)
            applyOrganisationTheme()
        }
    }

    private(set) var palette: Palette

    init(defaults: UserDefaults = .standard) {
        self.defaults = defaults
        let theme = defaults.string(forKey: Key.theme).flatMap(ThemeID.init(rawValue:)) ?? .deepSea
        let mode = defaults.string(forKey: Key.mode).flatMap(AppearanceMode.init(rawValue:)) ?? .system
        sharedTheme = theme
        self.mode = mode
        colourPerOrganisation = defaults.bool(forKey: Key.colourPerOrganisation)
        palette = Palette(theme: theme, dark: mode == .dark)
    }

    var isDark: Bool {
        switch mode {
        case .light: false
        case .dark: true
        case .system: systemIsDark
        }
    }

    func showOrganisation(_ id: Int?) {
        guard id != organisationID else { return }
        organisationID = id
        applyOrganisationTheme()
    }

    private func applyOrganisationTheme() {
        organisationTheme = organisationID.flatMap { id in
            colourPerOrganisation ? defaults.string(forKey: Key.theme(organisationID: id)).flatMap(ThemeID.init(rawValue:)) : nil
        }
        rebuild()
    }

    private func rebuild() {
        let next = Palette(theme: theme, dark: isDark)
        if next != palette {
            palette = next
        }
    }
}
