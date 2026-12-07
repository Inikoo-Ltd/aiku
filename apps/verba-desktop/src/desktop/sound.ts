import { phrase } from "../i18n"

type Note = { at: number, frequency: number, length: number, volume?: number, wave?: OscillatorType }

export const SOUNDS = [
    { key: "chime", label: phrase("Chime") },
    { key: "pop", label: phrase("Pop") },
    { key: "ding", label: phrase("Ding") },
    { key: "bubble", label: phrase("Bubble") },
    { key: "knock", label: phrase("Knock") },
    { key: "silent", label: phrase("Silent") },
] as const

export type SoundKey = (typeof SOUNDS)[number]["key"]

const NOTES: Record<Exclude<SoundKey, "silent">, Note[]> = {
    chime: [{ at: 0, frequency: 880, length: 0.22 }, { at: 0.12, frequency: 1318.5, length: 0.32 }],
    pop: [{ at: 0, frequency: 620, length: 0.09, wave: "triangle", volume: 0.32 }],
    ding: [{ at: 0, frequency: 1567.98, length: 0.5, volume: 0.18 }],
    bubble: [{ at: 0, frequency: 523.25, length: 0.1, wave: "triangle" }, { at: 0.08, frequency: 783.99, length: 0.14, wave: "triangle" }],
    knock: [{ at: 0, frequency: 180, length: 0.07, wave: "square", volume: 0.12 }, { at: 0.14, frequency: 180, length: 0.07, wave: "square", volume: 0.12 }],
}

const LEGACY_SOUNDS: Record<string, SoundKey> = { IM: "chime", Default: "ding", SMS: "bubble", Mail: "pop", Reminder: "knock" }

let context: AudioContext | null = null
let outputDevice = ""

export const soundKeyOf = (value: string | null | undefined): SoundKey => (SOUNDS.some((sound) => sound.key === value) ? value as SoundKey : LEGACY_SOUNDS[value ?? ""] ?? "chime")

async function audio(): Promise<AudioContext> {
    context ??= new AudioContext()
    if (context.state === "suspended") {
        await context.resume().catch(() => undefined)
    }
    return context
}

export async function useOutputDevice(deviceId: string) {
    outputDevice = deviceId
    const current = await audio()
    const withSink = current as AudioContext & { setSinkId?: (id: string) => Promise<void> }
    await withSink.setSinkId?.(deviceId).catch(() => undefined)
}

export const currentOutputDevice = () => outputDevice

function play(notes: Note[], current: AudioContext) {
    const now = current.currentTime + 0.02
    for (const note of notes) {
        const oscillator = current.createOscillator()
        const gain = current.createGain()
        oscillator.type = note.wave ?? "sine"
        oscillator.frequency.value = note.frequency
        gain.gain.setValueAtTime(0, now + note.at)
        gain.gain.linearRampToValueAtTime(note.volume ?? 0.22, now + note.at + 0.012)
        gain.gain.exponentialRampToValueAtTime(0.0001, now + note.at + note.length)
        oscillator.connect(gain).connect(current.destination)
        oscillator.start(now + note.at)
        oscillator.stop(now + note.at + note.length + 0.02)
    }
}

export async function playSound(key: SoundKey) {
    if (key === "silent") {
        return
    }
    play(NOTES[key], await audio())
}

export async function playRing() {
    play([[0, 660], [0.18, 880], [0.6, 660], [0.78, 880]].map(([at, frequency]) => ({ at, frequency, length: 0.16, volume: 0.18 })), await audio())
}

export async function playSpeakerTest() {
    play([{ at: 0, frequency: 523.25, length: 0.3 }, { at: 0.22, frequency: 659.25, length: 0.3 }, { at: 0.44, frequency: 783.99, length: 0.5 }], await audio())
}
