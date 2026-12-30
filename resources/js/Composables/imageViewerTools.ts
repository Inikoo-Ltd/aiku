/*
    * Author: Vika Aqordi
    * Created on: 2026-12-29 11:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

export const LOWEST_ZOOM = 1
export const HIGHEST_ZOOM = 5
const ZOOM_STEP = 0.5

export const clampZoom = (zoom: number): number => Math.min(HIGHEST_ZOOM, Math.max(LOWEST_ZOOM, zoom))

export const steppedZoom = (zoom: number, direction: 1 | -1): number => clampZoom(zoom + direction * ZOOM_STEP)

export const isSideways = (rotation: number): boolean => rotation % 180 !== 0
