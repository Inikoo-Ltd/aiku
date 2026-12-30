<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3";
import PageHeading from "@/Components/Headings/PageHeading.vue";
import MailshotJourney from "@/Components/Navigation/MailshotJourney.vue";
import MailshotSubjectEdit from "@/Components/Workshop/Mailshot/MailshotSubjectEdit.vue";
import MailshotAbTest from "@/Components/Workshop/Mailshot/MailshotAbTest.vue";
import type { AbTest } from "@/Components/Workshop/Mailshot/MailshotAbTest.vue";
import Tabs from "@/Components/Navigation/Tabs.vue";
import { useTabChange } from "@/Composables/tab-change";
import { capitalize } from "@/Composables/capitalize";
import { computed, ref, watch, onMounted, onUnmounted } from "vue";
import type { Component } from "vue";
import EmailPreview from "@/Components/Showcases/Org/Mailshot/EmailPreview.vue";
import TableHistories from "@/Components/Tables/Grp/Helpers/TableHistories.vue";
import { PageHeadingTypes } from "@/types/PageHeading";
import { Tabs as TSTabs } from "@/types/Tabs";
import MailshotShowcase from "@/Components/Showcases/Org/Mailshot/MailshotShowcase.vue";
import { faEnvelope, faStop } from "@fas";
import { faDraftingCompass, faUsers, faPaperPlane, faBullhorn, faClock, faMousePointer, faRedo, faTrashAlt, faArrowRight, faPencil } from "@fal";
import { library } from "@fortawesome/fontawesome-svg-core";
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome";
import TableDispatchedEmails from "@/Components/Tables/TableDispatchedEmails.vue";
import TableMailshotRecipients from "@/Components/Tables/TableMailshotRecipients.vue";
import TableMailshotClickedLinks from "@/Components/Tables/TableMailshotClickedLinks.vue";
import Button from "@/Components/Elements/Buttons/Button.vue";
import axios from "axios"
import { notify } from '@kyvg/vue3-notification'
import { routeType } from "@/types/route";
import { ToggleSwitch } from "primevue";
import InputText from "@/Components/Pure/InputText.vue";
import InputNumber from "@/Components/Pure/InputNumber.vue";
import Popover from "@/Components/Utils/AnchoredPopover.vue";
import { VueDatePicker } from '@vuepic/vue-datepicker';
import ModalConfirmation from '@/Components/Utils/ModalConfirmation.vue'
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import PureMultiselect from "@/Components/Pure/PureMultiselect.vue"
import { toZonedTime, formatInTimeZone } from 'date-fns-tz';



library.add(faEnvelope, faDraftingCompass, faStop, faUsers, faPaperPlane, faBullhorn, faClock, faMousePointer, faRedo, faTrashAlt, faArrowRight, faPencil);


const props = defineProps<{
    title: string | number,
    pageHead: PageHeadingTypes
    journey?: any
    mailshot_copy?: { subject: string, name: string | null, preview_text: string | null, sender_name: string | null }
    updateMailshotRoute?: routeType
    suggestCopyRoute?: routeType
    tabs: TSTabs
    showcase?: Record<string, any>
    email_preview?: Object
    recipients?: {}
    dispatched_emails?: {}
    clicked_links?: {}
    sendMailshotRoute?: routeType
    scheduleMailshotRoute?: routeType
    deleteMailshotRoute?: routeType
    indexRoute?: routeType
    cancelScheduleMailshotRoute?: routeType
    showLinkedMailShotRoute?: routeType
    status?: string
    secondWaveStatus?: string
    estimatedRecipients?: number
    mailshotType?: string
    setSecondWaveRoute?: routeType
    updateSecondWaveRoute?: routeType
    isSecondWaveActive: boolean
    canCancelSecondWave?: boolean
    secondWaveSendsAt?: string | null
    secondwaveSubject?: string
    secondwaveDelayHours?: number
    isHasParentMailshot: boolean
    numberSecondWaveRecipients?: number
    isSecondWave: boolean
    isAbTestVariant?: boolean
    abTest?: AbTest | null
    mailshotId: number
    groupId: number
    ownShopTemplates?: { templates: any[], shop_name: string }
    otherShopTemplates?: { templates: any[] }
    workshopRoute?: routeType
    timeZoneOptions?: any[]
    defaultShopTimezone?: string
    can_edit?: boolean
}>();

const savedSubject = ref<string | null>(null)
const pageHeadData = computed(() => savedSubject.value ? { ...props.pageHead, title: savedSubject.value } : props.pageHead)
const currentTab = ref(props.tabs.current);
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab);
const TAB_HIDE_RULES: Record<string, string[]> = {
    in_process: ["recipients", "dispatched_emails", "clicked_links"],
    ready: ["recipients", "dispatched_emails", "clicked_links"],
}
const filteredTabs = computed(() => {
    const hiddenTabs = TAB_HIDE_RULES[props.status ?? ""] ?? []

    return Object.fromEntries(
        Object.entries(props.tabs.navigation).filter(
            ([key]) => !hiddenTabs.includes(key)
        )
    )
})

// Toggle switch state (second wave)
const checked = ref(props.isSecondWaveActive ?? false)

const subject = ref(props.secondwaveSubject ?? "")
const hour = ref(props.secondwaveDelayHours ?? 48)

const isLinkedMailshot = computed(() => props.isSecondWave || props.isAbTestVariant)

// Computed property to check if buttons should be shown
const shouldShowButtons = computed(() => {
    return props.can_edit && props.status && props.status.toLowerCase() === 'ready' && !isLinkedMailshot.value;
});

const shouldShowDeleteButton = computed(() => {
    return props.can_edit && props.status && ['ready', 'in_process'].includes(props.status.toLowerCase()) && !isLinkedMailshot.value;
});

const shouldShowCancelScheduleButton = computed(() => {
    return props.can_edit && props.status && props.status.toLowerCase() === 'scheduled' && !isLinkedMailshot.value;
});

// Schedule datetime picker state
const showSchedulePicker = ref(false);
const scheduleDateTime = ref<string | null>(null);
const minDateTime = ref<string>(new Date().toISOString());

const schedulePicker = ref();
const nowUtc = ref(new Date());
const selectedTimezone = ref(props.defaultShopTimezone || 'UTC');

const inProgress = ref(false);
const scheduleInProgress = ref(false);

const scheduledInstant = computed(() => {
    if (!scheduleDateTime.value) {
        return null;
    }
    const instant = new Date(scheduleDateTime.value);

    return isNaN(instant.getTime()) ? null : instant;
});

const schedulePreview = computed(() => {
    const instant = scheduledInstant.value;
    if (!instant) {
        return null;
    }
    const tz = selectedTimezone.value;

    return {
        inSelectedTimezone: formatInTimeZone(instant, tz, "EEEE d MMMM yyyy',' HH:mm"),
        inUtc: formatInTimeZone(instant, 'UTC', "d MMM yyyy',' HH:mm"),
        isInThePast: instant.getTime() <= Date.now(),
    };
});

const canConfirmSchedule = computed(() => !!schedulePreview.value && !schedulePreview.value.isInThePast);

const minTime = computed(() => {
    const noRestriction = { hours: 0, minutes: 0, seconds: 0 };
    const instant = scheduledInstant.value;
    if (!instant) {
        return noRestriction;
    }
    const tz = selectedTimezone.value;

    if (formatInTimeZone(instant, tz, 'yyyy-MM-dd') !== formatInTimeZone(nowUtc.value, tz, 'yyyy-MM-dd')) {
        return noRestriction;
    }

    const nowZoned = toZonedTime(nowUtc.value, tz);

    return {
        hours: nowZoned.getHours(),
        minutes: nowZoned.getMinutes(),
        seconds: nowZoned.getSeconds(),
    };
});

const handleSendNow = async () => {
    // Prevent multiple simultaneous requests
    if (inProgress.value) {
        return;
    }

    inProgress.value = true;

    if (!props.sendMailshotRoute) {
        notify({
            type: 'error',
            title: ctrans('Error'),
            text: ctrans('This page is missing the link to send the mailshot'),
        })
        inProgress.value = false;
        return;
    }

    await axios.post(route(props.sendMailshotRoute.name, props.sendMailshotRoute.parameters))
        .then((response) => {
            if (response.data) {
                notify({
                    type: 'success',
                    title: ctrans('Success'),
                    text: ctrans('Mailshot sent successfully'),
                })
            } else {
                notify({
                    type: 'error',
                    title: ctrans('Error'),
                    text: ctrans('Failed to send mailshot'),
                })
            }

        })
        .catch((exception) => {
            notify({
                type: 'error',
                title: ctrans('Error'),
                text: exception.response?.data?.message || ctrans('Failed to send mailshot'),
            })
        })
        .finally(() => {
            inProgress.value = false;
            router.reload();
        })
};

// Function to handle schedule with datetime picker
const handleSchedule = async (event: Event) => {
    if (!props.scheduleMailshotRoute) {
        notify({
            type: 'error',
            title: ctrans('Error'),
            text: ctrans('This page is missing the link to send the mailshot'),
        })
        return;
    }
    nowUtc.value = new Date();
    minDateTime.value = nowUtc.value.toISOString();
    scheduleDateTime.value = null;

    if (schedulePicker.value) {
        schedulePicker.value.show(event);
    }
    showSchedulePicker.value = true;
};

// Function to confirm schedule
const confirmSchedule = async () => {
    if (!props.scheduleMailshotRoute) return;

    const preview = schedulePreview.value;
    if (!preview || preview.isInThePast) {
        notify({
            type: 'error',
            title: ctrans('Error'),
            text: ctrans('Pick a date and time in the future before scheduling'),
        })
        return;
    }

    scheduleInProgress.value = true;
    const formattedDateTime = scheduledInstant.value!.toISOString()

    showSchedulePicker.value = false;
    schedulePicker.value?.hide();

    await axios.post(route(props.scheduleMailshotRoute.name, props.scheduleMailshotRoute.parameters), {
        scheduled_at: formattedDateTime
    })
        .then((response) => {
            if (response.data) {
                notify({
                    type: 'success',
                    title: ctrans('Success'),
                    text: ctrans("Mailshot scheduled for :time", { time: `${preview.inSelectedTimezone} (${selectedTimezone.value})` }),
                })
                showSchedulePicker.value = false;
                schedulePicker.value?.hide();
            } else {
                schedulePicker.value?.hide();
                notify({
                    type: 'error',
                    title: ctrans('Error'),
                    text: ctrans('Failed to schedule mailshot'),
                })
            }
        })
        .catch((exception) => {
            notify({
                type: 'error',
                title: ctrans('Error'),
                text: exception.response?.data?.message ?? ctrans('Failed to schedule mailshot'),
            })
        })
        .finally(() => {
            showSchedulePicker.value = false;
            schedulePicker.value?.hide();
            scheduleInProgress.value = false;
            router.reload();
        })
};


// Function to cancel schedule
const cancelSchedule = () => {
    if (schedulePicker.value) {
        schedulePicker.value.hide();
    }
    showSchedulePicker.value = false;
    scheduleDateTime.value = null;
};

const formatNumber = (num: number | null | undefined) => {
    return new Intl.NumberFormat('en-GB').format(num ?? 0)
}

// Live stats for showcase (updated via broadcast)
const liveStats = ref<any[]>(
    (props.showcase as any)?.mailshot?.data?.stats ?? []
)

onMounted(() => {
    if (!props.groupId || !props.mailshotId || !(window as any).Echo) {
        return
    }

    ; (window as any).Echo
        .private(`grp.${props.groupId}.mailshots.${props.mailshotId}`)
        .listen(".mailshot.stats.updated", (e: any) => {
            const mailshotId = e.mailshot_id ?? e.data?.mailshot_id
            if (mailshotId && mailshotId !== props.mailshotId) {
                return
            }

            const stats = e.stats ?? e.data?.stats
            if (Array.isArray(stats)) {
                liveStats.value = stats
                router.reload()
            }
        })
})

onUnmounted(() => {
    if (!props.groupId || !props.mailshotId || !(window as any).Echo) {
        return
    }

    ; (window as any).Echo
        .private(`grp.${props.groupId}.mailshots.${props.mailshotId}`)
        .stopListening(".mailshot.stats.updated")
})

const component = computed(() => {
    const components: Component = {
        showcase: MailshotShowcase,
        email_preview: EmailPreview,
        history: TableHistories,
        dispatched_emails: TableDispatchedEmails,
        clicked_links: TableMailshotClickedLinks,
        recipients: TableMailshotRecipients,
    };
    return components[currentTab.value];
});

const handleDelete = async () => {

    if (inProgress.value) {
        return;
    }

    inProgress.value = true;

    if (!props.deleteMailshotRoute) {
        notify({
            type: 'error',
            title: ctrans('Error'),
            text: ctrans('Delete mailshot route not configured'),
        })
        return;
    }

    await axios.delete(route(props.deleteMailshotRoute.name, props.deleteMailshotRoute.parameters))
        .then((response) => {
            if (response.data) {
                notify({
                    type: 'success',
                    title: ctrans('Success'),
                    text: ctrans('Mailshot deleted successfully'),
                })
                // Redirect to newsletters index page

            } else {
                notify({
                    type: 'error',
                    title: ctrans('Error'),
                    text: ctrans('Failed to delete mailshot'),
                })
            }
            inProgress.value = false;
        })
        .catch((exception) => {
            notify({
                type: 'error',
                title: ctrans('Error'),
                text: ctrans('Failed to delete mailshot'),
            })
            inProgress.value = false;
        })
        .finally(() => {
            if (!props.indexRoute) {
                notify({
                    type: 'error',
                    title: ctrans('Error'),
                    text: ctrans('Mailshot index route not configured'),
                })
                return;
            }
            inProgress.value = false
            router.visit(route(props.indexRoute.name, props.indexRoute.parameters));
        })
}

const handleCancelSchedule = async () => {
    if (!props.cancelScheduleMailshotRoute) {
        notify({
            type: 'error',
            title: ctrans('Error'),
            text: ctrans('Cancel schedule mailshot route not configured'),
        })
        return;
    }

    if (inProgress.value) {
        return;
    }

    inProgress.value = true;

    await axios.post(route(props.cancelScheduleMailshotRoute.name, props.cancelScheduleMailshotRoute.parameters))
        .then((response) => {
            if (response.data) {
                notify({
                    type: 'success',
                    title: ctrans('Success'),
                    text: ctrans('Schedule cancelled successfully'),
                })
            } else {
                notify({
                    type: 'error',
                    title: ctrans('Error'),
                    text: ctrans('Failed to cancel schedule'),
                })
            }
            inProgress.value = false;
        })
        .catch((exception) => {
            notify({
                type: 'error',
                title: ctrans('Error'),
                text: ctrans('Failed to cancel schedule'),
            })
            inProgress.value = false;
        })
        .finally(() => {
            inProgress.value = false;
            router.reload();
        })
}

const isSavingToggle = ref(false)
const waveToggleKey = ref(0)
const resyncWaveToggle = () => waveToggleKey.value++

const requestErrorMessage = (exception: any, key: string, fallback: string): string =>
    exception?.response?.data?.errors?.[key]?.[0] ?? fallback

const handleToggleSecondWave = async (value: boolean) => {
    if (!props.setSecondWaveRoute) {
        return
    }
    const previous = !value
    checked.value = value
    isSavingToggle.value = true

    await axios.post(route(props.setSecondWaveRoute?.name, props.setSecondWaveRoute?.parameters), {
        status: value
    })
        .then((response) => {
            if (!response.data) {
                checked.value = previous
                notify({
                    type: 'error',
                    title: ctrans('Error'),
                    text: ctrans('Failed to update second wave status'),
                })
            }
        })
        .catch((exception) => {
            checked.value = previous
            notify({
                type: 'error',
                title: ctrans('Error'),
                text: requestErrorMessage(exception, 'status', ctrans('Failed to update second wave status')),
            })
        })
        .finally(() => {
            isSavingToggle.value = false
            router.reload({
                onFinish: () => {
                    checked.value = props.isSecondWaveActive
                    resyncWaveToggle()
                }
            })
        })
}

const loading = ref(false)
const handleSaveSecond = async () => {
    if (!checked.value) return

    if (!subject.value.trim() || hour.value === null) {
        notify({
            type: 'error',
            title: ctrans('Validation'),
            text: ctrans('Subject or delay hours are required'),
        })
        return
    }

    if (!props.updateSecondWaveRoute) {
        return
    }

    await axios.patch(route(props.updateSecondWaveRoute?.name, props.updateSecondWaveRoute?.parameters), {
        subject: subject.value,
        send_delay_hours: hour.value
    })
        .then((response) => {
            if (response.data) {
                notify({
                    type: 'success',
                    title: ctrans('Success'),
                    text: ctrans('Second wave data updated successfully'),
                })

            } else {
                notify({
                    type: 'error',
                    title: ctrans('Error'),
                    text: ctrans('Failed to update second wave'),
                })
            }
        })
        .catch((exception) => {
            notify({
                type: 'error',
                title: ctrans('Error'),
                text: requestErrorMessage(exception, 'subject', ctrans('Failed to update second wave')),
            })
        })
        .finally(() => {
            if (!props.indexRoute) {
                notify({
                    type: 'error',
                    title: ctrans('Error'),
                    text: ctrans('Mailshot index route not configured'),
                })
                return;
            }
            router.reload()
        })
}

const loadingFetch = ref(false)

const handleFetchActionWave = () => {
    if (!props.showLinkedMailShotRoute) return

    loadingFetch.value = true

    router.get(
        route(props.showLinkedMailShotRoute.name, props.showLinkedMailShotRoute.parameters),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                loadingFetch.value = true
            },
            onFinish: () => {
                loadingFetch.value = false
            },
            onSuccess: () => {
                notify({
                    type: 'success',
                    title: ctrans('Success'),
                    text: ctrans('Wave data refreshed'),
                })
            },
            onError: () => {
                notify({
                    type: 'error',
                    title: ctrans('Error'),
                    text: ctrans('Failed to fetch wave data'),
                })
            }
        }
    )
}

const waveLabel = computed(() =>
    props.isHasParentMailshot ? ctrans('First Wave') : ctrans('Second Wave')
)
const isWaveContext = computed(() =>
    props.isHasParentMailshot || props.isSecondWaveActive
)

const secondWaveCancelText = computed(() => {
    if (props.secondWaveSendsAt) {
        return ctrans('2nd wave: sends to people who have not opened it, on :date', {
            date: new Date(props.secondWaveSendsAt).toLocaleString()
        })
    }

    return ctrans('2nd wave: sends to people who have not opened it, :hours hours after this one', {
        hours: hour.value
    })
})

const showWaveSettings = computed(() =>
    props.can_edit && ['in_process', 'ready'].includes(props.status ?? '') && !isLinkedMailshot.value && !props.abTest?.enabled
)

// for the input subject secondwave validation
const shouldShowWaveInfo = computed(() =>
    showWaveSettings.value || isWaveContext.value
)

// for the links
const canFetchWaveAction = computed(() =>
    !showWaveSettings.value && isWaveContext.value
)

watch(() => props.isSecondWaveActive, v => checked.value = v)
watch(() => props.secondwaveSubject, v => subject.value = v ?? "")
watch(() => props.secondwaveDelayHours, v => hour.value = v ?? 48)

const isSecondWaveSettingsDirty = computed(() =>
    subject.value !== (props.secondwaveSubject ?? '') || hour.value !== (props.secondwaveDelayHours ?? 48)
)

const resetSecondWaveSettings = () => {
    subject.value = props.secondwaveSubject ?? ''
    hour.value = props.secondwaveDelayHours ?? 48
}

const hasSendingControls = computed(() =>
    !!(shouldShowButtons.value || shouldShowCancelScheduleButton.value || shouldShowDeleteButton.value)
)

const hasMailshotControls = computed(() => hasSendingControls.value || (shouldShowWaveInfo.value && !!props.status))

const sendingState = computed(() => {
    const status = props.status?.toLowerCase()
    if (status === 'ready') {
        return { icon: 'fal fa-paper-plane', iconClass: 'bg-green-50 text-green-600', title: ctrans('Ready to send'), description: ctrans('Send it now, or schedule it for later.') }
    }
    if (status === 'scheduled') {
        return { icon: 'fal fa-clock', iconClass: 'bg-blue-50 text-blue-600', title: ctrans('Scheduled'), description: ctrans('It will be sent automatically at the scheduled time.') }
    }

    return { icon: 'fal fa-pencil', iconClass: 'bg-amber-50 text-amber-600', title: ctrans('Draft'), description: ctrans('Compose and publish the email, then choose the recipients to send it.') }
})
watch(
    filteredTabs,
    (tabs) => {
        if (!tabs[currentTab.value]) {
            currentTab.value = Object.keys(tabs)[0]
        }
    },
    { immediate: true }
)

</script>

<template>

    <Head :title="capitalize(pageHead.title)" />

    <PageHeading :data="pageHeadData">
        <template #afterTitle2>
            <MailshotSubjectEdit v-if="can_edit && mailshot_copy && updateMailshotRoute && suggestCopyRoute"
                :mailshot="mailshot_copy" :updateMailshotRoute="updateMailshotRoute" :suggestCopyRoute="suggestCopyRoute"
                @saved="subject => savedSubject = subject" />
            <MailshotJourney :steps="journey" class="ml-4" />
        </template>
    </PageHeading>

    <!-- Schedule DateTime Picker Popover -->
    <Popover ref="schedulePicker" @hide="cancelSchedule">
        <div class="p-2 min-w-80 bg-white flex flex-col items-center">
            <h3 class="text-lg font-semibold mb-4 text-gray-900"> {{ ctrans('Timezone') }}: <span
                    class="text-red-600">{{ selectedTimezone }}</span>
            </h3>
            <div class="min-w-0 w-full mb-3">

                <PureMultiselect
                    v-model="selectedTimezone"
                    :placeholder="ctrans('Select timezone...')"
                    :options="props.timeZoneOptions || []"
                    :searchable="true"
                    :required="true"
                    caret/>
            </div>

            <div class="mb-4 flex justify-center z-10">
                <VueDatePicker v-model="scheduleDateTime" :min-date="minDateTime" :min-time="minTime" :text-input="true"
                    :inline="true"
                    :time-config="{ enableTimePicker: true, is24: true, minutesIncrement: 1, secondsIncrement: 1, timePickerInline: true }" week-start="1" model-type="iso" :auto-apply="true" :open-on-focus="true" class="w-full" placeholder="" :timezone="selectedTimezone" />
            </div>
            <div class="w-full mb-4 rounded-md border px-3 py-2"
                :class="schedulePreview ? 'border-gray-300 bg-gray-50' : 'border-dashed border-gray-300'">
                <template v-if="schedulePreview">
                    <div class="text-gray-500">{{ ctrans('This email will be sent on') }}</div>
                    <div class="text-gray-900">
                        {{ schedulePreview.inSelectedTimezone }}
                        <span class="text-gray-500">({{ selectedTimezone }})</span>
                    </div>
                    <div class="text-gray-500">{{ schedulePreview.inUtc }} {{ ctrans('UTC') }}</div>
                    <div v-if="schedulePreview.isInThePast" class="text-red-600">
                        {{ ctrans('That time has already passed, pick a later one') }}
                    </div>
                </template>
                <div v-else class="text-gray-500">
                    {{ ctrans('Pick a date and time above to see when this email will be sent') }}
                </div>
            </div>

            <div class="flex gap-2 justify-end w-full">
                <Button :label="ctrans('Cancel')" @click="cancelSchedule"
                    class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-800 rounded-md" type="secondary" />
                <Button :label="ctrans('Confirm Schedule')" @click="confirmSchedule" class="px-4 py-2 rounded-md"
                    :disabled="!canConfirmSchedule || scheduleInProgress" :loading="scheduleInProgress"
                    type="negative" />
            </div>
        </div>
    </Popover>
    <Tabs :current="currentTab" :navigation="filteredTabs" @update:tab="handleTabUpdate" />
    <div v-if="hasMailshotControls" class="mx-4 mt-4 grid grid-cols-1 gap-4" :class="shouldShowWaveInfo && hasSendingControls ? 'lg:grid-cols-2' : ''">
        <section v-if="hasSendingControls" class="flex flex-col rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="flex items-start justify-between gap-x-4">
                <div class="flex items-start gap-x-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg text-lg" :class="sendingState.iconClass">
                        <FontAwesomeIcon :icon="sendingState.icon" fixed-width aria-hidden="true" />
                    </span>
                    <div>
                        <h3 class="text-sm font-semibold text-gray-900">{{ sendingState.title }}</h3>
                        <p class="text-sm text-gray-500">{{ sendingState.description }}</p>
                    </div>
                </div>
                <div v-if="estimatedRecipients !== undefined && estimatedRecipients !== null && shouldShowButtons" class="shrink-0 text-right">
                    <div class="text-lg font-semibold text-gray-900">{{ formatNumber(estimatedRecipients) }}</div>
                    <div class="text-xs text-gray-500">{{ ctrans('estimated recipients') }}</div>
                </div>
            </div>

            <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-gray-100 pt-4">
                <template v-if="shouldShowButtons">
                    <ModalConfirmation :title="ctrans('Are you sure you want to send this mailshot?')"
                        :description="abTest?.enabled && abTest.size_percentage < 100
                            ? ctrans('Please make sure both versions are correct. Version A and B will be sent to :size% of the list, the winner goes to the rest later.', { size: abTest.size_percentage })
                            : ctrans('Please make sure your data or design is correct. This action will send an email to all customers')"
                        isFullLoading>
                        <template #default="{ changeModel }">
                            <Button :label="ctrans('Send now')" :disabled="inProgress" icon="fal fa-paper-plane" type="primary" @click="changeModel" />
                        </template>
                        <template #btn-yes>
                            <Button :label="ctrans('Send now')" :loading="inProgress" :disabled="inProgress"
                                @click="handleSendNow" type="primary" icon="fal fa-paper-plane" />
                        </template>
                    </ModalConfirmation>
                    <Button :label="ctrans('Schedule')" icon="fal fa-clock" type="secondary" @click="handleSchedule($event)" :loading="scheduleInProgress" />
                </template>

                <ModalConfirmation v-if="shouldShowCancelScheduleButton" @onYes="handleCancelSchedule"
                    :title="ctrans('Are you sure you want to cancel this schedule?')"
                    :description="ctrans('This action will cancel the scheduled mailshot')" isFullLoading>
                    <template #default="{ changeModel }">
                        <Button :label="ctrans('Cancel schedule')" :disabled="inProgress" icon="fal fa-clock" type="negative" @click="changeModel"
                            :tooltip="ctrans('This can still be canceled before it starts sending')" />
                    </template>
                    <template #btn-yes>
                        <Button :label="ctrans('Cancel schedule')" :loading="inProgress" :disabled="inProgress"
                            @click="handleCancelSchedule" type="negative" icon="fal fa-clock" />
                    </template>
                </ModalConfirmation>

                <div v-if="shouldShowDeleteButton" class="ml-auto">
                <ModalConfirmation
                    :title="ctrans('Are you sure you want to delete this mailshot?')"
                    :description="ctrans('This action cannot be undone. This will permanently delete this mailshot')"
                    isFullLoading>
                    <template #default="{ changeModel }">
                        <button type="button" class="flex items-center gap-x-1.5 rounded-md px-3 py-1.5 text-sm text-red-600 hover:bg-red-50 disabled:opacity-50"
                            :disabled="inProgress" @click="changeModel">
                            <FontAwesomeIcon icon="fal fa-trash-alt" fixed-width aria-hidden="true" />
                            {{ ctrans('Delete mailshot') }}
                        </button>
                    </template>
                    <template #btn-yes>
                        <Button :label="ctrans('Delete')" :loading="inProgress" :disabled="inProgress" @click="handleDelete"
                            type="negative" icon="fal fa-trash-alt" />
                    </template>
                </ModalConfirmation>
                </div>
            </div>
        </section>

        <section v-if="shouldShowWaveInfo" class="flex flex-col rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="flex items-start justify-between gap-x-4">
                <div class="flex items-start gap-x-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-[color-mix(in_srgb,var(--theme-color-4)_12%,white)] text-lg text-[var(--theme-color-4)]">
                        <FontAwesomeIcon icon="fal fa-redo" fixed-width aria-hidden="true" />
                    </span>
                    <div>
                        <h3 class="text-sm font-semibold text-gray-900">
                            {{ isHasParentMailshot ? ctrans('This is the 2nd wave') : ctrans('Second wave') }}
                        </h3>
                        <p class="text-sm text-gray-500">
                            {{ isHasParentMailshot
                                ? ctrans('Resent to recipients of the first mailshot who did not open it.')
                                : ctrans('Send this email again to recipients who did not open it.') }}
                        </p>
                    </div>
                </div>

                <ModalConfirmation v-if="showWaveSettings"
                    :title="ctrans('Send this email again?')"
                    :description="ctrans('The same email will be sent again, :hours hours after this one, to everyone who has not opened it.', { hours: hour })"
                    @modalClosedAction="resyncWaveToggle">
                    <template #default="{ changeModel }">
                        <ToggleSwitch :key="waveToggleKey" :modelValue="checked" :aria-label="ctrans('Send a second wave')"
                            @update:modelValue="(value: boolean) => value ? changeModel() : handleToggleSecondWave(false)"
                            :disabled="isSavingToggle" />
                    </template>
                    <template #btn-yes="{ closeModal }">
                        <Button :label="ctrans('Yes, send it again')"
                            @click="() => { closeModal(); handleToggleSecondWave(true) }" />
                    </template>
                </ModalConfirmation>

                <ModalConfirmation v-else-if="canCancelSecondWave && !isSecondWave"
                    :title="ctrans('Cancel the 2nd wave?')"
                    :description="ctrans('The 2nd wave will not be sent. This cannot be turned back on.')"
                    @modalClosedAction="resyncWaveToggle">
                    <template #default="{ changeModel }">
                        <ToggleSwitch :key="waveToggleKey" :modelValue="checked" :aria-label="ctrans('Second wave')"
                            @update:modelValue="() => changeModel()" :disabled="isSavingToggle" />
                    </template>
                    <template #btn-yes="{ closeModal }">
                        <Button :label="ctrans('Yes, cancel it')"
                            @click="() => { closeModal(); handleToggleSecondWave(false) }" />
                    </template>
                </ModalConfirmation>
            </div>

            <div v-if="showWaveSettings && checked" class="mt-4 grid grid-cols-1 gap-3 border-t border-gray-100 pt-4 sm:grid-cols-[1fr_auto]">
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-gray-700">{{ ctrans('Subject of the 2nd wave') }}</span>
                    <InputText v-model="subject" :placeholder="ctrans('Subject')" class="!h-9 w-full !text-sm" />
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-gray-700">{{ ctrans('Send after') }}</span>
                    <span class="flex items-center gap-x-2">
                        <InputNumber v-model="hour" :min="1" inputClass="!h-9 !text-sm text-center w-20" />
                        <span class="text-sm text-gray-600">{{ ctransChoice('hour|hours', hour) }}</span>
                    </span>
                </label>
                <div v-if="isSecondWaveSettingsDirty" class="flex justify-end gap-x-2 sm:col-span-2">
                    <Button type="tertiary" :label="ctrans('Reset')" @click="resetSecondWaveSettings" />
                    <Button type="save" @click="handleSaveSecond" :loading="loading" />
                </div>
            </div>

            <div v-else-if="canCancelSecondWave && !isSecondWave" class="mt-4 rounded-md bg-gray-50 px-3 py-2 text-sm text-gray-700">
                {{ secondWaveCancelText }}
            </div>

            <div v-if="canFetchWaveAction || (!isHasParentMailshot && !showWaveSettings && status === 'sent' && secondWaveStatus === 'sent')"
                class="mt-4 flex items-center justify-between gap-x-3 border-t border-gray-100 pt-4">
                <span v-if="!isHasParentMailshot && !showWaveSettings && status === 'sent' && secondWaveStatus === 'sent'" class="flex items-center gap-x-1.5 text-sm text-gray-600">
                    <FontAwesomeIcon icon="fal fa-users" fixed-width aria-hidden="true" />
                    {{ formatNumber(numberSecondWaveRecipients) }} {{ ctrans('recipients in the 2nd wave') }}
                </span>
                <span v-else />
                <button v-if="canFetchWaveAction" type="button"
                    class="flex items-center gap-x-1.5 text-sm font-medium text-[var(--theme-color-4)] hover:underline disabled:opacity-50"
                    :disabled="loadingFetch" @click="handleFetchActionWave">
                    {{ isHasParentMailshot ? ctrans('View first wave') : ctrans('View 2nd wave') }}
                    <FontAwesomeIcon icon="fal fa-arrow-right" fixed-width aria-hidden="true" />
                </button>
            </div>
        </section>
    </div>
    <MailshotAbTest v-if="abTest && (abTest.enabled || abTest.can_edit_settings)" :abTest="abTest" :canEdit="can_edit" />
    <component :is="component" :data="props[currentTab as keyof typeof props]" :tab="currentTab" v-bind="currentTab === 'showcase' ? {
        liveStats,
        ownShopTemplates: props.ownShopTemplates,
        otherShopTemplates: props.otherShopTemplates,
        workshopRoute: props.workshopRoute
    } : {}" />
</template>
