<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3"
import { computed, ref } from "vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import Select from "@/Components/Pure/Select.vue"
import InputText from "@/Components/Pure/InputText.vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import type { PageHeadingTypes } from "@/types/PageHeading"
import type { routeType } from "@/types/route"
import { faFlask, faPlus, faTimes } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

library.add(faFlask, faPlus, faTimes)

type Option = { value: number | string, label: string, group?: string }

const props = defineProps<{
    pageHead: PageHeadingTypes
    title: string
    data: {}
    canEdit: boolean
    storeRoute: routeType
    pageOptions: Option[]
    versionOptions: Option[]
    deviceOptions: Option[]
}>()

const isCreating = ref(false)

const form = useForm({
    name: "",
    webpage_id: null as number | null,
    device_scope: "all",
    minimum_days: 28,
    variants: [
        { label: ctrans("Current page"), traffic_percent: 50, source_webpage_id: null as number | null },
        { label: "", traffic_percent: 50, source_webpage_id: null as number | null },
    ],
})

const trafficTotal = computed(() => form.variants.reduce((total, variant) => total + (Number(variant.traffic_percent) || 0), 0))

const addVersion = () => {
    if (form.variants.length >= 5) {
        return
    }
    form.variants.push({ label: "", traffic_percent: 0, source_webpage_id: null })
}

const removeVersion = (index: number) => {
    form.variants.splice(index, 1)
}

const splitEvenly = () => {
    const share = Math.floor(100 / form.variants.length)
    form.variants.forEach((variant, index) => {
        variant.traffic_percent = index === 0 ? 100 - share * (form.variants.length - 1) : share
    })
}

const submit = () => {
    form.post(route(props.storeRoute.name, props.storeRoute.parameters), {
        preserveScroll: true,
        onSuccess: () => {
            isCreating.value = false
            form.reset()
        },
    })
}

const testRoute = (test: { id: number }) => route("grp.org.shops.show.web.ab_tests.show", { ...route().params, webpageAbTest: test.id })

const stateClass: Record<string, string> = {
    draft: "border-gray-200 bg-gray-50 text-gray-600",
    running: "border-green-200 bg-green-50 text-green-700",
    stopped: "border-gray-200 bg-white text-gray-500",
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template v-if="canEdit" #other>
            <Button type="tertiary" icon="fal fa-plus" :label="ctrans('New A/B test')" @click="isCreating = true" />
        </template>
    </PageHeading>

    <Table :resource="data" class="mt-5">
        <template #cell(state)="{ item: test }">
            <span class="inline-flex whitespace-nowrap rounded border px-1.5 py-0.5 text-xs" :class="stateClass[test.state]">
                {{ test.state_label }}
            </span>
        </template>

        <template #cell(name)="{ item: test }">
            <Link :href="testRoute(test)" class="primaryLink whitespace-nowrap">
                {{ test.name }}
            </Link>
        </template>

        <template #cell(webpage_title)="{ item: test }">
            <span class="whitespace-nowrap">{{ test.webpage_title }}</span>
        </template>

        <template #cell(started_at)="{ item: test }">
            <span class="whitespace-nowrap">{{ test.started_at ? useFormatTime(test.started_at) : "-" }}</span>
        </template>

        <template #cell(stopped_at)="{ item: test }">
            <span class="whitespace-nowrap">{{ test.stopped_at ? useFormatTime(test.stopped_at) : "-" }}</span>
        </template>
    </Table>

    <Dialog v-model:visible="isCreating" modal :header="ctrans('New A/B test')" :style="{ width: '40rem' }" :dismissableMask="false">
        <form class="flex flex-col gap-4 text-sm" @submit.prevent="submit">
            <div class="flex flex-col gap-1">
                <label class="text-gray-600">{{ ctrans("Name") }} <span class="text-red-500">*</span></label>
                <InputText v-model="form.name" :placeholder="ctrans('Homepage: big banner or automatic banner')" />
                <p v-if="form.errors.name" class="text-xs text-red-500">{{ form.errors.name }}</p>
            </div>

            <div class="flex flex-col gap-1">
                <label class="text-gray-600">{{ ctrans("Page to test") }} <span class="text-red-500">*</span></label>
                <Select v-model="form.webpage_id" :options="pageOptions" optionLabel="label" optionValue="value" filter :placeholder="ctrans('Choose a page')" />
                <p v-if="form.errors.webpage_id" class="text-xs text-red-500">{{ form.errors.webpage_id }}</p>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div class="flex flex-col gap-1">
                    <label class="text-gray-600">{{ ctrans("Devices") }}</label>
                    <Select v-model="form.device_scope" :options="deviceOptions" optionLabel="label" optionValue="value" />
                </div>
                <div class="flex flex-col gap-1">
                    <label class="text-gray-600">{{ ctrans("Run for at least (days)") }}</label>
                    <InputNumber v-model="form.minimum_days" :min="7" :max="180" :useGrouping="false" @input="(event) => form.minimum_days = Number(event.value)" />
                    <p v-if="form.errors.minimum_days" class="text-xs text-red-500">{{ form.errors.minimum_days }}</p>
                </div>
            </div>

            <div class="flex flex-col gap-2">
                <div class="flex items-center justify-between">
                    <span class="text-gray-600">{{ ctrans("Versions") }}</span>
                    <span class="text-xs tabular-nums" :class="trafficTotal === 100 ? 'text-gray-500' : 'text-red-500'">
                        {{ ctrans("Traffic :total% of 100%", { total: trafficTotal }) }}
                    </span>
                </div>

                <div v-for="(variant, index) in form.variants" :key="index" class="grid grid-cols-[1.5rem_minmax(0,1fr)_minmax(0,1.3fr)_5.5rem_1.75rem] items-start gap-2">
                    <span class="pt-2 text-center font-mono text-xs uppercase text-gray-500">{{ "abcde"[index] }}</span>
                    <InputText v-model="variant.label" :placeholder="index === 0 ? ctrans('Current page') : ctrans('What is different')" class="text-sm" />
                    <div v-if="index === 0" class="pt-2 text-xs text-gray-500">{{ ctrans("The page as it is now") }}</div>
                    <div v-else class="flex flex-col gap-1">
                        <Select v-model="variant.source_webpage_id" :options="versionOptions" optionLabel="label" optionValue="value" filter :placeholder="ctrans('Page with this version')" :emptyMessage="ctrans('Create a page of type Ads Testing first')" />
                        <p v-if="form.errors[`variants.${index}.source_webpage_id`]" class="text-xs text-red-500">{{ form.errors[`variants.${index}.source_webpage_id`] }}</p>
                    </div>
                    <InputNumber v-model="variant.traffic_percent" :min="1" :max="99" suffix="%" :useGrouping="false" inputClass="w-full" @input="(event) => variant.traffic_percent = Number(event.value)" />
                    <button v-if="index > 1" type="button" class="mt-1.5 flex h-7 w-7 items-center justify-center rounded text-gray-400 hover:bg-gray-100 hover:text-gray-600" :aria-label="ctrans('Remove version')" @click="removeVersion(index)">
                        <FontAwesomeIcon :icon="faTimes" fixed-width />
                    </button>
                </div>
                <p v-if="form.errors.variants" class="text-xs text-red-500">{{ form.errors.variants }}</p>

                <div class="flex gap-2">
                    <Button v-if="form.variants.length < 5" type="tertiary" size="xs" icon="fal fa-plus" :label="ctrans('Add version')" @click="addVersion" />
                    <Button type="tertiary" size="xs" icon="fal fa-flask" :label="ctrans('Split evenly')" @click="splitEvenly" />
                </div>
                <p class="text-xs text-gray-500">
                    {{ ctrans("Build each version as a page of type Ads Testing (hidden from search and the menu). Visitors keep the URL of the tested page; only logged-out visitors take part, and search engines always see the current page.") }}
                </p>
            </div>

            <Button type="tertiary" full icon="fal fa-flask" :label="ctrans('Create test')" :loading="form.processing" @click="submit" />
        </form>
    </Dialog>
</template>
