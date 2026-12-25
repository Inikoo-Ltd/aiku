<!--
  - Author Louis Perez
  - Created on 03-12-2026-16h-20m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script lang="ts">
import type { Image as ImageProxy } from "@/types/Image"

export type CallSummaryPerson = { id?: number; name: string; avatar: ImageProxy | null }

export type CallSummaryRecording = {
    ulid: string
    status: "starting" | "recording" | "stopped" | "processing" | "done" | "failed"
    title: string | null
    started_by: string
    started_at: string
    duration_seconds: number | null
    people: CallSummaryPerson[]
    summary: { summary?: string; decisions?: string[]; action_items?: string[] } | null
    transcript: { at: number; speaker: string; text: string }[]
    audio: "deleted" | "kept" | "pending"
    delete_audio_at: string | null
    audio_url: string | null
    missing_speakers: string[]
}

const FILLER_LINES = ["you", "thank you", "thanks", "bye"]
</script>

<script setup lang="ts">
import { computed, ref } from "vue"
import { useScrollArrows } from "@/Composables/useScrollArrows"
import ScrollFadeArrow from "@/Components/Utils/ScrollFadeArrow.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCheck, faCheckCircle, faClipboardList, faFileAlt, faGavel, faPlay, faUser } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import Image from "@/Common/Components/Image.vue"
import StaffProfileTrigger from "@/Components/Messaging/StaffProfileTrigger.vue"
import { nameFor } from "@/Composables/useStaffNicknames"
import ToggleSwitch from "primevue/toggleswitch"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"

library.add(faCheck, faCheckCircle, faClipboardList, faFileAlt, faGavel, faPlay, faUser)

const props = defineProps<{
    recording: CallSummaryRecording
    showTitle?: boolean
}>()

const showAllLines = ref(false)
const audio = ref<HTMLAudioElement | null>(null)

const isWaiting = computed(() => ["starting", "recording", "stopped", "processing"].includes(props.recording.status))
const avatarOf = (name: string) => props.recording.people.find((person) => person.name === name)?.avatar ?? null
const idOf = (name: string | null) => (name ? props.recording.people.find((person) => person.name === name)?.id ?? null : null)
const isGuest = (speaker: string) => speaker.endsWith("(guest)")
const speakerName = (speaker: string) => speaker.replace(/\s*\(guest\)$/, "")
const initial = (name: string) => name.trim().charAt(0).toUpperCase()

const peopleStrip = ref<HTMLElement | null>(null)
const { canScrollLeft: peopleLeft, canScrollRight: peopleRight, scrollBy: scrollPeople } = useScrollArrows(peopleStrip)

const isFiller = (text: string) => FILLER_LINES.includes(text.toLowerCase().replace(/[^\p{L}\s]/gu, "").trim())
const fillerCount = computed(() => props.recording.transcript.filter((line) => isFiller(line.text)).length)

const turns = computed(() => {
    const groups: { speaker: string; at: number; lines: { at: number; text: string }[] }[] = []
    for (const line of props.recording.transcript) {
        if (!showAllLines.value && isFiller(line.text)) continue
        const last = groups[groups.length - 1]
        if (last?.speaker === line.speaker) last.lines.push({ at: line.at, text: line.text })
        else groups.push({ speaker: line.speaker, at: line.at, lines: [{ at: line.at, text: line.text }] })
    }
    return groups
})

const actionItems = computed(() => (props.recording.summary?.action_items ?? []).map((item) => {
    const split = item.indexOf(": ")
    return split > 0 && split < 60 ? { who: item.slice(0, split), what: item.slice(split + 2) } : { who: null, what: item }
}))

const clock = (seconds: number) => {
    const hours = Math.floor(seconds / 3600)
    const rest = `${String(Math.floor((seconds % 3600) / 60)).padStart(2, "0")}:${String(seconds % 60).padStart(2, "0")}`
    return hours ? `${hours}:${rest}` : rest
}

const playFrom = (seconds: number) => {
    if (!audio.value) return
    audio.value.currentTime = seconds
    audio.value.play().catch(() => undefined)
}
</script>

<template>
    <article class="call-summary space-y-4 text-[13px] text-[var(--summary-text)]">
        <header class="space-y-2">
            <h2 v-if="showTitle && recording.title" class="text-base font-semibold text-[var(--summary-strong)]">{{ recording.title }}</h2>
            <p class="text-xs">
                {{ useFormatTime(recording.started_at, { formatTime: "EEE, d MMM yyyy · HH:mm" }) }}
                <template v-if="recording.duration_seconds"> · {{ ctrans(":minutes min", { minutes: String(Math.max(1, Math.round(recording.duration_seconds / 60))) }) }}</template>
            </p>
            <div v-if="recording.people.length" class="relative isolate">
                <div ref="peopleStrip" class="flex items-center gap-1.5 overflow-x-auto py-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" :aria-label="ctrans(':count people in the call', { count: String(recording.people.length) })">
                    <StaffProfileTrigger v-for="person in recording.people" :key="person.name" :user-id="person.id" class="shrink-0">
                        <span class="inline-flex items-center gap-2 whitespace-nowrap rounded-full bg-[var(--summary-chip)] py-1 pl-1 pr-3 text-[13px] text-[var(--summary-strong)]">
                            <span class="flex h-6 w-6 items-center justify-center overflow-hidden rounded-full bg-[var(--summary-chip-strong)] text-[11px] font-semibold">
                                <Image v-if="person.avatar" :src="person.avatar" :alt="person.name" image-cover />
                                <template v-else>{{ initial(person.name) }}</template>
                            </span>
                            {{ nameFor(person.id, person.name) }}
                        </span>
                    </StaffProfileTrigger>
                </div>
                <ScrollFadeArrow direction="left" tone="desk" rounded :visible="peopleLeft" @click="scrollPeople(-1)" />
                <ScrollFadeArrow direction="right" tone="desk" rounded :visible="peopleRight" @click="scrollPeople(1)" />
            </div>
        </header>

        <p v-if="isWaiting" class="rounded-lg border border-[var(--summary-border)] bg-[var(--summary-card)] px-4 py-3">{{ ctrans("The summary is being written. It shows here once it is ready.") }}</p>
        <p v-else-if="recording.status === 'failed'" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-red-700">{{ ctrans("No summary for this call: the recording could not be transcribed.") }}</p>

        <section v-if="recording.audio_url" class="rounded-lg border border-[var(--summary-border)] bg-[var(--summary-card)] px-4 py-3">
            <audio ref="audio" :src="recording.audio_url" controls preload="metadata" class="h-9 w-full" />
            <p v-if="recording.delete_audio_at" class="mt-1 text-xs">{{ ctrans("The audio is kept until :date, then deleted.", { date: useFormatTime(recording.delete_audio_at) }) }}</p>
        </section>

        <template v-if="recording.summary">
            <section class="rounded-lg border border-[var(--summary-border)] bg-[var(--summary-card)] px-4 py-3">
                <h3 class="mb-1.5 flex items-center gap-x-2 font-semibold text-[var(--summary-strong)]"><FontAwesomeIcon icon="fal fa-file-alt" fixed-width aria-hidden="true" />{{ ctrans("Summary") }}</h3>
                <p class="whitespace-pre-line leading-relaxed">{{ recording.summary.summary }}</p>
            </section>

            <section v-if="recording.summary.decisions?.length" class="rounded-lg border border-[var(--summary-border)] bg-[var(--summary-card)] px-4 py-3">
                <h3 class="mb-1.5 flex items-center gap-x-2 font-semibold text-[var(--summary-strong)]"><FontAwesomeIcon icon="fal fa-gavel" fixed-width aria-hidden="true" />{{ ctrans("Decisions") }}</h3>
                <ul class="space-y-1">
                    <li v-for="(decision, index) in recording.summary.decisions" :key="index" class="flex gap-x-2">
                        <FontAwesomeIcon icon="fal fa-check" class="mt-0.5 shrink-0 text-green-600" fixed-width aria-hidden="true" /><span>{{ decision }}</span>
                    </li>
                </ul>
            </section>

            <section v-if="actionItems.length" class="rounded-lg border border-[var(--summary-border)] bg-[var(--summary-card)] px-4 py-3">
                <h3 class="mb-1.5 flex items-center gap-x-2 font-semibold text-[var(--summary-strong)]"><FontAwesomeIcon icon="fal fa-clipboard-list" fixed-width aria-hidden="true" />{{ ctrans("Action items") }}</h3>
                <ul class="space-y-2">
                    <li v-for="(item, index) in actionItems" :key="index" class="flex items-start gap-x-2">
                        <StaffProfileTrigger :user-id="idOf(item.who)" class="shrink-0">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center overflow-hidden rounded-full bg-[var(--summary-chip-strong)] text-[10px] font-semibold text-[var(--summary-strong)]">
                                <Image v-if="item.who && avatarOf(item.who)" :src="avatarOf(item.who)!" :alt="item.who" image-cover />
                                <template v-else-if="item.who">{{ initial(item.who) }}</template>
                                <FontAwesomeIcon v-else icon="fal fa-check-circle" fixed-width aria-hidden="true" />
                            </span>
                        </StaffProfileTrigger>
                        <span class="pt-0.5"><StaffProfileTrigger v-if="item.who" :user-id="idOf(item.who)"><span class="font-semibold text-[var(--summary-strong)]" :class="idOf(item.who) && 'hover:underline'">{{ item.who }}</span></StaffProfileTrigger><template v-if="item.who"> · </template>{{ item.what }}</span>
                    </li>
                </ul>
            </section>
        </template>

        <p v-if="recording.missing_speakers.length" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-amber-800">
            {{ ctrans("Could not record :names, so what they said is not in the transcript or the summary.", { names: recording.missing_speakers.join(", ") }) }}
        </p>

        <section v-if="recording.transcript.length" class="rounded-lg border border-[var(--summary-border)] bg-[var(--summary-card)] px-4 py-3">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <h3 class="flex items-center gap-x-2 font-semibold text-[var(--summary-strong)]"><FontAwesomeIcon icon="fal fa-file-alt" fixed-width aria-hidden="true" />{{ ctrans("Transcript") }}</h3>
                <label v-if="fillerCount" class="flex items-center gap-x-2 text-xs">
                    <ToggleSwitch v-model="showAllLines" class="scale-75" />
                    {{ ctrans("Show all lines (:count hidden)", { count: String(fillerCount) }) }}
                </label>
            </div>
            <div class="space-y-3">
                <div v-for="(turn, index) in turns" :key="index" class="flex gap-x-2.5">
                    <StaffProfileTrigger :user-id="idOf(turn.speaker)" class="mt-0.5 shrink-0 self-start">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center overflow-hidden rounded-full bg-[var(--summary-chip-strong)] text-[11px] font-semibold text-[var(--summary-strong)]">
                            <Image v-if="avatarOf(turn.speaker)" :src="avatarOf(turn.speaker)!" :alt="turn.speaker" image-cover />
                            <template v-else>{{ initial(speakerName(turn.speaker)) }}</template>
                        </span>
                    </StaffProfileTrigger>
                    <div class="min-w-0 flex-1">
                        <p class="flex items-baseline gap-x-2">
                            <StaffProfileTrigger :user-id="idOf(turn.speaker)"><span class="font-semibold text-[var(--summary-strong)]" :class="idOf(turn.speaker) && 'hover:underline'">{{ speakerName(turn.speaker) }}</span></StaffProfileTrigger>
                            <span v-if="isGuest(turn.speaker)" class="rounded bg-[var(--summary-chip)] px-1.5 text-[10px] uppercase tracking-wide">{{ ctrans("Guest") }}</span>
                        </p>
                        <p v-for="(line, lineIndex) in turn.lines" :key="lineIndex" class="flex gap-x-2 leading-relaxed">
                            <button
                                v-if="recording.audio_url"
                                type="button"
                                class="shrink-0 tabular-nums text-xs opacity-60 hover:text-[var(--app-accent)] hover:opacity-100"
                                v-tooltip="ctrans('Play from here')"
                                @click="playFrom(line.at)">{{ clock(line.at) }}</button>
                            <span v-else class="shrink-0 tabular-nums text-xs opacity-60">{{ clock(line.at) }}</span>
                            <span class="min-w-0 break-words">{{ line.text }}</span>
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <p class="text-xs opacity-80">
            <template v-if="recording.audio === 'deleted'">{{ ctrans("The audio was deleted once the transcript was saved.") }}</template>
            {{ ctrans("Recorded by :name. Only the people in the call can see this.", { name: recording.started_by }) }}
        </p>
    </article>
</template>

<style scoped>
.call-summary {
    --summary-text: var(--desk-text, theme('textColor.gray.600'));
    --summary-strong: var(--desk-strong, var(--tone-ink, #111827));
    --summary-border: var(--desk-border, var(--tone-line, #e5e7eb));
    --summary-card: var(--desk-card, transparent);
    --summary-chip: var(--desk-chip, var(--tone-fill, #f3f4f6));
    --summary-chip-strong: var(--desk-chip-strong, var(--tone-fill-strong, #e5e7eb));
}
</style>
