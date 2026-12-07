<script setup lang="ts">
import { computed, onMounted, ref } from "vue"
import type { Avatar, HomeFeed, HomeStory } from "../api/types"
import { firstProblemOf, loadHome } from "../api/verba"
import { t, phrase } from "../i18n"
import { faComments, faHashtag, faStarSolid, faUsers } from "../icons"
import { session } from "../session/session"
import { openVerbaLink } from "../state/links"
import { dayOf } from "../state/messageText"
import { isOnline, openTarget, startChatWith, verba } from "../state/verba"
import Icon from "./Icon.vue"
import NewChatDialog from "./NewChatDialog.vue"
import NewDeskDialog from "./NewDeskDialog.vue"
import PersonAvatar from "./PersonAvatar.vue"

const CATEGORIES: Record<string, string> = { celebration: phrase("Celebrations"), product: phrase("Product"), people: phrase("People"), announcement: phrase("Announcements"), ops: phrase("Operations"), sales: phrase("Sales") }

const feed = ref<HomeFeed | null>(null)
const problem = ref<string | null>(null)
const category = ref("all")
const peopleQuery = ref("")
const isNewChatOpen = ref(false)
const isNewDeskOpen = ref(false)

const greeting = computed(() => {
    const hour = new Date().getHours()
    const name = (session.user?.name ?? "").split(" ")[0]
    return hour < 12 ? t("Good morning, :name", { name }) : hour < 18 ? t("Good afternoon, :name", { name }) : t("Good evening, :name", { name })
})

const categoryOf = (story: HomeStory) => (CATEGORIES[story.category] ? story.category : "news")
const categories = computed(() => [...new Set((feed.value?.stories ?? []).filter((story) => story.category !== "celebration").map(categoryOf))])
const visibleStories = computed(() => (feed.value?.stories ?? []).filter((story) => story.category !== "celebration" && (category.value === "all" || categoryOf(story) === category.value)))
const featured = computed(() => visibleStories.value.filter((story) => story.importance >= 4))
const others = computed(() => visibleStories.value.filter((story) => story.importance < 4))
const celebrations = computed(() => (feed.value?.stories ?? []).filter((story) => story.category === "celebration"))

const avatarUrl = (avatar: string | Avatar | null | undefined) => (typeof avatar === "string" ? avatar : avatar?.original ?? null)
const imageUrl = (image: string | Avatar | null | undefined) => (typeof image === "string" ? image : image?.original_2x ?? image?.original ?? null)

const foundPeople = computed(() => {
    const text = peopleQuery.value.trim().toLowerCase()
    return text ? verba.coworkers.filter((coworker) => coworker.name.toLowerCase().includes(text)).slice(0, 8) : []
})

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
        <div class="column">
            <header class="greeting">
                <h1>{{ greeting }}</h1>
                <div class="actions">
                    <button type="button" class="button" @click="isNewChatOpen = true"><Icon :icon="faComments" /> {{ t("New Verb") }}</button>
                    <button type="button" class="button" @click="isNewDeskOpen = true"><Icon :icon="faHashtag" /> {{ verba.settings?.is_verba_admin ? t("New V·Desk") : t("Browse V·Desks") }}</button>
                </div>
            </header>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <div v-else-if="!feed" class="home-skeleton" :aria-label="t('Loading')">
                <span class="skeleton" style="width: 140px; height: 16px" />
                <div class="featured">
                    <span v-for="index in 3" :key="index" class="skeleton" style="height: 190px; border-radius: 12px" />
                </div>
                <span v-for="index in 4" :key="`r${index}`" class="skeleton" :style="{ height: '14px', width: `${50 + index * 9}%` }" />
            </div>

            <template v-if="feed">
                <section>
                    <div class="section-head">
                        <h2>{{ t("Highlights") }}</h2>
                        <div class="chips">
                            <button type="button" :class="{ active: category === 'all' }" @click="category = 'all'">{{ t("All") }}</button>
                            <button v-for="name in categories" :key="name" type="button" :class="{ active: category === name }" @click="category = name">{{ t(CATEGORIES[name] ?? "News") }}</button>
                        </div>
                    </div>
                    <p v-if="!visibleStories.length" class="muted-text">{{ t("Nothing new this week.") }}</p>
                    <div class="featured">
                        <button v-for="story in featured" :key="story.id" type="button" class="story-card" @click="openVerbaLink(story.url)">
                            <img v-if="imageUrl(story.image)" :src="imageUrl(story.image)!" alt="" class="story-image">
                            <span class="story-meta">{{ t(CATEGORIES[categoryOf(story)] ?? "News") }} · {{ dayOf(story.happened_at) }}</span>
                            <strong>{{ story.headline }}</strong>
                            <span v-if="story.blurb" class="blurb">{{ story.blurb }}</span>
                            <span class="story-meta">{{ story.author }}{{ story.where ? ` · ${story.where}` : "" }}</span>
                        </button>
                    </div>
                    <button v-for="story in others" :key="story.id" type="button" class="story-row" @click="openVerbaLink(story.url)">
                        <PersonAvatar :name="story.author ?? story.headline" :url="avatarUrl(story.avatar)" :size="32" />
                        <span class="story-text"><strong>{{ story.headline }}</strong><span class="blurb">{{ story.blurb }}</span></span>
                        <span class="story-meta">{{ dayOf(story.happened_at) }}</span>
                    </button>
                </section>
            </template>
        </div>

        <aside class="side">
            <section v-if="celebrations.length" class="panel">
                <h2>{{ t("Celebrations") }}</h2>
                <button v-for="story in celebrations" :key="story.id" type="button" class="story-row" @click="openVerbaLink(story.url)">
                    <span class="story-text"><strong>{{ story.headline }}</strong><span class="blurb">{{ story.blurb }}</span></span>
                </button>
            </section>
            <section class="panel">
                <h2><Icon :icon="faUsers" /> {{ t("People") }}</h2>
                <input v-model="peopleQuery" class="field" :placeholder="t('Find someone')" :aria-label="t('Find someone')">
                <button v-for="coworker in foundPeople" :key="coworker.id" type="button" class="person" @click="startChatWith([verba.myId, coworker.id])">
                    <PersonAvatar :name="coworker.name" :url="coworker.avatar?.original" :colour-id="coworker.id" :size="26" />
                    <span>{{ coworker.name }}</span>
                    <span class="presence" :class="{ online: isOnline(coworker.id) }" />
                </button>
                <template v-if="!peopleQuery && feed">
                    <p v-if="feed.starred.length" class="label"><Icon :icon="faStarSolid" /> {{ t("Starred") }}</p>
                    <button v-for="person in feed.starred" :key="`s${person.conversation_ulid}`" type="button" class="person" @click="openTarget({ kind: 'verba', ulid: person.conversation_ulid })">
                        <PersonAvatar :name="person.name" :url="avatarUrl(person.avatar)" :colour-id="person.user_id" :size="26" />
                        <span>{{ person.name }}</span>
                        <span class="presence" :class="{ online: isOnline(person.user_id) }" />
                    </button>
                    <p v-if="feed.people.length" class="label">{{ t("Recent") }}</p>
                    <button v-for="person in feed.people" :key="`r${person.conversation_ulid}`" type="button" class="person" @click="openTarget({ kind: 'verba', ulid: person.conversation_ulid })">
                        <PersonAvatar :name="person.name" :url="avatarUrl(person.avatar)" :colour-id="person.user_id" :size="26" />
                        <span>{{ person.name }}</span>
                        <span class="presence" :class="{ online: isOnline(person.user_id) }" />
                    </button>
                </template>
            </section>
        </aside>
        <NewChatDialog v-if="isNewChatOpen" @close="isNewChatOpen = false" />
        <NewDeskDialog v-if="isNewDeskOpen" @close="isNewDeskOpen = false" />
    </main>
</template>

<style scoped>
.home {
    flex: 1;
    min-width: 0;
    overflow: auto;
    display: flex;
    flex-wrap: wrap;
    gap: 24px;
    padding: 28px 32px;
    align-content: flex-start;
    background: var(--surface-soft);
}

.column {
    flex: 999 1 520px;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.side {
    flex: 1 1 280px;
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.greeting {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

h1 {
    margin: 0;
    font-size: 26px;
    font-weight: 900;
}

h2 {
    margin: 0;
    font-size: 16px;
    font-weight: 900;
    display: flex;
    gap: 6px;
    align-items: center;
}

.actions {
    display: flex;
    gap: 8px;
}

.actions .button {
    display: inline-flex;
    gap: 6px;
    align-items: center;
}

section {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.section-head {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
    justify-content: space-between;
}

.chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.chips button {
    border: 1px solid var(--chat-line-strong);
    background: var(--surface);
    border-radius: 999px;
    padding: 3px 12px;
    font-size: 13px;
}

.chips button.active {
    border-color: #3f0e40;
    background: #3f0e40;
    color: #ffffff;
}

.home-skeleton {
    display: flex;
    flex-direction: column;
    gap: 14px;
}

.featured {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
    gap: 12px;
}

.story-card {
    display: flex;
    flex-direction: column;
    gap: 6px;
    text-align: left;
    border: 1px solid var(--chat-line-strong);
    background: var(--surface);
    border-radius: 12px;
    padding: 14px;
}

.story-image {
    width: 100%;
    height: 120px;
    object-fit: cover;
    border-radius: 8px;
}

.story-row {
    display: flex;
    align-items: center;
    gap: 12px;
    text-align: left;
    border: 0;
    background: transparent;
    border-radius: 8px;
    padding: 8px;
}

.story-row:hover,
.story-card:hover,
.person:hover {
    background: var(--surface-soft);
}

.story-text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
}

.blurb {
    font-size: 13px;
    color: var(--chat-muted);
}

.story-meta {
    font-size: 12px;
    color: var(--chat-muted);
}

.panel {
    background: var(--surface);
    border: 1px solid var(--chat-line-strong);
    border-radius: 12px;
    padding: 14px;
    gap: 6px;
}

.field {
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    padding: 6px 10px;
    font-size: 14px;
}

.label {
    margin: 8px 0 0;
    font-size: 12px;
    font-weight: 700;
    color: var(--chat-muted);
    display: flex;
    gap: 4px;
    align-items: center;
}

.person {
    display: flex;
    align-items: center;
    gap: 8px;
    border: 0;
    background: transparent;
    border-radius: 6px;
    padding: 5px 6px;
    text-align: left;
    font-size: 14px;
}

.person span:nth-child(2) {
    flex: 1;
}

.presence {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #c9c7d1;
}

.presence.online {
    background: #2bac76;
}
</style>
