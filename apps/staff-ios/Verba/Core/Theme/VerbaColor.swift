import SwiftUI
import UIKit

enum VerbaColor {
    @MainActor private static var sidebarTheme: VerbaSidebarTheme { VerbaSettings.shared.sidebarTheme }
    @MainActor private static var sidebarInk: Color { sidebarTheme.isLight ? Color(hex: 0x1D1C1D) : .white }
    @MainActor static var isSidebarDark: Bool { !sidebarTheme.isLight }
    @MainActor static var rail: Color { Color(hex: sidebarTheme.railHex) }
    @MainActor static var sidebar: Color { Color(hex: sidebarTheme.sidebarHex) }
    @MainActor static var sidebarText: Color { sidebarInk.opacity(0.72) }
    @MainActor static var sidebarStrong: Color { sidebarInk }
    @MainActor static var sidebarFaint: Color { sidebarInk.opacity(0.45) }
    @MainActor static var sidebarChip: Color { sidebarInk.opacity(sidebarTheme.isLight ? 0.07 : 0.1) }
    @MainActor static var sidebarBorder: Color { sidebarInk.opacity(sidebarTheme.isLight ? 0.1 : 0.12) }
    @MainActor static var sidebarActive: Color { sidebarTheme == .classic ? Color.white.opacity(0.92) : Color(hex: sidebarTheme.accentHex) }
    @MainActor static var sidebarActiveText: Color { sidebarTheme == .classic ? Color(hex: 0x39063A) : .white }
    static let accent = Color(hex: 0x7C5CFF)
    static let badge = Color(hex: 0xCD2553)
    static let primary = Color(hex: 0x007A5A)
    static let online = Color(hex: 0x2BAC76)
    static let quiet = Color(hex: 0xA78BFA)
    static let star = Color(hex: 0xE8A317)

    static let surface = dynamic(light: 0xFFFFFF, dark: 0x1C1C1E)
    static let surfaceSoft = dynamic(light: 0xF4F3F7, dark: 0x252528)
    static let canvas = dynamic(light: 0xF0F0F2, dark: 0x161618)
    static let text = dynamic(light: 0x1D1C1D, dark: 0xE7E7EA)
    static let textSoft = dynamic(light: 0x3D3C44, dark: 0xC6C6CC)
    static let muted = dynamic(light: 0x6B6A73, dark: 0x9C9CA5)
    static let faint = dynamic(light: 0x9A99A3, dark: 0x707079)
    static let line = dynamic(light: 0xEBEAEF, dark: 0x2D2D31)
    static let lineStrong = dynamic(light: 0xD6D5DD, dark: 0x3A3A40)
    static let link = dynamic(light: 0x1264A3, dark: 0x62A9E6)
    static let accentSoft = dynamic(light: 0xEFEBFF, dark: 0x2E2747)
    static let mentionSoft = dynamic(light: 0xE8F1FA, dark: 0x1F3346)
    static let cautionSoft = dynamic(light: 0xFEF6E4, dark: 0x3A3020)
    static let cautionBorder = dynamic(light: 0xF2D58A, dark: 0x6B5521)
    static let dangerSoft = dynamic(light: 0xFDECEF, dark: 0x3A2430)
    static let successSoft = dynamic(light: 0xE6F4EE, dark: 0x1D3329)
    static let callBackground = Color(hex: 0x2A2A2E)
    static let callStage = Color(hex: 0x1B1A20)
    static let callTile = Color(hex: 0x2B2A33)
    static let callSheet = Color(hex: 0x24232B)
    static let callControl = Color.white.opacity(0.08)
    static let callPositive = Color(hex: 0x6EDDB0)
    static let callRecording = Color(hex: 0xF07A98)
    static let callHostMuted = Color(hex: 0xF59E0B)
    static let callHostMutedInk = Color(hex: 0x241400)
    static let callSelfMuted = Color(hex: 0xDC2626)

    static let avatarColours: [Color] = [
        Color(hex: 0x7AA6D8), Color(hex: 0xB07CC6), Color(hex: 0x6AA57C), Color(hex: 0xD97757),
        Color(hex: 0xC9A227), Color(hex: 0x5B8DEF), Color(hex: 0xD0688F), Color(hex: 0x4FA3A5),
    ]

    static func avatarColour(for id: Int) -> Color {
        avatarColours[abs(id) % avatarColours.count]
    }

    private static func dynamic(light: UInt32, dark: UInt32) -> Color {
        Color(UIColor { traits in
            UIColor(Color(hex: traits.userInterfaceStyle == .dark ? dark : light))
        })
    }
}
