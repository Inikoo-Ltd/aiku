const RING_EVERY_MS = 2600

let context: AudioContext | null = null
let ringTimer: ReturnType<typeof setInterval> | undefined

function playRing() {
    context ??= new AudioContext()
    const now = context.currentTime
    ;[[0, 660], [0.18, 880], [0.6, 660], [0.78, 880]].forEach(([offset, frequency]) => {
        const oscillator = context!.createOscillator()
        const gain = context!.createGain()
        oscillator.type = "sine"
        oscillator.frequency.value = frequency
        gain.gain.setValueAtTime(0, now + offset)
        gain.gain.linearRampToValueAtTime(0.18, now + offset + 0.02)
        gain.gain.linearRampToValueAtTime(0, now + offset + 0.16)
        oscillator.connect(gain).connect(context!.destination)
        oscillator.start(now + offset)
        oscillator.stop(now + offset + 0.18)
    })
}

export const ringtone = {
    start() {
        clearInterval(ringTimer)
        playRing()
        ringTimer = setInterval(playRing, RING_EVERY_MS)
    },
    stop() {
        clearInterval(ringTimer)
        ringTimer = undefined
    },
}
