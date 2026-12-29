<script setup lang="ts">
import { computed, onMounted, ref } from "vue"
import type { Avatar, HomeFeed, HomePerson, HomeStory } from "../api/types"
import { firstProblemOf, loadHome } from "../api/verba"
import { localeTag, phrase, t } from "../i18n"
import { faArrowRight, faBox, faBullhorn, faCake, faChartLine, faChevronDown, faCommentDots, faGift, faNewspaper, faPencil, faPenToSquare, faPhone, faSearch, faUsers, faVideo, faWarehouse } from "../icons"
import { session } from "../session/session"
import { startCallIn } from "../state/calls"
import { openVerbaLink } from "../state/links"
import { peopleWithDraft } from "../state/sidebar"
import { presenceClass, startChatWith, openTarget, verba, personName } from "../state/verba"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"
import NewChatDialog from "./NewChatDialog.vue"
import NewDeskDialog from "./NewDeskDialog.vue"
import NewMeetingDialog from "./NewMeetingDialog.vue"
import PersonAvatar from "./PersonAvatar.vue"

type CallKind = "voice" | "video"

const CATEGORY = {
    celebration: { label: phrase("Celebration"), icon: faCake, tone: "pink" },
    product: { label: phrase("Product"), icon: faBox, tone: "amber" },
    people: { label: phrase("People"), icon: faUsers, tone: "violet" },
    announcement: { label: phrase("Announcement"), icon: faBullhorn, tone: "sky" },
    ops: { label: phrase("Operations"), icon: faWarehouse, tone: "teal" },
    sales: { label: phrase("Sales"), icon: faChartLine, tone: "green" },
    other: { label: phrase("News"), icon: faNewspaper, tone: "grey" },
} as const

const feed = ref<HomeFeed | null>(null)
const problem = ref<string | null>(null)
const filter = ref("all")
const peopleQuery = ref("")
const isNewChatOpen = ref(false)
const isNewDeskOpen = ref(false)
const isNewMeetingOpen = ref(false)
const pickKind = ref<CallKind | null>(null)
const pickAnchor = ref<HTMLElement | null>(null)
const pickQuery = ref("")
const callProblem = ref<string | null>(null)

const categoryOf = (story: HomeStory) => (story.category in CATEGORY ? (story.category as keyof typeof CATEGORY) : "other")
const detailsOf = (story: HomeStory) => CATEGORY[categoryOf(story)]

const today = computed(() => new Intl.DateTimeFormat(localeTag(), { weekday: "long", day: "numeric", month: "long" }).format(new Date()))
const greeting = computed(() => {
    const hour = new Date().getHours()
    const name = (session.user?.name ?? "").split(" ")[0]
    return hour < 12 ? t("Good morning, :name", { name }) : hour < 18 ? t("Good afternoon, :name", { name }) : t("Good evening, :name", { name })
})

const stories = computed(() => feed.value?.stories ?? [])
const filters = computed(() => {
    const counts = stories.value.reduce<Record<string, number>>((carry, story) => {
        const key = categoryOf(story)
        carry[key] = (carry[key] ?? 0) + 1
        return carry
    }, {})
    return [
        { value: "all", label: t("All"), icon: null, count: stories.value.length },
        ...Object.keys(counts).map((key) => ({ value: key, label: t(CATEGORY[key as keyof typeof CATEGORY].label), icon: CATEGORY[key as keyof typeof CATEGORY].icon, count: counts[key] })),
    ]
})
const shown = computed(() => stories.value.filter((story) => filter.value === "all" || categoryOf(story) === filter.value))
const celebrations = computed(() => shown.value.filter((story) => story.category === "celebration"))
const featured = computed(() => shown.value.filter((story) => story.category !== "celebration" && story.importance >= 4))
const others = computed(() => shown.value.filter((story) => story.category !== "celebration" && story.importance < 4))

const avatarUrl = (avatar: string | Avatar | null | undefined) => (typeof avatar === "string" ? avatar : avatar?.original ?? null)
const imageUrl = (image: string | Avatar | null | undefined) => (typeof image === "string" ? image : image?.original_2x ?? image?.original ?? null)

function ago(iso: string) {
    const seconds = Math.round((new Date(iso).getTime() - Date.now()) / 1000)
    const steps: [Intl.RelativeTimeFormatUnit, number][] = [["year", 31_536_000], ["month", 2_592_000], ["week", 604_800], ["day", 86_400], ["hour", 3_600], ["minute", 60]]
    const format = new Intl.RelativeTimeFormat(localeTag(), { numeric: "auto" })
    for (const [unit, size] of steps) {
        if (Math.abs(seconds) >= size) {
            return format.format(Math.round(seconds / size), unit)
        }
    }
    return format.format(0, "minute")
}

const placeLine = (story: HomeStory) => [story.where, ago(story.happened_at)].filter(Boolean).join(" · ")

const foundPeople = computed(() => {
    const text = peopleQuery.value.trim().toLowerCase()
    return text ? verba.coworkers.filter((coworker) => coworker.id !== verba.myId && coworker.name.toLowerCase().includes(text)).slice(0, 8) : null
})

const pickPeople = computed(() => {
    const text = pickQuery.value.trim().toLowerCase()
    if (!text) {
        const known = [...(feed.value?.starred ?? []), ...(feed.value?.people ?? [])]
        return known.filter((person, index) => known.findIndex((other) => other.user_id === person.user_id) === index).slice(0, 8).map((person) => ({ id: person.user_id, name: personName(person.user_id, person.name), avatar: avatarUrl(person.avatar) }))
    }
    return verba.coworkers.filter((coworker) => coworker.id !== verba.myId && (coworker.name.toLowerCase().includes(text) || personName(coworker.id, coworker.name).toLowerCase().includes(text))).slice(0, 8).map((coworker) => ({ id: coworker.id, name: personName(coworker.id, coworker.name), avatar: coworker.avatar?.original ?? null }))
})

const canCall = computed(() => !!verba.settings?.calls_enabled)
const canCreateDesks = computed(() => !!verba.settings?.is_verba_admin)

function openPicker(kind: CallKind, event: MouseEvent) {
    pickAnchor.value = event.currentTarget as HTMLElement
    pickQuery.value = ""
    pickKind.value = kind
}

async function callPerson(userId: number, kind: CallKind) {
    pickKind.value = null
    callProblem.value = null
    try {
        await startChatWith([verba.myId, userId])
        const target = verba.active
        if (target?.kind === "verba") {
            await startCallIn(target.ulid, kind)
        }
    } catch (error) {
        callProblem.value = firstProblemOf(error)
    }
}

const callKnown = (person: HomePerson, kind: CallKind) => {
    callProblem.value = null
    return startCallIn(person.conversation_ulid, kind).catch((error) => (callProblem.value = firstProblemOf(error)))
}

const messagePerson = (userId: number) => startChatWith([verba.myId, userId]).catch((error) => (callProblem.value = firstProblemOf(error)))

onMounted(async () => {
    try {
        feed.value = await loadHome()
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
})
</script>

<template>
    <main class="home">
        <div class="page">
            <header>
                <div class="today">{{ today }}</div>
                <h1>{{ greeting }}</h1>
            </header>

            <section class="actions">
                <button type="button" class="action" @click="isNewChatOpen = true"><Icon :icon="faPenToSquare" class="accent" /> {{ t("New Verb") }}</button>
                <button type="button" class="action" @click="isNewDeskOpen = true"><Icon :icon="faUsers" class="accent" /> {{ canCreateDesks ? t("New V·Desk") : t("Browse V·Desks") }}<Icon v-if="canCreateDesks" :icon="faChevronDown" class="chevron" /></button>
                <span class="divider" aria-hidden="true" />
                <button type="button" class="action" :disabled="!canCall" :title="canCall ? undefined : t('Calls are turned off on this aiku server')" @click="openPicker('voice', $event)"><Icon :icon="faPhone" class="go" /> {{ t("Call") }}</button>
                <button type="button" class="action" :disabled="!canCall" :title="canCall ? undefined : t('Calls are turned off on this aiku server')" @click="openPicker('video', $event)"><Icon :icon="faVideo" class="go" /> {{ t("Video call") }}</button>
                <button type="button" class="action" :disabled="!canCall" @click="isNewMeetingOpen = true"><Icon :icon="faUsers" class="go" /> {{ t("New meeting") }}</button>
            </section>
            <p v-if="callProblem" class="problem" role="alert">{{ callProblem }}</p>

            <div class="layout">
                <section class="main">
                    <div class="section-head">
                        <div>
                            <h2>{{ t("Highlights") }}</h2>
                            <p class="subtitle">{{ t("News from your chats and channels this week") }}</p>
                        </div>
                        <div v-if="filters.length > 2" class="tabs" role="tablist" :aria-label="t('Filter highlights')">
                            <button v-for="option in filters" :key="option.value" type="button" role="tab" :aria-selected="filter === option.value" :class="{ active: filter === option.value }" @click="filter = option.value">
                                <Icon v-if="option.icon" :icon="option.icon" /> {{ option.label }} <span class="count">{{ option.count }}</span>
                            </button>
                        </div>
                    </div>

                    <p v-if="problem" class="problem">{{ problem }}</p>
                    <div v-else-if="!feed" class="skeletons" :aria-label="t('Loading')">
                        <span class="skeleton" style="height: 170px" />
                        <span class="skeleton" style="height: 120px" />
                        <span class="skeleton" style="height: 120px" />
                    </div>
                    <div v-else-if="!stories.length" class="empty">
                        <Icon :icon="faNewspaper" class="empty-icon" />
                        <span>{{ t("No news this week yet") }}</span>
                    </div>

                    <div v-else class="stories">
                        <button v-for="story in featured" :key="story.id" type="button" class="featured" @click="openVerbaLink(story.url)">
                            <img v-if="imageUrl(story.image)" :src="imageUrl(story.image)!" alt="" class="featured-image">
                            <span class="featured-body">
                                <span class="meta">
                                    <span class="tag" :class="detailsOf(story).tone"><Icon :icon="detailsOf(story).icon" /> {{ t(detailsOf(story).label) }}</span>
                                    <span class="tag important">{{ t("Important") }}</span>
                                    <span class="where">{{ placeLine(story) }}</span>
                                </span>
                                <strong class="headline">{{ story.headline }}</strong>
                                <span v-if="story.blurb" class="blurb">{{ story.blurb }}</span>
                                <span class="featured-foot">
                                    <span class="author"><PersonAvatar :name="story.author ?? story.headline" :url="avatarUrl(story.avatar)" :size="24" /> {{ story.author }}</span>
                                    <span class="open">{{ t("Open thread") }} <Icon :icon="faArrowRight" /></span>
                                </span>
                            </span>
                        </button>

                        <div v-if="others.length" class="list">
                            <button v-for="story in others" :key="story.id" type="button" class="row" @click="openVerbaLink(story.url)">
                                <span class="row-body">
                                    <span class="meta">
                                        <span class="tag" :class="detailsOf(story).tone"><Icon :icon="detailsOf(story).icon" /> {{ t(detailsOf(story).label) }}</span>
                                        <span class="where">{{ placeLine(story) }}</span>
                                    </span>
                                    <strong class="row-headline">{{ story.headline }}</strong>
                                    <span v-if="story.blurb" class="blurb">{{ story.blurb }}</span>
                                    <span class="author small"><PersonAvatar :name="story.author ?? story.headline" :url="avatarUrl(story.avatar)" :size="20" /> {{ story.author }}</span>
                                </span>
                                <img v-if="imageUrl(story.image)" :src="imageUrl(story.image)!" alt="" class="row-image">
                            </button>
                        </div>

                        <section v-if="celebrations.length" class="celebrations">
                            <span class="tag pink"><Icon :icon="faCake" /> {{ t("Celebrations") }}</span>
                            <div class="celebration-grid">
                                <div v-for="story in celebrations" :key="story.id" class="celebration">
                                    <PersonAvatar :name="story.author ?? story.headline" :url="avatarUrl(story.avatar)" :size="36" />
                                    <span class="celebration-text">
                                        <strong :title="story.headline">{{ story.headline }}</strong>
                                        <span>{{ [story.author, placeLine(story)].filter(Boolean).join(" · ") }}</span>
                                    </span>
                                    <button type="button" class="action small" @click="openVerbaLink(story.url)"><Icon :icon="faGift" class="pink-icon" /> {{ t("Send wishes") }}</button>
                                </div>
                            </div>
                        </section>

                        <p v-if="!shown.length" class="nothing">{{ t("Nothing in this category this week") }}</p>
                    </div>
                </section>

                <aside class="side">
                    <section class="panel">
                        <h2>{{ t("People") }}</h2>
                        <label class="search">
                            <Icon :icon="faSearch" />
                            <input v-model="peopleQuery" :placeholder="t('Find anyone in the company')" :aria-label="t('Find anyone in the company')">
                        </label>

                        <template v-if="foundPeople">
                            <p v-if="!foundPeople.length" class="quiet">{{ t("Nobody found") }}</p>
                            <div v-for="person in foundPeople" :key="`f${person.id}`" class="person">
                                <button type="button" class="person-main" :title="t('Message :name', { name: personName(person.id, person.name) })" @click="messagePerson(person.id)">
                                    <span class="avatar"><PersonAvatar :name="personName(person.id, person.name)" :url="person.avatar?.original" :colour-id="person.id" :size="32" /><span class="presence" :class="presenceClass(person.id)" /></span>
                                    <span class="name">{{ personName(person.id, person.name) }}</span>
                                    <span v-if="peopleWithDraft.has(person.id)" class="draft-pencil" role="img" :title="t('Draft')" :aria-label="t('Draft')"><Icon :icon="faPencil" /></span>
                                </button>
                                <button type="button" class="tool" :title="t('Message :name', { name: personName(person.id, person.name) })" :aria-label="t('Message :name', { name: personName(person.id, person.name) })" @click="messagePerson(person.id)"><Icon :icon="faCommentDots" /></button>
                                <button v-if="canCall" type="button" class="tool" :title="t('Call :name', { name: personName(person.id, person.name) })" :aria-label="t('Call :name', { name: personName(person.id, person.name) })" @click="callPerson(person.id, 'voice')"><Icon :icon="faPhone" /></button>
                                <button v-if="canCall" type="button" class="tool" :title="t('Video call :name', { name: personName(person.id, person.name) })" :aria-label="t('Video call :name', { name: personName(person.id, person.name) })" @click="callPerson(person.id, 'video')"><Icon :icon="faVideo" /></button>
                            </div>
                        </template>

                        <template v-else-if="feed">
                            <template v-for="group in [{ key: 'starred', title: t('Starred'), list: feed.starred }, { key: 'recent', title: t('Recent'), list: feed.people }]" :key="group.key">
                                <template v-if="group.list.length">
                                    <h3>{{ group.title }}</h3>
                                    <div v-for="person in group.list" :key="group.key + person.conversation_ulid" class="person">
                                        <button type="button" class="person-main" @click="openTarget({ kind: 'verba', ulid: person.conversation_ulid })">
                                            <span class="avatar"><PersonAvatar :name="personName(person.user_id, person.name)" :url="avatarUrl(person.avatar)" :colour-id="person.user_id" :size="32" /><span class="presence" :class="presenceClass(person.user_id)" /></span>
                                            <span class="name">{{ personName(person.user_id, person.name) }}</span>
                                            <span v-if="peopleWithDraft.has(person.user_id)" class="draft-pencil" role="img" :title="t('Draft')" :aria-label="t('Draft')"><Icon :icon="faPencil" /></span>
                                        </button>
                                        <button v-if="canCall" type="button" class="tool" :title="t('Call :name', { name: personName(person.user_id, person.name) })" :aria-label="t('Call :name', { name: personName(person.user_id, person.name) })" @click="callKnown(person, 'voice')"><Icon :icon="faPhone" /></button>
                                        <button v-if="canCall" type="button" class="tool" :title="t('Video call :name', { name: personName(person.user_id, person.name) })" :aria-label="t('Video call :name', { name: personName(person.user_id, person.name) })" @click="callKnown(person, 'video')"><Icon :icon="faVideo" /></button>
                                    </div>
                                </template>
                            </template>
                            <p v-if="!feed.starred.length && !feed.people.length" class="quiet">{{ t("People you message will show here") }}</p>
                        </template>
                        <div v-else class="skeletons">
                            <span v-for="index in 4" :key="index" class="skeleton" style="height: 34px" />
                        </div>
                    </section>
                </aside>
            </div>
        </div>

        <FloatingLayer v-if="pickKind" :anchor="pickAnchor" @close="pickKind = null">
            <div class="picker">
                <input v-model="pickQuery" class="picker-input" :placeholder="t('Type a name')" :aria-label="t('Type a name')" autofocus>
                <p v-if="!pickPeople.length" class="quiet">{{ t("Nobody found") }}</p>
                <button v-for="person in pickPeople" :key="person.id" type="button" class="picker-row" @click="callPerson(person.id, pickKind!)">
                    <span class="avatar"><PersonAvatar :name="person.name" :url="person.avatar" :colour-id="person.id" :size="28" /><span class="presence" :class="presenceClass(person.id)" /></span>
                    <span class="name">{{ person.name }}</span>
                    <Icon :icon="pickKind === 'video' ? faVideo : faPhone" class="quiet-icon" />
                </button>
            </div>
        </FloatingLayer>

        <NewChatDialog v-if="isNewChatOpen" @close="isNewChatOpen = false" />
        <NewDeskDialog v-if="isNewDeskOpen" @close="isNewDeskOpen = false" />
        <NewMeetingDialog v-if="isNewMeetingOpen" @close="isNewMeetingOpen = false" />
    </main>
</template>

<style scoped>
.home {
    flex: 1;
    min-width: 0;
    overflow: auto;
    background: var(--surface-soft);
}

.page {
    max-width: 1152px;
    margin: 0 auto;
    padding: 32px 24px 48px;
}

.today {
    font-size: 12px;
    font-weight: 600;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--chat-muted);
}

h1 {
    margin: 4px 0 0;
    font-size: 24px;
    font-weight: 800;
    color: var(--chat-text);
}

h2 {
    margin: 0;
    font-size: 15px;
    font-weight: 800;
    color: var(--chat-text);
}

.actions {
    margin-top: 20px;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

.action {
    height: 36px;
    padding: 0 14px;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    background: var(--surface);
    color: var(--chat-text);
    font: inherit;
    font-size: 14px;
    cursor: pointer;
    transition: background-color 0.15s var(--ease-out), border-color 0.15s var(--ease-out);
}

.action:hover:not(:disabled) {
    background: var(--surface-hover);
    border-color: color-mix(in srgb, var(--desk-accent) 35%, var(--chat-line-strong));
}

.action:disabled {
    opacity: 0.5;
    cursor: default;
}

.action.small {
    height: 28px;
    padding: 0 10px;
    font-size: 12px;
}

.accent {
    color: var(--desk-accent);
}

.go {
    color: #16a34a;
}

.chevron {
    font-size: 10px;
    color: var(--chat-muted);
}

.divider {
    width: 1px;
    height: 24px;
    margin: 0 4px;
    background: var(--chat-line-strong);
}

.problem {
    margin: 10px 0 0;
    font-size: 13px;
    color: #dc2626;
}

.layout {
    margin-top: 32px;
    display: grid;
    grid-template-columns: minmax(0, 1fr) 288px;
    gap: 32px;
    align-items: start;
}

@media (max-width: 900px) {
    .layout {
        grid-template-columns: minmax(0, 1fr);
    }
}

.section-head {
    margin-bottom: 12px;
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 12px;
}

.subtitle {
    margin: 2px 0 0;
    font-size: 13px;
    color: var(--chat-muted);
}

.tabs {
    display: flex;
    gap: 2px;
    padding: 3px;
    border-radius: 9px;
    background: color-mix(in srgb, var(--chat-text) 6%, transparent);
    overflow-x: auto;
    max-width: 100%;
}

.tabs button {
    flex: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 10px;
    border: none;
    border-radius: 7px;
    background: transparent;
    color: var(--chat-muted);
    font: inherit;
    font-size: 13px;
    cursor: pointer;
    white-space: nowrap;
}

.tabs button:hover {
    color: var(--chat-text);
}

.tabs button.active {
    background: var(--surface);
    color: var(--chat-text);
    font-weight: 600;
    box-shadow: 0 1px 2px rgba(17, 12, 34, 0.1);
}

.count {
    padding: 0 6px;
    border-radius: 999px;
    background: color-mix(in srgb, var(--chat-text) 8%, transparent);
    font-size: 11px;
    font-weight: 600;
}

.stories {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.featured {
    display: flex;
    overflow: hidden;
    padding: 0;
    border: 1px solid var(--chat-line-strong);
    border-radius: 12px;
    background: var(--surface);
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
    transition: box-shadow 0.15s var(--ease-out);
}

.featured:hover {
    box-shadow: 0 6px 18px rgba(17, 12, 34, 0.1);
}

.featured-image {
    width: 256px;
    max-height: 256px;
    flex: none;
    object-fit: cover;
    background: var(--surface-soft);
}

.featured-body {
    flex: 1;
    min-width: 0;
    padding: 20px;
    display: flex;
    flex-direction: column;
}

.meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 8px;
    font-size: 12px;
    color: var(--chat-muted);
}

.where {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.tag {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 8px;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.tag.pink { background: #fdf2f8; color: #be185d; }
.tag.amber { background: #fffbeb; color: #b45309; }
.tag.violet { background: #f5f3ff; color: #6d28d9; }
.tag.sky { background: #f0f9ff; color: #0369a1; }
.tag.teal { background: #f0fdfa; color: #0f766e; }
.tag.green { background: #ecfdf5; color: #047857; }
.tag.grey { background: #f3f4f6; color: #4b5563; }
.tag.important { background: #fef2f2; color: #dc2626; }

:root[data-mode="dark"] .tag.pink { background: rgba(236, 72, 153, 0.16); color: #f9a8d4; }
:root[data-mode="dark"] .tag.amber { background: rgba(245, 158, 11, 0.16); color: #fcd34d; }
:root[data-mode="dark"] .tag.violet { background: rgba(139, 92, 246, 0.18); color: #c4b5fd; }
:root[data-mode="dark"] .tag.sky { background: rgba(14, 165, 233, 0.16); color: #7dd3fc; }
:root[data-mode="dark"] .tag.teal { background: rgba(20, 184, 166, 0.16); color: #5eead4; }
:root[data-mode="dark"] .tag.green { background: rgba(16, 185, 129, 0.16); color: #6ee7b7; }
:root[data-mode="dark"] .tag.grey { background: rgba(156, 163, 175, 0.16); color: #d1d5db; }
:root[data-mode="dark"] .tag.important { background: rgba(239, 68, 68, 0.16); color: #fca5a5; }

.headline {
    margin-top: 8px;
    font-size: 20px;
    font-weight: 700;
    line-height: 1.3;
    color: var(--chat-text);
    text-wrap: balance;
}

.featured:hover .headline,
.row:hover .row-headline {
    color: var(--desk-accent);
}

.blurb {
    margin-top: 6px;
    max-width: 65ch;
    font-size: 14px;
    line-height: 1.6;
    color: var(--chat-text-soft);
}

.featured-foot {
    margin-top: 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.author {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
    font-size: 14px;
    font-weight: 600;
    color: var(--chat-text);
}

.author.small {
    margin-top: 8px;
    font-size: 12px;
    font-weight: 400;
    color: var(--chat-muted);
}

.open {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    flex: none;
    font-size: 14px;
    font-weight: 600;
    color: var(--desk-accent);
}

.list {
    overflow: hidden;
    border: 1px solid var(--chat-line-strong);
    border-radius: 12px;
    background: var(--surface);
}

.row {
    width: 100%;
    display: flex;
    gap: 16px;
    padding: 16px 20px;
    border: none;
    background: transparent;
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
}

.row + .row {
    border-top: 1px solid var(--chat-line);
}

.row:hover {
    background: var(--surface-hover);
}

.row-body {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
}

.row-headline {
    margin-top: 6px;
    font-size: 15px;
    font-weight: 700;
    line-height: 1.35;
    color: var(--chat-text);
}

.row .blurb {
    margin-top: 4px;
    line-height: 1.5;
}

.row-image {
    width: 128px;
    height: 96px;
    flex: none;
    border-radius: 8px;
    object-fit: cover;
    background: var(--surface-soft);
}

.celebrations {
    padding: 16px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 12px;
    background: var(--surface);
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 12px;
}

.celebration-grid {
    width: 100%;
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
    gap: 8px;
}

.celebration {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    border-radius: 8px;
    background: color-mix(in srgb, #ec4899 7%, transparent);
}

.celebration-text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    font-size: 12px;
    color: var(--chat-muted);
}

.celebration-text strong,
.celebration-text span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.celebration-text strong {
    font-size: 14px;
    color: var(--chat-text);
}

.pink-icon {
    color: #db2777;
}

.empty {
    padding: 64px 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 10px;
    border: 1px dashed var(--chat-line-strong);
    border-radius: 12px;
    background: var(--surface);
    font-size: 14px;
    color: var(--chat-muted);
}

.empty-icon {
    font-size: 32px;
}

.nothing {
    padding: 40px 0;
    text-align: center;
    font-size: 14px;
    color: var(--chat-muted);
}

.skeletons {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.search ~ .skeletons {
    margin-top: 12px;
}

.skeletons .skeleton {
    display: block;
    border-radius: 12px;
}

.panel {
    padding: 16px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 12px;
    background: var(--surface);
    display: flex;
    flex-direction: column;
}

.panel h2 {
    margin-bottom: 8px;
    font-size: 14px;
}

.panel h3 {
    margin: 12px 0 4px;
    font-size: 12px;
    font-weight: 600;
    color: var(--chat-muted);
}

.search {
    position: relative;
    display: flex;
    align-items: center;
}

.search .verba-icon {
    position: absolute;
    left: 10px;
    font-size: 12px;
    color: var(--chat-muted);
    pointer-events: none;
}

.search input,
.picker-input {
    width: 100%;
    height: 34px;
    padding: 0 10px 0 30px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    background: var(--surface);
    color: var(--chat-text);
    font: inherit;
    font-size: 13px;
}

.picker-input {
    padding-left: 10px;
}

.search input:focus,
.picker-input:focus {
    outline: none;
    border-color: var(--desk-accent);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--desk-accent) 18%, transparent);
}

.person {
    margin: 0 -8px;
    padding: 6px 8px;
    display: flex;
    align-items: center;
    gap: 4px;
    border-radius: 8px;
}

.person:hover {
    background: var(--surface-hover);
}

.person-main {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0;
    border: none;
    background: none;
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
}

.avatar {
    position: relative;
    flex: none;
    display: inline-flex;
}

.presence {
    position: absolute;
    right: -1px;
    bottom: -1px;
    width: 10px;
    height: 10px;
    border: 2px solid var(--surface);
    border-radius: 50%;
    background: #9ca3af;
}

.presence.online {
    background: #22c55e;
}

.presence.quiet {
    background: #e01e5a;
}

.name {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 14px;
    font-weight: 500;
    color: var(--chat-text);
}

.tool {
    width: 28px;
    height: 28px;
    flex: none;
    display: grid;
    place-items: center;
    border: none;
    border-radius: 6px;
    background: transparent;
    color: var(--chat-muted);
    cursor: pointer;
}

.tool:hover {
    background: var(--surface);
    color: var(--desk-accent);
    box-shadow: 0 0 0 1px var(--chat-line-strong);
}

.quiet {
    margin: 8px 0 0;
    font-size: 13px;
    color: var(--chat-muted);
}

.picker {
    width: 320px;
    padding: 12px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 10px;
    background: var(--surface);
    box-shadow: var(--shadow-pop);
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.picker-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 8px;
    border: none;
    border-radius: 6px;
    background: transparent;
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
}

.picker-row:hover {
    background: var(--surface-hover);
}

.draft-pencil {
    flex: none;
    margin-left: auto;
    display: grid;
    place-items: center;
    width: 18px;
    height: 18px;
    font-size: 11px;
    color: var(--chat-muted);
}

.picker-row .name {
    flex: 1;
}

.quiet-icon {
    color: var(--chat-muted);
}
</style>
