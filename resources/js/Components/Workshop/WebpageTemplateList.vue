<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ctrans, ctransChoice } from '@/Composables/useTrans'
import { debounce } from 'lodash-es'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import {
	faShapes,
	faSync,
	faSearch,
	faExclamationTriangle,
	faLayerPlus,
	faChevronLeft,
	faChevronRight,
	faUser,
	faTrashAlt,
} from '@fal'
import { useConfirm } from "@/Composables/useConfirm"
import ConfirmDialog from "@/Components/Utils/ConfirmDialog.vue"
import LoadingIcon from '@/Components/Utils/LoadingIcon.vue'
import { useFormatTime } from '@/Composables/useFormatTime'
import {
	WebLayoutTemplate,
	WebLayoutTemplateFilter,
	WebLayoutTemplateList,
} from '@/types/WebLayoutTemplate'

const props = withDefaults(
	defineProps<{
		templates?: WebLayoutTemplateList
		isLoading?: boolean
		errorMessage?: string | null
		applyingTemplateId?: number | null
		deletingTemplateId?: number | null
		editable?: boolean
		filter?: WebLayoutTemplateFilter
		matchingOnly?: boolean
	}>(),
	{
		templates: () => ({ data: [] }),
		isLoading: false,
		errorMessage: null,
		applyingTemplateId: null,
		deletingTemplateId: null,
		editable: true,
		filter: 'all',
		matchingOnly: false,
	}
)

const emits = defineEmits<{
	(e: 'refresh'): void
	(e: 'search', value: string): void
	(e: 'navigate', value: string): void
	(e: 'use', value: WebLayoutTemplate): void
	(e: 'delete', value: WebLayoutTemplate): void
	(e: 'filter', value: WebLayoutTemplateFilter): void
}>()

const confirm = useConfirm()

const DELETE_CONFIRM_GROUP = 'delete-web-layout-template'

const search = ref('')

const templateList = computed(() => props.templates?.data ?? [])

const meta = computed(() => props.templates?.meta)

const total = computed(() => meta.value?.total ?? templateList.value.length)

const currentPage = computed(() => meta.value?.current_page ?? 1)

const lastPage = computed(() => meta.value?.last_page ?? 1)

const previousPageUrl = computed(() => props.templates?.links?.prev ?? null)

const nextPageUrl = computed(() => props.templates?.links?.next ?? null)

const hasPagination = computed(() => lastPage.value > 1)

const emitSearch = debounce(() => emits('search', search.value.trim()), 400)

watch(search, () => emitSearch())

const getBlockCount = (template: WebLayoutTemplate) =>
	template.blocks_count ?? template.blocks?.length ?? 0

const isApplying = (template: WebLayoutTemplate) => props.applyingTemplateId === template.id

const isDeleting = (template: WebLayoutTemplate) => props.deletingTemplateId === template.id

const isBusy = computed(() => props.applyingTemplateId !== null || props.deletingTemplateId !== null)

const onUseTemplate = (template: WebLayoutTemplate) => {
	if (!props.editable || isBusy.value) {
		return
	}

	emits('use', template)
}

const onConfirmDeleteTemplate = (template: WebLayoutTemplate) => {
	if (isBusy.value) {
		return
	}

	confirm.require({
		group: DELETE_CONFIRM_GROUP,
		header: ctrans('Delete template'),
		message: ctrans('Delete :name? This action can\'t be undone.', { name: template.name }),
		rejectProps: { label: ctrans('Cancel'), severity: 'secondary', outlined: true },
		acceptProps: { label: ctrans('Yes, delete'), severity: 'danger' },
		accept: () => emits('delete', template),
	})
}

const onGoToPage = (url: string | null) => {
	if (!url || props.isLoading) {
		return
	}

	emits('navigate', url)
}

const filterOptions = computed<{ label: string; value: WebLayoutTemplateFilter }[]>(() => [
	...(props.matchingOnly ? [] : [{ label: ctrans('All'), value: 'all' as const }]),
	{ label: ctrans('Matching'), value: 'matching' },
])

const isMatchingFilterActive = computed(() => props.filter === 'matching')

const onChangeFilter = (value: WebLayoutTemplateFilter) => {
	if (value === props.filter) {
		return
	}

	emits('filter', value)
}

const onClearSearch = () => {
	search.value = ''
	emitSearch.flush()
}

const onShowAllTemplates = () => {
	onClearSearch()

	if (isMatchingFilterActive.value && !props.matchingOnly) {
		emits('filter', 'all')
	}
}
</script>

<template>
	<div class="flex flex-col h-full min-h-0">
		<ConfirmDialog :group="DELETE_CONFIRM_GROUP">
			<template #icon>
				<FontAwesomeIcon :icon="faExclamationTriangle" class="text-red-500" fixed-width />
			</template>
		</ConfirmDialog>

		<div class="shrink-0 mb-1.5 flex items-center gap-1.5">
			<div class="relative flex-1 min-w-0">
				<FontAwesomeIcon
					:icon="faSearch"
					class="absolute left-1.5 top-1/2 -translate-y-1/2 text-[10px] text-slate-400"
					fixed-width />
				<input
					v-model="search"
					type="search"
					:aria-label="ctrans('Search template or author')"
					:placeholder="ctrans('Search template or author')"
					class="w-full text-xs border border-slate-300 rounded pl-6 pr-1.5 py-1 bg-white text-slate-700 focus:outline-none focus:ring-1 focus:ring-slate-400" />
			</div>
			<select
				id="web-layout-template-filter"
				:aria-label="ctrans('Show')"
				v-tooltip="ctrans('Show every template or only the ones matching this page')"
				class="w-24 shrink-0 text-xs border border-slate-300 rounded px-1.5 py-0.5 bg-white text-slate-700 focus:outline-none focus:ring-1 focus:ring-slate-400"
				:value="filter"
				:disabled="isLoading"
				@change="(event: { target: { value: any } }) => onChangeFilter(event.target.value)">
				<option
					v-for="option in filterOptions"
					:key="option.value"
					:value="option.value">
					{{ option.label }}
				</option>
			</select>
			<button
				type="button"
				v-tooltip="ctrans('Reload templates')"
				class="h-6 w-6 shrink-0 flex items-center justify-center rounded text-[11px] text-slate-400 hover:bg-slate-100 hover:text-slate-700"
				:disabled="isLoading"
				@click="emits('refresh')">
				<LoadingIcon v-if="isLoading" />
				<FontAwesomeIcon v-else :icon="faSync" fixed-width />
			</button>
			<span
				v-tooltip="ctrans('Total templates available')"
				class="shrink-0 text-[10px] tabular-nums text-slate-400">
				{{ total }}
			</span>
		</div>

		<div class="flex-1 min-h-0 overflow-y-auto space-y-0.5 pr-0.5">
			<template v-if="isLoading && !templateList.length">
				<div
					v-for="skeleton in 4"
					:key="skeleton"
					class="skeleton h-11 w-full rounded bg-slate-100" />
			</template>

			<div
				v-else-if="errorMessage"
				class="flex flex-col items-center text-center gap-0.5 px-3 py-5 rounded-md border border-dashed border-red-200 text-slate-500">
				<FontAwesomeIcon :icon="faExclamationTriangle" class="text-2xl mb-1 text-red-300" fixed-width />
				<span class="text-xs font-medium">{{ ctrans('Unable to load templates') }}</span>
				<span class="text-[11px] text-slate-400">{{ errorMessage }}</span>
				<button
					type="button"
					class="mt-1 text-[11px] underline text-slate-500 hover:text-slate-800"
					@click="emits('refresh')">
					{{ ctrans('Try again') }}
				</button>
			</div>

			<template v-else-if="templateList.length">
				<div
					v-for="template in templateList"
					:key="template.id"
					class="group flex items-center gap-1.5 rounded px-1.5 py-1 transition-colors hover:bg-slate-100"
					:class="editable ? 'cursor-pointer' : 'cursor-not-allowed opacity-60'"
					@click="onUseTemplate(template)">
					<span
						class="shrink-0 h-6 w-6 flex items-center justify-center rounded bg-slate-100 text-[11px] text-slate-400 group-hover:bg-white">
						<FontAwesomeIcon :icon="faShapes" fixed-width />
					</span>

					<div class="min-w-0 flex-1">
						<span class="block text-xs font-medium leading-tight truncate text-slate-700">
							{{ template.name }}
						</span>
						<span class="block text-[10px] leading-tight truncate text-slate-400">
							{{ ctransChoice(':count block|:count blocks', getBlockCount(template)) }}
							<template v-if="template.username">
								·
								<FontAwesomeIcon :icon="faUser" class="text-[9px]" fixed-width />
								{{ template.username }}
							</template>
							<template v-if="template.created_at">
								· {{ useFormatTime(template.created_at, { formatTime: 'aiku' }) }}
							</template>
						</span>
					</div>

					<span
						v-if="template.scope"
						class="shrink-0 px-1 py-px rounded text-[10px] font-medium leading-tight bg-slate-100 text-slate-500">
						{{ template.scope }}
					</span>

					<button
						v-if="template.can_delete"
						type="button"
						v-tooltip="ctrans('Delete this template')"
						class="h-5 w-5 shrink-0 flex items-center justify-center rounded text-[11px] transition-colors text-slate-400 hover:bg-red-100 hover:text-red-600"
						:class="isDeleting(template) ? '' : 'opacity-0 group-hover:opacity-100 focus:opacity-100'"
						:disabled="isBusy"
						@click.stop="onConfirmDeleteTemplate(template)">
						<LoadingIcon v-if="isDeleting(template)" />
						<FontAwesomeIcon v-else :icon="faTrashAlt" fixed-width />
					</button>

					<button
						type="button"
						v-tooltip="editable
							? ctrans('Replace the page blocks with this template')
							: ctrans('This page is not editable')"
						class="h-5 w-5 shrink-0 flex items-center justify-center rounded text-[11px] transition-colors text-slate-400 hover:bg-slate-200 hover:text-slate-700"
						:class="isApplying(template) ? '' : 'opacity-0 group-hover:opacity-100 focus:opacity-100'"
						:disabled="!editable || isBusy"
						@click.stop="onUseTemplate(template)">
						<LoadingIcon v-if="isApplying(template)" />
						<FontAwesomeIcon v-else :icon="faLayerPlus" fixed-width />
					</button>
				</div>
			</template>

			<div
				v-else
				class="flex flex-col items-center text-center gap-0.5 px-3 py-5 rounded-md border border-dashed border-slate-200 text-slate-500">
				<FontAwesomeIcon :icon="faShapes" class="text-2xl mb-1 text-slate-300" fixed-width />
				<template v-if="search || (isMatchingFilterActive && !matchingOnly)">
					<span class="text-xs font-medium">
						{{ isMatchingFilterActive && !search
							? ctrans('No template matches this page')
							: ctrans('No template matches this search') }}
					</span>
					<button
						type="button"
						class="text-[11px] underline text-slate-500 hover:text-slate-800"
						@click="onShowAllTemplates">
						{{ ctrans('Show all templates') }}
					</button>
				</template>
				<template v-else>
					<span class="text-xs font-medium">{{ matchingOnly ? ctrans("You don't have any template for this page type") : ctrans("You don't have any template") }}</span>
					<span class="text-[11px] text-slate-400">
						{{ ctrans('Save a page as template to reuse its blocks here.') }}
					</span>
				</template>
			</div>
		</div>

		<div
			v-if="hasPagination"
			class="shrink-0 mt-1.5 pt-1.5 flex items-center justify-between gap-1.5 border-t border-slate-200">
			<button
				type="button"
				v-tooltip="ctrans('Previous page')"
				class="h-6 w-6 flex items-center justify-center rounded text-[11px]"
				:class="previousPageUrl && !isLoading
					? 'text-slate-500 hover:bg-slate-100 hover:text-slate-700'
					: 'text-slate-300 cursor-not-allowed'"
				:disabled="!previousPageUrl || isLoading"
				@click="onGoToPage(previousPageUrl)">
				<FontAwesomeIcon :icon="faChevronLeft" fixed-width />
			</button>

			<span class="text-[10px] tabular-nums text-slate-400">
				{{ currentPage }} / {{ lastPage }}
			</span>

			<button
				type="button"
				v-tooltip="ctrans('Next page')"
				class="h-6 w-6 flex items-center justify-center rounded text-[11px]"
				:class="nextPageUrl && !isLoading
					? 'text-slate-500 hover:bg-slate-100 hover:text-slate-700'
					: 'text-slate-300 cursor-not-allowed'"
				:disabled="!nextPageUrl || isLoading"
				@click="onGoToPage(nextPageUrl)">
				<FontAwesomeIcon :icon="faChevronRight" fixed-width />
			</button>
		</div>
	</div>
</template>
