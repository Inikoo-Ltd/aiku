<script setup lang="ts">
import { Head, router, useForm } from "@inertiajs/vue3"
import { ref } from "vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import Select from "@/Components/Pure/Select.vue"
import DatePicker from "@/Components/Pure/PureDatePicker.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import type { PageHeadingTypes } from "@/types/PageHeading"
import type { routeType } from "@/types/route"
import { faCheck, faMagic, faPlus, faThumbtack, faUndo, faEyeSlash } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"

library.add(faCheck, faMagic, faPlus, faThumbtack, faUndo, faEyeSlash)

type Option = { value: number | string, label: string }

type Homepage = {
    audience: "out" | "in"
    label: string
    has_hand_banner: boolean
    last_changed_at: string | null
    confirmed_at: string | null
    stale_from: string | null
    is_stale: boolean
    automatic_since: string | null
}

const props = defineProps<{
    pageHead: PageHeadingTypes
    title: string
    data: {}
    homepages: Homepage[]
    canEdit: boolean
    familyOptions: Option[]
    audienceOptions: Option[]
    routes: { override: routeType, restore: routeType, confirm: routeType }
}>()

const confirmErrors = ref<Record<string, string>>({})
const confirmBanners = (audience: string) => {
    router.post(route(props.routes.confirm.name, props.routes.confirm.parameters), { audience }, {
        preserveScroll: true,
        onError: (errors) => confirmErrors.value = { [audience]: Object.values(errors).join(" ") },
        onSuccess: () => confirmErrors.value = {},
    })
}

const isOverriding = ref(false)
const form = useForm({
    product_category_id: null as number | null,
    audience: "out",
    mode: "pin" as "pin" | "remove",
    until: null as Date | null,
})

const openOverride = (mode: "pin" | "remove", line?: { product_category_id: number, audience: string }) => {
    form.reset()
    form.clearErrors()
    form.mode = mode
    if (line) {
        form.product_category_id = line.product_category_id
        form.audience = line.audience
    }
    isOverriding.value = true
}

const submitOverride = () => {
    form.transform((data) => ({
        ...data,
        until: data.until ? new Date(data.until.getTime() - data.until.getTimezoneOffset() * 60000).toISOString().slice(0, 10) : null,
    })).post(route(props.routes.override.name, props.routes.override.parameters), {
        preserveScroll: true,
        onSuccess: () => isOverriding.value = false,
    })
}

const restoreErrors = ref<Record<number, string>>({})
const restore = (line: { id: number }) => {
    router.delete(route(props.routes.restore.name, { ...props.routes.restore.parameters, websiteFeaturedLine: line.id }), {
        preserveScroll: true,
        onError: (errors) => restoreErrors.value = { [line.id]: Object.values(errors).join(" ") },
    })
}

const modeOptions = [
    { value: "pin", label: ctrans("Pin on the banner") },
    { value: "remove", label: ctrans("Keep off the banner") },
]
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template v-if="canEdit" #other>
            <Button type="tertiary" icon="fal fa-plus" :label="ctrans('Pin a line')" @click="openOverride('pin')" />
        </template>
    </PageHeading>

    <div class="grid gap-3 p-4 text-sm text-gray-700 md:grid-cols-2">
        <div v-for="homepage in homepages" :key="homepage.audience" class="flex flex-col gap-2 rounded border px-3 py-2.5" :class="homepage.automatic_since ? 'border-amber-200 bg-amber-50' : 'border-gray-200'">
            <div class="flex items-center justify-between gap-2">
                <span class="font-semibold">{{ homepage.label }}</span>
                <span v-if="homepage.automatic_since" class="whitespace-nowrap rounded border border-amber-300 bg-white px-1.5 py-0.5 text-xs text-amber-800">{{ ctrans("Automatic banner showing") }}</span>
                <span v-else-if="homepage.has_hand_banner" class="whitespace-nowrap rounded border border-green-200 bg-green-50 px-1.5 py-0.5 text-xs text-green-700">{{ ctrans("Your banners showing") }}</span>
                <span v-else class="whitespace-nowrap rounded border border-gray-200 bg-gray-50 px-1.5 py-0.5 text-xs text-gray-600">{{ ctrans("No banner block") }}</span>
            </div>
            <div v-if="homepage.has_hand_banner" class="text-xs text-gray-500">
                <span v-if="homepage.last_changed_at">{{ ctrans("Last changed :date", { date: useFormatTime(homepage.last_changed_at) }) }}</span>
                <span v-if="homepage.confirmed_at"> · {{ ctrans("confirmed :date", { date: useFormatTime(homepage.confirmed_at) }) }}</span>
                <span v-if="!homepage.automatic_since && homepage.stale_from"> · {{ ctrans("the automatic banner takes over from :date unless they change or are confirmed", { date: useFormatTime(homepage.stale_from) }) }}</span>
            </div>
            <div v-else class="text-xs text-gray-500">{{ ctrans("This homepage has no banner block for these visitors, so nothing is replaced. Add an Automatic banner block to show these lines.") }}</div>
            <div v-if="canEdit && homepage.has_hand_banner">
                <Button type="tertiary" size="xs" icon="fal fa-check" :label="ctrans('Banners are still right')" @click="confirmBanners(homepage.audience)" />
                <p v-if="confirmErrors[homepage.audience]" class="mt-1 text-xs text-red-500">{{ confirmErrors[homepage.audience] }}</p>
            </div>
        </div>
    </div>

    <Table :resource="data">
        <template #cell(audience)="{ item: line }">
            <span class="whitespace-nowrap">{{ line.audience_label }}</span>
        </template>

        <template #cell(family_code)="{ item: line }">
            <a v-if="line.family_url" :href="line.family_url" target="_blank" class="whitespace-nowrap hover:underline">{{ line.family_code }}</a>
            <span v-else class="whitespace-nowrap">{{ line.family_code }}</span>
        </template>

        <template #cell(reason)="{ item: line }">
            <span v-if="line.is_removed" class="whitespace-nowrap text-red-600">{{ ctrans("Kept off") }}</span>
            <span v-else-if="line.is_pinned" class="whitespace-nowrap">{{ ctrans("Pinned") }}<span v-if="line.changed_by" class="text-gray-500"> · {{ line.changed_by }}</span></span>
            <span v-else class="whitespace-nowrap">{{ line.reason_label }}</span>
        </template>

        <template #cell(until)="{ item: line }">
            <span class="whitespace-nowrap tabular-nums">{{ line.until ? useFormatTime(line.until) : (line.is_pinned || line.is_removed ? ctrans("No end date") : "-") }}</span>
        </template>

        <template #cell(actions)="{ item: line }">
            <div v-if="canEdit" class="flex justify-end gap-1.5">
                <Button v-if="line.is_pinned || line.is_removed" type="tertiary" size="xs" icon="fal fa-undo" :label="ctrans('Back to automatic')" @click="restore(line)" />
                <template v-else>
                    <Button type="tertiary" size="xs" icon="fal fa-thumbtack" :label="ctrans('Pin')" @click="openOverride('pin', line)" />
                    <Button type="tertiary" size="xs" icon="fal fa-eye-slash" :label="ctrans('Keep off')" @click="openOverride('remove', line)" />
                </template>
                <p v-if="restoreErrors[line.id]" class="text-xs text-red-500">{{ restoreErrors[line.id] }}</p>
            </div>
        </template>
    </Table>

    <Dialog v-model:visible="isOverriding" modal :header="form.mode === 'pin' ? ctrans('Pin a line') : ctrans('Keep a line off the banner')" :style="{ width: '30rem' }">
        <div class="flex flex-col gap-3 text-sm">
            <SegmentedToggle v-model="form.mode" :options="modeOptions" />

            <div class="flex flex-col gap-1">
                <label class="text-gray-600">{{ ctrans("Line") }} <span class="text-red-500">*</span></label>
                <Select v-model="form.product_category_id" :options="familyOptions" optionLabel="label" optionValue="value" filter :placeholder="ctrans('Choose a line')" />
                <p v-if="form.errors.product_category_id" class="text-xs text-red-500">{{ form.errors.product_category_id }}</p>
            </div>

            <div class="flex flex-col gap-1">
                <label class="text-gray-600">{{ ctrans("Homepage") }} <span class="text-red-500">*</span></label>
                <SegmentedToggle v-model="form.audience" :options="audienceOptions" />
                <p v-if="form.errors.audience" class="text-xs text-red-500">{{ form.errors.audience }}</p>
            </div>

            <div class="flex flex-col gap-1">
                <label class="text-gray-600">{{ ctrans("Until") }}</label>
                <DatePicker v-model="form.until" :minDate="new Date()" showButtonBar dateFormat="dd M yy" :placeholder="ctrans('No end date')" />
                <p v-if="form.errors.until" class="text-xs text-red-500">{{ form.errors.until }}</p>
            </div>

            <Button type="tertiary" full :icon="form.mode === 'pin' ? 'fal fa-thumbtack' : 'fal fa-eye-slash'" :label="form.mode === 'pin' ? ctrans('Pin') : ctrans('Keep off')" :loading="form.processing" @click="submitOverride" />
        </div>
    </Dialog>
</template>
