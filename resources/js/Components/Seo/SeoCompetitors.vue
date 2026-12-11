<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { router, useForm } from "@inertiajs/vue3"
import { route } from "ziggy-js"
import Button from "@/Components/Elements/Buttons/Button.vue"
import InputText from "primevue/inputtext"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { useFormatTime } from "@/Composables/useFormatTime"
import { routeType } from "@/types/route"
import SeoFavicon from "@/Components/Seo/Ui/SeoFavicon.vue"
import { youTag } from "@/Components/Seo/Ui/seoUi"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faPencil, faTrashAlt, faPlus } from "@fal"

library.add(faPencil, faTrashAlt, faPlus)

type Competitor = {
    id: number
    domain: string
    label: string | null
    brand_terms?: string[]
    search_traffic: number | null
    delete_route: routeType & { method: string }
    update_route?: routeType & { method: string }
}

type Suggestion = {
    domain: string
    shared_keywords: number
    average_position: number | null
    organic_keywords: number
    estimated_traffic: number
}

type DomainsData = {
    competitors: Competitor[]
    ours: { domain: string, search_traffic: number | null } | null
    traffic_month: string | null
    suggestions: Suggestion[]
    suggestions_error: string | null
}

defineOptions({ inheritAttrs: false })

const props = defineProps<{
    data?: DomainsData | null
    tab: string
    canEdit: boolean
    addRoute: routeType
    maxCompetitors?: number
}>()

const isFull = computed(() => !!props.maxCompetitors && (props.data?.competitors.length ?? 0) >= props.maxCompetitors)

const locale = useLocaleStore()

// Bars scale on the biggest figure of the list, ours included (INI-731)
const trafficMax = computed(() => Math.max(1, props.data?.ours?.search_traffic ?? 0, ...(props.data?.competitors ?? []).map((competitor) => competitor.search_traffic ?? 0)))
const sharedMax = computed(() => Math.max(1, ...(props.data?.suggestions ?? []).map((suggestion) => suggestion.shared_keywords)))
const ICON_BUTTON = "grid size-8 place-items-center rounded-md text-gray-500 ring-1 ring-gray-200 hover:bg-gray-50 hover:text-gray-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-[var(--app-accent)]"

const form = useForm({ domain: "", label: "" })

const addCompetitor = () => {
    form.post(route(props.addRoute.name, props.addRoute.parameters), {
        preserveScroll: true,
        only: [props.tab],
        onSuccess: () => form.reset(),
    })
}

const addingDomain = ref<string | null>(null)
const suggestionError = ref<string | null>(null)

const addSuggestion = (domain: string) => {
    router.post(route(props.addRoute.name, props.addRoute.parameters), { domain }, {
        preserveScroll: true,
        only: [props.tab],
        onStart: () => {
            addingDomain.value = domain
            suggestionError.value = null
        },
        onError: (errors) => suggestionError.value = Object.values(errors)[0] ?? null,
        onFinish: () => addingDomain.value = null,
    })
}

/* A competitor's name and brand terms: keywords holding a brand term are left out of its non-brand traffic in the Visibility benchmark */
const editing = ref<number | null>(null)
const editForm = useForm({ label: "", brand_terms: "" })

const edit = (competitor: Competitor) => {
    editing.value = competitor.id
    editForm.label = competitor.label ?? ""
    editForm.brand_terms = (competitor.brand_terms ?? []).join(", ")
}

const save = (competitor: Competitor) => {
    if (!competitor.update_route) {
        return
    }

    editForm.patch(route(competitor.update_route.name, competitor.update_route.parameters), {
        preserveScroll: true,
        only: [props.tab],
        onSuccess: () => editing.value = null,
    })
}

const remove = (competitor: Competitor) => {
    if (!window.confirm(ctrans("Remove :domain from the competitors?", { domain: competitor.domain }))) {
        return
    }

    router.delete(route(competitor.delete_route.name, competitor.delete_route.parameters), {
        preserveScroll: true,
        only: [props.tab],
    })
}
</script>

<template>
    <div class="space-y-4 px-4 py-4">
        <p v-if="canEdit && isFull" class="rounded-xl bg-white px-5 py-3 text-sm text-gray-600 shadow-sm ring-1 ring-gray-200">
            {{ ctrans("The site has :max competitors, the most it can have. Remove one to add another.", { max: maxCompetitors }) }}
        </p>
        <form
            v-else-if="canEdit"
            class="grid grid-cols-1 gap-3 rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200 md:grid-cols-[minmax(0,2fr)_minmax(0,2fr)_auto] md:items-end"
            @submit.prevent="addCompetitor">
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-medium text-gray-700">{{ ctrans("Domain") }}</span>
                <InputText v-model="form.domain" class="h-10 w-full" :placeholder="ctrans('For example: example.com')" />
            </label>
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-medium text-gray-700">{{ ctrans("Name") }} <span class="font-normal text-gray-500">{{ ctrans("optional") }}</span></span>
                <InputText v-model="form.label" class="h-10 w-full" :placeholder="ctrans('How the team calls them')" />
            </label>
            <Button class="h-10 justify-center" type="create" :label="ctrans('Add competitor')" :loading="form.processing" @click="addCompetitor" />
            <p v-if="Object.keys(form.errors).length" role="alert" class="text-sm text-red-600 md:col-span-3">
                {{ Object.values(form.errors)[0] }}
            </p>
        </form>

        <section class="rounded-xl bg-white shadow-sm ring-1 ring-gray-200" :aria-label="ctrans('Competitors')">
            <div class="border-b border-gray-100 px-5 py-3">
                <h2 class="text-sm font-semibold text-gray-900">
                    {{ ctrans("Competitors") }}
                    <span v-if="maxCompetitors" class="font-normal text-gray-500">{{ ctrans(":count of :max", { count: data?.competitors.length ?? 0, max: maxCompetitors }) }}</span>
                </h2>
                <p class="text-xs text-gray-500">{{ ctrans("Their Google positions are read in Rankings, their links in Backlinks, and they are the default domains of the comparison and keyword gap.") }}</p>
                <p v-if="data?.traffic_month" class="text-xs text-gray-500">{{ ctrans("Search traffic: estimated organic visits from Google in :month, from DataForSEO Labs, monthly.", { month: useFormatTime(data.traffic_month, { formatTime: "MMMM yyyy" }) }) }}</p>
            </div>

            <p v-if="!data?.competitors.length" class="px-5 py-4 text-sm text-gray-600">
                {{ ctrans("No competitors yet. Add the domains you see next to yours in Google results.") }}
            </p>

            <ul v-else class="divide-y divide-gray-100">
                <li v-if="data.ours && data.traffic_month" class="flex items-center gap-3 bg-[var(--app-accent-soft)]/40 px-5 py-3 text-sm">
                    <SeoFavicon :domain="data.ours.domain" />
                    <span class="font-semibold text-gray-900">{{ data.ours.domain }}<span :class="youTag">{{ ctrans("You") }}</span></span>
                    <span class="ml-auto flex items-center gap-2" v-tooltip="ctrans('Search traffic')">
                        <span class="hidden h-1.5 w-28 overflow-hidden rounded-full bg-gray-100 sm:block" aria-hidden="true"><span class="block h-full rounded-full bg-[var(--app-accent)]" :style="{ width: `${(data.ours.search_traffic ?? 0) / trafficMax * 100}%` }" /></span>
                        <span class="min-w-[7rem] text-right font-semibold tabular-nums text-gray-900">{{ data.ours.search_traffic === null ? "-" : ctrans(":visits visits", { visits: locale.number(Math.round(data.ours.search_traffic)) }) }}</span>
                    </span>
                    <span v-if="canEdit" class="w-[4.25rem]" aria-hidden="true" />
                </li>
                <li v-for="competitor in data.competitors" :key="competitor.id" class="px-5 py-2.5 text-sm">
                    <form v-if="editing === competitor.id" class="grid grid-cols-1 gap-2 md:grid-cols-[auto_minmax(0,1fr)_minmax(0,2fr)_auto_auto] md:items-center" @submit.prevent="save(competitor)">
                        <span class="text-gray-900">{{ competitor.domain }}</span>
                        <InputText v-model="editForm.label" class="h-9 w-full" :placeholder="ctrans('Name')" :aria-label="ctrans('Name')" />
                        <InputText v-model="editForm.brand_terms" class="h-9 w-full" :placeholder="ctrans('Brand terms, comma separated')" :aria-label="ctrans('Brand terms')" />
                        <Button type="save" size="xs" :label="ctrans('Save')" :loading="editForm.processing" @click="save(competitor)" />
                        <Button type="tertiary" size="xs" :label="ctrans('Cancel')" @click="editing = null" />
                        <p v-if="Object.keys(editForm.errors).length" role="alert" class="text-sm text-red-600 md:col-span-5">{{ Object.values(editForm.errors)[0] }}</p>
                    </form>
                    <div v-else class="flex items-center gap-3">
                        <SeoFavicon :domain="competitor.domain" />
                        <div class="min-w-0">
                            <a :href="`https://${competitor.domain}`" target="_blank" rel="noopener noreferrer" class="font-medium text-gray-900 underline-offset-2 hover:underline focus-visible:underline">{{ competitor.domain }}</a>
                            <div v-if="competitor.label || competitor.brand_terms?.length" class="flex flex-wrap items-center gap-1 text-xs text-gray-500">
                                <span v-if="competitor.label">{{ competitor.label }}</span>
                                <span v-for="term in competitor.brand_terms ?? []" :key="term" class="rounded bg-gray-100 px-1.5 py-px text-[11px] text-gray-700" v-tooltip="ctrans('Brand terms: keywords holding them are left out of the non-brand traffic')">{{ term }}</span>
                            </div>
                        </div>
                        <span v-if="data.traffic_month" class="ml-auto flex items-center gap-2" v-tooltip="ctrans('Search traffic')">
                            <span v-if="competitor.search_traffic !== null" class="hidden h-1.5 w-28 overflow-hidden rounded-full bg-gray-100 sm:block" aria-hidden="true"><span class="block h-full rounded-full bg-gray-400" :style="{ width: `${competitor.search_traffic / trafficMax * 100}%` }" /></span>
                            <span class="min-w-[7rem] text-right tabular-nums text-gray-700">{{ competitor.search_traffic === null ? "-" : ctrans(":visits visits", { visits: locale.number(Math.round(competitor.search_traffic)) }) }}</span>
                        </span>
                        <div v-if="canEdit" class="flex shrink-0 gap-1" :class="data.traffic_month ? '' : 'ml-auto'">
                            <button v-if="competitor.update_route" type="button" :class="ICON_BUTTON" v-tooltip="ctrans('Edit')" :aria-label="ctrans('Edit :domain', { domain: competitor.domain })" @click="edit(competitor)">
                                <FontAwesomeIcon icon="fal fa-pencil" aria-hidden="true" />
                            </button>
                            <span v-else class="size-8" aria-hidden="true" />
                            <button type="button" :class="[ICON_BUTTON, 'hover:!text-red-700']" v-tooltip="ctrans('Remove')" :aria-label="ctrans('Remove :domain', { domain: competitor.domain })" @click="remove(competitor)">
                                <FontAwesomeIcon icon="fal fa-trash-alt" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                </li>
            </ul>
        </section>

        <section v-if="data" class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-200" :aria-label="ctrans('Suggested competitors')">
            <div class="border-b border-gray-100 px-5 py-3">
                <h2 class="text-sm font-semibold text-gray-900">{{ ctrans("Suggested by Google results") }}</h2>
                <p class="text-xs text-gray-500">{{ ctrans("Domains ranking for the most of our keywords, from DataForSEO, refreshed monthly. Marketplaces and video sites show up here too; add only the ones we compete with.") }}</p>
            </div>

            <p v-if="suggestionError" role="alert" class="px-5 pt-3 text-sm text-red-600">{{ suggestionError }}</p>
            <p v-if="data.suggestions_error" role="alert" class="px-5 py-4 text-sm text-red-700">{{ data.suggestions_error }}</p>

            <p v-else-if="!data.suggestions.length" class="px-5 py-4 text-sm text-gray-600">{{ ctrans("No suggestion yet.") }}</p>

            <table v-else class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-left text-xs text-gray-500">
                        <th scope="col" class="px-5 py-2 font-medium">{{ ctrans("Domain") }}</th>
                        <th scope="col" class="px-3 py-2 text-right font-medium" v-tooltip="ctrans('Keywords both domains rank for')">{{ ctrans("Shared keywords") }}</th>
                        <th scope="col" class="px-3 py-2 text-right font-medium">{{ ctrans("Average position") }}</th>
                        <th scope="col" class="px-3 py-2 text-right font-medium">{{ ctrans("Organic keywords") }}</th>
                        <th scope="col" class="px-3 py-2 text-right font-medium" v-tooltip="ctrans('Monthly visits from Google estimated by DataForSEO')">{{ ctrans("Estimated traffic") }}</th>
                        <th scope="col" class="px-5 py-2" />
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr v-for="suggestion in data.suggestions" :key="suggestion.domain">
                        <td class="px-5 py-2">
                            <span class="flex items-center gap-2.5">
                                <SeoFavicon :domain="suggestion.domain" />
                                <a :href="`https://${suggestion.domain}`" target="_blank" rel="noopener noreferrer" class="text-gray-900 underline-offset-2 hover:underline focus-visible:underline">{{ suggestion.domain }}</a>
                            </span>
                        </td>
                        <td class="px-3 py-2">
                            <div class="flex items-center justify-end gap-2">
                                <span class="hidden h-1.5 w-24 overflow-hidden rounded-full bg-gray-100 md:block" aria-hidden="true"><span class="block h-full rounded-full bg-[var(--app-accent)]" :style="{ width: `${suggestion.shared_keywords / sharedMax * 100}%` }" /></span>
                                <span class="w-10 text-right tabular-nums">{{ locale.number(suggestion.shared_keywords) }}</span>
                            </div>
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ suggestion.average_position === null ? "-" : locale.number(suggestion.average_position) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ locale.number(suggestion.organic_keywords) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ locale.number(suggestion.estimated_traffic) }}</td>
                        <td class="px-5 py-2 text-right">
                            <Button v-if="canEdit && !isFull" type="tertiary" size="xs" icon="fal fa-plus" :label="ctrans('Add')" :loading="addingDomain === suggestion.domain" @click="addSuggestion(suggestion.domain)" />
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>
</template>
