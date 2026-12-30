<script setup lang="ts">
import StaffPresenceDot from "@/Components/Messaging/StaffPresenceDot.vue"
import { presenceLabel, presenceOf, statusOf } from "@/Composables/useStaffPresence"
import { isStatusDialogOpen } from "@/Composables/useStaffStatus"
import { computed, nextTick, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import { formatDistanceToNow } from "date-fns"
import { onClickOutside, useEventListener } from "@vueuse/core"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faClock, faComment, faPhone, faVideo, faChevronDown, faPencil, faCheck, faTimes } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import Image from "@/Common/Components/Image.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import InputText from "@/Components/Pure/InputText.vue"
import { ctrans } from "@/Composables/useTrans"
import { nameWithOriginal, nicknameOf, saveNickname } from "@/Composables/useStaffNicknames"
import { closeStaffProfile, keepStaffProfile, leaveStaffProfile, loadStaffProfileCard, staffProfileCard, type StaffProfileCardData } from "@/Composables/useStaffProfileCard"
import { useLayoutStore } from "@/Stores/layout"
import { useStaffMessaging } from "@/Stores/staff-messaging"
import { useStaffCalls, type StaffCallKind } from "@/Stores/staff-calls"

library.add(faClock, faComment, faPhone, faVideo, faChevronDown, faPencil, faCheck, faTimes)

const CARD_WIDTH = 304
const CARD_HEIGHT = 270
const GAP = 6

const layout = useLayoutStore()
const store = useStaffMessaging()
const calls = useStaffCalls()

const card = ref<StaffProfileCardData | null>(null)
const cardEl = ref<HTMLElement | null>(null)
const isCallMenuOpen = ref(false)
const isWorking = ref(false)

watch(() => staffProfileCard.userId, async (userId) => {
    isCallMenuOpen.value = false
    card.value = null
    if (!userId) return
    try {
        const data = await loadStaffProfileCard(userId)
        if (staffProfileCard.userId === userId) card.value = data
    } catch {
        closeStaffProfile()
    }
})

const position = computed(() => {
    const anchor = staffProfileCard.anchor
    if (!anchor) return {}
    const left = Math.max(8, Math.min(anchor.left, window.innerWidth - CARD_WIDTH - 8))
    const fitsBelow = anchor.bottom + GAP + CARD_HEIGHT < window.innerHeight

    return fitsBelow
        ? { left: `${left}px`, top: `${anchor.bottom + GAP}px` }
        : { left: `${left}px`, bottom: `${window.innerHeight - anchor.top + GAP}px` }
})

const presence = computed(() => !card.value ? "offline" : card.value.is_me && presenceOf(card.value.id) !== "focus" ? "online" : presenceOf(card.value.id))

const statusText = computed(() => {
    if (!card.value) return ""
    if (presence.value === "offline" && card.value.last_active_at) {
        return ctrans("Offline · last seen :ago", { ago: formatDistanceToNow(new Date(card.value.last_active_at * 1000), { addSuffix: true }) })
    }
    return presenceLabel(card.value.id)
})

const status = computed(() => statusOf(card.value?.id))

const localTime = computed(() => new Intl.DateTimeFormat(undefined, { timeStyle: "short", timeZone: card.value?.timezone }).format(new Date()))

const isEditingNickname = ref(false)
const isSavingNickname = ref(false)
const nicknameDraft = ref("")
const nicknameError = ref<string | null>(null)
const nicknameInput = ref<{ $el: HTMLInputElement } | null>(null)
watch(() => staffProfileCard.userId, () => (isEditingNickname.value = false))
const startNickname = async () => {
    if (!card.value) return
    nicknameDraft.value = nicknameOf(card.value.id) ?? ""
    nicknameError.value = null
    isEditingNickname.value = true
    staffProfileCard.pinned = true
    await nextTick()
    nicknameInput.value?.$el?.focus()
}
const storeNickname = async () => {
    if (!card.value) return
    isSavingNickname.value = true
    nicknameError.value = null
    try {
        await saveNickname(card.value.id, nicknameDraft.value)
        isEditingNickname.value = false
    } catch {
        nicknameError.value = ctrans("Could not save the nickname. Try again.")
    } finally {
        isSavingNickname.value = false
    }
}

const openStatusDialog = () => {
    closeStaffProfile()
    isStatusDialogOpen.value = true
}

const organisationColour = (slug: string) => (layout.app as { organisation_colours?: Record<string, string> }).organisation_colours?.[slug] || "var(--chat-accent)"

const openDirectChat = async () => {
    if (!card.value || isWorking.value) return
    isWorking.value = true
    try {
        const conversation = await store.openWithUser(card.value.id, { openWindow: false })
        closeStaffProfile()
        if (conversation) router.visit(route("grp.chat.staff.show", conversation.ulid))
    } finally {
        isWorking.value = false
    }
}

const call = async (kind: StaffCallKind) => {
    if (!card.value || isWorking.value) return
    isWorking.value = true
    try {
        const conversation = await store.openWithUser(card.value.id, { openWindow: false })
        closeStaffProfile()
        if (conversation) calls.start(conversation.ulid, kind)
    } finally {
        isWorking.value = false
    }
}

onClickOutside(cardEl, () => {
    isCallMenuOpen.value = false
    if (staffProfileCard.pinned) closeStaffProfile()
})
useEventListener(window, ["wheel", "touchmove"], (event: Event) => !cardEl.value?.contains(event.target as Node) && closeStaffProfile(), { passive: true })
useEventListener(window, "keydown", (event: KeyboardEvent) => event.key === "Escape" && closeStaffProfile())
</script>

<template>
    <Teleport to="body">
        <div
            v-if="staffProfileCard.userId && staffProfileCard.anchor"
            ref="cardEl"
            class="staff-profile-card fixed z-[60] w-[19rem] rounded-xl border border-[var(--chat-line)] bg-[var(--chat-bg)] font-desk text-[var(--chat-text)] shadow-xl"
            :style="position"
            role="dialog"
            :aria-label="card?.name ?? ctrans('Loading…')"
            @mouseenter="keepStaffProfile"
            @mouseleave="leaveStaffProfile">
            <div class="flex items-center gap-x-3.5 p-4">
                <div class="h-[72px] w-[72px] shrink-0 overflow-hidden rounded-xl bg-[var(--chat-line)]">
                    <Image v-if="card?.avatar" :src="card.avatar" :alt="card.name" image-cover />
                    <span v-else-if="card" class="flex h-full w-full items-center justify-center text-2xl font-bold">{{ card.name[0] }}</span>
                    <span v-else class="skeleton block h-full w-full" />
                </div>
                <div v-if="card" class="min-w-0 flex-1">
                    <div v-if="!isEditingNickname" class="group/name flex items-center gap-x-1.5 text-[15px] font-bold">
                        <span class="truncate">{{ card.is_me ? ctrans(":name (you)", { name: card.name }) : nameWithOriginal(card.id, card.name) }}</span>
                        <StaffPresenceDot size="h-2.5 w-2.5" ring="ring-[var(--chat-bg)]" :user-id="card.id" />
                        <button v-if="!card.is_me" type="button" class="flex h-6 w-6 shrink-0 items-center justify-center rounded text-[var(--chat-text)] opacity-70 hover:bg-white/10 hover:opacity-100 focus:opacity-100" :aria-label="ctrans('Set a nickname')" v-tooltip="ctrans('Nickname only you see')" @click="startNickname">
                            <FontAwesomeIcon icon="fal fa-pencil" class="text-xs" fixed-width aria-hidden="true" />
                        </button>
                    </div>
                    <form v-else class="flex flex-col gap-y-1" @submit.prevent="storeNickname">
                        <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--chat-text)] opacity-80" :for="'nickname-' + card.id">{{ ctrans("Nickname (only you see it)") }}</label>
                        <div class="flex items-center gap-x-1">
                            <InputText :id="'nickname-' + card.id" ref="nicknameInput" v-model="nicknameDraft" maxlength="40" class="!h-8 min-w-0 flex-1 !py-0 !text-sm" :placeholder="card.name" @keydown.esc.stop="isEditingNickname = false" />
                            <button type="submit" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-[var(--chat-accent)] text-white disabled:opacity-50" :disabled="isSavingNickname" :aria-label="ctrans('Save nickname')">
                                <FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
                            </button>
                            <button type="button" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md border border-[var(--chat-line)] text-red-500 hover:bg-white/10" :aria-label="ctrans('Cancel')" v-tooltip="ctrans('Cancel')" @click="isEditingNickname = false">
                                <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                            </button>
                        </div>
                        <div class="flex items-center gap-x-2 text-xs">
                            <button v-if="nicknameOf(card.id)" type="button" class="font-semibold text-[var(--chat-text)] underline opacity-90 hover:opacity-100" @click="nicknameDraft = ''; storeNickname()">{{ ctrans("Use their own name") }}</button>
                            <span v-if="nicknameError" class="text-red-300" role="alert">{{ nicknameError }}</span>
                        </div>
                    </form>
                    <div v-for="organisation in card.organisations" :key="organisation.slug" class="mt-1 flex min-w-0 items-center gap-x-1.5 text-[13px] text-[var(--chat-text)] opacity-80">
                        <span class="flex h-4 shrink-0 items-center rounded px-1 text-[9px] font-bold uppercase text-white" :style="{ backgroundColor: organisationColour(organisation.slug) }">{{ organisation.code }}</span>
                        <span class="truncate">{{ organisation.name }}</span>
                    </div>
                    <div v-if="!card.is_me" class="mt-1 text-[12.5px] leading-snug text-[var(--chat-text)] opacity-80">{{ statusText }}</div>
                    <div v-if="status" class="mt-1 text-[13px] leading-snug">{{ status.emoji }} {{ status.label }}</div>
                </div>
                <div v-else class="flex-1 space-y-2">
                    <span class="skeleton block h-4 w-28 rounded" />
                    <span class="skeleton block h-3 w-36 rounded" />
                </div>
            </div>

            <div v-if="card" class="profile-card-actions relative flex flex-col gap-y-2.5 rounded-b-xl bg-[var(--card-low)] px-4 pb-4 pt-3">
                <div class="flex items-center gap-x-2 text-sm">
                    <FontAwesomeIcon icon="fal fa-clock" fixed-width aria-hidden="true" />
                    {{ card.is_outside_hours ? ctrans(":time local time, outside working hours", { time: localTime }) : ctrans(":time local time", { time: localTime }) }}
                </div>
                <Button v-if="card.is_me" type="dashed" full :label="status ? ctrans('Change your status') : ctrans('Set a status')" @click="openStatusDialog" />
                <div v-else class="flex gap-x-2">
                    <Button type="tertiary" class="flex-1 justify-center" :label="ctrans('Message')" :disabled="isWorking" @click="openDirectChat">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-comment" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <div class="flex flex-1">
                        <Button type="tertiary" class="flex-1 justify-center rounded-r-none" :label="ctrans('Call')" :disabled="isWorking || presence === 'offline'" @click="call('voice')">
                            <template #icon>
                                <FontAwesomeIcon icon="fal fa-phone" class="text-[var(--chat-green)]" fixed-width aria-hidden="true" />
                            </template>
                        </Button>
                        <Button
                            type="tertiary"
                            class="-ml-px rounded-l-none !px-2"
                            :tooltip="ctrans('More call options')"
                            :disabled="isWorking || presence === 'offline'"
                            :aria-expanded="isCallMenuOpen"
                            @click="isCallMenuOpen = !isCallMenuOpen">
                            <template #icon>
                                <FontAwesomeIcon icon="fal fa-chevron-down" fixed-width aria-hidden="true" />
                            </template>
                        </Button>
                    </div>
                    <ul v-if="isCallMenuOpen" class="absolute left-[45%] top-[calc(100%-0.5rem)] z-10 w-48 rounded-lg border border-[var(--chat-line)] bg-[var(--card-low)] p-1 text-sm shadow-lg" role="menu">
                        <li>
                            <button type="button" role="menuitem" class="flex w-full items-center gap-x-2.5 rounded-md px-2.5 py-1.5 text-left hover:bg-[var(--card-hover)]" @click="call('voice')">
                                <FontAwesomeIcon icon="fal fa-phone" class="text-[var(--chat-green)]" fixed-width aria-hidden="true" />
                                {{ ctrans("Voice call") }}
                            </button>
                        </li>
                        <li>
                            <button type="button" role="menuitem" class="flex w-full items-center gap-x-2.5 rounded-md px-2.5 py-1.5 text-left hover:bg-[var(--card-hover)]" @click="call('video')">
                                <FontAwesomeIcon icon="fal fa-video" class="text-[var(--chat-green)]" fixed-width aria-hidden="true" />
                                {{ ctrans("Video call") }}
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.staff-profile-card {
    --card-low: color-mix(in srgb, var(--chat-bg) 90%, var(--chat-text));
    --card-hover: color-mix(in srgb, var(--chat-bg) 80%, var(--chat-text));
    --card-button-line: color-mix(in srgb, var(--chat-bg) 70%, var(--chat-text));
}

.profile-card-actions :deep(button.border) {
    border-color: var(--card-button-line);
    color: var(--chat-text);
}

.profile-card-actions :deep(button.border:hover:not(:disabled)) {
    background-color: var(--card-hover);
}

.profile-card-actions :deep(button.border:disabled) {
    background-color: transparent;
    opacity: 0.45;
}
</style>
