<script setup lang="ts">
import type { IconDefinition } from "../icons"
import { computed, onMounted, ref, watch } from "vue"
import type { ActivityItem, Avatar } from "../api/types"
import { firstProblemOf, loadActivity, markActivityRead, markActivitySeen } from "../api/verba"
import { t, tp, phrase } from "../i18n"
import { faAt, faBell, faCommentDots, faComments, faEnvelopeOpen, faPhone } from "../icons"
import { openVerbaLink } from "../state/links"
import { dayOf, timeOf } from "../state/messageText"
import { refreshActivityUnread, verba } from "../state/verba"
import { ui } from "../state/ui"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"

const KINDS = [
    { id: "all", label: phrase("All"), icon: faBell },
    { id: "dms", label: phrase("Verbs"), icon: faComments },
    { id: "mentions", label: phrase("Mentions"), icon: faAt },
    { id: "threads", label: phrase("Threads"), icon: faCommentDots },
]
const KIND_DETAILS: Record<ActivityItem["kind"], { verb: string, icon: IconDefinition, colour: string }> = {
    dm: { verb: phrase("sent you a message"), icon: faComments, colour: "#5b6bf0" },
    mention: { verb: phrase("mentioned you"), icon: faAt, colour: "#cd2553" },
    thread: { verb: phrase("replied in a thread"), icon: faCommentDots, colour: "#1d9bd1" },
    summary: { verb: phrase("call summary is ready"), icon: faPhone, colour: "#2bac76" },
}

const kind = ref("all")
const items = ref<ActivityItem[]>([])
const nextBefore = ref<string | null>(null)
const problem = ref<string | null>(null)
const isLoading = ref(false)
const openingKey = ref<string | null>(null)

async function load(more = false) {
    isLoading.value = true
    problem.value = null
    try {
        const page = await loadActivity(kind.value, more ? nextBefore.value : null)
        items.value = more ? [...items.value, ...page.items] : page.items
        nextBefore.value = page.next_before
        void refreshActivityUnread().catch(() => undefined)
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isLoading.value = false
    }
}

async function open(item: ActivityItem) {
    problem.value = null
    openingKey.value = item.key
    if (item.is_unread) {
        item.is_unread = false
        void markActivityRead(item.read_key).then(refreshActivityUnread).catch(() => undefined)
    }
    const summaryOf = item.kind === "summary" && item.url ? new URL(item.url, "https://verba.local").searchParams.get("summary") : null
    if (summaryOf) {
        ui.openSummaryOf = summaryOf
        verba.section = "calls"
        openingKey.value = null
        return
    }
    try {
        await openVerbaLink(item.url)
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        openingKey.value = null
    }
}

async function markAllRead() {
    items.value.forEach((item) => (item.is_unread = false))
    await markActivitySeen().catch(() => undefined)
    await refreshActivityUnread().catch(() => undefined)
}

function whenOf(iso: string): string {
    const minutes = Math.round((Date.now() - new Date(iso).getTime()) / 60000)
    if (minutes < 1) return t("now")
    if (minutes < 60) return t(":minutes min", { minutes })
    return timeOf(iso)
}

const dayGroups = computed(() => {
    const groups: { day: string, items: ActivityItem[] }[] = []
    for (const item of items.value) {
        const day = dayOf(item.at)
        const last = groups[groups.length - 1]
        if (last && last.day === day) {
            last.items.push(item)
        } else {
            groups.push({ day, items: [item] })
        }
    }
    return groups
})

const avatarUrl = (avatar: string | Avatar | null | undefined) => (typeof avatar === "string" ? avatar : avatar?.original ?? null)

watch(kind, () => void load())
onMounted(() => void load())
</script>


<template>
    <main class="page">
        <div class="page-column">
            <header class="page-head">
                <h1>{{ t("Activity") }}</h1>
                <button type="button" class="quiet-button" :disabled="!items.some((item) => item.is_unread)" @click="markAllRead"><Icon :icon="faEnvelopeOpen" /> {{ t("Mark all as read") }}</button>
            </header>
            <nav class="page-tabs" role="tablist">
                <button v-for="option in KINDS" :key="option.id" type="button" role="tab" :aria-selected="kind === option.id" :class="{ active: kind === option.id }" @click="kind = option.id"><Icon :icon="option.icon" /> {{ t(option.label) }}</button>
            </nav>

            <p v-if="problem" class="page-problem" role="alert">{{ problem }} <button type="button" class="quiet-button" @click="load()">{{ t("Try again") }}</button></p>

            <ul v-if="isLoading && !items.length" class="page-list" :aria-label="t('Loading')">
                <li v-for="index in 6" :key="index" class="page-skeleton">
                    <span class="skeleton" style="width: 40px; height: 40px; border-radius: 10px; flex: none" />
                    <span class="page-row-text">
                        <span class="skeleton" :style="{ width: `${30 + (index * 13) % 30}%`, height: '12px' }" />
                        <span class="skeleton" :style="{ width: `${55 + (index * 17) % 35}%`, height: '12px' }" />
                    </span>
                </li>
            </ul>

            <template v-else-if="items.length">
            <template v-for="group in dayGroups" :key="group.day">
            <p class="day-heading">{{ group.day }}</p>
            <ul class="page-list">
                <li v-for="item in group.items" :key="item.key">
                    <button type="button" class="page-row" :class="{ unread: item.is_unread, opening: openingKey === item.key }" @click="open(item)">
                        <span class="unread-dot" aria-hidden="true" />
                        <span class="avatar-wrap">
                            <PersonAvatar :name="item.who ?? 'Verba'" :url="avatarUrl(item.avatar)" :colour-id="item.user_id ?? 0" :size="40" :radius="10" />
                            <span class="kind-badge" :style="{ background: KIND_DETAILS[item.kind]?.colour }"><Icon :icon="KIND_DETAILS[item.kind]?.icon ?? faComments" /></span>
                        </span>
                        <span class="page-row-text">
                            <span class="page-row-line">
                                <span class="page-row-title"><strong>{{ item.who ?? "Verba" }}</strong> {{ ` ${t(KIND_DETAILS[item.kind]?.verb ?? "")}` }}<template v-if="item.where && item.kind !== 'dm' && item.kind !== 'summary'">{{ ` ${t("in")} ` }}<strong>{{ item.where }}</strong></template></span>
                                <span class="page-row-when">{{ whenOf(item.at) }}</span>
                            </span>
                            <span v-if="item.text" class="page-row-preview">{{ item.text }}</span>
                            <span v-if="item.replies" class="replies">{{ tp("1 reply", ":count replies", item.replies) }}</span>
                        </span>
                        <span v-if="openingKey === item.key" class="spinner" :aria-label="t('Opening')" />
                    </button>
                </li>
            </ul>
            </template>
            </template>

            <div v-else-if="!problem" class="page-empty">
                <strong>{{ t("You're all caught up") }}</strong>
                <span>{{ t("Messages, mentions and thread replies from the last 30 days show up here.") }}</span>
            </div>

            <button v-if="nextBefore" type="button" class="quiet-button page-more" :disabled="isLoading" @click="load(true)">{{ isLoading ? t("Loading…") : t("Show older") }}</button>
        </div>
    </main>
</template>

<style scoped>
.page-problem {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.page-row.unread {
    background: color-mix(in srgb, var(--desk-accent) 6%, var(--surface));
}

.page-row.unread:hover {
    background: color-mix(in srgb, var(--desk-accent) 10%, var(--surface));
}

.page-row.unread .page-row-title strong:first-child {
    font-weight: 900;
}

.page-row.opening {
    opacity: 0.7;
}

.unread-dot {
    position: absolute;
    left: 6px;
    top: 30px;
    width: 7px;
    height: 7px;
    border-radius: 50%;
}

.page-row.unread .unread-dot {
    background: var(--desk-accent);
}

.avatar-wrap {
    position: relative;
    flex: none;
}

.kind-badge {
    position: absolute;
    right: -5px;
    bottom: -4px;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    border: 2px solid var(--surface);
    display: grid;
    place-items: center;
    color: #ffffff;
    font-size: 9px;
}

.replies {
    font-size: 12px;
    font-weight: 700;
    color: var(--link);
}

.spinner {
    align-self: center;
}
.day-heading {
    margin: 14px 0 2px;
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 0.07em;
    text-transform: uppercase;
    color: var(--chat-muted);
}
</style>
