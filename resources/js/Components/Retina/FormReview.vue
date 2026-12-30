<script setup lang="ts">
import { computed, watch, ref } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { useForm } from "@inertiajs/vue3"
import Rating from "primevue/rating"
import Textarea from "@/Components/Pure/Textarea.vue"
import Icon from "@/Components/Icon.vue"
import type { Image as ImageProxy } from "@/types/Image"
import PureMultiselectInfiniteScroll from "../Pure/PureMultiselectInfiniteScroll.vue"
import Image from "@/Common/Components/Image.vue"
import Toggle from '@/Components/Pure/Toggle.vue'

interface SchemaItem {
	dimension: string
	label?: string
	is_required?: boolean
	weight?: number
}

type SchemaPayload =
	| SchemaItem[]
	| {
		shop_reviews?: SchemaItem[]
		product_reviews?: SchemaItem[]
		product_category_reviews?: SchemaItem[]
	}

const props = withDefaults(
	defineProps<{
		type: string
		schema: SchemaPayload
		use_customer?: boolean
		disabled?: boolean
		review_settings:object
		showAverageReview?: boolean
		errors?: Record<string, string[] | string> | null
		modelValue: {
			status?: "pending" | "approved" | "rejected" | null
			rating?: number | null
			rating_a?: number | null
			rating_b?: number | null
			rating_c?: number | null
			rating_d?: number | null
			rating_e?: number | null
			message?: string | null
			image_thumbnail?: ImageProxy | string | null
			images?: File[] | null
			review_images?: any
			is_public?: boolean | null
		} | null
	}>(),
	{
		showAverageReview: true,
	}
)

const shareExperienceLabel = computed(() => {
	const labels: Record<string, string> = {
		order: ctrans("Share your experience with this order"),
		family: ctrans("Share your experience with this family"),
		product: ctrans("Share your experience with this product"),
		shop: ctrans("Share your experience with this shop"),
	}

	return labels[(props.modelValue as { scope?: string } | null)?.scope ?? ""] ?? ctrans("Share your experience")
})

const emit = defineEmits<{
	(event: "update:modelValue", value: typeof props.modelValue): void
}>()

const fileInputRef = ref<HTMLInputElement | null>(null)
const fileErrors = ref<string | null>(null)
const imagePreviews = ref<{ file: File; objectURL: string }[]>([])
const maxImageCount = 3
const maxTotalBytes = 20 * 1024 * 1024

const form = useForm({
	message: props.modelValue?.message ?? "",
	rating_a: props.modelValue?.rating_a ?? null,
	rating_c: props.modelValue?.rating_c ?? null,
	rating_b: props.modelValue?.rating_b ?? null,
	rating_d: props.modelValue?.rating_d ?? null,
	rating_e: props.modelValue?.rating_e ?? null,
	rating: props.modelValue?.rating ?? null,
	status: props.modelValue?.status ?? "approved",
	images: props.modelValue?.images ?? [],
	customer_id: props.modelValue?.customer_id ?? null,
	is_public: props.modelValue?.is_public ?? false,
})

const totalSize = computed(() =>
	(form.images ?? []).reduce((acc, file) => acc + (file?.size ?? 0), 0)
)

const selectedImageCount = computed(() => (form.images ?? []).length)
const totalSizeText = computed(() => formatSize(totalSize.value))

const chooseFiles = () => {
	fileInputRef.value?.click()
}

const clearImages = () => {
	imagePreviews.value.forEach((item) => URL.revokeObjectURL(item.objectURL))
	imagePreviews.value = []
	form.images = []
	fileErrors.value = null
	if (fileInputRef.value) {
		fileInputRef.value.value = ""
	}
}

const removeImage = (index: number) => {
	const [removed] = imagePreviews.value.splice(index, 1)

	if (removed) {
		URL.revokeObjectURL(removed.objectURL)
	}

	form.images = imagePreviews.value.map((item) => item.file)
}

const handleFileInputChange = (event: Event) => {
	const input = event.target as HTMLInputElement

	if (!input.files) {
		return
	}

	const selectedFiles = Array.from(input.files)
	const totalSelectedBytes = selectedFiles.reduce((acc, file) => acc + file.size, 0)

	if (selectedFiles.length > maxImageCount) {
		fileErrors.value = ctrans("Please upload no more than {count} images.", {
			count: maxImageCount,
		})
		input.value = ""
		return
	}

	if (totalSelectedBytes > maxTotalBytes) {
		fileErrors.value = ctrans("Total image size must not exceed {size}.", { size: "20 MB" })
		input.value = ""
		return
	}

	fileErrors.value = null

	imagePreviews.value.forEach((item) => URL.revokeObjectURL(item.objectURL))
	imagePreviews.value = selectedFiles.map((file) => ({
		file,
		objectURL: URL.createObjectURL(file),
	}))
	form.images = selectedFiles
}

const ratingKeyMap = {
	a: "rating_a",
	b: "rating_b",
	c: "rating_c",
	d: "rating_d",
	e: "rating_e",
} as const

const normalizedSchema = computed<SchemaItem[]>(() => {
	const items = Array.isArray(props.schema) ? props.schema : [...(props.schema ?? [])]

	return items.filter(
		(item, index, self) =>
			index ===
			self.findIndex(
				(x) => String(x.dimension).toLowerCase() === String(item.dimension).toLowerCase()
			)
	)
})

const activeRatings = computed(() => {
	const grouped = new Map()
	normalizedSchema.value.forEach((item) => {
		const dimension = String(item.dimension ?? "").toLowerCase() as keyof typeof ratingKeyMap

		const field = ratingKeyMap[dimension]

		if (!field || grouped.has(dimension)) {
			return
		}

		grouped.set(dimension, {
			dimension,
			field,
			label: item.label?.trim() || ctrans("Rating :name", { name: dimension.toUpperCase() }),
			required: item.is_required ?? false,
		})
	})

	return ["a", "b", "c", "d", "e"].map((key) => grouped.get(key)).filter(Boolean)
})

const averageRating = computed(() => {
	if (activeRatings.value.length) {
		const values = activeRatings.value
			.map((item) => Number(form[item.field]))
			.filter((value) => !Number.isNaN(value) && value > 0)

		if (!values.length) {
			return null
		}

		const total = values.reduce((acc, value) => acc + value, 0)

		return Number((total / values.length).toFixed(1))
	} else return form.rating
})

const fieldError = (field: string): string | null => {
	const error = props.errors?.[field]

	if (!error) {
		return null
	}

	return Array.isArray(error) ? error[0] : error
}

const formatSize = (bytes: number) => {
	const k = 1024
	const dm = 2
	const sizes = ["B", "KB", "MB", "GB"]

	if (bytes === 0) {
		return "0 B"
	}

	const i = Math.floor(Math.log(bytes) / Math.log(k))
	const formattedSize = parseFloat((bytes / Math.pow(k, i)).toFixed(dm))

	return `${formattedSize} ${sizes[i]}`
}

watch(
	averageRating,
	(value) => {
		form.rating = value
	},
	{
		immediate: true,
	}
)

watch(
	() => ({
		message: form.message,
		rating_a: form.rating_a,
		rating_b: form.rating_b,
		rating_c: form.rating_c,
		rating_d: form.rating_d,
		rating_e: form.rating_e,
		rating: form.rating,
		images: form.images,
		customer_id: form.customer_id,
		is_public: form.is_public,
	}),
	(value) => {
		emit("update:modelValue", {
			...props.modelValue,
			...value,
			status: "approved",
		})
	},
	{
		deep: true,
		immediate: true,
	}
)

</script>

<template>
	<div class="space-y-4">
		<div class="grid gap-4 lg:grid-cols-2 lg:items-start">
			<div class="flex flex-col gap-4">
				<div v-if="review_settings?.visibility?.public !== false"
					class="flex items-center justify-between gap-3 rounded-xl border border-gray-100 bg-gray-50 px-4 py-3">
					<div>
						<div class="text-sm font-medium text-gray-800">
							{{ ctrans("Make this review public") }}
						</div>
						<div class="text-[11px] text-gray-500">
							{{
								form.is_public
									? ctrans("Visible to everyone on the store.")
									: ctrans("Only visible to the shop, kept private.")
							}}
						</div>
					</div>
					<Toggle v-model="form.is_public" :disabled="disabled" />
				</div>

				<div v-if="use_customer" class="space-y-2">
					<label class="text-sm font-medium text-gray-800">
						{{ ctrans("Customer") }}
					</label>

					<PureMultiselectInfiniteScroll v-model="form.customer_id" :disabled="disabled" :fetchRoute="{
						name: 'grp.org.shops.show.crm.customers.index',
						parameters: {
							organisation: route().params.organisation,
							shop: route().params.shop,
						},
					}" label="name" trackBy="id" valueProp="id" searchable :canClear="true" :closeOnSelect="true"
						:placeholder="ctrans('Select customer')" />
				</div>

				<div class="space-y-2 rounded-2xl border border-gray-200 bg-white p-4">
					<label class="text-sm font-medium text-gray-800">
						{{ ctrans("Your Review") }}
					</label>

					<Textarea v-model="form.message" rows="6" :autoResize="true" :disabled="disabled"
						:placeholder="ctrans('Tell people what you liked or disliked...')" class="w-full rounded-xl" />

					<div v-if="fieldError('message')" class="text-xs text-red-500">
						{{ fieldError("message") }}
					</div>
				</div>

				<div class="space-y-2 rounded-2xl border border-gray-200 bg-white p-4">


					<p class="text-xs text-gray-500">
						{{
							ctrans(
								"Upload up to 3 images, total max 20 MB. Accepted formats: JPG, PNG, GIF."
							)
						}}
					</p>

					<div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
						<div class="flex flex-wrap gap-2">
							<button type="button" @click="chooseFiles" :disabled="disabled"
								class="inline-flex items-center gap-2 rounded-xl border border-gray-300 bg-gray-50 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-50">
								<Icon :data="{
									icon: 'fal fa-images',
									class: 'text-sm text-gray-500',
								}" />
								{{ ctrans("Choose images") }}
							</button>

							<button type="button" @click="clearImages" :disabled="disabled || selectedImageCount === 0"
								class="inline-flex items-center gap-2 rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm text-gray-700 hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-50">
								<Icon :data="{
									icon: 'fal fa-times',
									class: 'text-sm text-gray-500',
								}" />
								{{ ctrans("Clear all") }}
							</button>
						</div>

						<div class="text-sm text-gray-500">
							{{ selectedImageCount }} / 3 • {{ totalSizeText }}
						</div>
					</div>

					<input ref="fileInputRef" type="file" class="hidden" accept="image/*" multiple :disabled="disabled"
						@change="handleFileInputChange" />

					<div v-if="fileErrors" class="mt-3 text-sm text-red-500">
						{{ fileErrors }}
					</div>

					<div v-if="fieldError('images') || fieldError('images.*')" class="mt-3 text-sm text-red-500">
						{{ fieldError("images") || fieldError("images.*") }}
					</div>

					<div v-if="imagePreviews.length" class="grid gap-3 pt-2 sm:grid-cols-3">
						<div v-for="(item, index) in imagePreviews" :key="item.file.name + item.file.size"
							class="group relative overflow-hidden rounded-2xl border border-gray-200 bg-gray-50">
							<img :src="item.objectURL" :alt="item.file.name" class="h-8 w-full object-cover" />

							<div class="space-y-1 p-3">
								<div class="truncate text-sm font-medium text-gray-800">
									{{ item.file.name }}
								</div>
								<div class="text-xs text-gray-500">
									{{ formatSize(item.file.size) }}
								</div>
							</div>

							<button type="button" @click="removeImage(index)" :disabled="disabled"
								class="absolute right-2 top-2 inline-flex h-9 w-9 items-center justify-center rounded-full bg-white/90 text-gray-700 shadow-sm ctransition hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-50">
								<Icon :data="{ icon: 'fal fa-times', class: 'text-xs' }" />
							</button>
						</div>
					</div>

					<div v-if="modelValue?.review_images?.length" class="grid gap-3 pt-2 sm:grid-cols-3">
						<div v-for="(item, index) in modelValue?.review_images" :key="item.name"
							class="group relative overflow-hidden rounded-2xl border border-gray-200 bg-gray-50">
							<Image :src="item.media_url" :alt="item.name" class="h-36 w-full object-cover" />

							<div class="space-y-1 p-3">
								<div class="truncate text-sm font-medium text-gray-800">
									{{ item.name }}
								</div>
								<div class="text-xs text-gray-500">
									{{ item.size }}
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<div>
				<!-- Default Layout -->
				<template v-if="showAverageReview">
					<div class="flex flex-col gap-1">
						<div
							class="flex items-center justify-between gap-4 rounded-2xl border border-gray-200 bg-gradient-to-br from-gray-50 to-white p-4">
							<div>
								<h2 class="text-lg font-semibold text-gray-900">
									{{ ctrans("Write a Review") }}
								</h2>

								<p class="mt-0.5 text-sm text-gray-500">
									{{ shareExperienceLabel }}
								</p>
							</div>

							<div
								class="rating flex items-center gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3">
								<div>
									<div class="text-2xl font-bold leading-none text-gray-900">
										{{
											activeRatings.length
												? averageRating || 0
												: (form.rating ?? "0.0")
										}}
									</div>

									<div class="mt-1 text-[11px] text-gray-500">
										{{ ctrans("Average Rating") }}
									</div>
								</div>

								<Rating :modelValue="activeRatings.length
										? averageRating || 0
										: form.rating
									" :readonly="activeRatings.length > 0" :disabled="disabled" :cancel="false"
									@update:model-value="(e) => (form.rating = e)" />
							</div>
						</div>

						<div v-if="fieldError('rating')" class="text-xs text-red-500">
							{{ fieldError("rating") }}
						</div>

						<div v-if="activeRatings.length" class="space-y-1 rounded-2xl bg-white">
							<div v-for="item in activeRatings" :key="item.dimension"
								class="rating flex flex-col gap-3 rounded-xl border border-gray-100 bg-gray-50 px-4 py-3 ctransition-all duration-200 hover:border-gray-200 hover:bg-white sm:flex-row sm:items-center sm:justify-between">
								<div class="flex items-center gap-3">
									<div
										class="flex h-8 w-8 items-center justify-center rounded-full bg-gray-900 text-[11px] font-bold uppercase text-white">
										{{ item.dimension }}
									</div>

									<div>
										<div class="text-sm font-medium leading-none text-gray-800">
											{{ item.label }}
										</div>

										<div v-if="item.required" class="mt-1 text-[11px] text-red-500">
											{{ ctrans("Required") }}
										</div>

										<div v-if="fieldError(item.field)" class="mt-1 text-[11px] text-red-500">
											{{ fieldError(item.field) }}
										</div>
									</div>
								</div>

								<Rating v-model="form[item.field]" :disabled="disabled" :cancel="false" />
							</div>
						</div>
					</div>
				</template>

				<!-- Single Card Layout -->
				<template v-else>
					<div class="rounded-2xl border border-gray-200 bg-white p-4">
						<div class="border-b border-gray-100 pb-4">
							<h2 class="text-lg font-semibold text-gray-900">
								{{ ctrans("Write a Review") }}
							</h2>

							<p class="mt-0.5 text-sm text-gray-500">
								{{ shareExperienceLabel }}
							</p>
						</div>

						<div v-if="fieldError('rating')" class="mt-4 text-xs text-red-500">
							{{ fieldError("rating") }}
						</div>

						<div v-if="activeRatings.length" class="mt-4 space-y-2">
							<div v-for="item in activeRatings" :key="item.dimension"
								class="rating flex flex-col gap-3 rounded-xl border border-gray-100 bg-gray-50 px-4 py-3 ctransition-all duration-200 hover:border-gray-200 hover:bg-white sm:flex-row sm:items-center sm:justify-between">
								<div class="flex items-center gap-3">
									<div
										class="flex h-8 w-8 items-center justify-center rounded-full bg-gray-900 text-[11px] font-bold uppercase text-white">
										{{ item.dimension }}
									</div>

									<div>
										<div class="text-sm font-medium leading-none text-gray-800">
											{{ item.label }}
										</div>

										<div v-if="item.required" class="mt-1 text-[11px] text-red-500">
											{{ ctrans("Required") }}
										</div>

										<div v-if="fieldError(item.field)" class="mt-1 text-[11px] text-red-500">
											{{ fieldError(item.field) }}
										</div>
									</div>
								</div>

								<Rating v-model="form[item.field]" :disabled="disabled" :cancel="false" />
							</div>
						</div>
					</div>
				</template>
			</div>
		</div>

		<div v-if="fieldError('order') || fieldError('reviewable_id')" class="mt-3 text-sm text-red-500">
			{{ fieldError("order") || fieldError("reviewable_id") }}
		</div>
	</div>
</template>

<style scoped>
:deep(.rating .p-rating-option-active .p-rating-icon) {
	color: #f59e0b !important;
}
</style>