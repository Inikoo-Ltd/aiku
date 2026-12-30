<script lang="ts">
// ponytail: /vx mounts Home twice in a row (outside the channel search, then inside it once the deferred Slack lists arrive),
// so a mount within HOME_REUSE_MS of the last download reuses it; a stable place for Home in StaffMessaging would remove the remount.
const HOME_REUSE_MS = 2000
let recentHome: { at: number; request: Promise<unknown> } | null = null

function reuseRecentHome<T>(download: () => Promise<T>): Promise<T> {
    if (!recentHome || Date.now() - recentHome.at > HOME_REUSE_MS) {
        const request = download()
        recentHome = { at: Date.now(), request }
        request.catch(() => {
            if (recentHome?.request === request) recentHome = null
        })
    }

    return recentHome.request as Promise<T>
}
</script>

<script setup lang="ts">
/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 26 Nov 2026 13:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import StaffPresenceDot from "@/Components/Messaging/StaffPresenceDot.vue"
import StaffStatusEmoji from "@/Components/Messaging/StaffStatusEmoji.vue"
import { computed, nextTick, onMounted, ref } from "vue"
import { Link, router, usePage } from "@inertiajs/vue3"
import axios from "axios"
import { formatDistanceToNow } from "date-fns"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBirthdayCake, faBox, faBullhorn, faChartLine, faEdit, faNewspaper, faPhone, faUsers, faVideo, faWarehouse, faUserFriends, faCircle, faArrowRight, faGift, faHashtag, faLink, faCheck, faLock, faSearch, faCommentDots, faPalette, faDownload, faBell, faSpinnerThird, faChevronDown, faDesktop } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faSlack } from "@fortawesome/free-brands-svg-icons"
import Image from "@/Common/Components/Image.vue"
import { onClickOutside, useElementSize, useMediaQuery } from "@vueuse/core"
import InputText from "@/Components/Pure/InputText.vue"
import FloatingMenu from "@/Components/Utils/FloatingMenu.vue"
import NewMeetingDialog from "@/Components/Messaging/Call/NewMeetingDialog.vue"
import { nameFor } from "@/Composables/useStaffNicknames"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import ScrollFadeArrow from "@/Components/Utils/ScrollFadeArrow.vue"
import { useScrollArrows } from "@/Composables/useScrollArrows"
import { ctrans } from "@/Composables/useTrans"
import { useStaffCalls, type StaffCallKind } from "@/Stores/staff-calls"
import { readCachedHome, writeCachedHome } from "@/Composables/useStaffChatCache"
import { useVerbaDeviceOffers } from "@/Composables/useVerbaApp"
import { dateLocale } from "@/Composables/dateLocale"

library.add(faBirthdayCake, faBox, faBullhorn, faChartLine, faEdit, faNewspaper, faPhone, faUsers, faVideo, faWarehouse, faUserFriends, faCircle, faArrowRight, faGift, faHashtag, faLink, faCheck, faLock, faSearch, faCommentDots, faPalette, faDownload, faBell, faSpinnerThird, faChevronDown, faDesktop)

interface Story {
    id: number
    category: string
    importance: number
    headline: string
    blurb: string
    author: string | null
    avatar: object | null
    where: string
    image: object | string | null
    url: string
    happened_at: string
}

type VerbaTab = "desks" | "groups" | "directs" | "calls"


interface Person {
    user_id?: number
    conversation_ulid: string
    name: string
    avatar: object | null
}

type HomeDesk = { key: string; label: string; workspace: string | null; href: string; visit: Record<string, unknown>; icon: string; unread: number; mentions: number; isFaint?: boolean }
const props = defineProps<{ tab?: VerbaTab; desks?: HomeDesk[]; privateOptIn?: boolean; canCreatePublic?: boolean; canCreateDesks?: boolean }>()

const { offersPush, busy, failed, enable } = useVerbaDeviceOffers()

const sharedDeskLabels = computed(() => {
    const labels = (props.desks ?? []).map((desk) => desk.label)
    return new Set(labels.filter((label, index) => labels.indexOf(label) !== index))
})
const isDesksTab = computed(() => props.tab === "desks" || props.tab === "groups")

const emit = defineEmits<{ newVerb: []; newVerbration: []; newPublicDesk: []; privateOptIn: [] }>()

const deskMenu = ref<InstanceType<typeof FloatingMenu>>()
const deskMenuItems = computed(() => [
    { label: ctrans("Private V·Desk"), icon: "fal fa-lock", command: () => emit("newVerbration") },
    ...(props.canCreatePublic ? [{ label: ctrans("Public V·Desk"), icon: "fal fa-hashtag", command: () => emit("newPublicDesk") }] : []),
])
const openDeskMenu = (event: Event) => {
    if (deskMenuItems.value.length === 1) {
        emit("newVerbration")
        return
    }
    deskMenu.value?.toggle(event)
}

const calls = useStaffCalls()
const stories = ref<Story[]>([])
const people = ref<Person[]>([])
const starred = ref<Person[]>([])
const isLoading = ref(true)

const categoryIcon: Record<string, string> = {
    celebration: "fal fa-birthday-cake",
    product: "fal fa-box",
    people: "fal fa-user-friends",
    announcement: "fal fa-bullhorn",
    ops: "fal fa-warehouse",
    sales: "fal fa-chart-line",
    other: "fal fa-newspaper",
}

const categoryLabel = (category: string): string => ({
    celebration: ctrans("Celebration"),
    product: ctrans("Product"),
    people: ctrans("People"),
    announcement: ctrans("Announcement"),
    ops: ctrans("Operations"),
    sales: ctrans("Sales"),
} as Record<string, string>)[category] ?? ctrans("News")

const tagClass: Record<string, string> = {
    celebration: "bg-pink-50 text-pink-700",
    product: "bg-amber-50 text-amber-700",
    people: "bg-violet-50 text-violet-700",
    announcement: "bg-sky-50 text-sky-700",
    ops: "bg-teal-50 text-teal-700",
    sales: "bg-emerald-50 text-emerald-700",
    other: "bg-gray-100 text-gray-600",
}

const user = computed(() => (usePage().props as { auth?: { user?: { id?: number; nickname?: string | null; contact_name?: string; username?: string } } }).auth?.user)
const firstName = computed(() => user.value?.nickname || user.value?.contact_name?.split(" ")[0] || user.value?.username || "")
const hour = new Date().getHours()
const greeting = computed(() => {
    const salutation = hour < 12 ? ctrans("Good morning") : hour < 18 ? ctrans("Good afternoon") : ctrans("Good evening")
    return firstName.value ? `${salutation}, ${firstName.value}` : salutation
})
const today = new Intl.DateTimeFormat(dateLocale(), { weekday: "long", day: "numeric", month: "long" }).format(new Date())

const ago = (date: string) => formatDistanceToNow(new Date(date), { addSuffix: true })

const filter = ref("all")
const filterOptions = computed(() => {
    const counts = stories.value.reduce<Record<string, number>>((carry, story) => {
        carry[story.category] = (carry[story.category] ?? 0) + 1
        return carry
    }, {})
    return [
        { label: ctrans("All"), value: "all", count: stories.value.length },
        ...Object.keys(counts).map(category => ({ label: categoryLabel(category), value: category, icon: categoryIcon[category] ?? categoryIcon.other, count: counts[category] })),
    ]
})

const shown = computed(() => stories.value.filter(story => filter.value === "all" || story.category === filter.value))
const celebrations = computed(() => shown.value.filter(story => story.category === "celebration"))
const featured = computed(() => shown.value.filter(story => story.category !== "celebration" && story.importance >= 4))
const others = computed(() => shown.value.filter(story => story.category !== "celebration" && story.importance < 4))

const calledUlid = ref<string | null>(null)
const callError = computed(() => (calledUlid.value && calls.error?.conversationUlid === calledUlid.value ? calls.error.text : null))
const call = (person: Person, kind: StaffCallKind) => {
    calledUlid.value = person.conversation_ulid
    return calls.start(person.conversation_ulid, kind)
}

const pickKind = ref<StaffCallKind | null>(null)
const query = ref("")
const coworkers = ref<{ id: number; name: string; avatar: object | null }[]>([])
let searchTimeout: ReturnType<typeof setTimeout> | null = null

const picker = ref<HTMLElement | null>(null)
const pickerLeft = ref(0)

const isPhone = useMediaQuery("(max-width: 767px)")

type DesktopDownload = { platform: string; label: string; size: number | null; url: string }
const desktopRelease = ref<{ version: string | null; downloads: DesktopDownload[] } | null>(null)
const ownPlatform = /Windows/i.test(navigator.userAgent) ? "windows" : /Mac/i.test(navigator.userAgent) ? "darwin" : /Linux|X11/i.test(navigator.userAgent) ? "linux" : null
const desktopDownload = computed(() => {
    const downloads = desktopRelease.value?.downloads ?? []
    return downloads.find((download) => ownPlatform && download.platform.startsWith(ownPlatform)) ?? (ownPlatform ? null : downloads[0] ?? null)
})
const firstOpenHelp = computed(() => {
    const platform = desktopDownload.value?.platform ?? ""
    return platform.startsWith("darwin") ? ctrans("On a Mac, if it says Apple could not verify Verba: click Done, open System Settings, then Privacy & Security, scroll down and click Open Anyway.") : platform.startsWith("windows") ? ctrans("On Windows, if it says Windows protected your PC: click More info, then Run anyway.") : null
})
const otherDesktopDownloads = computed(() => (desktopRelease.value?.downloads ?? []).filter((download) => download !== desktopDownload.value))
const megabytes = (size: number | null) => (size ? `${Math.round(size / 1_000_000)} MB` : "")
const filterStrip = ref<HTMLElement | null>(null)
const { canScrollLeft: filterLeft, canScrollRight: filterRight, scrollBy: scrollFilters } = useScrollArrows(filterStrip)

const pickPeople = computed(() => (isPhone.value && query.value.trim().length < 2 ? calls.quickPeople : coworkers.value))

const actionsRow = ref<HTMLElement | null>(null)
const { width: actionsWidth } = useElementSize(actionsRow)
const FULL_LABELS_MIN_WIDTH = 760
const isCompactActions = computed(() => isPhone.value || (actionsWidth.value > 0 && actionsWidth.value < FULL_LABELS_MIN_WIDTH))

const meetingLabel = computed(() => (isCompactActions.value ? ctrans("Meeting") : ctrans("New meeting")))
const isNewMeetingOpen = ref(false)

const openPicker = (kind: StaffCallKind, event: MouseEvent) => {
    const target = event.currentTarget as HTMLElement
    if (pickKind.value === kind) {
        pickKind.value = null
        return
    }
    pickKind.value = kind
    pickerLeft.value = target.offsetLeft
    query.value = ""
    coworkers.value = []
    nextTick(() => picker.value?.querySelector("input")?.focus())
}

onClickOutside(picker, () => !isPhone.value && (pickKind.value = null), { ignore: [".verba-call-button"] })

const onSearch = () => {
    if (searchTimeout) clearTimeout(searchTimeout)
    if (query.value.trim().length < 2) {
        coworkers.value = []
        return
    }
    searchTimeout = setTimeout(async () => {
        const { data } = await axios.get(route("grp.chat.staff.coworkers.index"), { params: { q: query.value.trim() } })
        coworkers.value = data.data.slice(0, 8)
    }, 250)
}

const conversationWith = async (userId: number): Promise<string> => {
    const { data } = await axios.post(route("grp.chat.staff.conversations.store"), { user_ids: [userId] })
    return data.data.ulid
}

const peopleError = ref<string | null>(null)
const busyPerson = ref<number | null>(null)
const withPerson = async (userId: number, action: (ulid: string) => void) => {
    if (busyPerson.value !== null) return
    busyPerson.value = userId
    peopleError.value = null
    try {
        action(await conversationWith(userId))
    } catch {
        peopleError.value = ctrans("That did not work. Try again.")
    } finally {
        busyPerson.value = null
    }
}

const callCoworker = (userId: number, kind?: StaffCallKind) => {
    const callKind = kind ?? pickKind.value ?? "voice"
    pickKind.value = null
    return withPerson(userId, (ulid) => {
        calledUlid.value = ulid
        return calls.start(ulid, callKind)
    })
}

const messageCoworker = (userId: number) => withPerson(userId, (ulid) => router.visit(route("grp.chat.staff.show", ulid)))

const peopleQuery = ref("")
const peopleFound = ref<{ id: number; name: string; avatar: object | null }[] | null>(null)
let peopleTimeout: ReturnType<typeof setTimeout> | null = null
const searchPeople = () => {
    if (peopleTimeout) clearTimeout(peopleTimeout)
    const typed = peopleQuery.value.trim()
    if (typed.length < 2) {
        peopleFound.value = null
        return
    }
    peopleTimeout = setTimeout(async () => {
        try {
            const { data } = await axios.get(route("grp.chat.staff.coworkers.index"), { params: { q: typed } })
            if (peopleQuery.value.trim() === typed) {
                peopleFound.value = data.data.slice(0, 12)
                peopleError.value = null
            }
        } catch {
            peopleError.value = ctrans("The search did not work. Try again.")
        }
    }, 250)
}
const recentPeople = computed(() => {
    const starredUlids = new Set(starred.value.map((person) => person.conversation_ulid))
    return people.value.filter((person) => !starredUlids.has(person.conversation_ulid))
})

interface Home {
    stories: Story[]
    people: Person[]
    starred?: Person[]
}

const showHome = (home: Home) => {
    stories.value = home.stories ?? []
    people.value = home.people ?? []
    starred.value = home.starred ?? []
    isLoading.value = false
}

onMounted(async () => {
    axios.get(route("grp.chat.staff.desktop.downloads"), { headers: { "X-Background-Request": "1" } })
        .then(({ data }) => (desktopRelease.value = data))
        .catch(() => null)
    const userId = user.value?.id
    const download = reuseRecentHome(() => axios.get<Home>(route("grp.chat.staff.home")))
    download.catch(() => null)

    if (userId) {
        const cached = await readCachedHome<Home>(userId)
        if (cached && isLoading.value) showHome(cached)
    }

    try {
        const { data } = await download
        showHome(data)
        if (userId) writeCachedHome(userId, data)
    } catch {
        return
    } finally {
        isLoading.value = false
    }
})

</script>

<template>
    <div class="verba-home flex h-full flex-1 flex-col overflow-y-auto bg-gray-50 font-desk">
        <div class="mx-auto w-full max-w-6xl flex-1 px-4 sm:px-6 pt-8 pb-12 max-md:px-3 max-md:pb-3 max-md:pt-3">
            <header>
                <div class="text-xs font-medium uppercase tracking-wider text-gray-500">{{ today }}</div>
                <h1 class="mt-1 text-2xl font-semibold text-gray-900 max-md:mt-0 max-md:text-lg max-md:leading-6">{{ greeting }}</h1>
            </header>

            <section ref="actionsRow" class="verba-home-actions relative mt-5 flex flex-wrap items-center gap-2">
                <Button type="tertiary" :label="isCompactActions ? ctrans('Verb') : ctrans('New Verb')" :aria-label="ctrans('New Verb')" class="bg-white" @click="emit('newVerb')">
                    <template #icon><FontAwesomeIcon icon="fal fa-edit" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button v-if="canCreateDesks" type="tertiary" :label="isCompactActions ? ctrans('V·Desk') : ctrans('New V·Desk')" :aria-label="ctrans('New V·Desk')" aria-haspopup="menu" class="bg-white" @click="openDeskMenu">
                    <template #icon><FontAwesomeIcon icon="fal fa-users" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
                    <template v-if="canCreatePublic" #iconRight><FontAwesomeIcon icon="fal fa-chevron-down" class="verba-desk-chevron text-[10px] text-gray-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <FloatingMenu ref="deskMenu" :model="deskMenuItems">
                    <template #item="{ item, props: itemProps }">
                        <a v-bind="itemProps.action" class="flex items-center gap-x-2 px-3 py-2 text-sm">
                            <FontAwesomeIcon :icon="item.icon" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />{{ item.label }}
                        </a>
                    </template>
                </FloatingMenu>
                <span class="mx-1 hidden h-6 w-px bg-gray-200 sm:block" aria-hidden="true" />
                <Button type="tertiary" :label="ctrans('Call')" class="verba-call-button bg-white" @click="openPicker('voice', $event)">
                    <template #icon><FontAwesomeIcon icon="fal fa-phone" class="text-green-600" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="tertiary" :label="isCompactActions ? ctrans('Video') : ctrans('Video call')" :aria-label="ctrans('Video call')" class="verba-call-button bg-white" @click="openPicker('video', $event)">
                    <template #icon><FontAwesomeIcon icon="fal fa-video" class="text-green-600" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="tertiary" :label="meetingLabel" :aria-label="ctrans('New meeting')" aria-haspopup="dialog" class="bg-white" @click="isNewMeetingOpen = true">
                    <template #icon><FontAwesomeIcon icon="fal fa-user-friends" class="text-green-600" fixed-width aria-hidden="true" /></template>
                </Button>
                <NewMeetingDialog v-model:visible="isNewMeetingOpen" />
                <p v-if="callError || peopleError" class="col-span-full basis-full text-xs text-red-600 md:hidden" role="alert">{{ callError ?? peopleError }}</p>
                <div v-if="pickKind" ref="picker" class="absolute top-full z-20 mt-2 w-80 rounded-lg border border-gray-200 bg-white p-3 shadow-lg max-md:static max-md:col-span-full max-md:mt-0 max-md:w-full max-md:shadow-none" :style="{ left: pickerLeft + 'px' }">
                    <InputText v-model="query" autofocus class="w-full" :placeholder="ctrans('Type a name')" @input="onSearch" />
                    <ul class="mt-2 divide-y divide-gray-100">
                        <li v-for="person in pickPeople" :key="person.id">
                            <button type="button" class="flex w-full items-center gap-x-3 rounded px-2 py-2 text-left text-sm hover:bg-gray-50 max-md:min-h-[44px]" @click="callCoworker(person.id)">
                                <span class="relative shrink-0"><span class="block h-7 w-7 overflow-hidden rounded-full bg-gray-100"><Image v-if="person.avatar" :src="person.avatar" :alt="person.name" image-cover /></span><StaffPresenceDot class="absolute bottom-0 right-0" :user-id="person.id" /></span>
                                <span class="flex-1 truncate">{{ nameFor(person.id, person.name) }} <StaffStatusEmoji :user-id="person.id" /></span>
                                <FontAwesomeIcon :icon="pickKind === 'video' ? 'fal fa-video' : 'fal fa-phone'" class="text-gray-400" fixed-width aria-hidden="true" />
                            </button>
                        </li>
                    </ul>
                </div>
            </section>

            <div class="mt-8 grid items-start gap-8 max-md:grid-cols-1 max-md:mt-3 max-md:gap-3 lg:grid-cols-[minmax(0,1fr)_18rem]">
                <section v-if="tab" class="min-w-0 space-y-4">
                    <div v-if="privateOptIn" class="rounded-xl border border-gray-200 bg-white p-5">
                        <h2 class="text-base font-semibold text-gray-900">{{ ctrans("Bring your Slack conversations") }}</h2>
                        <p class="mt-1 max-w-prose text-sm text-gray-600">{{ tab !== "directs" ? ctrans("Say yes once and the Slack private channels you are in come to V·Desks. Only the people in each channel see it.") : ctrans("Say yes once and your Slack direct messages and group chats come to Verbs. Only the people in each conversation see them.") }}</p>
                        <Button type="tertiary" class="mt-4 bg-white" :label="ctrans('Read and say yes')" @click="emit('privateOptIn')">
                            <template #icon><FontAwesomeIcon :icon="faSlack" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
                        </Button>
                    </div>

                    <div v-if="isDesksTab && desks?.length" class="rounded-xl border border-gray-200 bg-white py-2">
                        <h2 class="px-5 pb-1 pt-2 text-base font-semibold text-gray-900">{{ ctrans("Your V·Desks") }}</h2>
                        <Link
                            v-for="desk in desks"
                            :key="desk.key"
                            :href="desk.href"
                            v-bind="desk.visit"
                            class="flex items-center gap-x-3 px-5 py-1.5 text-sm hover:bg-gray-50">
                            <FontAwesomeIcon :icon="desk.icon" class="text-gray-400" fixed-width aria-hidden="true" />
                            <span class="min-w-0 flex-1 truncate" :class="desk.unread > 0 && !desk.isFaint ? 'font-semibold text-gray-900' : 'text-gray-600'">{{ desk.label }}<span v-if="desk.workspace && sharedDeskLabels.has(desk.label)" class="ml-2 font-normal text-gray-400">{{ desk.workspace }}</span></span>
                            <span v-if="desk.mentions > 0" class="shrink-0 rounded-full bg-red-500 px-1.5 text-xs font-semibold leading-5 text-white">@{{ desk.mentions }}</span>
                            <span v-else-if="desk.unread > 0" class="shrink-0 rounded-full bg-gray-100 px-1.5 text-xs leading-5 text-gray-700">{{ desk.unread }}</span>
                        </Link>
                    </div>

                    <div v-if="isDesksTab" class="rounded-xl border border-gray-200 bg-white p-5">
                        <h2 class="text-base font-semibold text-gray-900">{{ ctrans("Bring a Slack private channel") }}</h2>
                        <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm text-gray-600">
                            <li>{{ ctrans("Open the private channel in Slack.") }}</li>
                            <li>{{ ctrans("Type") }} <code class="rounded bg-gray-100 px-1.5 py-0.5 font-mono text-[13px] text-gray-900">/invite @aiku</code> {{ ctrans("and send it.") }}</li>
                            <li>{{ ctrans("It shows up on the left in a moment, for everyone in the channel.") }}</li>
                        </ol>
                    </div>

                    <div v-if="!isDesksTab || !desks?.length" class="flex flex-col items-center rounded-xl border border-dashed border-gray-300 bg-white px-6 py-12 text-center text-gray-500">
                        <FontAwesomeIcon :icon="isDesksTab ? 'fal fa-hashtag' : tab === 'calls' ? 'fal fa-phone' : 'fal fa-edit'" class="mb-3 text-3xl text-gray-400" fixed-width aria-hidden="true" />
                        <p class="text-sm">{{ isDesksTab ? ctrans("Pick a V·Desk on the left, search every channel at the top, or start a private one.") : tab === "calls" ? ctrans("Pick a call on the left to open its chat, or call someone at the top.") : ctrans("Pick a chat on the left, or start a new Verb.") }}</p>
                        <Button v-if="!isDesksTab || canCreateDesks" type="tertiary" class="mt-4 bg-white" :label="isDesksTab ? ctrans('New private V·Desk') : ctrans('New Verb')" @click="isDesksTab ? emit('newVerbration') : emit('newVerb')">
                            <template #icon><FontAwesomeIcon :icon="isDesksTab ? 'fal fa-lock' : 'fal fa-edit'" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
                        </Button>
                    </div>
                </section>

                <section v-else class="min-w-0">
                    <div class="mb-3 flex flex-wrap items-end justify-between gap-3 max-md:mb-2 max-md:gap-2">
                        <div>
                            <h2 class="text-base font-semibold text-gray-900">{{ ctrans("Highlights") }}</h2>
                            <p class="text-sm text-gray-500">{{ ctrans("News from your chats and channels this week") }}</p>
                        </div>
                        <div v-if="filterOptions.length > 2" class="relative isolate min-w-0 max-w-full">
                            <div ref="filterStrip" class="overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                                <SegmentedToggle v-model="filter" :options="filterOptions" soft class="w-max" :aria-label="ctrans('Filter highlights')" />
                            </div>
                            <ScrollFadeArrow direction="left" tone="gray" rounded :visible="filterLeft" @click="scrollFilters(-1)" />
                            <ScrollFadeArrow direction="right" tone="gray" rounded :visible="filterRight" @click="scrollFilters(1)" />
                        </div>
                    </div>

                    <div v-if="isLoading" class="space-y-3">
                        <div class="skeleton h-40 rounded-xl" />
                        <div class="skeleton h-28 rounded-xl" />
                        <div class="skeleton h-28 rounded-xl" />
                    </div>

                    <div v-else-if="!stories.length" class="flex flex-col items-center rounded-xl border border-dashed border-gray-300 bg-white py-16 text-gray-400 max-md:flex-row max-md:justify-center max-md:gap-2 max-md:py-4">
                        <FontAwesomeIcon icon="fal fa-newspaper" class="mb-3 text-4xl max-md:mb-0 max-md:text-lg" fixed-width aria-hidden="true" />
                        <span class="text-sm">{{ ctrans("No news this week yet") }}</span>
                    </div>

                    <div v-else class="space-y-4 max-md:space-y-3">
                        <Link v-for="story in featured" :key="story.id" :href="story.url"
                            class="group flex flex-col overflow-hidden rounded-xl border border-gray-200 bg-white transition-shadow hover:shadow-md sm:flex-row">
                            <div v-if="story.image" class="shrink-0 overflow-hidden bg-gray-100 sm:w-64">
                                <img v-if="typeof story.image === 'string'" :src="story.image" :alt="story.headline" class="h-full max-h-64 w-full object-cover" />
                                <Image v-else :src="story.image" :alt="story.headline" class="h-full w-full" image-cover />
                            </div>
                            <div class="min-w-0 flex-1 p-5 max-md:p-3">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-500">
                                    <span class="inline-flex items-center gap-1 rounded px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide" :class="tagClass[story.category] ?? tagClass.other">
                                        <FontAwesomeIcon :icon="categoryIcon[story.category] ?? categoryIcon.other" fixed-width aria-hidden="true" />{{ categoryLabel(story.category) }}
                                    </span>
                                    <span class="inline-flex items-center gap-1 rounded bg-red-50 px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-red-600">{{ ctrans("Important") }}</span>
                                    <span class="truncate">{{ story.where }} · {{ ago(story.happened_at) }}</span>
                                </div>
                                <h3 class="mt-2 text-xl font-semibold leading-snug max-md:mt-1.5 max-md:text-base max-md:leading-snug text-gray-900 text-balance group-hover:text-[var(--app-accent)]">{{ story.headline }}</h3>
                                <p class="mt-2 max-w-prose text-sm leading-relaxed text-gray-600">{{ story.blurb }}</p>
                                <div class="mt-4 flex items-center justify-between gap-3 max-md:mt-2">
                                    <span class="flex min-w-0 items-center gap-2 text-sm text-gray-600">
                                        <span class="h-6 w-6 shrink-0 overflow-hidden rounded-full bg-gray-200"><Image v-if="story.avatar" :src="story.avatar" :alt="story.author ?? ''" image-cover /></span>
                                        <span class="truncate font-medium text-gray-800">{{ story.author }}</span>
                                    </span>
                                    <span class="flex shrink-0 items-center gap-1 text-sm font-medium text-[var(--app-accent)]">{{ ctrans("Open thread") }}<FontAwesomeIcon icon="fal fa-arrow-right" fixed-width aria-hidden="true" /></span>
                                </div>
                            </div>
                        </Link>

                        <div v-if="others.length" class="divide-y divide-gray-100 overflow-hidden rounded-xl border border-gray-200 bg-white">
                            <Link v-for="story in others" :key="story.id" :href="story.url" class="group flex gap-4 px-5 py-4 max-md:px-3 max-md:py-2.5 hover:bg-gray-50">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-500">
                                        <span class="inline-flex items-center gap-1 rounded px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide" :class="tagClass[story.category] ?? tagClass.other">
                                            <FontAwesomeIcon :icon="categoryIcon[story.category] ?? categoryIcon.other" fixed-width aria-hidden="true" />{{ categoryLabel(story.category) }}
                                        </span>
                                        <span class="truncate">{{ story.where }} · {{ ago(story.happened_at) }}</span>
                                    </div>
                                    <h3 class="mt-1.5 font-semibold leading-snug text-gray-900 group-hover:text-[var(--app-accent)]">{{ story.headline }}</h3>
                                    <p class="mt-1 max-w-prose text-sm text-gray-600">{{ story.blurb }}</p>
                                    <div class="mt-2 flex items-center gap-2 text-xs text-gray-500">
                                        <span class="h-5 w-5 shrink-0 overflow-hidden rounded-full bg-gray-200"><Image v-if="story.avatar" :src="story.avatar" :alt="story.author ?? ''" image-cover /></span>
                                        <span class="truncate">{{ story.author }}</span>
                                    </div>
                                </div>
                                <div v-if="story.image" class="hidden h-24 w-32 shrink-0 overflow-hidden rounded-lg bg-gray-100 sm:block">
                                    <img v-if="typeof story.image === 'string'" :src="story.image" :alt="story.headline" class="h-full w-full object-cover" />
                                    <Image v-else :src="story.image" :alt="story.headline" class="h-full w-full" image-cover />
                                </div>
                            </Link>
                        </div>

                        <section v-if="celebrations.length" class="rounded-xl border border-gray-200 bg-white p-4 max-md:p-3">
                            <div class="mb-3 flex items-center gap-2">
                                <span class="inline-flex items-center gap-1 rounded px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide" :class="tagClass.celebration">
                                    <FontAwesomeIcon :icon="categoryIcon.celebration" fixed-width aria-hidden="true" />{{ ctrans("Celebrations") }}
                                </span>
                            </div>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <div v-for="story in celebrations" :key="story.id" class="flex min-w-0 items-center gap-3 rounded-lg bg-pink-50/60 px-3 py-2.5">
                                    <span class="h-9 w-9 shrink-0 overflow-hidden rounded-full bg-pink-100"><Image v-if="story.avatar" :src="story.avatar" :alt="story.author ?? ''" image-cover /></span>
                                    <div class="min-w-0 flex-1">
                                        <div class="truncate text-sm font-semibold text-gray-900" :title="story.headline">{{ story.headline }}</div>
                                        <div class="truncate text-xs text-gray-500">{{ story.author }} · {{ story.where }} · {{ ago(story.happened_at) }}</div>
                                    </div>
                                    <Button type="tertiary" size="xs" :label="ctrans('Send wishes')" class="shrink-0 bg-white" @click="router.visit(story.url)">
                                        <template #icon><FontAwesomeIcon icon="fal fa-gift" class="text-pink-600" fixed-width aria-hidden="true" /></template>
                                    </Button>
                                </div>
                            </div>
                        </section>

                        <div v-if="!shown.length" class="py-10 text-center text-sm text-gray-400">{{ ctrans("Nothing in this category this week") }}</div>
                    </div>
                </section>

                <aside class="space-y-4">
                    <section v-if="desktopDownload && !isPhone" class="rounded-xl border border-gray-200 bg-white p-4">
                        <div class="flex items-start gap-3">
                            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-[var(--app-accent-soft)] text-lg text-[var(--app-accent)]"><FontAwesomeIcon icon="fal fa-desktop" fixed-width aria-hidden="true" /></span>
                            <div class="min-w-0">
                                <h2 class="text-sm font-semibold text-gray-900">{{ ctrans("Verba for :platform", { platform: desktopDownload.label }) }}</h2>
                                <p class="mt-0.5 text-xs leading-relaxed text-gray-500">{{ ctrans("Faster chats, and messages and calls still reach you with aiku closed. It waits in the tray.") }}</p>
                            </div>
                        </div>
                        <a :href="desktopDownload.url" class="mt-3 flex w-full items-center justify-center gap-2 rounded-lg bg-[var(--app-accent)] px-3 py-2 text-sm font-semibold text-[var(--app-accent-text)] transition hover:bg-[var(--app-accent-strong)] focus:outline-none focus:ring-2 focus:ring-[var(--app-accent)] focus:ring-offset-2">
                            <FontAwesomeIcon icon="fal fa-download" fixed-width aria-hidden="true" />{{ ctrans("Download") }}
                        </a>
                        <p class="mt-2 text-center text-xs text-gray-400">
                            {{ ctrans("Version :version", { version: desktopRelease?.version ?? "" }) }}<template v-if="desktopDownload.size"> · {{ megabytes(desktopDownload.size) }}</template>
                            <template v-for="other in otherDesktopDownloads" :key="other.platform"> · <a :href="other.url" class="underline hover:text-gray-600">{{ other.label }}</a></template>
                        </p>
                        <p v-if="firstOpenHelp" class="mt-2 text-xs leading-relaxed text-gray-500">{{ firstOpenHelp }}</p>
                    </section>
                    <section class="rounded-xl border border-gray-200 bg-white p-4 max-md:p-3">
                        <h2 class="mb-2 text-sm font-semibold text-gray-900">{{ ctrans("People") }}</h2>
                        <span class="relative block">
                            <FontAwesomeIcon icon="fal fa-search" class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-xs text-gray-400" fixed-width aria-hidden="true" />
                            <InputText v-model="peopleQuery" class="w-full !pl-8" size="small" :placeholder="ctrans('Find anyone in the company')" :aria-label="ctrans('Find anyone in the company')" @input="searchPeople" />
                        </span>

                        <p v-if="peopleError" class="mt-2 text-xs text-red-600" role="alert">{{ peopleError }}</p>
                        <div v-if="peopleFound !== null" class="mt-2">
                            <p v-if="!peopleFound.length" class="py-2 text-sm text-gray-400">{{ ctrans("Nobody found") }}</p>
                            <div v-for="person in peopleFound" :key="'found-' + person.id" class="-mx-2 flex items-center gap-2 rounded-lg px-2 py-1.5 hover:bg-gray-50">
                                <button type="button" class="flex min-w-0 flex-1 items-center gap-3 text-left" :title="ctrans('Message :name', { name: person.name })" @click="messageCoworker(person.id)">
                                    <span class="relative shrink-0"><span class="block h-8 w-8 overflow-hidden rounded-full bg-gray-100"><Image v-if="person.avatar" :src="person.avatar" :alt="person.name" image-cover /></span><StaffPresenceDot class="absolute bottom-0 right-0" :user-id="person.id" /></span>
                                    <span class="truncate text-sm font-medium text-gray-800">{{ nameFor(person.id, person.name) }} <StaffStatusEmoji :user-id="person.id" /></span>
                                </button>
                                <button type="button" class="grid h-7 w-7 shrink-0 place-items-center rounded-md text-gray-400 hover:bg-white hover:text-[var(--app-accent)] hover:ring-1 hover:ring-gray-200" :title="ctrans('Message :name', { name: person.name })" @click="messageCoworker(person.id)">
                                    <FontAwesomeIcon icon="fal fa-comment-dots" fixed-width aria-hidden="true" />
                                </button>
                                <button type="button" class="grid h-7 w-7 shrink-0 place-items-center rounded-md text-gray-400 hover:bg-white hover:text-[var(--app-accent)] hover:ring-1 hover:ring-gray-200" :title="ctrans('Call :name', { name: person.name })" @click="callCoworker(person.id, 'voice')">
                                    <FontAwesomeIcon icon="fal fa-phone" fixed-width aria-hidden="true" />
                                </button>
                                <button type="button" class="grid h-7 w-7 shrink-0 place-items-center rounded-md text-gray-400 hover:bg-white hover:text-[var(--app-accent)] hover:ring-1 hover:ring-gray-200" :title="ctrans('Video call :name', { name: person.name })" @click="callCoworker(person.id, 'video')">
                                    <FontAwesomeIcon icon="fal fa-video" fixed-width aria-hidden="true" />
                                </button>
                            </div>
                        </div>

                        <template v-else>
                            <div v-if="isLoading" class="mt-3 space-y-2">
                                <div v-for="n in 4" :key="n" class="skeleton h-9 rounded" />
                            </div>
                            <template v-else>
                                <template v-for="group in [{ key: 'starred', title: ctrans('Starred'), list: starred }, { key: 'recent', title: ctrans('Recent'), list: recentPeople }]" :key="group.key">
                                    <template v-if="group.list.length">
                                        <h3 class="mb-1 mt-3 text-xs font-medium text-gray-500">{{ group.title }}</h3>
                                        <div v-for="person in group.list" :key="group.key + person.conversation_ulid" class="-mx-2 flex items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-gray-50">
                                            <Link :href="route('grp.chat.staff.show', person.conversation_ulid)" class="flex min-w-0 flex-1 items-center gap-3">
                                                <span class="relative shrink-0"><span class="block h-8 w-8 overflow-hidden rounded-full bg-gray-100"><Image v-if="person.avatar" :src="person.avatar" :alt="person.name" image-cover /></span><StaffPresenceDot class="absolute bottom-0 right-0" :user-id="person.user_id" /></span>
                                                <span class="truncate text-sm font-medium text-gray-800">{{ nameFor(person.user_id, person.name) }} <StaffStatusEmoji :user-id="person.user_id" /></span>
                                            </Link>
                                            <button type="button" class="grid h-7 w-7 shrink-0 place-items-center rounded-md text-gray-400 hover:bg-white hover:text-[var(--app-accent)] hover:ring-1 hover:ring-gray-200" :title="ctrans('Call :name', { name: person.name })" @click="call(person, 'voice')">
                                                <FontAwesomeIcon icon="fal fa-phone" fixed-width aria-hidden="true" />
                                            </button>
                                            <button type="button" class="grid h-7 w-7 shrink-0 place-items-center rounded-md text-gray-400 hover:bg-white hover:text-[var(--app-accent)] hover:ring-1 hover:ring-gray-200" :title="ctrans('Video call :name', { name: person.name })" @click="call(person, 'video')">
                                                <FontAwesomeIcon icon="fal fa-video" fixed-width aria-hidden="true" />
                                            </button>
                                        </div>
                                    </template>
                                </template>
                                <p v-if="!starred.length && !recentPeople.length" class="mt-3 text-sm text-gray-400">{{ ctrans("People you message will show here") }}</p>
                            </template>
                        </template>
                    </section>

                </aside>
            </div>
        </div>
        <div v-if="!tab" class="sticky bottom-0 flex flex-wrap gap-x-4 bg-gray-50/90 px-4 py-3 backdrop-blur-sm max-md:static max-md:justify-center max-md:gap-x-5 max-md:border-t max-md:border-gray-200 max-md:bg-transparent max-md:px-3 max-md:py-1 sm:px-6">
            <Link :href="route('grp.profile.edit', { section: 'verba' })" class="flex items-center gap-2 px-1 text-sm text-gray-500 max-md:min-h-[44px] max-md:text-[13px] hover:text-gray-800">
                <FontAwesomeIcon icon="fal fa-palette" fixed-width aria-hidden="true" />{{ ctrans("Default look and feel") }}
            </Link>
            <button v-if="offersPush" type="button" class="flex items-center gap-2 px-1 text-sm text-gray-500 max-md:min-h-[44px] max-md:text-[13px] hover:text-gray-800 disabled:opacity-60" :disabled="busy" @click="enable()">
                <FontAwesomeIcon :icon="busy ? 'fal fa-spinner-third' : 'fal fa-bell'" :spin="busy" fixed-width aria-hidden="true" />{{ ctrans("Turn on notifications") }}
            </button>
            <span v-if="failed" class="flex items-center px-1 text-xs text-red-600">{{ ctrans("Could not change notifications on this device") }}</span>
        </div>
    </div>
</template>
