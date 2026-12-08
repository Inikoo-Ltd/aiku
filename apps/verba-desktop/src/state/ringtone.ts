import { playRing } from "../desktop/sound"

const RING_EVERY_MS = 2600

let ringTimer: ReturnType<typeof setInterval> | undefined

export const ringtone = {
    start() {
        clearInterval(ringTimer)
        void playRing()
        ringTimer = setInterval(() => void playRing(), RING_EVERY_MS)
    },
    stop() {
        clearInterval(ringTimer)
        ringTimer = undefined
    },
}
