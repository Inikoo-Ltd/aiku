<script setup lang="ts">
import { computed, onMounted, onUnmounted } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { get } from "lodash-es"
import { seedFormRows } from "./seedFormRows"
import { useEchoMasterProductCategory } from "@/Stores/echo-master-product-category"
import CascadeProgressIndicator from "./CascadeProgressIndicator.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBox, faSmoke, faTint, faFlask, faTags, faBoxOpen } from "@fal"
import PureInput from "@/Components/Pure/PureInput.vue"
import Editor from "@/Components/Forms/Fields/BubleTextEditor/EditorV2.vue"
import { EditorContent } from "@tiptap/vue-3"
import Toggle from "@/Components/Pure/Toggle.vue"

library.add(faBox, faSmoke, faTint, faFlask, faTags, faBoxOpen)

type CustomizeOption = {
	value: string
	label: string
	icon: string
}

type CustomizeRow = {
	key: string
	label: string
	icon: string
	available: boolean
	moq: string
	notes: string
}

const props = defineProps<{
	form: any
	fieldName: string
	fieldData?: {
		options?: CustomizeOption[]
		master_product_category_id?: number
		[key: string]: any
	}
}>()

const defaultOptions: CustomizeOption[] = [
	{ value: "packaging", label: ctrans("Packaging"), icon: "fal fa-box" },
	{ value: "fragrance", label: ctrans("Fragrance"), icon: "fal fa-smoke" },
	{ value: "colour", label: ctrans("Colour"), icon: "fal fa-tint" },
	{ value: "formulation", label: ctrans("Formulation"), icon: "fal fa-flask" },
	{ value: "labeling", label: ctrans("Labeling"), icon: "fal fa-tags" },
	{ value: "pack_sizes", label: ctrans("Pack Sizes"), icon: "fal fa-box-open" },
]

const options = computed<CustomizeOption[]>(() =>
	props.fieldData?.options?.length ? props.fieldData.options : defaultOptions
)

const buildRows = (): CustomizeRow[] => {
	const saved = get(props.form, props.fieldName)
	const savedRows: CustomizeRow[] = Array.isArray(saved) ? saved : []

	return options.value.map((option) => {
		const savedRow = savedRows.find((row) => row.key === option.value)

		return {
			key: option.value,
			label: option.label,
			icon: option.icon,
			available: savedRow?.available ?? false,
			moq: savedRow?.moq ?? "",
			notes: savedRow?.notes ?? "",
		}
	})
}

const echoMasterProductCategory = useEchoMasterProductCategory()

const cascadeProgress = computed(() => echoMasterProductCategory.cascadeProgress.customize_option)

onMounted(() => {
	echoMasterProductCategory.subscribe(props.fieldData?.master_product_category_id)

	seedFormRows(props.form, props.fieldName, buildRows())
})

onUnmounted(() => {
	echoMasterProductCategory.unsubscribe(props.fieldData?.master_product_category_id)
})

const rows = computed<CustomizeRow[]>(() => get(props.form, props.fieldName) ?? [])

const error = computed(() => get(props.form, ["errors", props.fieldName]))
</script>

<template>
	<div class="space-y-3">
		<CascadeProgressIndicator :progress="cascadeProgress" />

		<div
			v-for="row in rows"
			:key="row.key"
			class="rounded-lg border border-gray-200 p-4"
			:class="{ 'opacity-60': !row.available }">
			<div class="flex items-center justify-between gap-4">
				<div class="flex items-center gap-3">
					<span
						class="flex h-9 w-9 items-center justify-center rounded-md bg-gray-100 text-gray-600">
						<FontAwesomeIcon :icon="row.icon" fixed-width aria-hidden="true" />
					</span>

					<span class="text-sm font-medium text-gray-700">{{ row.label }}</span>
				</div>

				<Toggle v-model="row.available" size="sm" />
			</div>

			<div v-if="row.available" class="mt-4 grid gap-3 md:grid-cols-1">
				<div>
					<label class="mb-1 block text-xs font-medium text-gray-500">
						{{ ctrans("MOQ") }}
					</label>

					<PureInput
						v-model="row.moq"
						:placeholder="ctrans('e.g. £500+')"
						:inputName="`${fieldName}_${row.key}_moq`" />
				</div>

				<div>
					<label class="mb-1 block text-xs font-medium text-gray-500">
						{{ ctrans("Notes") }}
					</label>

					<Editor
						v-model="row.notes"
						:placeholder="ctrans('Describe what can be customised')"
						
						:toggle=" ['bold', 'italic','fontSize', 'underline', 'bulletList', 'link', 'undo', 'redo', 'highlight', 'color', 'clear']"
						>
						<template #editor-content="{ editor }">
							<div
								class="editor-wrapper rounded-lg border-2 border-gray-300 p-3 shadow-sm focus-within:border-[var(--theme-color-0)] tone-light night:bg-white night:text-gray-900">
								<EditorContent :editor="editor" class="editor-content focus:outline-none" />
							</div>
						</template>
					</Editor>
				</div>
			</div>
		</div>

		<p v-if="error" class="mt-2 text-sm text-red-600">{{ error }}</p>
	</div>
</template>

<style scoped>
.editor-wrapper {
	transition: border-color 0.3s ease, box-shadow 0.3s ease;
}

.editor-content {
	min-height: 80px;
	font-size: 0.875rem;
	line-height: 1.5;
}

:deep(.editor-class) {
	min-height: 80px;
}
</style>
