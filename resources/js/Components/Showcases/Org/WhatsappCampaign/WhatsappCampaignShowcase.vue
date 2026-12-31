<!--
  - Author: eka yudinata (https://github.com/ekayudinata)
  - Copyright (c) 2026, eka yudinata
  -->

<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from "vue"
import { Link, router } from "@inertiajs/vue3"
import axios from "axios"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faWhatsapp } from "@fortawesome/free-brands-svg-icons"
import { faUsers } from "@fortawesome/free-solid-svg-icons"
import { faPauseCircle, faPlayCircle } from "@fal"
import Message from "@/Components/Pure/Message.vue"
import Popover from "@/Components/Utils/AnchoredPopover.vue"
import { VueDatePicker } from "@vuepic/vue-datepicker"
import { toZonedTime, formatInTimeZone } from "date-fns-tz"
import { Pie } from "vue-chartjs"
import { Chart as ChartJS, Title, Tooltip as ChartTooltip, Legend, ArcElement } from "chart.js"
import Timeline from "@/Components/Utils/Timeline.vue"
import TabsBoxDisplay from "@/Components/Dashboards/TabsBoxDisplay.vue"
import WhatsappTemplatePreview from "@/Components/Chat/WhatsappTemplatePreview.vue"
import PureMultiselect from "@/Components/Pure/PureMultiselect.vue"
import ModalConfirmation from "@/Components/Utils/ModalConfirmation.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { routeType } from "@/types/route"

ChartJS.register(Title, ChartTooltip, Legend, ArcElement)

const props = defineProps<{
    timeline: Record<string, any>
    stats: { label: string; key: string; icon: string; value: number }[]
    campaign: {
        name: string
        state: string
        state_label: string
        recipients_count: number
        scheduled_at: string | null
        sent_at: string | null
    }
    status: string
    template: {
        label: string
        language: string
        header: { format?: string; text?: string | null } | null
        body: string | null
        footer: string | null
        buttons: { type?: string; text?: string }[]
        mergeTags: string[]
        mediaPreview?: string | null
    } | null
    workshopRoute: routeType
    sendRoute: routeType
    scheduleRoute: routeType
    cancelScheduleRoute: routeType
    stopRoute: routeType
    resumeRoute: routeType
    canResume: boolean
    isConfigured: boolean
    timeZoneOptions: { label: string; value: string }[]
    defaultShopTimezone: string
    mergeTags: { value: string }[]
    businessName: string
    groupId: number
    campaignId: number
    fillProgress: { done: number; total: number; state: string; started_at: string | null }
}>()

const inProgress = ref(false)
const scheduleInProgress = ref(false)
const actionError = ref<string | null>(null)

const showSchedulePicker = ref(false)
const schedulePicker = ref()
const scheduleDateTime = ref<string | null>(null)
const minDateTime = ref<string>(new Date().toISOString())
const nowUtc = ref(new Date())
const selectedTimezone = ref(props.defaultShopTimezone || "UTC")

const isReady = computed(() => props.status === "ready")
// Timeline, stats and chart only say anything once a campaign has left the drafting stage.
const hasLeftDraft = computed(() => !["in_process", "ready"].includes(props.status))

const tabsBox = computed(() => [
    {
        label: ctrans("Delivery"),
        tabs: props.stats.map((stat) => ({
            tab_slug: stat.key,
            label: stat.label,
            value: stat.value ?? 0,
            type: "number",
            icon: stat.icon,
            icon_data: { icon: stat.icon, tooltip: stat.label },
        })),
    },
])

// Clicked has no data source yet, so it would only ever add an empty slice and a dead legend row.
const chartStats = computed(() => props.stats.filter((stat) => stat.key !== "number_clicked"))

const totalValue = computed(() =>
    chartStats.value.reduce((total, stat) => total + (stat.value || 0), 0)
)

const statusColors: Record<string, string> = {
    number_sent: "#6b7280",
    number_delivered: "#38bdf8",
    number_read: "#22c55e",
    number_failed: "#fb7185",
}

const dataSet = computed(() => ({
    labels: chartStats.value.map((stat) => stat.label),
    datasets: [
        {
            data: chartStats.value.map((stat) => stat.value || 0),
            backgroundColor: chartStats.value.map((stat) => statusColors[stat.key] ?? "#6b7280"),
            hoverOffset: 4,
        },
    ],
}))

const pieOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: {
            labels: {
                usePointStyle: true,
                pointStyle: "circle",
            },
        },
    },
}
const isScheduled = computed(() => props.status === "scheduled")
const isDraft = computed(() => props.status === "in_process")
const isSending = computed(() => props.status === "sending")
const isResumable = computed(() => props.status === "stopped" && props.canResume)

// The picker resolves each recipient's merge tags on a queue, and a send started while that is
// still walking would go out against rows holding no values at all. Seeded from the server so a
// reload mid fill shows the bar rather than a button that disables itself a moment later.
const fillProgress = ref(props.fillProgress)

// A reload re-reads the fill from the server, so the broadcast's answer is replaced by the
// authoritative one rather than left behind as the older of two truths.
watch(() => props.fillProgress, (progress) => {
    fillProgress.value = progress
})

const isFilling = computed(() => fillProgress.value?.state === "filling")

const fillPct = computed(() => {
    const { done = 0, total = 0 } = fillProgress.value ?? {}

    return total ? Math.round((done / total) * 100) : 0
})

// Extrapolated from the rate so far rather than a fixed guess at throughput: the workers are
// shared, so the only honest estimate is the one this campaign's own slices have earned.
const fillRemainingText = computed(() => {
    const { done = 0, total = 0, started_at } = fillProgress.value ?? {}
    if (!total || !done || !started_at) return null

    const elapsedMs = Date.now() - new Date(started_at).getTime()
    if (elapsedMs <= 0) return null

    const remainingMinutes = Math.ceil((elapsedMs * (total - done)) / done / 60000)

    return remainingMinutes <= 1
        ? ctrans("less than a minute left")
        : ctrans(":min min left", { min: String(remainingMinutes) })
})

const fillChannel = computed(() => `grp.${props.groupId}.whatsapp-campaigns.${props.campaignId}`)

onMounted(() => {
    if (!props.groupId || !props.campaignId || !(window as any).Echo) return

    ;(window as any).Echo.private(fillChannel.value).listen(
        ".whatsapp-campaign.fill-progress",
        (event: { done: number; total: number; state: string; started_at: string | null }) => {
            const wasFilling = isFilling.value
            fillProgress.value = event

            // The count and the campaign state are both server side, so the page has to go back
            // for them once there is nothing left to resolve.
            if (wasFilling && event.state === "finished") {
                router.reload()
            }
        }
    )
})

onUnmounted(() => {
    if (!props.groupId || !props.campaignId || !(window as any).Echo) return

    ;(window as any).Echo.leave(fillChannel.value)
})

// The same conditions the server enforces, so the tooltip explains a refusal before it happens
const blockedReason = computed(() => {
    if (!props.template) return ctrans("Choose a template first")
    if (!props.campaign.recipients_count) return ctrans("This campaign has no recipients")
    if (!props.isConfigured) return ctrans("WhatsApp is not configured for this shop")
    if (isFilling.value) return ctrans("Preparing recipient data…")

    return null
})

const scheduledInstant = computed(() => {
    if (!scheduleDateTime.value) return null
    const instant = new Date(scheduleDateTime.value)

    return isNaN(instant.getTime()) ? null : instant
})

const schedulePreview = computed(() => {
    const instant = scheduledInstant.value
    if (!instant) return null
    const tz = selectedTimezone.value

    return {
        inSelectedTimezone: formatInTimeZone(instant, tz, "EEEE d MMMM yyyy',' HH:mm"),
        inUtc: formatInTimeZone(instant, "UTC", "d MMM yyyy',' HH:mm"),
        isInThePast: instant.getTime() <= Date.now(),
    }
})

const canConfirmSchedule = computed(() => !!schedulePreview.value && !schedulePreview.value.isInThePast)

const scheduledAtLabel = computed(() => {
    if (!props.campaign.scheduled_at) return null
    const instant = new Date(props.campaign.scheduled_at)
    if (isNaN(instant.getTime())) return null

    return formatInTimeZone(instant, selectedTimezone.value, "d MMM yyyy',' HH:mm")
})

const sentAtLabel = computed(() => {
    if (!props.campaign.sent_at) return null
    const instant = new Date(props.campaign.sent_at)
    if (isNaN(instant.getTime())) return null

    return formatInTimeZone(instant, selectedTimezone.value, "d MMM yyyy',' HH:mm")
})

const minTime = computed(() => {
    const noRestriction = { hours: 0, minutes: 0, seconds: 0 }
    const instant = scheduledInstant.value
    if (!instant) return noRestriction
    const tz = selectedTimezone.value

    if (formatInTimeZone(instant, tz, "yyyy-MM-dd") !== formatInTimeZone(nowUtc.value, tz, "yyyy-MM-dd")) {
        return noRestriction
    }

    const nowZoned = toZonedTime(nowUtc.value, tz)

    return {
        hours: nowZoned.getHours(),
        minutes: nowZoned.getMinutes(),
        seconds: nowZoned.getSeconds(),
    }
})

const errorFrom = (exception: any, fallback: string) =>
    exception?.response?.data?.errors?.campaign?.[0] ??
    exception?.response?.data?.message ??
    fallback

const postCampaignAction = async (action: routeType, fallbackError: string, payload: Record<string, unknown> = {}) => {
    actionError.value = null

    try {
        await axios.post(route(action.name, action.parameters), payload)
    } catch (exception: any) {
        actionError.value = errorFrom(exception, fallbackError)
    } finally {
        router.reload()
    }
}

const handleSendNow = async () => {
    if (inProgress.value) return
    inProgress.value = true

    await postCampaignAction(props.sendRoute, ctrans("Failed to send campaign"))

    inProgress.value = false
}

const handleStop = async () => {
    if (inProgress.value) return
    inProgress.value = true

    await postCampaignAction(props.stopRoute, ctrans("Failed to stop the campaign"))

    inProgress.value = false
}

const handleResume = async () => {
    if (inProgress.value) return
    inProgress.value = true

    await postCampaignAction(props.resumeRoute, ctrans("Failed to resume the campaign"))

    inProgress.value = false
}

const openSchedulePicker = (event: Event) => {
    nowUtc.value = new Date()
    minDateTime.value = nowUtc.value.toISOString()
    scheduleDateTime.value = null

    schedulePicker.value?.show(event)
    showSchedulePicker.value = true
}

const closeSchedulePicker = () => {
    showSchedulePicker.value = false
    schedulePicker.value?.hide()
}

const confirmSchedule = async () => {
    const preview = schedulePreview.value
    if (!preview || preview.isInThePast) {
        return
    }

    scheduleInProgress.value = true
    const scheduledAt = scheduledInstant.value!.toISOString()
    closeSchedulePicker()

    await postCampaignAction(props.scheduleRoute, ctrans("Failed to schedule campaign"), { scheduled_at: scheduledAt })

    scheduleInProgress.value = false
}

const handleCancelSchedule = async () => {
    if (inProgress.value) return
    inProgress.value = true

    await postCampaignAction(props.cancelScheduleRoute, ctrans("Failed to cancel the schedule"))

    inProgress.value = false
}
</script>

<template>
    <div class="w-full px-4 sm:px-6 py-8 space-y-6">
        <Message v-if="isScheduled && scheduledAtLabel" severity="info" :closable="false">
            {{ ctrans("This campaign is scheduled for") }} {{ scheduledAtLabel }} ({{ selectedTimezone }}).
        </Message>

        <template v-if="hasLeftDraft">
            <Timeline :options="timeline" :state="status" :slidesPerView="5" />

            <TabsBoxDisplay :tabs_box="tabsBox" />
        </template>

        <div class="flex flex-col lg:flex-row gap-6">
            <section class="flex-1 rounded-xl border border-gray-200 overflow-hidden self-start w-full">
                <header class="bg-gray-50 border-b border-gray-200 px-4 py-3 text-sm font-medium text-gray-700">
                    {{ ctrans("Summary") }}
                </header>

                <dl class="divide-y divide-gray-100 text-sm">
                    <div class="flex justify-between gap-4 px-4 py-3">
                        <dt class="text-gray-500">{{ ctrans("Campaign name") }}</dt>
                        <dd class="text-gray-800 text-right">{{ campaign.name }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 px-4 py-3">
                        <dt class="text-gray-500">{{ ctrans("Status") }}</dt>
                        <dd class="text-gray-800 text-right">{{ campaign.state_label }}</dd>
                    </div>
                    <div v-if="scheduledAtLabel" class="flex justify-between gap-4 px-4 py-3">
                        <dt class="text-gray-500">{{ ctrans("Scheduled for") }}</dt>
                        <dd class="text-gray-800 text-right">
                            {{ scheduledAtLabel }}
                            <span class="text-gray-500">({{ selectedTimezone }})</span>
                        </dd>
                    </div>
                    <div v-if="sentAtLabel" class="flex justify-between gap-4 px-4 py-3">
                        <dt class="text-gray-500">{{ ctrans("Sent on") }}</dt>
                        <dd class="text-gray-800 text-right">
                            {{ sentAtLabel }}
                            <span class="text-gray-500">({{ selectedTimezone }})</span>
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4 px-4 py-3">
                        <dt class="text-gray-500">{{ ctrans("WhatsApp number") }}</dt>
                        <dd class="text-gray-800 text-right flex items-center gap-2 justify-end">
                            <FontAwesomeIcon :icon="faWhatsapp" class="text-green-500" fixed-width />
                            {{ businessName }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4 px-4 py-3">
                        <dt class="text-gray-500">{{ ctrans("Template") }}</dt>
                        <dd class="text-gray-800 text-right">
                            <template v-if="template">{{ template.label }} ({{ template.language }})</template>
                            <Link v-else :href="route(workshopRoute.name, workshopRoute.parameters)"
                                class="text-[var(--app-accent)] hover:text-[var(--app-accent-strong)]">
                                {{ ctrans("Choose a template") }}
                            </Link>
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4 px-4 py-3">
                        <dt class="text-gray-500 flex items-center gap-2">
                            <FontAwesomeIcon :icon="faUsers" class="text-gray-400" fixed-width />
                            {{ ctrans("Recipients") }}
                        </dt>
                        <dd class="text-gray-800 text-right">{{ campaign.recipients_count }}</dd>
                    </div>
                </dl>

                <div v-if="isFilling" class="border-t border-gray-200 px-4 py-3">
                    <div class="flex items-center justify-between gap-4 text-xs">
                        <span class="text-gray-600 flex items-center gap-2">
                            <LoadingIcon />
                            {{ ctrans("Preparing recipient data") }}
                        </span>
                        <span class="text-gray-500 tabular-nums">
                            {{ fillProgress.done.toLocaleString() }} / {{ fillProgress.total.toLocaleString() }}
                            ({{ fillPct }}%)
                        </span>
                    </div>

                    <div class="mt-2 h-2.5 rounded-full bg-gray-100 overflow-hidden">
                        <div class="h-full rounded-full bg-[var(--app-accent)] transition-all duration-300"
                            :style="{ width: fillPct + '%' }" />
                    </div>

                    <div v-if="fillRemainingText" class="mt-1 text-right text-xs text-gray-400">
                        {{ fillRemainingText }}
                    </div>
                </div>

                <div v-if="isReady || isScheduled || isDraft || isSending || isResumable"
                    class="border-t border-gray-200 px-4 py-3 flex items-center justify-end gap-2">
                    <!-- Still a draft: the same controls are shown disabled so the tooltip can
                         say what is missing, rather than the whole bar vanishing without a word.
                         The tooltip sits on a wrapper because a natively disabled button fires no
                         hover events, which would leave the reason unreadable. -->
                    <template v-if="isDraft">
                        <span v-tooltip="blockedReason ?? undefined">
                            <Button
                                :label="ctrans('Schedule')"
                                type="tertiary"
                                icon="fal fa-clock"
                                disabled />
                        </span>

                        <span v-tooltip="blockedReason ?? undefined">
                            <Button
                                :label="ctrans('Send now')"
                                type="primary"
                                icon="fal fa-paper-plane"
                                disabled />
                        </span>
                    </template>

                    <template v-else-if="isReady">
                        <span v-tooltip="blockedReason ?? undefined">
                            <Button
                                :label="ctrans('Schedule')"
                                type="tertiary"
                                icon="fal fa-clock"
                                :disabled="!!blockedReason || scheduleInProgress"
                                :loading="scheduleInProgress"
                                @click="openSchedulePicker" />
                        </span>

                        <ModalConfirmation
                            :title="ctrans('Are you sure you want to send this campaign now?')"
                            :description="ctrans('This will send the WhatsApp template to every selected recipient.')"
                            isFullLoading>
                            <template #default="{ changeModel }">
                                <span v-tooltip="blockedReason ?? undefined">
                                    <Button
                                        :label="ctrans('Send now')"
                                        type="primary"
                                        icon="fal fa-paper-plane"
                                        :disabled="!!blockedReason || inProgress"
                                        @click="changeModel" />
                                </span>
                            </template>
                            <template #btn-yes>
                                <Button
                                    :label="ctrans('Send now')"
                                    type="primary"
                                    icon="fal fa-paper-plane"
                                    :loading="inProgress"
                                    :disabled="!!blockedReason || inProgress"
                                    @click="handleSendNow" />
                            </template>
                        </ModalConfirmation>
                    </template>

                    <ModalConfirmation
                        v-else-if="isSending"
                        :title="ctrans('Stop sending this campaign?')"
                        :description="ctrans('Messages already sent stay sent. You can resume later, and only the people not yet messaged will get it.')"
                        isFullLoading>
                        <template #default="{ changeModel }">
                            <Button
                                :label="ctrans('Stop sending')"
                                type="tertiary"
                                :disabled="inProgress"
                                @click="changeModel">
                                <template #icon>
                                    <FontAwesomeIcon :icon="faPauseCircle" class="text-amber-500" fixed-width aria-hidden="true" />
                                </template>
                            </Button>
                        </template>
                        <template #btn-yes>
                            <Button
                                :label="ctrans('Stop sending')"
                                type="tertiary"
                                full
                                :loading="inProgress"
                                :disabled="inProgress"
                                @click="handleStop">
                                <template #icon>
                                    <FontAwesomeIcon :icon="faPauseCircle" class="text-amber-500" fixed-width aria-hidden="true" />
                                </template>
                            </Button>
                        </template>
                    </ModalConfirmation>

                    <ModalConfirmation
                        v-else-if="isResumable"
                        :title="ctrans('Resume sending this campaign?')"
                        :description="ctrans('Only the people who have not been messaged yet will get it.')"
                        isFullLoading>
                        <template #default="{ changeModel }">
                            <Button
                                :label="ctrans('Resume sending')"
                                type="tertiary"
                                :disabled="inProgress"
                                @click="changeModel">
                                <template #icon>
                                    <FontAwesomeIcon :icon="faPlayCircle" class="text-green-600" fixed-width aria-hidden="true" />
                                </template>
                            </Button>
                        </template>
                        <template #btn-yes>
                            <Button
                                :label="ctrans('Resume sending')"
                                type="primary"
                                full
                                :loading="inProgress"
                                :disabled="inProgress"
                                @click="handleResume">
                                <template #icon>
                                    <FontAwesomeIcon :icon="faPlayCircle" fixed-width aria-hidden="true" />
                                </template>
                            </Button>
                        </template>
                    </ModalConfirmation>

                    <ModalConfirmation
                        v-else
                        @onYes="handleCancelSchedule"
                        :title="ctrans('Are you sure you want to cancel this schedule?')"
                        :description="ctrans('The campaign will not be sent automatically.')"
                        isFullLoading>
                        <template #default="{ changeModel }">
                            <Button
                                :label="ctrans('Cancel schedule')"
                                type="negative"
                                icon="fal fa-clock"
                                :disabled="inProgress"
                                @click="changeModel" />
                        </template>
                        <template #btn-yes>
                            <Button
                                :label="ctrans('Cancel schedule')"
                                type="negative"
                                icon="fal fa-clock"
                                :loading="inProgress"
                                :disabled="inProgress"
                                @click="handleCancelSchedule" />
                        </template>
                    </ModalConfirmation>
                </div>

                <div v-if="actionError" class="border-t border-gray-200 px-4 py-2 text-right text-xs text-red-600">
                    {{ actionError }}
                </div>
            </section>

            <div class="w-full lg:w-[330px] shrink-0">
                <WhatsappTemplatePreview
                    :body="template?.body"
                    :header="template?.header"
                    :footer="template?.footer"
                    :buttons="template?.buttons ?? []"
                    :businessName="businessName"
                    :mergeTags="template?.mergeTags ?? []"
                    :mediaPreview="template?.mediaPreview"
                    :placeholder="ctrans('No template chosen yet…')" />
            </div>

            <div v-if="hasLeftDraft" class="w-full lg:w-[330px] shrink-0">
                <div class="relative flex h-full min-h-[20rem] items-center justify-center rounded-xl border border-gray-200 bg-white p-4">
                    <Pie :data="dataSet" :options="pieOptions" />
                    <div v-if="totalValue === 0"
                        class="absolute inset-0 flex items-center justify-center rounded-xl bg-gray-50">
                        <span class="text-gray-500">{{ ctrans("No data available") }}</span>
                    </div>
                </div>
            </div>
        </div>

        <Popover ref="schedulePicker" @hide="closeSchedulePicker">
            <div class="p-2 min-w-80 bg-white flex flex-col items-center">
                <h3 class="text-lg font-semibold mb-4 text-gray-900">
                    {{ ctrans("Timezone") }}: <span class="text-red-600">{{ selectedTimezone }}</span>
                </h3>

                <div class="min-w-0 w-full mb-3">
                    <PureMultiselect
                        v-model="selectedTimezone"
                        :placeholder="ctrans('Select timezone...')"
                        :options="timeZoneOptions || []"
                        :searchable="true"
                        :required="true"
                        caret />
                </div>

                <div class="mb-4 flex justify-center z-10">
                    <VueDatePicker v-model="scheduleDateTime" :min-date="minDateTime" :min-time="minTime"
                        :text-input="true" :inline="true"
                        :time-config="{ enableTimePicker: true, is24: true, minutesIncrement: 1, secondsIncrement: 1, timePickerInline: true }" week-start="1" model-type="iso" :auto-apply="true" :open-on-focus="true" class="w-full" placeholder=""
                        :timezone="selectedTimezone" />
                </div>

                <div class="w-full mb-4 rounded-md border px-3 py-2 text-sm"
                    :class="schedulePreview ? 'border-gray-300 bg-gray-50' : 'border-dashed border-gray-300'">
                    <template v-if="schedulePreview">
                        <div class="text-gray-500">{{ ctrans("This campaign will be sent on") }}</div>
                        <div class="text-gray-900">
                            {{ schedulePreview.inSelectedTimezone }}
                            <span class="text-gray-500">({{ selectedTimezone }})</span>
                        </div>
                        <div class="text-gray-500">{{ schedulePreview.inUtc }} {{ ctrans("UTC") }}</div>
                        <div v-if="schedulePreview.isInThePast" class="text-red-600">
                            {{ ctrans("That time has already passed, pick a later one") }}
                        </div>
                    </template>
                    <div v-else class="text-gray-500">
                        {{ ctrans("Pick a date and time above to see when this campaign will be sent") }}
                    </div>
                </div>

                <div class="flex gap-2 justify-end w-full">
                    <Button :label="ctrans('Cancel')" type="tertiary" @click="closeSchedulePicker" />
                    <Button :label="ctrans('Confirm schedule')" type="primary" @click="confirmSchedule"
                        :disabled="!canConfirmSchedule || scheduleInProgress" :loading="scheduleInProgress" />
                </div>
            </div>
        </Popover>
    </div>
</template>
