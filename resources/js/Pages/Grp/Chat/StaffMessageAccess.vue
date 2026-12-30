<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3"
import { computed, reactive, ref } from "vue"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import Select from "@/Components/Pure/Select.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import DatePicker from "@/Components/Pure/PureDatePicker.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faUserShield, faPlus, faTimes, faPaperPlane } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { accessError, accessPeriod, accessReasonLabel, accessStatus } from "@/Composables/useStaffMessageAccess"
import { PageHeadingTypes } from "@/types/PageHeading"

library.add(faUserShield, faPlus, faTimes, faPaperPlane)

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    access_hours: number
    people: Array<{ id: number; label: string; has_left: boolean }>
    requests: object
}>()

const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)] focus:!border-[var(--app-accent)]"
const reasonOptions = (["legal_obligation", "formal_investigation"] as const).map((value) => ({ value, label: accessReasonLabel(value) }))
const sourceOptions = [
    { value: "verba", label: ctrans("Verba chats") },
    { value: "slack", label: ctrans("Slack messages") },
]

const asking = ref(false)
const saving = ref(false)
const errors = ref<Record<string, string[]>>({})
const failure = ref<string | null>(null)
const blank = () => ({
    subject_user_id: null as number | null,
    reason: "formal_investigation",
    reason_details: "",
    sources: ["verba", "slack"],
    period: null as Array<Date | null> | null,
    tell_forbidden: false,
    tell_forbidden_basis: "",
})
const form = reactive(blank())

const open = () => {
    Object.assign(form, blank())
    errors.value = {}
    failure.value = null
    asking.value = true
}

const canSend = computed(() => !!(form.subject_user_id && form.reason_details.trim() && form.sources.length && form.period?.[0] && (!form.tell_forbidden || form.tell_forbidden_basis.trim())))

const isoDay = (day: Date) => `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, "0")}-${String(day.getDate()).padStart(2, "0")}`

const send = async () => {
    if (!canSend.value || saving.value) {
        return
    }
    saving.value = true
    errors.value = {}
    failure.value = null
    const { period, ...fields } = form
    try {
        const { data } = await axios.post(route("grp.chat.staff.access.store"), {
            ...fields,
            period_from: isoDay(period![0]!),
            period_to: isoDay(period![1] ?? period![0]!),
        })
        asking.value = false
        router.visit(route("grp.chat.staff.access.show", data.id))
    } catch (error: any) {
        errors.value = error?.response?.data?.errors ?? {}
        if (!Object.keys(errors.value).length) {
            failure.value = accessError(error)
        }
    } finally {
        saving.value = false
    }
}
</script>

<template>
    <div class="min-h-full bg-[var(--vx-soft,#f5f3f5)]">
        <Head :title="capitalize(title)" />
        <div class="verba-access-heading bg-[var(--vx-sidebar,#3f0e40)] text-[var(--vx-sidebar-strong,#ffffff)]">
            <PageHeading :data="pageHead" />
        </div>

        <div class="space-y-3 px-4 pb-8 pt-4">
            <p class="max-w-prose text-sm text-gray-600">{{ ctrans("Open another person's messages only when the law requires it or for a formal investigation. A second group administrator has to approve, every look is recorded, and the people are told unless the law forbids it.") }}</p>

            <Button type="tertiary" :label="ctrans('Ask to open messages')" @click="open">
                <template #icon><FontAwesomeIcon icon="fal fa-plus" class="text-green-600" fixed-width aria-hidden="true" /></template>
            </Button>

            <Table :resource="requests" name="requests">
                <template #cell(subject)="{ item }">
                    <Link :href="route('grp.chat.staff.access.show', item.id)" class="whitespace-nowrap font-medium text-gray-700 hover:underline">{{ item.subject }}</Link>
                </template>
                <template #cell(status)="{ item }">
                    <span class="whitespace-nowrap text-xs" :class="accessStatus(item.status).class">{{ accessStatus(item.status).label }}</span>
                </template>
                <template #cell(reason)="{ item }">{{ accessReasonLabel(item.reason) }}</template>
                <template #cell(period)="{ item }"><span class="whitespace-nowrap">{{ accessPeriod(item) }}</span></template>
                <template #cell(approved_by)="{ item }">{{ item.approved_by ?? "-" }}</template>
                <template #cell(created_at)="{ item }"><span class="whitespace-nowrap">{{ useFormatTime(item.created_at, { formatTime: "short-datetime" }) }}</span></template>
            </Table>
        </div>

        <Dialog v-model:visible="asking" modal :header="ctrans('Ask to open messages')" :style="{ width: '32rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
            <div class="space-y-4 text-sm">
                <div class="space-y-1">
                    <span class="block text-gray-600">{{ ctrans("Whose messages") }} <span class="text-red-500">*</span></span>
                    <Select v-model="form.subject_user_id" :aria-label="ctrans('Whose messages')" :options="people" option-label="label" option-value="id" filter auto-filter-focus :virtual-scroller-options="{ itemSize: 38 }" :class="fieldFocusClass" fluid>
                        <template #option="{ option }">
                            <span class="truncate">{{ option.label }}</span>
                            <span v-if="option.has_left" class="ml-2 text-xs text-gray-400">{{ ctrans("account off") }}</span>
                        </template>
                    </Select>
                    <p v-if="errors.subject_user_id" class="text-xs text-red-600">{{ errors.subject_user_id[0] }}</p>
                </div>

                <div class="space-y-1">
                    <span class="block text-gray-600">{{ ctrans("Reason") }} <span class="text-red-500">*</span></span>
                    <SegmentedToggle v-model="form.reason" :options="reasonOptions" :aria-label="ctrans('Reason')" />
                </div>

                <label class="block space-y-1">
                    <span class="text-gray-600">{{ ctrans("Case, authority or complaint") }} <span class="text-red-500">*</span></span>
                    <Textarea v-model="form.reason_details" rows="3" maxlength="2000" :class="fieldFocusClass" fluid />
                    <p v-if="errors.reason_details" class="text-xs text-red-600">{{ errors.reason_details[0] }}</p>
                </label>

                <div class="space-y-1">
                    <span class="block text-gray-600">{{ ctrans("Messages") }} <span class="text-red-500">*</span></span>
                    <div class="flex flex-wrap gap-x-4 gap-y-1">
                        <label v-for="source in sourceOptions" :key="source.value" class="inline-flex items-center gap-x-2">
                            <Checkbox v-model="form.sources" :value="source.value" />
                            {{ source.label }}
                        </label>
                    </div>
                    <p v-if="errors.sources" class="text-xs text-red-600">{{ errors.sources[0] }}</p>
                </div>

                <div class="space-y-1">
                    <span class="block text-gray-600">{{ ctrans("Sent between (UTC days)") }} <span class="text-red-500">*</span></span>
                    <DatePicker v-model="form.period" :aria-label="ctrans('Sent between')" selection-mode="range" date-format="dd M yy" :manual-input="false" :max-date="new Date()" show-icon icon-display="input" fluid />
                    <p v-if="errors.period_from || errors.period_to" class="text-xs text-red-600">{{ (errors.period_from ?? errors.period_to)[0] }}</p>
                </div>

                <label class="flex items-start gap-x-2">
                    <Checkbox v-model="form.tell_forbidden" binary />
                    <span>{{ ctrans("The law forbids telling the people concerned") }}</span>
                </label>
                <label v-if="form.tell_forbidden" class="block space-y-1">
                    <span class="text-gray-600">{{ ctrans("Which law or order forbids it") }} <span class="text-red-500">*</span></span>
                    <Textarea v-model="form.tell_forbidden_basis" rows="2" maxlength="2000" :class="fieldFocusClass" fluid />
                    <p v-if="errors.tell_forbidden_basis" class="text-xs text-red-600">{{ errors.tell_forbidden_basis[0] }}</p>
                </label>

                <p class="text-xs text-gray-500">{{ ctrans("The other group administrators are told a request is waiting. Once one approves, you can read for :hours hours.", { hours: String(access_hours) }) }}</p>
                <p v-if="failure" class="text-xs text-red-600" role="alert">{{ failure }}</p>
            </div>

            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="asking = false">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="primary" full :label="ctrans('Send for approval')" :loading="saving" :disabled="!canSend" @click="send">
                        <template #icon><FontAwesomeIcon icon="fal fa-paper-plane" fixed-width aria-hidden="true" /></template>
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
