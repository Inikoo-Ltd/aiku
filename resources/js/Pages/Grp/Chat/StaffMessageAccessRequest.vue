<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3"
import { computed, ref } from "vue"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faUserShield, faCheck, faTimes, faExclamationTriangle } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import StaffMessageAccessReader from "@/Components/Chat/StaffMessageAccessReader.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { accessError, accessPeriod, accessReasonLabel, accessStatus, StaffMessageAccessSummary } from "@/Composables/useStaffMessageAccess"
import { PageHeadingTypes } from "@/types/PageHeading"

library.add(faUserShield, faCheck, faTimes, faExclamationTriangle)

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    access_request: StaffMessageAccessSummary & {
        reason_details: string
        sources: Array<"verba" | "slack">
        tell_forbidden: boolean
        tell_forbidden_basis: string | null
        approved_at: string | null
        expires_at: string | null
        ended_at: string | null
        subject_told_at: string | null
        can_approve: boolean
        can_read: boolean
    }
    access_hours: number
    per_page: number
    looks: object
}>()

const dateTime = (value: string) => useFormatTime(value, { formatTime: "short-datetime" })
const canEnd = computed(() => ["pending", "approved"].includes(props.access_request.status))
const endLabel = computed(() => {
    if (props.access_request.status === "approved") {
        return ctrans("End access now")
    }
    return props.access_request.can_approve ? ctrans("Refuse") : ctrans("Withdraw")
})

const confirming = ref<"approve" | "end" | null>(null)
const saving = ref(false)
const error = ref<string | null>(null)

const ask = (decision: "approve" | "end") => {
    error.value = null
    confirming.value = decision
}

const decide = async () => {
    saving.value = true
    error.value = null
    try {
        await axios.post(route(confirming.value === "approve" ? "grp.chat.staff.access.approve" : "grp.chat.staff.access.end", props.access_request.id))
        confirming.value = null
        router.reload()
    } catch (failure) {
        error.value = accessError(failure)
    } finally {
        saving.value = false
    }
}

const looked = () => router.reload({ only: ["looks"] })
</script>

<template>
    <div class="min-h-full bg-[var(--vx-soft,#f5f3f5)]">
        <Head :title="capitalize(title)" />
        <div class="verba-access-heading bg-[var(--vx-sidebar,#3f0e40)] text-[var(--vx-sidebar-strong,#ffffff)]">
            <PageHeading :data="pageHead" />
        </div>

        <div class="space-y-4 px-4 pb-8 pt-4">
            <section class="max-w-2xl space-y-3 rounded-lg border border-gray-200 bg-white p-4 text-sm">
                <p class="font-semibold" :class="accessStatus(access_request.status).class">{{ accessStatus(access_request.status).label }}</p>
                <dl class="grid grid-cols-[max-content_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-gray-700">
                    <dt class="text-gray-500">{{ ctrans("Asked by") }}</dt>
                    <dd>{{ access_request.requested_by }} · {{ dateTime(access_request.created_at) }}</dd>
                    <dt class="text-gray-500">{{ ctrans("Reason") }}</dt>
                    <dd>
                        {{ accessReasonLabel(access_request.reason) }}
                        <span class="block whitespace-pre-wrap break-words">{{ access_request.reason_details }}</span>
                    </dd>
                    <dt class="text-gray-500">{{ ctrans("Messages") }}</dt>
                    <dd>{{ access_request.sources.map((source) => (source === "verba" ? "Verba" : "Slack")).join(", ") }} · {{ accessPeriod(access_request) }} (UTC)</dd>
                    <template v-if="access_request.approved_at">
                        <dt class="text-gray-500">{{ ctrans("Approved by") }}</dt>
                        <dd>{{ access_request.approved_by }} · {{ dateTime(access_request.approved_at) }}</dd>
                        <dt class="text-gray-500">{{ access_request.ended_at ? ctrans("Closed on") : ctrans("Open until") }}</dt>
                        <dd>{{ dateTime(access_request.ended_at ?? access_request.expires_at!) }}</dd>
                    </template>
                    <dt class="text-gray-500">{{ ctrans("Telling") }}</dt>
                    <dd v-if="access_request.tell_forbidden">
                        {{ ctrans("Nobody is told: the law forbids it") }}
                        <span class="block whitespace-pre-wrap break-words">{{ access_request.tell_forbidden_basis }}</span>
                    </dd>
                    <dd v-else-if="access_request.subject_told_at">{{ ctrans(":name was told", { name: access_request.subject }) }} · {{ dateTime(access_request.subject_told_at) }}</dd>
                    <dd v-else>{{ ctrans(":name is told when it is approved", { name: access_request.subject }) }}</dd>
                </dl>

                <p v-if="access_request.status === 'pending' && !access_request.can_approve" class="text-xs text-gray-500">{{ ctrans("A different group administrator has to approve it.") }}</p>

                <div v-if="canEnd" class="flex flex-wrap gap-2">
                    <Button v-if="access_request.can_approve" type="tertiary" :label="ctrans('Approve')" @click="ask('approve')">
                        <template #icon><FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="tertiary" :label="endLabel" @click="ask('end')">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </section>

            <StaffMessageAccessReader v-if="access_request.can_read" :key="access_request.id" :request-id="access_request.id" :per-page="per_page" :tell-forbidden="access_request.tell_forbidden" @looked="looked" />

            <section class="space-y-2">
                <h2 class="text-sm font-semibold text-gray-800">{{ ctrans("Who looked") }}</h2>
                <Table :resource="looks" name="looks">
                    <template #cell(viewed_at)="{ item }"><span class="whitespace-nowrap">{{ dateTime(item.viewed_at) }}</span></template>
                    <template #cell(conversation)="{ item }">
                        <span v-if="!item.source">{{ ctrans("List of conversations") }}</span>
                        <span v-else>{{ item.source === "verba" ? "Verba" : "Slack" }} · {{ item.conversation ?? ctrans("Conversation :id", { id: String(item.conversation_id) }) }}</span>
                    </template>
                    <template #cell(messages)="{ item }"><span class="tabular-nums">{{ item.source ? item.messages : "-" }}</span></template>
                    <template #cell(told)="{ item }">
                        {{ item.told.join(", ") || (item.told_count ? ctransChoice(":count person|:count people", item.told_count, { count: String(item.told_count) }) : "-") }}
                        <span v-if="item.untold" class="block text-xs text-amber-700">{{ ctransChoice(":count person could not be told: no aiku account|:count people could not be told: no aiku account", item.untold, { count: String(item.untold) }) }}</span>
                    </template>
                </Table>
            </section>
        </div>

        <Dialog :visible="confirming !== null" modal :header="confirming === 'approve' ? ctrans('Approve this request') : endLabel" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false" @update:visible="confirming = null">
            <div class="space-y-3 text-sm text-gray-700">
                <p v-if="confirming === 'approve'">
                    {{ ctrans(":requester will be able to read the messages of :name for :hours hours.", { requester: access_request.requested_by, name: access_request.subject, hours: String(access_hours) }) }}
                    {{ access_request.tell_forbidden ? ctrans("Nobody is told: the law forbids it.") : ctrans(":name is told at once.", { name: access_request.subject }) }}
                </p>
                <p v-else>{{ ctrans("Nothing more can be read with this request. It cannot be reopened.") }}</p>
                <p v-if="error" class="text-xs text-red-600" role="alert">{{ error }}</p>
            </div>
            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="confirming = null">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button v-if="confirming === 'approve'" type="primary" full :label="ctrans('Approve')" :loading="saving" @click="decide">
                        <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button v-else type="tertiary" full :label="endLabel" :loading="saving" @click="decide">
                        <template #icon><FontAwesomeIcon icon="fal fa-exclamation-triangle" class="text-amber-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.verba-access-heading :deep(*) {
    color: inherit;
}
</style>
