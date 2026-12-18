/*
 * Author Louis Perez
 * Created on 09-12-2026-13h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

import { FLAG_EMOJI_FONT } from "@/Composables/flagEmojiFont"

const CELL = 32
const FONT_SIZE = 24
const COLUMNS = 32
const GLYPHS_PER_SLICE = 6
const FONT_FAMILY = `"${FLAG_EMOJI_FONT}", "Segoe UI Emoji", "Apple Color Emoji", "Noto Color Emoji", sans-serif`

let atlas: HTMLCanvasElement | null = null
let context: CanvasRenderingContext2D | null = null
let scale = 0
let rows = 0
const cells = new Map<string, number>()
const waiting: string[] = []
let isFilling = false
let areFlagsReady = false

const pixelScale = () => Math.max(1, Math.min(3, window.devicePixelRatio || 1))
const isFlag = (glyph: string) => /[\u{1F1E6}-\u{1F1FF}\u{E0062}-\u{E007F}]/u.test(glyph)

function prepare(canvas: HTMLCanvasElement) {
    const drawing = canvas.getContext("2d", { willReadFrequently: true })
    if (drawing) {
        drawing.font = `${FONT_SIZE * scale}px ${FONT_FAMILY}`
        drawing.textAlign = "center"
        drawing.textBaseline = "middle"
    }
    return drawing
}

function ensureAtlas() {
    if (atlas && scale === pixelScale()) {
        return
    }
    scale = pixelScale()
    rows = 16
    cells.clear()
    atlas = document.createElement("canvas")
    atlas.width = COLUMNS * CELL * scale
    atlas.height = rows * CELL * scale
    context = prepare(atlas)
}

function makeRoom(index: number) {
    const needed = Math.floor(index / COLUMNS) + 1
    if (!atlas || needed <= rows) {
        return
    }
    const larger = document.createElement("canvas")
    rows = Math.max(needed, rows * 2)
    larger.width = atlas.width
    larger.height = rows * CELL * scale
    const drawing = prepare(larger)
    drawing?.drawImage(atlas, 0, 0)
    atlas = larger
    context = drawing
}

function drawCell(glyph: string, index: number) {
    const size = CELL * scale
    const x = (index % COLUMNS) * size
    const y = Math.floor(index / COLUMNS) * size
    context?.clearRect(x, y, size, size)
    context?.fillText(glyph, x + size / 2, y + size / 2 + scale)
}

export function cellOf(glyph: string) {
    ensureAtlas()
    let index = cells.get(glyph)
    if (index === undefined) {
        index = cells.size
        cells.set(glyph, index)
        makeRoom(index)
        drawCell(glyph, index)
    }
    const size = CELL * scale
    return { x: (index % COLUMNS) * size, y: Math.floor(index / COLUMNS) * size, size }
}

export function paintGlyphs(canvas: HTMLCanvasElement, glyphs: string[], cellWidth: number, height: number) {
    ensureAtlas()
    const width = Math.round(glyphs.length * cellWidth * scale)
    if (canvas.width !== width || canvas.height !== Math.round(height * scale)) {
        canvas.width = width
        canvas.height = Math.round(height * scale)
    }
    const drawing = canvas.getContext("2d")
    if (!drawing) {
        return
    }
    drawing.clearRect(0, 0, canvas.width, canvas.height)
    glyphs.forEach((glyph, index) => {
        if (!glyph) {
            return
        }
        const cell = cellOf(glyph)
        if (atlas) {
            drawing.drawImage(atlas, cell.x, cell.y, cell.size, cell.size, Math.round((index * cellWidth + (cellWidth - CELL) / 2) * scale), Math.round(((height - CELL) / 2) * scale), cell.size, cell.size)
        }
    })
}

function whenFlagFontReady(): Promise<void> {
    if (!document.fonts) {
        return Promise.resolve()
    }
    return document.fonts.load(`24px "${FLAG_EMOJI_FONT}"`, "\u{1F1E7}\u{1F1E7}").then(() => undefined, () => undefined)
}

function startFilling() {
    const step = () => {
        let drawn = 0
        while (waiting.length && drawn < GLYPHS_PER_SLICE) {
            const glyph = waiting.shift()!
            if (!cells.has(glyph)) {
                cellOf(glyph)
                drawn++
            }
        }
        context?.getImageData(0, 0, 1, 1)
        if (waiting.length) {
            schedule()
        } else {
            isFilling = false
        }
    }
    const schedule = () => ("requestIdleCallback" in window ? window.requestIdleCallback(step, { timeout: 1000 }) : setTimeout(step, 16))
    schedule()
}

export function prefillGlyphs(glyphs: string[]) {
    waiting.push(...glyphs)
    if (isFilling) {
        return
    }
    isFilling = true
    void whenFlagFontReady().then(() => {
        if (!areFlagsReady) {
            areFlagsReady = true
            cells.forEach((index, glyph) => isFlag(glyph) && drawCell(glyph, index))
        }
        startFilling()
    })
}
