/**
 * Charts are drawn on a canvas, which cannot read the light and dark colours of the page. So each chart asks the page
 * which tone its own spot has and, where that is dark, its colours pass through here on their way to the canvas: what
 * was drawn for a white sheet (dark text, pale grid lines, white gaps) is turned round, a colour too dark to see is
 * lifted, and every other colour stays as the chart set it. The back office loads this only while the dark view is on.
 */
import { Chart, type Plugin } from "chart.js"
import { color as parse } from "chart.js/helpers"
import { watch } from "vue"
import { isDark } from "./isDark.ts"

export type Rgb = { r: number, g: number, b: number, a?: number }
type Role = "mark" | "ink"
type Style = "fillStyle" | "strokeStyle"
type Tone = { surface: Rgb | null, seen: number, isArmed: boolean, isPaused: boolean, raw: Record<Style, unknown>, saved: Record<Style, unknown>[] }

const WHITE: Rgb = { r: 255, g: 255, b: 255 }
const LIGHTEST: Rgb = { r: 241, g: 242, b: 244 }
const DARK_PAGE: Rgb = { r: 27, g: 29, b: 33 }
const PALE = 1.6
const VISIBLE = 3
const READABLE = 4.5
const NEUTRAL_SPREAD = 40
const VEIL = 0.5
const DARK_PANEL = 0.2
const GREY_ON_WHITE_TO_ON_DARK = [[1, 1], [1.05, 1.06], [1.1, 1.16], [1.24, 1.31], [1.47, 1.6], [2.54, 4.02], [4.83, 6.12], [7.56, 8.47], [10.31, 10.58], [14.68, 12.99], [17.74, 14.13], [21, 15.07]]
const TONE_PROBE = "rgb(var(--_l,1 1 1)var(--_d,2 2 2))"
const PROBE_IN_DARK = "rgb(2, 2, 2)"
const STYLES: Style[] = ["fillStyle", "strokeStyle"]
const TEXT_STYLE: Record<string, Style> = { fillText: "fillStyle", strokeText: "strokeStyle" }
const GRADIENTS = ["createLinearGradient", "createRadialGradient", "createConicGradient"]

const luminance = ({ r, g, b }: Rgb) => {
    const [red, green, blue] = [r, g, b].map((value) => {
        const channel = value / 255
        return channel <= 0.03928 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4
    })
    return 0.2126 * red + 0.7152 * green + 0.0722 * blue
}

export const contrast = (first: Rgb, second: Rgb) => {
    const [lighter, darker] = [luminance(first), luminance(second)].sort((a, b) => b - a)
    return (lighter + 0.05) / (darker + 0.05)
}

const mix = (from: Rgb, to: Rgb, amount: number): Rgb => ({
    r: from.r + (to.r - from.r) * amount,
    g: from.g + (to.g - from.g) * amount,
    b: from.b + (to.b - from.b) * amount,
})

const reach = (from: Rgb, to: Rgb, wanted: number, surface: Rgb): Rgb => {
    let [short, enough] = [0, 1]
    for (let step = 0; step < 14; step++) {
        const middle = (short + enough) / 2
        if (contrast(mix(from, to, middle), surface) < wanted) short = middle
        else enough = middle
    }
    return mix(from, to, enough)
}

const greyOnDark = (onWhite: number) => {
    const above = Math.max(1, GREY_ON_WHITE_TO_ON_DARK.findIndex(([light]) => light >= onWhite))
    const [[lightBelow, darkBelow], [lightAbove, darkAbove]] = [GREY_ON_WHITE_TO_ON_DARK[above - 1], GREY_ON_WHITE_TO_ON_DARK[above]]
    return darkBelow + (darkAbove - darkBelow) * (onWhite - lightBelow) / (lightAbove - lightBelow)
}

const isNeutral = ({ r, g, b }: Rgb) => Math.max(r, g, b) - Math.min(r, g, b) <= NEUTRAL_SPREAD
const turned = (colour: Rgb, surface: Rgb) => reach(surface, LIGHTEST, greyOnDark(contrast(colour, WHITE)), surface)
const lifted = (colour: Rgb, wanted: number, surface: Rgb) => (contrast(colour, surface) < wanted ? reach(colour, WHITE, wanted, surface) : colour)

export const tonedOnDark = (colour: Rgb, role: Role, surface: Rgb): Rgb => {
    const isPale = contrast(colour, WHITE) <= PALE
    if (role === "ink") {
        if (isPale) return colour
        return isNeutral(colour) ? turned(colour, surface) : lifted(colour, READABLE, surface)
    }
    const isVeil = (colour.a ?? 1) < VEIL
    return isNeutral(colour) && (isPale || isVeil) ? turned(colour, surface) : lifted(colour, VISIBLE, surface)
}

const known = new Map<string, string>()

export const toneOnDark = (value: string, role: Role, surface: Rgb): string => {
    const key = `${role}|${surface.r},${surface.g},${surface.b}|${value}`
    const remembered = known.get(key)
    if (remembered !== undefined) return remembered
    const parsed = parse(value)
    const colour: Rgb | null = parsed.valid ? parsed.rgb : null
    const result = colour?.a ? tonedOnDark(colour, role, surface) : colour
    const [red, green, blue] = result ? [result.r, result.g, result.b].map(Math.round) : []
    const toned = !result || result === colour ? value : colour!.a! < 1 ? `rgba(${red}, ${green}, ${blue}, ${colour!.a})` : `rgb(${red}, ${green}, ${blue})`
    if (known.size > 4000) known.clear()
    known.set(key, toned)
    return toned
}

const darkSurfaceUnder = (canvas: HTMLCanvasElement): Rgb | null => {
    canvas.style.caretColor = TONE_PROBE
    if (getComputedStyle(canvas).caretColor !== PROBE_IN_DARK) return null
    for (let element: Element | null = canvas; element; element = element.parentElement) {
        const background = parse(getComputedStyle(element).backgroundColor)
        if (background.valid && background.rgb.a >= 0.5) return background.rgb
    }
    return DARK_PAGE
}

const arm = (context: any, tone: Tone) => {
    const native: any = CanvasRenderingContext2D.prototype
    const toneOf = (value: unknown, role: Role) => (typeof value === "string" && tone.surface && !tone.isPaused ? toneOnDark(value, role, tone.surface) : value)
    const apply = (style: Style, role: Role) => Reflect.set(native, style, toneOf(tone.raw[style], role), context)

    STYLES.forEach((style) => {
        tone.raw[style] = context[style]
        Object.defineProperty(context, style, {
            configurable: true,
            get: () => tone.raw[style],
            set: (value) => {
                tone.raw[style] = value
                apply(style, "mark")
            },
        })
    })
    Object.entries(TEXT_STYLE).forEach(([method, style]) => {
        context[method] = (...parameters: unknown[]) => {
            apply(style, "ink")
            native[method].apply(context, parameters)
            apply(style, "mark")
        }
    })
    context.save = () => {
        tone.saved.push({ ...tone.raw })
        native.save.call(context)
    }
    context.restore = () => {
        tone.raw = tone.saved.pop() ?? tone.raw
        native.restore.call(context)
    }
    GRADIENTS.filter((method) => method in native).forEach((method) => {
        context[method] = (...parameters: unknown[]) => {
            const gradient = native[method].apply(context, parameters)
            gradient.addColorStop = (offset: number, value: string) => CanvasGradient.prototype.addColorStop.call(gradient, offset, toneOf(value, "mark") as string)
            return gradient
        }
    })
}

const disarm = (context: any) => [...STYLES, ...Object.keys(TEXT_STYLE), ...GRADIENTS, "save", "restore"].forEach((name) => delete context[name])

const keepDarkTooltipAsDrawn = (chart: Chart, tone: Tone) => {
    const tooltip: any = chart.tooltip
    if (!tooltip || tooltip.$toneKept) return
    const draw = tooltip.draw
    tooltip.$toneKept = true
    tooltip.draw = function (context: CanvasRenderingContext2D) {
        const background = this.options?.backgroundColor
        const parsed = typeof background === "string" ? parse(background) : null
        tone.isPaused = !parsed?.valid || luminance(parsed.rgb) < DARK_PANEL
        try {
            draw.call(this, context)
        } finally {
            tone.isPaused = false
        }
    }
}

const tones = new WeakMap<Chart, Tone>()
let turn = 0

const follow = (chart: Chart) => {
    const tone = tones.get(chart) ?? { surface: null, seen: -1, isArmed: false, isPaused: false, raw: {} as Tone["raw"], saved: [] }
    tones.set(chart, tone)
    if (tone.seen !== turn) {
        tone.seen = turn
        tone.surface = darkSurfaceUnder(chart.canvas)
    }
    if (!!tone.surface !== tone.isArmed) {
        tone.isArmed ? disarm(chart.ctx) : arm(chart.ctx, tone)
        tone.isArmed = !tone.isArmed
    }
    keepDarkTooltipAsDrawn(chart, tone)
}

const lookAgain = (chart: Chart) => {
    const tone = tones.get(chart)
    if (tone) tone.seen = -1
}

const release = (chart: Chart) => {
    if (tones.get(chart)?.isArmed) disarm(chart.ctx)
    tones.delete(chart)
}

const repaintCharts = () => {
    turn++
    Object.values(Chart.instances).forEach((chart) => chart.update("none"))
}

Chart.register({ id: "tone", beforeUpdate: lookAgain, beforeDraw: follow, beforeDestroy: release } as Plugin)
watch(isDark, repaintCharts, { flush: "post" })
repaintCharts()
