<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 06 Aug 2026
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from 'vue'
import { Link } from '@inertiajs/vue3'
import { useLocaleStore } from '@/Stores/locale'
import { routeType } from '@/types/route'
import { route } from 'ziggy-js'
import { ctrans, ctransChoice } from '@/Composables/useTrans'
import { library } from '@fortawesome/fontawesome-svg-core'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faChevronDown, faChevronRight } from '@fal'
import { useFormatTime } from '@/Composables/useFormatTime'

const props = defineProps<{
    overview: {
        currency_code: string
        totals: {
            spend: number
            revenue: number
            pending: number
            registrations: number
            unsubscribed: number
            invoices: number
            roas: number | null
            cac: number | null
        }
        baseline: {
            registrations: number
            orders: number
            revenue: number
        }
        before_tracking?: {
            revenue: number
            orders: number
            reliable_from: string | null
        }
        out_of_scope?: {
            kind: 'partners' | 'marketplaces' | 'non_web'
            name: string
            revenue: number
            orders: number
        }[]
        untraced?: {
            visits: number
            visits_since: string | null
            revenue: number
            registrations: number
            orders: number
        }
        channels: {
            name: string
            type: string
            route: routeType
            registrations_route: routeType
            orders_route: routeType
            group: string
            group_label: string
            group_position: number
            unsubscribed: number
            orders: number
            spend: number
            spend_is_estimated?: boolean
            visits: number
            orders: number
            revenue: number
            registrations: number
            roas: number | null
        }[]
        period: string
        period_label: string
        from: string | null
        to: string | null
        referrers: {
            host: string
            kind: 'site' | 'search' | 'ai'
            visitors: number
            visits: number
            registrations: number
            revenue: number
        }[]
        campaigns: {
            name: string
            channel: string
            spend: number
            revenue: number
            registrations: number
            roas: number | null
        }[]
        spend_by_day: { date: string, amount: number }[]
        email: {
            totals: {
                sent: number
                opened: number
                clicked: number
                unsubscribed: number
                estimated_cost: number
                attributed_revenue: number
                attributed_customers: number
                spam_rate: number
                click_rate: number
                unsubscribe_rate: number
                bounce_rate: number
            }
            mailshots: {
                id: number
                subject: string
                type: string
                sent_at: string | null
                sent: number
                opened: number
                clicked: number
                unsubscribed: number
                estimated_cost: number
                attributed_revenue: number
                attributed_customers: number
                prospects_registered: number
                spam_rate: number
                click_rate: number
                unsubscribe_rate: number
                bounce_rate: number
            }[]
        }
        mailshots_route: routeType
    }
}>()

const locale = useLocaleStore()
const money = (value: number) => locale.currencyFormat(props.overview.currency_code, value)

/* Revenue is the accent, spend the neutral reference it is read against. */
const REVENUE_COLOR = '#006300'
const SPEND_COLOR = '#6b7280'
const BAR_TRACK_COLOR = '#f1f1ef'

const maxBarValue = computed(() =>
    Math.max(1, ...props.overview.channels.flatMap(c => [c.spend, c.revenue]))
)
const barWidth = (value: number) => `${Math.max(value > 0 ? 1.5 : 0, (value / maxBarValue.value) * 100)}%`

const hoveredChannel = ref<string | null>(null)

/* 30 days of spend folded into a 30-point sparkline path on a fixed 120x32 viewBox. */
const sparkline = computed(() => {
    const days = props.overview.spend_by_day
    if (days.length < 2) return null

    const max = Math.max(...days.map(d => d.amount), 1)
    const stepX = 120 / (days.length - 1)
    const y = (amount: number) => 29 - (amount / max) * 26

    return {
        path: days.map((d, i) => `${i === 0 ? 'M' : 'L'}${(i * stepX).toFixed(1)},${y(d.amount).toFixed(1)}`).join(' '),
        endX: 120,
        endY: y(days[days.length - 1].amount),
    }
})

/* The same grouping and the same explanations the org and group dashboards carry: a shop manager
   reading this screen should not have to learn a second vocabulary to compare with the level above. */
/* Same toggle as the organisation and group screens. */
const showChannelDetail = ref(true)

/* Each block opens and closes on its own; the header button is a shortcut for all of them at once.
   Out of scope starts closed: a dozen marketplaces is detail nobody needs until they ask. */
const closedGroups = ref<Record<string, boolean>>({ partners: true, marketplaces: true, non_web: true })
const isOpen = (key: string) => showChannelDetail.value && !closedGroups.value[key]
const toggleGroup = (key: string) => {
    if (!showChannelDetail.value) {
        showChannelDetail.value = true
        closedGroups.value = Object.fromEntries(groupedChannels.value.map(group => [group.key, true]).concat([['partners', true], ['marketplaces', true], ['non_web', true]]))
    }
    closedGroups.value = { ...closedGroups.value, [key]: !closedGroups.value[key] }
}
library.add(faChevronDown, faChevronRight)
const chevron = (key: string) => isOpen(key) ? 'fal fa-chevron-down' : 'fal fa-chevron-right'

const groupedChannels = computed(() => {
    const groups: Record<string, any> = {}

    for (const channel of props.overview.channels) {
        const key = channel.group ?? 'other'

        groups[key] ??= {
            key,
            label: channel.group_label ?? key,
            position: channel.group_position ?? 9,
            channels: [],
            visits: 0, orders: 0, spend: 0, pending: 0, revenue: 0, registrations: 0, unsubscribed: 0,
        }

        const g = groups[key]
        g.channels.push(channel)
        g.visits += channel.visits ?? 0
        g.orders += channel.orders ?? 0
        g.spend += channel.spend ?? 0
        g.pending += channel.pending ?? 0
        g.revenue += channel.revenue ?? 0
        g.registrations += channel.registrations ?? 0
        g.unsubscribed += channel.unsubscribed ?? 0
    }

    return Object.values(groups).sort((a: any, b: any) => a.position - b.position)
})

const columnHelp: Record<string, string> = {
    visits: ctrans('Arrivals from this channel, how many of them bought, and the rate between the two. Not unique people: each browser counts once per channel per day, so the same person on two days, or on phone and laptop, counts each time - the same way the ad platforms count their clicks. A storefront arrival is counted when the referrer names the channel; an email click is counted when it is clicked.'),
    spend: ctrans('Ad spend imported for this channel over the period. Email spend is estimated from the emails actually sent, at our per-message price, and marked est.'),
    awaiting: ctrans('Value of orders already placed but not invoiced yet. It moves into Revenue as invoices are raised, and drops if an order is cancelled.'),
    revenue: ctrans('Invoiced sales credited to this channel. Touched, not necessarily caused - a regular who was going to order anyway still counts if they arrived through it.'),
    registrations: ctrans('Customers who signed up after arriving through this channel. A red figure beside it is subscribers lost over the same emails, not subtracted from it.'),
    orders: ctrans('Orders placed after a touch from this channel, counted when the order is placed rather than when it ships.'),
    roas: ctrans('Revenue divided by spend. Blank while money is still awaiting invoice.'),
}

/* A column with one fractional figure in it carries the decimals on every figure: 2 beside 34.83
   reads as a different kind of number, when it is the same count arrived at without a split order. */
const count = (value: number, decimals = false) =>
    decimals || !Number.isInteger(value) ? value.toFixed(2) : value.toString()

const hasDecimals = (values: number[]) => values.some(value => !Number.isInteger(value))

/* Three blocks, each closed by default: the sister companies, the marketplaces, and everything
   that was keyed in by hand. Their lines are detail nobody needs until they ask. */
const outOfScopeKinds = [
    { key: 'partners', label: ctrans('Partners'), help: ctrans('Group companies buying from each other, one line per sister company, whatever sales channel the order was keyed under. Internal trade, not a customer won.') },
    { key: 'marketplaces', label: ctrans('Marketplaces'), help: ctrans('Orders that arrived through a marketplace such as Faire or Zentrada. The marketplace found the buyer, so no channel of ours can claim them and no visit precedes them.') },
    { key: 'non_web', label: ctrans('Non web'), help: ctrans('Orders keyed in by staff: phone, showroom, email, API and the like. No channel can claim them and no visit precedes them.') },
]

const outOfScopeGroups = computed(() => outOfScopeKinds
    .map(kind => {
        const channels = (props.overview?.out_of_scope ?? []).filter(channel => channel.kind === kind.key)
        return {
            ...kind,
            channels,
            revenue: channels.reduce((sum, channel) => sum + channel.revenue, 0),
            orders: channels.reduce((sum, channel) => sum + channel.orders, 0),
        }
    })
    .filter(group => group.channels.length))

/* Direct is what we watched arrive on its own; the rest of the remainder belongs to customers from
   before tracking, whose origin is unknown rather than direct. */
const knownDirect = computed(() => ({
    revenue: Math.max(0, (props.overview?.untraced?.revenue ?? 0) - (props.overview?.before_tracking?.revenue ?? 0)),
    orders: Math.max(0, (props.overview?.untraced?.orders ?? 0) - (props.overview?.before_tracking?.orders ?? 0)),
}))

const beforeTrackingHelp = (reliableFrom: string | null) =>
    ctrans('Customers who registered before tracking started.') + ' '
    + (reliableFrom ? ctrans('Reliable from') + ' ' + useFormatTime(reliableFrom) + '. ' : '')
    + ctrans('These customers signed up before we started recording where people come from, and nothing has been recorded for them since, so we cannot tell whether an ad, a search or a mailshot once brought them. As the recorded history grows past the attribution window this figure shrinks on its own, so read it as the part of Direct that is still a measurement gap.')

/* The hosts behind a channel that is really a family of sites: the assistants behind AI, the
   engines behind Organic search. Google and Bing keep their own channel and are not repeated here. */
const HOSTS_SHOWN = 5

/* Second level: the hosts behind a channel only show when that channel line is opened, so an open
   group stays a short list of channels. */
const openHosts = ref<Record<string, boolean>>({})
const toggleHosts = (type: string) => { openHosts.value = { ...openHosts.value, [type]: !openHosts.value[type] } }
const hasHosts = (channel: { type: string }) => hostsBehind(channel).length > 0

const hostsBehind = (channel: { type: string }) => {
    const kind = { ai: 'ai', 'organic-search': 'search' }[channel.type]
    if (!kind) return []

    /* Five lines and a remainder, never a screenful: the long tail of engines nobody has heard of
       is one line that says how much it adds up to. Referrers arrive sorted by revenue then visits. */
    const byName: Record<string, any> = {}
    for (const referrer of (props.overview?.referrers ?? []).filter(referrer => referrer.kind === kind)) {
        const name = hostName(referrer.host)
        const row = byName[name] ??= { ...referrer, host: name, visits: 0, visitors: 0, revenue: 0, registrations: 0 }
        row.visits += referrer.visits
        row.visitors += referrer.visitors
        row.revenue += referrer.revenue
        row.registrations += referrer.registrations ?? 0
    }
    const hosts = Object.values(byName).sort((a, b) => b.revenue - a.revenue || b.visits - a.visits)
    if (hosts.length <= HOSTS_SHOWN + 1) return hosts

    const rest = hosts.slice(HOSTS_SHOWN)
    return [...hosts.slice(0, HOSTS_SHOWN), {
        host: '__rest__',
        kind,
        visits: rest.reduce((sum, host) => sum + host.visits, 0),
        visitors: rest.reduce((sum, host) => sum + host.visitors, 0),
        revenue: rest.reduce((sum, host) => sum + host.revenue, 0),
        registrations: 0,
        restCount: rest.length,
    }]
}

/* One name per engine or assistant: uk.search.yahoo.com and fr.search.yahoo.com are Yahoo, and
   every country edition folds into the same line. */
const HOST_NAMES: [RegExp, string][] = [
    [/(^|\.)chatgpt\.com$/, 'ChatGPT'],
    [/(^|\.)gemini\.google\.com$/, 'Gemini'],
    [/(^|\.)copilot\.microsoft\.com$/, 'Copilot'],
    [/(^|\.)claude\.ai$/, 'Claude'],
    [/(^|\.)perplexity\.ai$/, 'Perplexity'],
    [/(^|\.)duckduckgo\.com$/, 'DuckDuckGo'],
    [/(^|\.)yahoo\.(com|co\.[a-z]+|[a-z]{2})$/, 'Yahoo'],
    [/(^|\.)yandex\.(com|ru|[a-z]{2})$/, 'Yandex'],
    [/(^|\.)ecosia\.org$/, 'Ecosia'],
    [/(^|\.)seznam\.cz$/, 'Seznam'],
    [/(^|\.)qwant\.com$/, 'Qwant'],
    [/(^|\.)brave\.com$/, 'Brave'],
]

const hostName = (host: string) => HOST_NAMES.find(([pattern]) => pattern.test(host))?.[1] ?? host

const untracedHelp = ctrans('People who typed the address, used a bookmark, or came from somewhere we could not name. Visits are counted directly, once per day; revenue, sign-ups and orders are whatever is left of the shop total once every channel has taken its share. It is not "no marketing": somebody who saw an ad and typed the address later lands here too.')

const unsubscribedHelp = ctrans('People who left our mailing lists over the same period. Shown beside the sign-ups rather than taken off them: an unsubscribe costs permission to email somebody, not the customer, and a mailshot that wins ten sign-ups while losing fifty subscribers is not a mailshot that won ten.')
const pctOf = (part: number, whole: number) => whole > 0 ? Math.round((part / whole) * 100) + '%' : '—'

/* Kept to two decimals: share-weighted orders against visits rounds to 0% below half a percent,
   which reads as nobody having bought when somebody did. */
const conversionRate = (orders: number, visits: number) =>
    visits > 0 ? (orders / visits * 100).toFixed(2) + '%' : '—'
const netRegistrations = (registrations: number, unsubscribed: number, decimals = false) =>
    count(registrations - unsubscribed, decimals).replace('-', '−')

const netRegistrationsHelp = computed(() =>
    count(props.overview.totals.registrations) + ' ' + ctrans('sign-ups') + ' − '
    + count(props.overview.totals.unsubscribed ?? 0) + ' ' + ctrans('unsubscribed') + ' = '
    + netRegistrations(props.overview.totals.registrations, props.overview.totals.unsubscribed ?? 0)
    + '. ' + unsubscribedHelp)

/* Summed from the groups above rather than read off the KPI row, so the last row always adds up to
   the rows a reader can see. */
const channelTotals = computed(() => groupedChannels.value.reduce((totals: any, group: any) => ({
    visits: totals.visits + group.visits,
    spend: totals.spend + group.spend,
    pending: totals.pending + group.pending,
    revenue: totals.revenue + group.revenue,
    registrations: totals.registrations + group.registrations,
    unsubscribed: totals.unsubscribed + group.unsubscribed,
    orders: totals.orders + group.orders,
}), { visits: 0, spend: 0, pending: 0, revenue: 0, registrations: 0, unsubscribed: 0, orders: 0 }))

const decimalColumns = computed(() => ({
    registrations         : hasDecimals([...props.overview.channels.map(channel => channel.registrations), channelTotals.value.registrations]),
    orders                : hasDecimals([...props.overview.channels.map(channel => channel.orders), channelTotals.value.orders]),
    campaignRegistrations : hasDecimals(props.overview.campaigns.map(campaign => campaign.registrations)),
    referrerVisitors      : hasDecimals((props.overview.referrers ?? []).map(referrer => referrer.visitors)),
    referrerRegistrations : hasDecimals((props.overview.referrers ?? []).map(referrer => referrer.registrations)),
}))

const roasIsGood = computed(() => (props.overview.totals.roas ?? 0) >= 1)

const pct = (part: number, whole: number) => whole > 0 ? `${((part / whole) * 100).toFixed(1)}%` : '—'

const rate = (value: number) => `${value.toFixed(2)}%`

/* Registrations are share-weighted, so a channel can legitimately hold 12.5 of them. */
const fmtShare = (value: number) => Number.isInteger(value) ? locale.number(value) : value.toFixed(1)

const typeLabel: Record<string, string> = {
    newsletter: ctrans('Newsletter'),
    marketing: ctrans('Mailshot'),
    invite: ctrans('Prospects'),
}
</script>

<template>
    <div class="px-4 py-5 md:px-6 space-y-6">

        <p v-if="overview.from" class="text-xs text-gray-400">
            {{ ctrans('measured since') }} {{ overview.from }}<span v-if="overview.to"> {{ ctrans('to') }} {{ overview.to }}</span>
        </p>

        <!-- KPI row: ROAS is the hero, everything else supports it -->
        <div class="grid grid-cols-2 lg:grid-cols-3 gap-px rounded-xl overflow-hidden bg-gray-200 ring-1 ring-gray-200">
            <div class="col-span-2 lg:col-span-1 lg:row-span-2 bg-white p-5 flex flex-col justify-center items-start">
                <div class="text-xs text-gray-500">{{ ctrans('Return on ad spend') }}</div>
                <template v-if="overview.totals.roas !== null">
                    <div class="mt-1 text-5xl font-semibold tracking-tight"
                        :class="roasIsGood ? 'text-[#006300] night:text-green-700' : 'text-[#d03b3b] night:text-red-600'">
                        {{ overview.totals.roas.toFixed(2) }}<span class="text-3xl">×</span>
                    </div>
                    <div class="mt-1 text-xs text-gray-500">
                        {{ roasIsGood ? '▲' : '▼' }}
                        {{ roasIsGood ? ctrans('every unit spent comes back') : ctrans('spend is not paying back yet') }}
                    </div>
                </template>
                <template v-else>
                    <div class="mt-1 text-5xl font-semibold tracking-tight text-gray-300">—</div>
                    <div class="mt-1 text-xs text-gray-400">{{ ctrans('no ad spend recorded') }}</div>
                </template>
            </div>

            <div class="bg-white p-5">
                <div class="text-xs text-gray-500">{{ ctrans('Ad spend') }}</div>
                <div class="mt-1 flex items-end justify-between gap-2">
                    <div class="text-2xl font-medium text-gray-800">{{ money(overview.totals.spend) }}</div>
                    <svg v-if="sparkline" viewBox="0 0 124 32" class="w-24 h-8 shrink-0" aria-hidden="true">
                        <path :d="sparkline.path" fill="none" stroke="#c3c2b7" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" />
                        <circle :cx="sparkline.endX" :cy="sparkline.endY" r="4" :fill="SPEND_COLOR"
                            stroke="#ffffff" stroke-width="2" class="night:stroke-[var(--tone-canvas)]" />
                    </svg>
                </div>
                <div v-if="sparkline" class="mt-0.5 text-xs text-gray-400">{{ ctrans('daily, recent') }}</div>
            </div>

            <div class="bg-white p-5">
                <div class="text-xs text-gray-500">{{ ctrans('Revenue marketing touched') }}</div>
                <div class="mt-1 text-2xl font-medium text-gray-800">{{ money(overview.totals.revenue) }}</div>
                <div class="mt-0.5 text-xs text-gray-400">
                    {{ ctrans('of') }} {{ money(overview.baseline?.revenue ?? 0) }} {{ ctrans('taken in total') }}
                </div>
                <!-- Invoicing runs a day or two behind orders; this is what today's marketing already sold -->
                <div v-if="overview.totals.pending > 0" class="mt-0.5 text-xs text-[#006300] night:text-green-700">
                    + {{ money(overview.totals.pending) }} {{ ctrans('placed, awaiting invoice') }}
                </div>
            </div>

            <div class="bg-white p-5">
                <div class="text-xs text-gray-500">{{ ctrans('Cost per customer') }}</div>
                <div class="mt-1 text-2xl font-medium text-gray-800">
                    {{ overview.totals.cac !== null ? money(overview.totals.cac) : '—' }}
                </div>
            </div>

            <div class="bg-white p-5">
                <div class="text-xs text-gray-500">{{ ctrans('New customers marketing touched') }}</div>
                <div class="mt-1 text-2xl font-medium text-gray-800 flex items-baseline gap-1.5">
                    <span>{{ fmtShare(overview.totals.registrations) }}</span>
                    <template v-if="(overview.totals.unsubscribed ?? 0) > 0">
                        <span v-tooltip="unsubscribedHelp" class="text-[#d03b3b] night:text-red-600 cursor-help">
                            − {{ locale.number(overview.totals.unsubscribed) }}
                        </span>
                        <span class="text-gray-300">=</span>
                        <span v-tooltip="netRegistrationsHelp" class="cursor-help"
                              :class="overview.totals.registrations - overview.totals.unsubscribed < 0 ? 'text-[#d03b3b] night:text-red-600' : 'text-gray-600'">
                            {{ netRegistrations(overview.totals.registrations, overview.totals.unsubscribed) }}
                        </span>
                    </template>
                    <span class="text-sm text-gray-400">{{ ctrans('of') }} {{ overview.baseline?.registrations ?? 0 }}</span>
                </div>
                <!-- Sign-ups nobody in marketing can claim: the trade that arrives regardless -->
                <div v-if="(overview.baseline?.registrations ?? 0) > 0 && overview.totals.registrations === 0"
                     class="mt-0.5 text-xs text-[#d03b3b] night:text-red-600">
                    {{ ctrans('none of this period\'s sign-ups came through marketing') }}
                </div>
            </div>
        </div>

        <!-- Channel performance: spend vs revenue, one pair of bars per source -->
        <div class="rounded-xl ring-1 ring-gray-200 bg-white p-5">
            <div class="flex items-center justify-between">
                <div>
                    <span class="text-sm font-medium text-gray-800">{{ ctrans('Channel performance') }}</span>
                    <span class="ml-2 text-xs text-gray-400">{{ overview.period_label.toLowerCase() }}, {{ overview.currency_code }}</span>
                </div>
                <div class="flex items-center gap-4 text-xs text-gray-500">
                    <span class="flex items-center gap-1.5">
                        <span class="w-2.5 h-2.5 rounded-sm" :style="{ background: REVENUE_COLOR }" />{{ ctrans('Revenue') }}
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="w-2.5 h-2.5 rounded-sm" :style="{ background: SPEND_COLOR }" />{{ ctrans('Spend') }}
                    </span>
                </div>
            </div>

            <div v-if="overview.channels.length" class="mt-4">
                <Link v-for="channel in overview.channels" :key="channel.type"
                    :href="route(channel.route.name, channel.route.parameters)"
                    class="relative grid grid-cols-[7rem_minmax(0,1fr)_5.5rem_3.5rem] md:grid-cols-[11rem_minmax(0,1fr)_7rem_4rem] items-center gap-x-3 rounded-lg px-2 py-2.5 hover:bg-gray-50"
                    @mouseenter="hoveredChannel = channel.type" @mouseleave="hoveredChannel = null">

                    <div class="min-w-0">
                        <div class="text-sm text-gray-700 truncate">{{ channel.name }}</div>
                        <div v-if="channel.registrations > 0" class="text-xs text-gray-400 tabular-nums">
                            {{ fmtShare(channel.registrations) }} {{ ctrans('registrations') }}
                        </div>
                        <div v-if="channel.visits > 0" class="text-xs tabular-nums"
                             :class="channel.orders > 0 ? 'text-[#006300] night:text-green-700' : 'text-gray-400'">
                            {{ locale.number(channel.visits) }} {{ ctrans('visits') }} ·
                            {{ fmtShare(channel.orders ?? 0) }} {{ ctrans('bought') }}
                        </div>
                    </div>

                    <!-- Both bars grow from the same baseline on one shared scale, so the pair can be
                         read against each other and across channels without an axis. -->
                    <div class="space-y-1">
                        <div class="h-4 flex items-center">
                            <div class="relative h-2 w-full rounded-r-[3px] night:!bg-gray-100" :style="{ background: BAR_TRACK_COLOR }">
                                <div class="absolute inset-y-0 left-0 rounded-r-[3px]"
                                    :style="{ width: barWidth(channel.revenue), background: REVENUE_COLOR }" />
                            </div>
                        </div>
                        <div class="h-4 flex items-center">
                            <div class="relative h-2 w-full rounded-r-[3px] night:!bg-gray-100" :style="{ background: BAR_TRACK_COLOR }">
                                <div class="absolute inset-y-0 left-0 rounded-r-[3px]"
                                    :style="{ width: barWidth(channel.spend), background: SPEND_COLOR }" />
                            </div>
                        </div>
                    </div>

                    <div class="space-y-1 text-xs tabular-nums whitespace-nowrap">
                        <div class="h-4 flex items-center justify-end"
                            :class="channel.revenue > 0 ? 'text-gray-700' : 'text-gray-300'">
                            {{ channel.revenue > 0 ? money(channel.revenue) : '—' }}
                        </div>
                        <div class="h-4 flex items-center justify-end"
                            :class="channel.spend > 0 ? 'text-gray-500' : 'text-gray-300'">
                            {{ channel.spend > 0 ? money(channel.spend) : '—' }}
                        </div>
                    </div>

                    <div class="text-right text-sm tabular-nums"
                        :class="channel.roas === null ? 'text-gray-300' : channel.roas >= 1 ? 'text-[#006300] night:text-green-700' : 'text-[#d03b3b] night:text-red-600'">
                        {{ channel.roas !== null ? channel.roas.toFixed(2) + '×' : '—' }}
                    </div>

                    <!-- Opens downward: anchored above, the first row's tooltip fell outside the card. -->
                    <div v-if="hoveredChannel === channel.type"
                        class="absolute left-2 top-full z-20 -mt-1 rounded-md bg-gray-900 px-2.5 py-1.5 text-xs text-white shadow-lg pointer-events-none whitespace-nowrap">
                        {{ channel.name }} · {{ fmtShare(channel.registrations) }} {{ ctrans('registrations') }}
                        · {{ ctrans('spend') }} {{ money(channel.spend) }} · {{ ctrans('revenue') }} {{ money(channel.revenue) }}
                    </div>
                </Link>

                <p class="mt-2 px-2 text-xs text-gray-400">
                    {{ ctrans('One shared scale across every channel; the widest bar is') }} {{ money(maxBarValue) }}
                </p>
            </div>

            <!-- The detail under the bars: same table, same wording and same tooltips as the
                 organisation and group dashboards, so the levels can be read against each other. -->
            <div v-if="overview.channels.length" class="mt-5">
                <div class="flex justify-end">
                    <button type="button" @click="showChannelDetail = !showChannelDetail"
                            class="text-xs text-gray-500 hover:text-gray-800 border border-gray-200 rounded-md px-2 py-1">
                        {{ showChannelDetail ? ctrans('Collapse') : ctrans('Expand') }}
                    </button>
                </div>
                <table class="mt-2 w-full text-xs overflow-x-auto">
                    <thead>
                        <tr class="text-gray-400 border-b border-gray-100">
                            <th class="text-left font-normal py-1.5 pr-2">{{ ctrans('Channel') }}</th>
                            <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Visits') }}<sup v-tooltip="columnHelp.visits" class="ml-0.5 text-gray-300 cursor-help">?</sup></th>
                            <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Spend') }}<sup v-tooltip="columnHelp.spend" class="ml-0.5 text-gray-300 cursor-help">?</sup></th>
                            <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Awaiting invoice') }}<sup v-tooltip="columnHelp.awaiting" class="ml-0.5 text-gray-300 cursor-help">?</sup></th>
                            <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Revenue') }}<sup v-tooltip="columnHelp.revenue" class="ml-0.5 text-gray-300 cursor-help">?</sup></th>
                            <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Registrations') }}<sup v-tooltip="columnHelp.registrations" class="ml-0.5 text-gray-300 cursor-help">?</sup></th>
                            <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Orders') }}<sup v-tooltip="columnHelp.orders" class="ml-0.5 text-gray-300 cursor-help">?</sup></th>
                            <th class="text-right font-normal py-1.5 pl-2">{{ ctrans('ROAS') }}<sup v-tooltip="columnHelp.roas" class="ml-0.5 text-gray-300 cursor-help">?</sup></th>
                        </tr>
                    </thead>
                    <tbody v-for="group in groupedChannels" :key="group.key">
                        <tr class="text-gray-900 bg-gray-100/80 border-t-2 border-b border-gray-300 font-medium leading-tight">
                            <td class="py-1 pr-2 text-xs leading-tight cursor-pointer select-none" @click="toggleGroup(group.key)">{{ group.label }}<FontAwesomeIcon :icon="chevron(group.key)" class="text-gray-400 ml-1.5 text-[10px]" fixed-width /></td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[3.5rem_6.5rem_2.75rem]">
                                    <span>{{ group.visits > 0 ? locale.number(group.visits) : '' }}</span>
                                    <span class="text-xs font-normal" :class="group.orders > 0 ? 'text-[#006300] night:text-green-700' : 'text-gray-500'">
                                        <template v-if="group.visits > 0">{{ count(group.orders, decimalColumns.orders) }} {{ ctrans('bought') }}</template>
                                    </span>
                                    <span class="text-xs font-normal" :class="group.orders > 0 ? 'text-[#006300] night:text-green-700' : 'text-gray-500'">
                                        <template v-if="group.visits > 0">{{ conversionRate(group.orders, group.visits) }}</template>
                                    </span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid" :class="showChannelDetail ? '' : 'grid-cols-[5rem_2.75rem]'">
                                    <span>{{ money(group.spend) }}</span>
                                    <span v-if="!showChannelDetail" class="font-normal text-gray-400">{{ pctOf(group.spend, channelTotals.spend) }}</span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap text-gray-500">
                                <span class="inline-grid" :class="showChannelDetail ? '' : 'grid-cols-[5.5rem_2.75rem]'">
                                    <span>{{ group.pending > 0 ? money(group.pending) : '' }}</span>
                                    <span v-if="!showChannelDetail && group.pending > 0" class="font-normal text-gray-400">{{ pctOf(group.pending, channelTotals.pending) }}</span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid" :class="showChannelDetail ? '' : 'grid-cols-[5.5rem_2.75rem]'">
                                    <span>{{ money(group.revenue) }}</span>
                                    <span v-if="!showChannelDetail" class="font-normal text-gray-400">{{ pctOf(group.revenue, channelTotals.revenue) }}</span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap"
                                :class="group.registrations - group.unsubscribed < 0 ? 'text-[#d03b3b] night:text-red-600' : ''">
                                <span class="inline-grid grid-cols-[3.5rem_2.75rem]">
                                    <span>{{ netRegistrations(group.registrations, group.unsubscribed, decimalColumns.registrations) }}</span>
                                    <span></span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid" :class="showChannelDetail ? '' : 'grid-cols-[3.5rem_2.75rem]'">
                                    <span>{{ count(group.orders, decimalColumns.orders) }}</span>
                                    <span v-if="!showChannelDetail" class="font-normal text-gray-400">{{ pctOf(group.orders, channelTotals.orders) }}</span>
                                </span>
                            </td>
                            <td class="text-right pl-2 tabular-nums">
                                {{ group.spend > 0 && group.revenue > 0 ? (group.revenue / group.spend).toFixed(2) + '×' : '' }}
                            </td>
                        </tr>
                        <template v-for="channel in (isOpen(group.key) ? group.channels : [])" :key="channel.type">
                        <!-- A group with a single channel would show the same figures twice; the channel line goes and its hosts hang off the group. -->
                        <tr v-if="group.channels.length > 1" class="border-b border-gray-50 text-gray-600">
                            <td class="py-2 pr-2 pl-5">
                                <Link :href="route(channel.route.name, channel.route.parameters)"
                                      class="text-gray-500 hover:text-gray-900 hover:underline">{{ channel.name }}</Link>
                                <span v-if="hasHosts(channel)" class="cursor-pointer select-none" @click="toggleHosts(channel.type)">
                                    <FontAwesomeIcon :icon="openHosts[channel.type] ? 'fal fa-chevron-down' : 'fal fa-chevron-right'" class="text-gray-400 ml-1.5 text-[10px]" fixed-width />
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[3.5rem_6.5rem_2.75rem]">
                                    <span :class="channel.visits > 0 ? '' : 'text-gray-300'">
                                        {{ channel.visits > 0 ? locale.number(channel.visits) : '—' }}
                                    </span>
                                    <span class="text-xs" :class="channel.orders > 0 ? 'text-[#006300] night:text-green-700' : ''">
                                        <template v-if="channel.visits > 0">{{ count(channel.orders, decimalColumns.orders) }} {{ ctrans('bought') }}</template>
                                    </span>
                                    <span class="text-xs" :class="channel.orders > 0 ? 'text-[#006300] night:text-green-700' : ''">
                                        <template v-if="channel.visits > 0">{{ conversionRate(channel.orders, channel.visits) }}</template>
                                    </span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span v-if="channel.spend_is_estimated" class="text-xs text-gray-400 mr-1"
                                      :title="ctrans('Estimated from emails sent')">{{ ctrans('est.') }}</span>{{ money(channel.spend) }}
                            </td>
                            <td class="text-right px-2 tabular-nums" :class="channel.pending > 0 ? 'text-gray-400' : 'text-gray-300'">
                                {{ money(channel.pending) }}
                            </td>
                            <td class="text-right px-2 tabular-nums">{{ money(channel.revenue) }}</td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[3.5rem_2.75rem]">
                                    <span>
                                        <Link v-if="channel.registrations > 0"
                                              :href="route(channel.registrations_route.name, channel.registrations_route.parameters)"
                                              class="hover:text-gray-900 hover:underline">{{ count(channel.registrations, decimalColumns.registrations) }}</Link>
                                        <template v-else>{{ count(channel.registrations, decimalColumns.registrations) }}</template>
                                    </span>
                                    <span class="text-[#d03b3b] night:text-red-600">
                                        <template v-if="channel.unsubscribed > 0">−{{ count(channel.unsubscribed, true) }}</template>
                                    </span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums">
                                <Link v-if="channel.orders > 0"
                                      :href="route(channel.orders_route.name, channel.orders_route.parameters)"
                                      class="hover:text-gray-900 hover:underline">{{ count(channel.orders, decimalColumns.orders) }}</Link>
                                <template v-else>{{ count(channel.orders, decimalColumns.orders) }}</template>
                            </td>
                            <td class="text-right pl-2 tabular-nums"
                                :class="channel.roas === null ? 'text-gray-300' : channel.roas >= 1 ? 'text-[#006300] night:text-green-700' : 'text-[#d03b3b] night:text-red-600'">
                                {{ channel.roas !== null ? channel.roas.toFixed(2) + '×' : '—' }}
                            </td>
                        </tr>
                        <!-- The hosts behind a channel that is a family of sites (assistants behind AI, engines behind Organic search), one line each: which of them actually sends buyers is
                             the question, and the channel total cannot answer it. Visits per assistant come from the click log, so they reach back to when the channel began;
                             touched customers and revenue are share-weighted like everywhere else. -->
                        <tr v-for="assistant in ((group.channels.length === 1 || openHosts[channel.type]) ? hostsBehind(channel) : [])" :key="assistant.host" class="border-b border-gray-50 text-gray-500">
                            <td class="py-1.5 pr-2 text-xs" :class="group.channels.length === 1 ? 'pl-5' : 'pl-10'"><template v-if="assistant.host === '__rest__'">{{ ctransChoice(':count other|:count others', assistant.restCount) }}</template><template v-else>{{ assistant.host }}</template></td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap text-xs">
                                <span class="inline-grid grid-cols-[3.5rem_6.5rem_2.75rem]">
                                    <span :class="assistant.visits > 0 ? '' : 'text-gray-300'">{{ assistant.visits > 0 ? locale.number(assistant.visits) : '—' }}</span>                                    <span :class="assistant.visitors > 0 ? 'text-[#006300] night:text-green-700' : 'text-gray-500'">{{ count(assistant.visitors, true) }} {{ ctrans('touched') }}</span>                                    <span></span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">{{ money(assistant.revenue) }}</td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right pl-2 tabular-nums text-gray-300">—</td>
                        </tr>
                        </template>
                    </tbody>
                    <tbody>
                        <tr class="text-gray-900 border-t-2 border-gray-400 font-semibold">
                            <td class="py-1.5 pr-2">{{ ctrans('All channels') }}</td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[3.5rem_6.5rem_2.75rem]">
                                    <span>{{ locale.number(channelTotals.visits) }}</span>
                                    <span class="text-xs font-normal" :class="channelTotals.orders > 0 ? 'text-[#006300] night:text-green-700' : 'text-gray-500'">
                                        {{ count(channelTotals.orders, decimalColumns.orders) }} {{ ctrans('bought') }}
                                    </span>
                                    <span class="text-xs font-normal" :class="channelTotals.orders > 0 ? 'text-[#006300] night:text-green-700' : 'text-gray-500'">
                                        {{ conversionRate(channelTotals.orders, channelTotals.visits) }}
                                    </span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid" :class="showChannelDetail ? '' : 'grid-cols-[5rem_2.75rem]'">
                                    <span>{{ money(channelTotals.spend) }}</span>
                                    <span v-if="!showChannelDetail"></span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap text-gray-500">
                                <span class="inline-grid" :class="showChannelDetail ? '' : 'grid-cols-[5.5rem_2.75rem]'">
                                    <span>{{ money(channelTotals.pending) }}</span>
                                    <span v-if="!showChannelDetail"></span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[2.75rem_5.5rem]">
                                    <span class="font-normal text-gray-400 text-left">{{ pctOf(channelTotals.revenue, overview.baseline?.revenue ?? 0) }}</span>
                                    <span>{{ money(channelTotals.revenue) }}</span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap"
                                :class="channelTotals.registrations - channelTotals.unsubscribed < 0 ? 'text-[#d03b3b] night:text-red-600' : ''">
                                <span class="inline-grid grid-cols-[3.5rem_2.75rem]">
                                    <span>{{ netRegistrations(channelTotals.registrations, channelTotals.unsubscribed, decimalColumns.registrations) }}</span>
                                    <span></span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[2.75rem_3.5rem]">
                                    <span class="font-normal text-gray-400 text-left">{{ pctOf(channelTotals.orders, overview.baseline?.orders ?? 0) }}</span>
                                    <span>{{ count(channelTotals.orders, decimalColumns.orders) }}</span>
                                </span>
                            </td>
                            <td class="text-right pl-2 tabular-nums">
                                {{ channelTotals.spend > 0 && channelTotals.revenue > 0 ? (channelTotals.revenue / channelTotals.spend).toFixed(2) + '×' : '' }}
                            </td>
                        </tr>
                    </tbody>
                    <!-- What no channel can claim: typed, bookmarked, or arrived from somewhere we could not
                         name. Kept out of the channel totals - nobody paid for it, so it has no spend and
                         no ROAS - but shown next to them, because it is usually the biggest number here. -->
                    <tbody v-if="overview.untraced">
                        <tr class="text-gray-600 border-b border-dashed border-gray-300 leading-tight">
                            <td class="py-1.5 pr-2 text-xs leading-tight italic">
                                {{ ctrans('Direct') }}
                                <span v-tooltip="untracedHelp" class="ml-1 text-gray-400 cursor-help">?</span>
                            </td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[3.5rem_6.5rem_2.75rem]">
                                    <span :class="overview.untraced.visits > 0 ? '' : 'text-gray-300'"><sup v-if="overview.untraced.visits > 0" class="mr-0.5 text-gray-400">†</sup>{{ overview.untraced.visits > 0 ? locale.number(overview.untraced.visits) : '—' }}</span>
                                    <!-- No "bought" pair here: the orders are the whole remainder of the period while the visits only count from the day the counter started, so the rate would be nonsense. -->
                                    <span></span>
                                    <span></span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[2.75rem_5.5rem]">
                                    <span class="font-normal text-gray-400 text-left">{{ pctOf(knownDirect.revenue, overview.baseline?.revenue ?? 0) }}</span>
                                    <span>{{ money(knownDirect.revenue) }}</span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[3.5rem_2.75rem]">
                                    <span>{{ count(overview.untraced.registrations, decimalColumns.registrations) }}</span>
                                    <span></span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[2.75rem_3.5rem]">
                                    <span class="font-normal text-gray-400 text-left">{{ pctOf(knownDirect.orders, overview.baseline?.orders ?? 0) }}</span>
                                    <span>{{ count(knownDirect.orders, decimalColumns.orders) }}</span>
                                </span>
                            </td>
                            <td class="text-right pl-2 tabular-nums text-gray-300">—</td>
                        </tr>
                        <tr v-if="overview.before_tracking && (overview.before_tracking.revenue > 0 || overview.before_tracking.orders > 0)" class="text-gray-600 border-b border-dashed border-gray-300 leading-tight">
                            <td class="py-1.5 pr-2 text-xs leading-tight italic">{{ ctrans('Before tracking began') }} <span v-tooltip="beforeTrackingHelp(overview.before_tracking.reliable_from)" class="ml-1 text-gray-400 cursor-help">?</span></td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[2.75rem_5.5rem]">
                                    <span class="font-normal text-gray-400 text-left">{{ pctOf(overview.before_tracking.revenue, overview.baseline?.revenue ?? 0) }}</span>
                                    <span>{{ money(overview.before_tracking.revenue) }}</span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[2.75rem_3.5rem]">
                                    <span class="font-normal text-gray-400 text-left">{{ pctOf(overview.before_tracking.orders, overview.baseline?.orders ?? 0) }}</span>
                                    <span>{{ count(overview.before_tracking.orders, decimalColumns.orders) }}</span>
                                </span>
                            </td>
                            <td class="text-right pl-2 tabular-nums text-gray-300">—</td>
                        </tr>
                    </tbody>
                    <!-- Sales that never went through the website: phone, showroom, marketplaces. Listed so the
                         last row still adds up to the total management carries in their head. -->
                    <tbody v-for="group in outOfScopeGroups" :key="group.key">
                        <tr class="text-gray-600 border-b border-dashed border-gray-300 leading-tight">
                            <td class="py-1.5 pr-2 text-xs leading-tight italic"><span class="cursor-pointer select-none" @click="toggleGroup(group.key)">{{ group.label }}<FontAwesomeIcon :icon="chevron(group.key)" class="text-gray-400 ml-1.5 text-[10px]" fixed-width /></span> <span v-tooltip="group.help" class="ml-1 text-gray-400 cursor-help">?</span></td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[2.75rem_5.5rem]">
                                    <span class="font-normal text-gray-400 text-left">{{ pctOf(group.revenue, overview.baseline?.revenue ?? 0) }}</span>
                                    <span>{{ money(group.revenue) }}</span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[2.75rem_3.5rem]">
                                    <span class="font-normal text-gray-400 text-left">{{ pctOf(group.orders, overview.baseline?.orders ?? 0) }}</span>
                                    <span>{{ count(group.orders, decimalColumns.orders) }}</span>
                                </span>
                            </td>
                            <td class="text-right pl-2 tabular-nums text-gray-300">—</td>
                        </tr>
                        <tr v-for="channel in (isOpen(group.key) ? group.channels : [])" :key="channel.name" class="border-b border-gray-50 text-gray-600">
                            <td class="py-1.5 pr-2 pl-5 text-gray-500 italic">{{ channel.name }}</td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[2.75rem_5.5rem]">
                                    <span class="font-normal text-gray-400 text-left">{{ pctOf(channel.revenue, overview.baseline?.revenue ?? 0) }}</span>
                                    <span>{{ money(channel.revenue) }}</span>
                                </span>
                            </td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">
                                <span class="inline-grid grid-cols-[2.75rem_3.5rem]">
                                    <span class="font-normal text-gray-400 text-left">{{ pctOf(channel.orders, overview.baseline?.orders ?? 0) }}</span>
                                    <span>{{ count(channel.orders, decimalColumns.orders) }}</span>
                                </span>
                            </td>
                            <td class="text-right pl-2 tabular-nums text-gray-300">—</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="text-gray-900 border-t-2 border-gray-400 font-semibold">
                            <td class="py-1.5 pr-2">{{ ctrans('Everything') }} <span class="font-normal text-gray-400">{{ ctrans('channels, direct, before tracking, partners, marketplaces and non web') }}</span></td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums text-gray-300">—</td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">{{ money(overview.baseline?.revenue ?? 0) }}</td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">{{ count(overview.baseline?.registrations ?? 0, decimalColumns.registrations) }}</td>
                            <td class="text-right px-2 tabular-nums whitespace-nowrap">{{ count(overview.baseline?.orders ?? 0, decimalColumns.orders) }}</td>
                            <td class="text-right pl-2 tabular-nums text-gray-300">—</td>
                        </tr>
                    </tfoot>
                </table>
                <p v-if="overview.untraced?.visits_since" class="mt-3 text-xs text-gray-400">
                    † {{ ctrans('Direct visits have only been counted since') }} {{ useFormatTime(overview.untraced.visits_since) }}{{ ctrans(', later than the other channels, so they cover a shorter stretch than the direct sales beside them.') }}
                </p>
            </div>

            <div v-else class="mt-4 py-8 text-center">
                <div class="text-sm text-gray-500">{{ ctrans('No channel activity yet') }}</div>
                <div class="mt-1 text-xs text-gray-400">
                    {{ ctrans('Attribution fills this in as visitors register and ad spend is imported') }}
                </div>
            </div>
        </div>

        <!-- Side by side while there is room for both, stacked once there is not -->
        <div class="flex flex-col xl:flex-row gap-6 items-start">

        <!-- Campaign performance: which individual campaigns earn their spend -->
        <div v-if="overview.campaigns.length" class="rounded-xl ring-1 ring-gray-200 bg-white p-5 flex-1 w-full min-w-0">
            <div class="flex items-center justify-between">
                <div>
                    <span class="text-sm font-medium text-gray-800">{{ ctrans('Campaign performance') }}</span>
                    <span class="ml-2 text-xs text-gray-400">{{ overview.period_label.toLowerCase() }}</span>
                </div>
            </div>

            <table class="mt-4 w-full text-xs">
                <thead>
                    <tr class="text-gray-400 border-b border-gray-100">
                        <th class="text-left font-normal py-1.5 pr-2">{{ ctrans('Campaign') }}</th>
                        <th class="text-left font-normal py-1.5 px-2">{{ ctrans('Channel') }}</th>
                        <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Spend') }}</th>
                        <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Revenue') }}</th>
                        <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Registrations') }}</th>
                        <th class="text-right font-normal py-1.5 pl-2">{{ ctrans('ROAS') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="campaign in overview.campaigns" :key="campaign.name + campaign.channel"
                        class="border-b border-gray-50 text-gray-600">
                        <td class="py-2 pr-2 text-gray-700 truncate max-w-[18rem]">{{ campaign.name }}</td>
                        <td class="px-2 text-gray-500">{{ campaign.channel }}</td>
                        <td class="text-right px-2 tabular-nums">{{ money(campaign.spend) }}</td>
                        <td class="text-right px-2 tabular-nums">{{ money(campaign.revenue) }}</td>
                        <td class="text-right px-2 tabular-nums">{{ count(campaign.registrations, decimalColumns.campaignRegistrations) }}</td>
                        <td class="text-right pl-2 tabular-nums"
                            :class="campaign.roas === null ? 'text-gray-300' : campaign.roas >= 1 ? 'text-[#006300] night:text-green-700' : 'text-[#d03b3b] night:text-red-600'">
                            {{ campaign.roas !== null ? campaign.roas.toFixed(2) + '×' : '—' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Who sends us people: the sites linking to us and the search engines finding us -->
        <div v-if="overview.referrers?.length" class="rounded-xl ring-1 ring-gray-200 bg-white p-5 flex-1 w-full min-w-0">
            <div class="flex items-center justify-between">
                <div>
                    <span class="text-sm font-medium text-gray-800">{{ ctrans('Who sends us people') }}</span>
                    <span class="ml-2 text-xs text-gray-400">{{ overview.period_label.toLowerCase() }}</span>
                </div>
            </div>
            <p class="mt-1 text-xs text-gray-400">
                {{ ctrans('Sites linking to us and search engines finding us. A search engine sending people is the case for advertising on it.') }}
            </p>

            <table class="mt-4 w-full text-xs">
                <thead>
                    <tr class="text-gray-400 border-b border-gray-100">
                        <th class="text-left font-normal py-1.5 pr-2">{{ ctrans('Site') }}</th>
                        <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Visitors') }}</th>
                        <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Registrations') }}</th>
                        <th class="text-right font-normal py-1.5 pl-2">{{ ctrans('Revenue') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="referrer in overview.referrers" :key="referrer.host"
                        class="border-b border-gray-50 text-gray-600">
                        <td class="py-2 pr-2 text-gray-700 truncate max-w-[18rem]">
                            {{ referrer.host }}
                            <span v-if="referrer.kind === 'search'" class="text-gray-400">{{ ctrans('search') }}</span>
                            <span v-else-if="referrer.kind === 'ai'" class="text-gray-400">{{ ctrans('AI') }}</span>
                        </td>
                        <td class="text-right px-2 tabular-nums">{{ count(referrer.visitors, decimalColumns.referrerVisitors) }}</td>
                        <td class="text-right px-2 tabular-nums">{{ count(referrer.registrations, decimalColumns.referrerRegistrations) }}</td>
                        <td class="text-right pl-2 tabular-nums">{{ money(referrer.revenue) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        </div>

        <!-- Email marketing: does what we send earn sales, or just unsubscribes? -->
        <div v-if="overview.email" class="rounded-xl ring-1 ring-gray-200 bg-white p-5">
            <div class="flex items-center justify-between">
                <div>
                    <span class="text-sm font-medium text-gray-800">{{ ctrans('Email marketing') }}</span>
                    <span class="ml-2 text-xs text-gray-400">{{ ctrans('sent') }} {{ overview.period_label.toLowerCase() }} · {{ ctrans('cost estimated from SES') }}</span>
                </div>
                <Link :href="route(overview.mailshots_route.name, overview.mailshots_route.parameters)"
                    class="text-xs text-gray-500 hover:text-gray-800">{{ ctrans('All mailshots') }} →</Link>
            </div>

            <div class="mt-4 flex flex-wrap gap-x-8 gap-y-2">
                <div>
                    <span class="text-xs text-gray-500">{{ ctrans('Sent') }}</span>
                    <div class="text-sm text-gray-800 tabular-nums">{{ locale.number(overview.email.totals.sent) }}</div>
                </div>
                <div>
                    <span class="text-xs text-gray-500">{{ ctrans('Opened') }}</span>
                    <div class="text-sm text-gray-800 tabular-nums">{{ pct(overview.email.totals.opened, overview.email.totals.sent) }}</div>
                </div>
                <div>
                    <span class="text-xs text-gray-500">{{ ctrans('Clicked') }}</span>
                    <div class="text-sm text-gray-800 tabular-nums">{{ pct(overview.email.totals.clicked, overview.email.totals.sent) }}</div>
                </div>
                <div>
                    <span class="text-xs text-gray-500">{{ ctrans('Unsubscribed') }}</span>
                    <div class="text-sm text-gray-800 tabular-nums">{{ locale.number(overview.email.totals.unsubscribed) }}</div>
                </div>
                <div>
                    <span class="text-xs text-gray-500">{{ ctrans('Spam rate') }}</span>
                    <div class="text-sm text-gray-800 tabular-nums">{{ rate(overview.email.totals.spam_rate) }}</div>
                </div>
                <div>
                    <span class="text-xs text-gray-500">{{ ctrans('Average click rate') }}</span>
                    <div class="text-sm text-gray-800 tabular-nums">{{ rate(overview.email.totals.click_rate) }}</div>
                </div>
                <div>
                    <span class="text-xs text-gray-500">{{ ctrans('Unsubscribe rate') }}</span>
                    <div class="text-sm text-gray-800 tabular-nums">{{ rate(overview.email.totals.unsubscribe_rate) }}</div>
                </div>
                <div>
                    <span class="text-xs text-gray-500">{{ ctrans('Bounce rate') }}</span>
                    <div class="text-sm text-gray-800 tabular-nums">{{ rate(overview.email.totals.bounce_rate) }}</div>
                </div>
                <div>
                    <span class="text-xs text-gray-500">{{ ctrans('Est. cost') }}</span>
                    <div class="text-sm text-gray-800 tabular-nums">{{ money(overview.email.totals.estimated_cost) }}</div>
                </div>
                <div>
                    <span class="text-xs text-gray-500">{{ ctrans('Revenue marketing touched') }}</span>
                    <div class="text-sm tabular-nums"
                        :class="overview.email.totals.attributed_revenue >= overview.email.totals.estimated_cost ? 'text-[#006300] night:text-green-700' : 'text-[#d03b3b] night:text-red-600'">
                        {{ money(overview.email.totals.attributed_revenue) }}
                    </div>
                </div>
            </div>

            <div v-if="overview.email.mailshots.length" class="mt-4 overflow-x-auto">
                <table class="w-full text-xs">
                    <thead>
                        <tr class="text-gray-400 border-b border-gray-100">
                            <th class="text-left font-normal py-1.5 pr-2">{{ ctrans('Mailshot') }}</th>
                            <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Sent') }}</th>
                            <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Opened') }}</th>
                            <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Clicked') }}</th>
                            <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Unsub') }}</th>
                            <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Spam rate') }}</th>
                            <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Click rate') }}</th>
                            <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Unsub rate') }}</th>
                            <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Bounce rate') }}</th>
                            <th class="text-right font-normal py-1.5 px-2">{{ ctrans('Est. cost') }}</th>
                            <th class="text-right font-normal py-1.5 pl-2">{{ ctrans('Result') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="mailshot in overview.email.mailshots" :key="mailshot.id"
                            class="border-b border-gray-50 text-gray-600">
                            <td class="py-2 pr-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="truncate max-w-[16rem] text-gray-700">{{ mailshot.subject }}</span>
                                    <span class="shrink-0 rounded px-1.5 py-px bg-gray-100 text-gray-500">{{ typeLabel[mailshot.type] ?? mailshot.type }}</span>
                                </div>
                                <div v-if="mailshot.sent_at" class="text-gray-400">{{ mailshot.sent_at }}</div>
                            </td>
                            <td class="text-right px-2 tabular-nums">{{ locale.number(mailshot.sent) }}</td>
                            <td class="text-right px-2 tabular-nums">{{ pct(mailshot.opened, mailshot.sent) }}</td>
                            <td class="text-right px-2 tabular-nums">{{ pct(mailshot.clicked, mailshot.sent) }}</td>
                            <td class="text-right px-2 tabular-nums">{{ mailshot.unsubscribed > 0 ? locale.number(mailshot.unsubscribed) : '—' }}</td>
                            <td class="text-right px-2 tabular-nums">{{ rate(mailshot.spam_rate) }}</td>
                            <td class="text-right px-2 tabular-nums">{{ rate(mailshot.click_rate) }}</td>
                            <td class="text-right px-2 tabular-nums">{{ rate(mailshot.unsubscribe_rate) }}</td>
                            <td class="text-right px-2 tabular-nums">{{ rate(mailshot.bounce_rate) }}</td>
                            <td class="text-right px-2 tabular-nums">{{ money(mailshot.estimated_cost) }}</td>
                            <td class="text-right pl-2 tabular-nums whitespace-nowrap">
                                <template v-if="mailshot.type === 'invite'">
                                    {{ mailshot.prospects_registered }} {{ ctrans('registered') }}
                                </template>
                                <template v-else-if="mailshot.attributed_revenue > 0">
                                    {{ money(mailshot.attributed_revenue) }}
                                </template>
                                <template v-else>
                                    <span class="text-gray-300">—</span>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-else class="mt-4 py-6 text-center text-xs text-gray-400">
                {{ ctrans('No mailshots sent yet') }}
            </div>
        </div>
    </div>
</template>
