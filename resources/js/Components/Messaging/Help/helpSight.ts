/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { shallowReactive } from "vue"

export const HELP_SIGHT_TOPIC = "help-sight"

/**
 * Measured in a real two-browser LiveKit call (INI-496): on a still screen packets, bytes and frames all stop, the
 * stream state stays active and sender reports keep coming even when the sharer is gone, and the connection quality
 * needs some 10 seconds to say lost. So the sharer's browser sends a beat twice a second over the same connection as the
 * picture, with how many frames it has sent. No beat: the connection is gone. Frames sent and none shown: the picture
 * is frozen. Neither moving: the screen is simply still. A picture counts for every frame sent since the beat before,
 * however long ago that beat was, so a late or lost beat on a still screen is never taken for a frozen picture.
 */
export const BEAT_MS = 500
const BEAT_LOST_MS = 4000
const PICTURE_SLACK_MS = 500
const FROZEN_MS = 2000
const MAX_BEAT_BYTES = 128

export interface HelpBeat {
    f: number
}

export const encodeBeat = (framesSent: number): Uint8Array<ArrayBuffer> => new TextEncoder().encode(JSON.stringify({ f: framesSent }))

/** Like every call data message it is untrusted: one whole number, nothing else. */
export const readBeat = (payload: Uint8Array): HelpBeat | null => {
    if (payload.byteLength > MAX_BEAT_BYTES) return null
    try {
        const f = JSON.parse(new TextDecoder().decode(payload))?.f
        return Number.isSafeInteger(f) && f >= 0 ? { f } : null
    } catch {
        return null
    }
}

export class HelpSight {
    private beatAt: number | null = null
    private framesSent: number | null = null
    private framesShown: number | null = null
    private shownAt: number | null = null
    private waitingSince: number | null = null

    reset() {
        this.beatAt = this.framesSent = this.framesShown = this.shownAt = this.waitingSince = null
    }

    beat(framesSent: number, now: number) {
        const moved = this.framesSent !== null && framesSent > this.framesSent
        const beatBefore = this.beatAt
        this.beatAt = now
        this.framesSent = framesSent
        if (moved && beatBefore !== null && this.shownAt !== null && this.shownAt < beatBefore - PICTURE_SLACK_MS) this.waitingSince ??= now
    }

    shown(framesDecoded: number, now: number) {
        if (framesDecoded > 0 && framesDecoded !== this.framesShown) {
            this.shownAt = now
            this.waitingSince = null
        }
        this.framesShown = framesDecoded
    }

    sees(now: number): boolean {
        return this.beatAt !== null
            && now - this.beatAt <= BEAT_LOST_MS
            && this.shownAt !== null
            && (this.waitingSince === null || now - this.waitingSince <= FROZEN_MS)
    }
}

/** What the call panel lends the help bar: they are separate parts of the page and only the panel holds the call. */
export interface HelpCall {
    isSharingWholeScreen: () => boolean
    shareScreen: (stream: MediaStream) => Promise<void>
    stopSharing: () => Promise<void>
    seesScreenOf: (userId: number) => boolean
}

export const helpCall = shallowReactive<{ panel: HelpCall | null }>({ panel: null })

/**
 * Call it straight from a click, before anything is awaited. Only a whole screen will do: a window or tab would keep
 * showing while the helper works somewhere else. Browsers that do not say what was shared are taken at their word.
 */
export const pickWholeScreen = async (): Promise<MediaStream | null> => {
    const stream = await navigator.mediaDevices.getDisplayMedia({
        video: { displaySurface: "monitor", width: { ideal: 1920 }, height: { ideal: 1080 }, frameRate: { ideal: 15, max: 15 } },
        audio: false,
        monitorTypeSurfaces: "include",
        surfaceSwitching: "exclude",
    } as DisplayMediaStreamOptions)
    const [track] = stream.getVideoTracks()
    if ((track.getSettings().displaySurface ?? "monitor") !== "monitor") {
        stream.getTracks().forEach((each) => each.stop())
        return null
    }
    track.contentHint = "text"
    return stream
}
