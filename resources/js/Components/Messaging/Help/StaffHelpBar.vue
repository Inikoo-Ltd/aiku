<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 28 Nov 2026 01:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { router, usePage, Link } from "@inertiajs/vue3"
import axios from "axios"
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { helpCall, pickWholeScreen } from "@/Components/Messaging/Help/helpSight"
import { useStaffCalls } from "@/Stores/staff-calls"

interface HelpPerson {
    id: number
    username: string
    contact_name: string | null
}

interface HelpGrant {
    ulid: string
    state: "offered" | "active" | "hold" | "ended"
    mode: "seen" | "trust"
    end_reason: string | null
    pulse_seconds: number
    conversation_ulid: string | null
    granter: HelpPerson
    helper: HelpPerson
    started_at: string | null
    expires_at: string
    record_url: string
}

type Side = "helping" | "offered" | "granted"
type Action = "call" | "start" | "share" | "stop" | "end" | "trust" | "seen"

const calls = useStaffCalls()
const shared = computed<Record<Side, HelpGrant | null> | null>(() => usePage().props?.auth?.user?.help ?? null)

const known = ref<Record<string, { side: Side; grant: HelpGrant }>>({})
const startedHere = ref<string | null>(null)
const ended = ref<HelpGrant | null>(null)
const entered = new Set<string>()

const now = ref(Date.now())
let clock: ReturnType<typeof setInterval> | null = null
let pulseTimer: ReturnType<typeof setTimeout> | null = null
let isGone = false

const minutesLeft = (grant: HelpGrant) => Math.max(0, Math.ceil((Date.parse(grant.expires_at) - now.value) / 60000))
const nameOf = (person: HelpPerson) => person.contact_name || person.username

watch(shared, (help) => {
    for (const side of ["offered", "granted", "helping"] as Side[]) {
        const grant = help?.[side]
        if (!grant || known.value[grant.ulid]?.grant.state === "ended") continue
        known.value[grant.ulid] = { side: startedHere.value === grant.ulid ? "helping" : side, grant }
    }
}, { immediate: true })

const open = computed(() => Object.values(known.value).filter(({ side, grant }) =>
    grant.state !== "ended" && !(side === "offered" && grant.started_at && grant.mode === "seen")))

const inCallWith = (grant: HelpGrant) => !!helpCall.panel && calls.active?.call.conversation_ulid === grant.conversation_ulid

const textFor = (side: Side, grant: HelpGrant) => {
    const granter = nameOf(grant.granter)
    const helper = nameOf(grant.helper)
    if (side === "helping") {
        return grant.state === "hold" ? ctrans("On hold: :name cannot see your screen", { name: granter }) : ctrans("You are helping :name in their aiku", { name: granter })
    }
    if (side === "offered") return ctrans(":name lets you help them in their aiku", { name: granter })
    if (grant.state === "hold") return ctrans("You cannot see :name's screen, help is on hold", { name: helper })
    return grant.started_at ? ctrans(":name is helping you in your aiku", { name: helper }) : ctrans(":name may help you in your aiku", { name: helper })
}

const actionsFor = (side: Side, grant: HelpGrant): Action[] => {
    const needsCall = grant.mode === "seen" && !inCallWith(grant)
    if (side === "offered") return [needsCall ? "call" : "start"]
    if (side === "helping") return grant.state === "hold" && inCallWith(grant) && !helpCall.panel?.isSharingWholeScreen() ? ["share", "stop"] : ["stop"]
    return [...(needsCall && !grant.started_at ? ["call" as const] : []), grant.mode === "seen" ? "trust" : "seen", "end"]
}

const bars = computed(() => {
    now.value
    return open.value
        .filter(({ grant }) => minutesLeft(grant) > 0)
        .map(({ side, grant }) => ({ side, grant, text: textFor(side, grant), actions: actionsFor(side, grant) }))
})

const endedText = computed(() => {
    if (!ended.value) return ""
    const reasons: Record<string, string> = {
        sight_lost: ctrans("Help ended: the screen could not be seen for too long"),
        call_ended: ctrans("Help ended: the call ended"),
        expired: ctrans("Help ended: the time is up"),
    }
    return reasons[ended.value.end_reason ?? ""] ?? ctrans("Help ended")
})

const freshLayout = { headers: { "X-Reload-Layout": "1" } }
const openTheirAiku = () => router.visit(route("grp.dashboard.show"), freshLayout)

const take = (side: Side, grant: HelpGrant, byMe = false) => {
    const before = known.value[grant.ulid]?.grant.state
    known.value[grant.ulid] = { side, grant }

    if (grant.state === "active" && startedHere.value === grant.ulid && !entered.has(grant.ulid)) {
        entered.add(grant.ulid)
        openTheirAiku()
    }
    if (grant.state !== "ended" || before === "ended") return

    if (!byMe && grant.end_reason !== "replaced" && side !== "offered") ended.value = grant
    if (side === "helping") {
        if (startedHere.value === grant.ulid) helpCall.panel?.stopSharing().catch(() => null)
        startedHere.value = null
        openTheirAiku()
    }
}

const askAll = async () => {
    for (const { side, grant } of open.value) {
        const watching = side === "granted" && grant.mode === "seen" && !!grant.started_at && inCallWith(grant)
        try {
            const { data } = await axios.post(
                route("grp.chat.staff.help.pulse", grant.ulid),
                watching ? { seeing: helpCall.panel!.seesScreenOf(grant.helper.id) } : {},
                { headers: { "X-Background-Request": "1" }, timeout: 1500 }
            )
            take(side, data)
        } catch { }
    }
}

let asking = false
let askOnceMore = false

/** One at a time: a late "I can see it" must never land after "I cannot" and lend the access again. */
const pulse = async () => {
    if (asking) {
        askOnceMore = true
        return
    }
    asking = true
    do {
        askOnceMore = false
        await askAll()
    } while (askOnceMore && !isGone)
    asking = false
}

const pulseAgain = async () => {
    if (isGone) return
    const everyMs = (open.value[0]?.grant.pulse_seconds ?? 2) * 1000
    const startedAt = Date.now()
    if (open.value.length) await pulse()
    if (!isGone) pulseTimer = setTimeout(pulseAgain, Math.max(0, everyMs - (Date.now() - startedAt)))
}

let saw: boolean | null = null
const tellAtOnceWhenBlind = () => {
    const watched = open.value.find(({ side, grant }) => side === "granted" && grant.mode === "seen" && grant.started_at && inCallWith(grant))
    const sees = watched ? helpCall.panel!.seesScreenOf(watched.grant.helper.id) : null
    if (saw !== null && sees !== null && saw !== sees) pulse()
    saw = sees
}

const busy = ref<string | null>(null)
const errorFor = ref<Record<string, string>>({})

const failureText = (error: any) => error?.response?.status === 422
    ? Object.values(error.response.data?.errors ?? {}).flat()[0] as string ?? error.response.data?.message
    : ctrans("It could not be changed, it may have ended already")

const shareWholeScreen = async (): Promise<boolean> => {
    if (helpCall.panel?.isSharingWholeScreen()) return true
    const stream = await pickWholeScreen()
    if (!stream) throw new Error(ctrans("Share your entire screen, not a window or a tab"))
    await helpCall.panel!.shareScreen(stream)
    return true
}

const act = async (side: Side, grant: HelpGrant, action: Action) => {
    if (busy.value) return
    errorFor.value = {}
    busy.value = grant.ulid
    try {
        if (action === "call") {
            await calls.start(grant.conversation_ulid!, "voice")
        } else if (action === "share") {
            await shareWholeScreen()
        } else if (action === "start") {
            if (grant.mode === "seen") await shareWholeScreen()
            const { data } = await axios.post(route("grp.chat.staff.help.start", grant.ulid))
            startedHere.value = grant.ulid
            take("helping", data)
            pulse()
        } else if (action === "trust" || action === "seen") {
            take(side, (await axios.patch(route("grp.chat.staff.help.mode.update", grant.ulid), { mode: action })).data)
        } else {
            take(side, (await axios.delete(route("grp.chat.staff.help.destroy", grant.ulid))).data, true)
        }
    } catch (error: any) {
        if (error?.name !== "NotAllowedError") {
            errorFor.value = { [grant.ulid]: error?.response ? failureText(error) : error?.message || ctrans("The screen could not be shared") }
        }
    } finally {
        busy.value = null
    }
}

const actionLabel: Record<Action, string> = {
    call: ctrans("Call"),
    start: ctrans("Start"),
    share: ctrans("Share screen"),
    stop: ctrans("Stop"),
    end: ctrans("End now"),
    trust: ctrans("Fully trust"),
    seen: ctrans("Only while I see"),
}

const actionHint: Partial<Record<Action, string>> = {
    trust: ctrans("They carry on even if you cannot see, the call drops or you close aiku, until the time is up"),
    seen: ctrans("They can only act while you can see their screen"),
    share: ctrans("Share your entire screen so help can go on"),
}

let stopListening: (() => void) | null = null
const heldAt = ref(0)

watch(() => shared.value?.granted?.ulid, () => (ended.value = null))

onMounted(() => {
    clock = setInterval(() => {
        now.value = Date.now()
        tellAtOnceWhenBlind()
    }, 1000)
    pulseAgain()
    stopListening = router.on("httpException", (event) => {
        if (event.detail.response.status !== 423) return
        event.preventDefault()
        heldAt.value = Date.now()
        pulse()
    })
})

onBeforeUnmount(() => {
    isGone = true
    if (clock) clearInterval(clock)
    if (pulseTimer) clearTimeout(pulseTimer)
    stopListening?.()
})
</script>

<template>
    <div v-if="bars.length || ended" class="fixed left-1/2 top-1 z-[90] flex w-[calc(100vw-2rem)] max-w-lg -translate-x-1/2 flex-col gap-1 md:w-max md:max-w-[calc(100vw-2rem)] md:flex-row">
        <div
            v-for="bar in bars"
            :key="bar.grant.ulid"
            role="status"
            class="flex items-center gap-2 rounded-md border border-amber-300 bg-amber-100 px-2.5 py-1 text-xs text-amber-900 shadow"
            :class="bar.grant.state === 'hold' && (now - heldAt < 2000 ? 'ring-4 ring-amber-500' : 'ring-2 ring-amber-500')">
            <span class="min-w-0 flex-1 truncate">
                <span class="font-semibold">{{ bar.text }}</span>
                · {{ ctrans(":minutes min left", { minutes: minutesLeft(bar.grant) }) }}
                · <Link :href="bar.grant.record_url" class="underline">{{ ctrans("Changes made") }}</Link>
                <span v-if="errorFor[bar.grant.ulid]" class="text-red-700"> · {{ errorFor[bar.grant.ulid] }}</span>
            </span>
            <button
                v-for="action in bar.actions"
                :key="action"
                type="button"
                v-tooltip="actionHint[action]"
                class="shrink-0 rounded border border-amber-400 px-2 py-0.5 font-semibold disabled:opacity-50"
                :class="action === 'end' ? 'border-red-600 bg-red-600 text-white hover:bg-red-700' : 'bg-white text-amber-900 hover:bg-amber-50'"
                :disabled="busy === bar.grant.ulid"
                @click="act(bar.side, bar.grant, action)">
                {{ actionLabel[action] }}
            </button>
        </div>
        <div v-if="ended" role="status" class="flex items-center gap-2 rounded-md border border-amber-300 bg-amber-100 px-2.5 py-1 text-xs text-amber-900 shadow">
            <span class="min-w-0 flex-1 truncate">
                <span class="font-semibold">{{ endedText }}</span>
                · <Link :href="ended.record_url" class="underline">{{ ctrans("Changes made") }}</Link>
            </span>
            <button type="button" :aria-label="ctrans('Close')" class="shrink-0 rounded px-1.5 py-0.5 font-semibold hover:bg-amber-200" @click="ended = null">×</button>
        </div>
    </div>
</template>
