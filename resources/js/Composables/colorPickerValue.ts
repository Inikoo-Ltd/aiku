/*
 * Author: Yudhistira Arya Rajasa Wijaya
 * Created on: 2026-12-29
 * Github: https://github.com/YudhistiraA
 * Copyright: 2026
 */

export type ColorFormat = "hex" | "rgb" | "hsb"

export interface Rgb {
    r: number
    g: number
    b: number
}

export interface Hsb {
    h: number
    s: number
    b: number
}

export const PICKER_SIZE = 150

export const clampHsb = (hsb: Hsb): Hsb => ({
    h: Math.min(360, Math.max(0, hsb.h)),
    s: Math.min(100, Math.max(0, hsb.s)),
    b: Math.min(100, Math.max(0, hsb.b)),
})

export const hexToRgb = (hex: string): Rgb | null => {
    const digits = hex.trim().replace(/^#/, "")
    if (!/^[0-9a-f]{1,6}$/i.test(digits)) {
        return null
    }
    const value = Number.parseInt(digits, 16)

    return { r: value >> 16, g: (value & 0x00ff00) >> 8, b: value & 0x0000ff }
}

export const rgbToHsb = (rgb: Rgb): Hsb => {
    const min = Math.min(rgb.r, rgb.g, rgb.b)
    const max = Math.max(rgb.r, rgb.g, rgb.b)
    const delta = max - min
    let hue = -1
    const saturation = max !== 0 ? (255 * delta) / max : 0
    if (saturation !== 0) {
        if (rgb.r === max) {
            hue = (rgb.g - rgb.b) / delta
        } else if (rgb.g === max) {
            hue = 2 + (rgb.b - rgb.r) / delta
        } else {
            hue = 4 + (rgb.r - rgb.g) / delta
        }
    }
    hue *= 60
    if (hue < 0) {
        hue += 360
    }

    return { h: hue, s: (saturation * 100) / 255, b: (max * 100) / 255 }
}

export const hsbToRgb = (hsb: Hsb): Rgb => {
    let hue = Math.round(hsb.h)
    const saturation = Math.round((hsb.s * 255) / 100)
    const value = Math.round((hsb.b * 255) / 100)
    if (saturation === 0) {
        return { r: value, g: value, b: value }
    }
    const top = value
    const bottom = ((255 - saturation) * value) / 255
    const step = ((top - bottom) * (hue % 60)) / 60
    if (hue === 360) {
        hue = 0
    }
    let rgb: Rgb
    if (hue < 60) {
        rgb = { r: top, g: bottom + step, b: bottom }
    } else if (hue < 120) {
        rgb = { r: top - step, g: top, b: bottom }
    } else if (hue < 180) {
        rgb = { r: bottom, g: top, b: bottom + step }
    } else if (hue < 240) {
        rgb = { r: bottom, g: top - step, b: top }
    } else if (hue < 300) {
        rgb = { r: bottom + step, g: bottom, b: top }
    } else {
        rgb = { r: top, g: bottom, b: top - step }
    }

    return { r: Math.round(rgb.r), g: Math.round(rgb.g), b: Math.round(rgb.b) }
}

export const rgbToHex = (rgb: Rgb): string => [rgb.r, rgb.g, rgb.b].map((channel) => channel.toString(16).padStart(2, "0")).join("")

export const hsbToHex = (hsb: Hsb): string => rgbToHex(hsbToRgb(hsb))

const hsbFromHex = (value: unknown): Hsb | null => {
    if (!value || typeof value !== "string") {
        return null
    }
    const rgb = hexToRgb(value)

    return rgb ? rgbToHsb(rgb) : null
}

const hsbFromObject = (value: unknown, format: ColorFormat): Hsb | null => {
    if (!value || typeof value !== "object") {
        return null
    }
    if (format === "rgb") {
        return rgbToHsb(value as Rgb)
    }

    return format === "hsb" ? { ...(value as Hsb) } : null
}

export const toHsb = (value: unknown, format: ColorFormat, defaultColor = "ff0000"): Hsb => {
    const parsed = format === "hex" ? hsbFromHex(value) : hsbFromObject(value, format)

    return parsed ?? rgbToHsb(hexToRgb(defaultColor) ?? { r: 255, g: 0, b: 0 })
}

export const fromHsb = (hsb: Hsb, format: ColorFormat): string | Rgb | Hsb => {
    if (format === "rgb") {
        return hsbToRgb(hsb)
    }
    if (format === "hsb") {
        return hsb
    }

    return hsbToHex(hsb)
}

const clampToPicker = (offset: number) => Math.max(0, Math.min(PICKER_SIZE, offset))

export const saturationBrightnessAt = (x: number, y: number): { s: number, b: number } => ({
    s: Math.floor((100 * clampToPicker(x)) / PICKER_SIZE),
    b: Math.floor((100 * (PICKER_SIZE - clampToPicker(y))) / PICKER_SIZE),
})

export const hueAt = (y: number): number => Math.floor((360 * (PICKER_SIZE - clampToPicker(y))) / PICKER_SIZE)

export const colorHandleOffset = (hsb: Hsb): { left: number, top: number } => ({
    left: Math.floor((PICKER_SIZE * hsb.s) / 100),
    top: Math.floor((PICKER_SIZE * (100 - hsb.b)) / 100),
})

export const hueHandleOffset = (hsb: Hsb): number => Math.floor(PICKER_SIZE - (PICKER_SIZE * hsb.h) / 360)
