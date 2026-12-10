<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref } from "vue"
import { translateRecording, type CallRecording, type RecordingPart, type TranscriptLine } from "../api/calls"
import { firstProblemOf } from "../api/verba"
import { recordingAudioUrl } from "../api/media"
import { makeSeekable } from "../desktop/seekableAudio"
import { LANGUAGES, locale, t, tp } from "../i18n"
import { faLanguage, faPause, faPlay } from "../icons"
import { dayOf, timeOf } from "../state/messageText"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"
import { avatarUrlOf, verba } from "../state/verba"

defineProps<{ title: string, recordings: CallRecording[] }>()
const emit = defineEmits<{ close: [] }>()

const TOO_SHORT_SECONDS = 30
const SPEEDS = [1, 1.5, 2]

type Translated = string | string[] | TranscriptLine[]

const translations = reactive<Record<string, Translated | undefined>>({})
const showingTranslation = reactive<Record<string, boolean>>({})
const translating = reactive<Record<string, boolean>>({})
const problem = ref<string | null>(null)

const languageName = computed(() => LANGUAGES.find((language) => language.code === locale.value)?.name ?? locale.value)
const readsEnglish = computed(() => locale.value === "en")

const keyOf = (recording: CallRecording, part: RecordingPart) => `${recording.ulid}:${part}:${locale.value}`

async function toggleTranslation(recording: CallRecording, part: RecordingPart) {
    const key = keyOf(recording, part)
    if (showingTranslation[key]) {
        showingTranslation[key] = false
        return
    }
    if (!translations[key]) {
        translating[key] = true
        problem.value = null
        try {
            translations[key] = (await translateRecording(recording.ulid, part, locale.value)).content
        } catch (error) {
            problem.value = firstProblemOf(error)
            return
        } finally {
            translating[key] = false
        }
    }
    showingTranslation[key] = true
}

function shown<T extends Translated>(recording: CallRecording, part: RecordingPart, original: T): T {
    const key = keyOf(recording, part)
    return (showingTranslation[key] ? translations[key] ?? original : original) as T
}

function speakerTurns(lines: TranscriptLine[]) {
    const turns: { speaker: string, lines: TranscriptLine[] }[] = []
    for (const line of lines) {
        const last = turns[turns.length - 1]
        if (last && last.speaker === line.speaker) {
            last.lines.push(line)
        } else {
            turns.push({ speaker: line.speaker, lines: [line] })
        }
    }
    return turns
}

const speakerIdOf = (name: string) => verba.coworkers.find((coworker) => coworker.name === name)?.id ?? null

const isShowingTranslation = (recording: CallRecording, part: RecordingPart) => !!showingTranslation[keyOf(recording, part)]
const isTranslating = (recording: CallRecording, part: RecordingPart) => !!translating[keyOf(recording, part)]

function actionItem(text: string) {
    const split = text.match(/^([^:]{1,40}):\s+(.+)$/)
    return split ? { owner: split[1].trim(), task: split[2].trim() } : { owner: null, task: text }
}

const isTooShort = (recording: CallRecording) => (recording.duration_seconds ?? TOO_SHORT_SECONDS) < TOO_SHORT_SECONDS
const clock = (seconds: number) => `${Math.floor(seconds / 60)}:${String(Math.floor(seconds % 60)).padStart(2, "0")}`
const lengthOf = (seconds?: number | null) => (!seconds ? "" : seconds >= 60 ? tp("1 minute", ":count minutes", Math.round(seconds / 60)) : tp("1 second", ":count seconds", seconds))

interface Player {
    element: HTMLAudioElement | null
    source: string | null
    isLoading: boolean
    isPlaying: boolean
    at: number
    length: number
    speed: number
}

const players = reactive<Record<string, Player>>({})

function playerOf(recording: CallRecording): Player {
    players[recording.ulid] ??= { element: null, source: null, isLoading: false, isPlaying: false, at: 0, length: recording.duration_seconds ?? 0, speed: 1 }
    return players[recording.ulid]
}

const audioLoads = new Map<string, Promise<HTMLAudioElement | null>>()

function ensureAudio(recording: CallRecording): Promise<HTMLAudioElement | null> {
    const loading = audioLoads.get(recording.ulid) ?? loadAudio(recording)
    audioLoads.set(recording.ulid, loading)
    void loading.then((element) => {
        if (!element) {
            audioLoads.delete(recording.ulid)
        }
    })
    return loading
}

async function loadAudio(recording: CallRecording): Promise<HTMLAudioElement | null> {
    const player = playerOf(recording)
    if (player.element) {
        return player.element
    }
    player.isLoading = true
    problem.value = null
    try {
        player.source = await recordingAudioUrl(recording.ulid)
        const element = new Audio(player.source)
        element.playbackRate = player.speed
        let isMeasuring = true
        element.addEventListener("timeupdate", () => {
            if (!isMeasuring) {
                player.at = element.currentTime
            }
        })
        element.addEventListener("durationchange", () => (player.length = Number.isFinite(element.duration) && element.duration > 0 ? element.duration : player.length))
        element.addEventListener("play", () => (player.isPlaying = true))
        element.addEventListener("pause", () => (player.isPlaying = false))
        element.addEventListener("ended", () => (player.isPlaying = false))
        await makeSeekable(element)
        isMeasuring = false
        player.at = 0
        player.element = element
        return element
    } catch (error) {
        problem.value = firstProblemOf(error)
        return null
    } finally {
        player.isLoading = false
    }
}

async function togglePlay(recording: CallRecording) {
    const element = await ensureAudio(recording)
    if (!element) {
        return
    }
    if (element.paused) {
        await element.play().catch(() => undefined)
    } else {
        element.pause()
    }
}

async function playFrom(recording: CallRecording, seconds: number) {
    const element = await ensureAudio(recording)
    if (!element) {
        return
    }
    element.currentTime = seconds
    await element.play().catch(() => undefined)
}

async function seek(recording: CallRecording, event: Event) {
    const element = await ensureAudio(recording)
    if (element) {
        element.currentTime = Number((event.target as HTMLInputElement).value)
    }
}

function nextSpeed(recording: CallRecording) {
    const player = playerOf(recording)
    player.speed = SPEEDS[(SPEEDS.indexOf(player.speed) + 1) % SPEEDS.length]
    if (player.element) {
        player.element.playbackRate = player.speed
    }
}

const hasAudio = (recording: CallRecording) => recording.audio === "kept" && !!recording.audio_url

onBeforeUnmount(() => {
    Object.values(players).forEach((player) => {
        player.element?.pause()
        if (player.source) {
            URL.revokeObjectURL(player.source)
        }
    })
})
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog call-summary" role="dialog" :aria-label="t('Call summary')">
            <header class="summary-head">
                <h2>{{ title }}</h2>
                <button type="button" class="close" :aria-label="t('Close')" @click="emit('close')">×</button>
            </header>

            <article v-for="recording in recordings" :key="recording.ulid" class="recording">
                <p class="meta">
                    {{ dayOf(recording.started_at) }} {{ timeOf(recording.started_at) }}<template v-if="recording.duration_seconds"> · {{ lengthOf(recording.duration_seconds) }}</template><template v-if="recording.people?.length"> · {{ recording.people.map((person) => person.name).join(", ") }}</template>
                </p>

                <p v-if="recording.status !== 'done'" class="quiet">{{ recording.status === "failed" ? t("No summary could be written for this recording.") : t("Summary being written…") }}</p>
                <p v-else-if="isTooShort(recording)" class="quiet short">{{ t("Too short for a summary.") }}</p>

                <template v-else>
                    <div v-if="hasAudio(recording)" class="player">
                        <button type="button" class="play" :aria-label="playerOf(recording).isPlaying ? t('Pause the recording') : t('Play the recording')" :disabled="playerOf(recording).isLoading" @click="togglePlay(recording)">
                            <Icon :icon="playerOf(recording).isPlaying ? faPause : faPlay" />
                        </button>
                        <input class="scrubber" type="range" min="0" :max="Math.max(1, playerOf(recording).length)" step="0.1" :value="playerOf(recording).at" :aria-label="t('Position in the recording')" @input="seek(recording, $event)">
                        <span class="time">{{ clock(playerOf(recording).at) }} / {{ clock(playerOf(recording).length) }}</span>
                        <button type="button" class="speed" :aria-label="t('Playback speed')" @click="nextSpeed(recording)">{{ playerOf(recording).speed }}×</button>
                        <p v-if="recording.delete_audio_at" class="kept">{{ t("Recording kept until :date", { date: dayOf(recording.delete_audio_at) }) }}</p>
                    </div>

                    <section class="part">
                        <div class="part-head">
                            <h3>{{ t("Summary") }}</h3>
                            <span class="language">{{ isShowingTranslation(recording, "summary") ? t("Translated to :language", { language: languageName }) : t("Written in English") }}</span>
                            <button v-if="!readsEnglish" type="button" class="translate" :disabled="isTranslating(recording, 'summary')" @click="toggleTranslation(recording, 'summary')"><Icon :icon="faLanguage" /> {{ isTranslating(recording, "summary") ? t("Translating…") : isShowingTranslation(recording, "summary") ? t("Show original") : t("Translate") }}</button>
                        </div>
                        <p class="summary-text">{{ shown(recording, "summary", recording.summary?.summary ?? "") }}</p>
                    </section>

                    <section class="part">
                        <div class="part-head">
                            <h3>{{ t("Decisions") }}</h3>
                            <span class="language">{{ isShowingTranslation(recording, "decisions") ? t("Translated to :language", { language: languageName }) : t("Written in English") }}</span>
                            <button v-if="!readsEnglish && recording.summary?.decisions?.length" type="button" class="translate" :disabled="isTranslating(recording, 'decisions')" @click="toggleTranslation(recording, 'decisions')"><Icon :icon="faLanguage" /> {{ isTranslating(recording, "decisions") ? t("Translating…") : isShowingTranslation(recording, "decisions") ? t("Show original") : t("Translate") }}</button>
                        </div>
                        <ul v-if="recording.summary?.decisions?.length" class="decisions">
                            <li v-for="(decision, index) in shown(recording, 'decisions', recording.summary.decisions)" :key="index">{{ decision }}</li>
                        </ul>
                        <p v-else class="quiet">{{ t("No decisions were made.") }}</p>
                    </section>

                    <section class="part">
                        <div class="part-head">
                            <h3>{{ t("Action items") }}<template v-if="recording.summary?.action_items?.length"> · {{ recording.summary.action_items.length }}</template></h3>
                            <span class="language">{{ isShowingTranslation(recording, "action_items") ? t("Translated to :language", { language: languageName }) : t("Written in English") }}</span>
                            <button v-if="!readsEnglish && recording.summary?.action_items?.length" type="button" class="translate" :disabled="isTranslating(recording, 'action_items')" @click="toggleTranslation(recording, 'action_items')"><Icon :icon="faLanguage" /> {{ isTranslating(recording, "action_items") ? t("Translating…") : isShowingTranslation(recording, "action_items") ? t("Show original") : t("Translate") }}</button>
                        </div>
                        <ul v-if="recording.summary?.action_items?.length" class="actions">
                            <li v-for="(item, index) in shown(recording, 'action_items', recording.summary.action_items).map(actionItem)" :key="index">
                                <span class="task">{{ item.task }}</span>
                                <span class="owner" :class="{ unassigned: !item.owner }">{{ item.owner ?? t("Not assigned") }}</span>
                            </li>
                        </ul>
                        <p v-else class="quiet">{{ t("No action items.") }}</p>
                    </section>
                </template>

                <section v-if="recording.transcript?.length" class="transcript">
                    <div class="transcript-head">
                        <span>{{ t("Transcript") }}</span>
                        <span class="language">{{ isShowingTranslation(recording, "transcript") ? t("Translated to :language", { language: languageName }) : t("As spoken") }}</span>
                        <button type="button" class="translate" :disabled="isTranslating(recording, 'transcript')" @click="toggleTranslation(recording, 'transcript')"><Icon :icon="faLanguage" /> {{ isTranslating(recording, "transcript") ? t("Translating…") : isShowingTranslation(recording, "transcript") ? t("Show original") : t("Translate") }}</button>
                    </div>
                    <div class="turns">
                        <div v-for="(turn, turnIndex) in speakerTurns(shown(recording, 'transcript', recording.transcript))" :key="turnIndex" class="turn">
                            <PersonAvatar :name="turn.speaker" :url="avatarUrlOf(speakerIdOf(turn.speaker))" :colour-id="speakerIdOf(turn.speaker) ?? 0" :size="32" :radius="999" />
                            <div class="turn-body">
                                <strong class="speaker">{{ turn.speaker }}</strong>
                                <p v-for="(line, lineIndex) in turn.lines" :key="lineIndex" class="said">
                                    <button v-if="hasAudio(recording)" type="button" class="at" :title="t('Play from here')" @click="playFrom(recording, line.at)">{{ clock(line.at) }}</button>
                                    <span v-else class="at plain">{{ clock(line.at) }}</span>
                                    <span>{{ line.text }}</span>
                                </p>
                            </div>
                        </div>
                    </div>
                    <p v-if="hasAudio(recording)" class="quiet hint">{{ t("Click a time to play the recording from there.") }}</p>
                </section>
            </article>

            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions"><button type="button" class="button" @click="emit('close')">{{ t("Close") }}</button></div>
        </section>
    </div>
</template>

<style scoped>
.call-summary {
    width: min(680px, 94vw);
    gap: 18px;
}

.summary-head {
    display: flex;
    align-items: center;
    gap: 12px;
}

.summary-head h2 {
    flex: 1;
    margin: 0;
}

.close {
    width: 32px;
    height: 32px;
    border: 0;
    border-radius: 8px;
    background: var(--surface-soft);
    color: var(--chat-text);
    font-size: 18px;
}

.recording {
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding-bottom: 18px;
    border-bottom: 1px solid var(--chat-line);
}

.recording:last-of-type {
    border-bottom: 0;
}

.meta,
.quiet,
.language,
.kept,
.hint {
    margin: 0;
    font-size: 12.5px;
    color: var(--chat-muted);
}

.short {
    padding: 10px 14px;
    border: 1px dashed var(--chat-line);
    border-radius: 10px;
}

.player {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    border-radius: 14px;
    background: var(--surface-soft);
}

.play {
    width: 40px;
    height: 40px;
    flex: none;
    border: 0;
    border-radius: 50%;
    background: var(--desk-accent);
    color: var(--desk-accent-text);
    display: grid;
    place-items: center;
}

.scrubber {
    flex: 1;
    min-width: 120px;
    accent-color: var(--desk-accent);
}

.time {
    font-size: 12px;
    font-variant-numeric: tabular-nums;
    color: var(--chat-muted);
}

.speed {
    height: 28px;
    padding: 0 9px;
    border: 1px solid var(--chat-line);
    border-radius: 8px;
    background: var(--surface);
    color: var(--chat-text);
    font-size: 12px;
    font-weight: 800;
}

.kept {
    flex-basis: 100%;
}

.part {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.part-head {
    display: flex;
    align-items: center;
    gap: 10px;
}

.part-head h3 {
    margin: 0;
    font-size: 11.5px;
    font-weight: 900;
    letter-spacing: 0.07em;
    text-transform: uppercase;
    color: var(--desk-accent);
}

.part-head .language {
    flex: 1;
}

.translate {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 28px;
    padding: 0 10px;
    border: 1px solid var(--chat-line);
    border-radius: 8px;
    background: var(--surface);
    color: var(--desk-accent);
    font-size: 12px;
    font-weight: 700;
}

.summary-text {
    margin: 0;
    font-size: 14.5px;
    line-height: 1.55;
    white-space: pre-wrap;
}

.decisions,
.actions {
    margin: 0;
    padding: 0;
    list-style: none;
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.decisions li {
    padding-left: 18px;
    position: relative;
    font-size: 14px;
}

.decisions li::before {
    content: "✓";
    position: absolute;
    left: 0;
    color: #16a34a;
}

.actions li {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 12px;
    border-radius: 10px;
    background: var(--surface-soft);
    font-size: 14px;
}

.task {
    flex: 1;
}

.owner {
    flex: none;
    font-size: 11.5px;
    font-weight: 700;
    padding: 3px 9px;
    border-radius: 999px;
    background: color-mix(in srgb, var(--desk-accent) 14%, var(--surface));
    color: var(--desk-accent);
}

.owner.unassigned {
    background: var(--surface);
    color: var(--chat-muted);
    border: 1px solid var(--chat-line);
}

.transcript-head {
    display: flex;
    align-items: center;
    gap: 10px;
    font-weight: 700;
}

.transcript-head .language {
    flex: 1;
    font-weight: 400;
}

.transcript ol {
    margin: 10px 0 0;
    padding: 0;
    list-style: none;
    display: flex;
    flex-direction: column;
    gap: 6px;
    font-size: 13.5px;
}

.turns {
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-top: 10px;
}

.turn {
    display: flex;
    gap: 10px;
    align-items: flex-start;
}

.turn-body {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.speaker {
    font-size: 13.5px;
}

.said {
    display: flex;
    gap: 10px;
    align-items: baseline;
    margin: 0;
    font-size: 14px;
    line-height: 1.45;
}

.said .at {
    width: 36px;
    text-align: left;
}

.at {
    flex: none;
    border: 0;
    background: transparent;
    padding: 0;
    color: var(--desk-accent);
    font-variant-numeric: tabular-nums;
    font-size: 12.5px;
}

.at.plain {
    color: var(--chat-muted);
}

.problem {
    margin: 0;
    color: #dc2626;
    font-size: 13px;
}
</style>
