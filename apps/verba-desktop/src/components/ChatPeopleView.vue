<script setup lang="ts">
import { computed } from "vue"
import { coworkerById, isOnline, nicknameOf, verba } from "../state/verba"
import type { Participant } from "../api/types"
import PersonAvatar from "./PersonAvatar.vue"
import { t, tp } from "../i18n"

const props = defineProps<{ participants: Participant[] }>()
const emit = defineEmits<{ person: [userId: number] }>()

const people = computed(() =>
    [...props.participants].sort((first, second) => Number(isOnline(second.id)) - Number(isOnline(first.id)) || first.name.localeCompare(second.name)),
)
const onlineCount = computed(() => people.value.filter((person) => isOnline(person.id) || person.id === verba.myId).length)
</script>

<template>
    <section class="people-view">
        <p class="summary">{{ tp(":count person", ":count people", people.length) }} · {{ t(":count online", { count: onlineCount }) }}</p>
        <div class="grid">
            <button v-for="person in people" :key="person.id" type="button" class="person" @click="emit('person', person.id)">
                <span class="avatar-wrap">
                    <PersonAvatar :name="person.name" :url="person.avatar?.original" :colour-id="person.id" :size="44" />
                    <span class="presence" :class="{ online: isOnline(person.id) || person.id === verba.myId }" />
                </span>
                <span class="text">
                    <strong>{{ nicknameOf(person.id, person.name) }}{{ person.id === verba.myId ? ` ${t('(you)')}` : "" }}</strong>
                    <span v-if="person.handle" class="muted-text">@{{ person.handle }}</span>
                    <span v-if="coworkerById(person.id)?.status?.text || coworkerById(person.id)?.status?.emoji" class="status">{{ coworkerById(person.id)?.status?.emoji }} {{ coworkerById(person.id)?.status?.text }}</span>
                </span>
            </button>
        </div>
    </section>
</template>

<style scoped>
.people-view {
    flex: 1;
    min-height: 0;
    overflow: auto;
    padding: 16px 24px 24px;
}

.summary {
    margin: 0 0 12px;
    font-size: 13px;
    color: var(--chat-muted);
}

.grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
    gap: 10px;
    max-width: 980px;
}

.person {
    display: flex;
    gap: 12px;
    align-items: center;
    border: 1px solid var(--chat-line);
    border-radius: 10px;
    background: var(--surface);
    padding: 10px 12px;
    text-align: left;
}

.person:hover {
    background: var(--surface-soft);
}

.avatar-wrap {
    position: relative;
}

.presence {
    position: absolute;
    right: -2px;
    bottom: -2px;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    border: 2px solid var(--surface);
    background: #c9c7d1;
}

.presence.online {
    background: #2bac76;
}

.text {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.text strong {
    font-size: 14px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.status {
    font-size: 12px;
}
</style>
