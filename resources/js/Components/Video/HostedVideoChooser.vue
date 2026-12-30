<script setup lang="ts">
import { computed, ref, watch } from "vue"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faFilm, faTimes, faUpload } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { ctrans } from "@/Composables/useTrans"
import { useHostedVideoUpload } from "@/Composables/useHostedVideoUpload"

type HostedVideo = { url: string; poster: string | null; title: string | null }

const props = defineProps<{
	savesUploadOnModel?: boolean
	disabled?: boolean
}>()

const emits = defineEmits<{
	(e: "chosen", url: string): void
	(e: "uploaded", key: string): void
}>()

const { upload, sendToStorage, progress, isConverting, error } = useHostedVideoUpload()
const isBusy = computed(() => props.disabled || progress.value !== null || isConverting.value)
const fileInput = ref<HTMLInputElement | null>(null)

const isGalleryOpen = ref(false)
const search = ref("")
const videos = ref<HostedVideo[]>([])
const isLoadingVideos = ref(false)
let searchTimer: ReturnType<typeof setTimeout> | null = null

const loadVideos = async () => {
	isLoadingVideos.value = true
	try {
		const { data } = await axios.get(route("grp.json.hosted_videos.index"), { params: { search: search.value || undefined } })
		videos.value = data
	} finally {
		isLoadingVideos.value = false
	}
}

const openGallery = () => {
	isGalleryOpen.value = true
	loadVideos()
}

watch(search, () => {
	if (searchTimer) {
		clearTimeout(searchTimer)
	}
	searchTimer = setTimeout(loadVideos, 300)
})

const choose = (url: string) => {
	isGalleryOpen.value = false
	emits("chosen", url)
}

const onFileChosen = async (event: Event) => {
	const input = event.target as HTMLInputElement
	const file = input.files?.[0]
	input.value = ""
	if (!file) {
		return
	}
	if (props.savesUploadOnModel) {
		const key = await sendToStorage(file)
		if (key) {
			emits("uploaded", key)
		}
		return
	}
	const url = await upload(file)
	if (url) {
		emits("chosen", url)
	}
}
</script>

<template>
	<div class="space-y-2">
		<div class="flex flex-wrap items-center gap-2">
			<Button type="tertiary" :label="ctrans('Upload video')" :disabled="isBusy" @click="fileInput?.click()">
				<template #icon>
					<FontAwesomeIcon :icon="faUpload" fixed-width />
				</template>
			</Button>
			<Button type="tertiary" :label="ctrans('Choose from our videos')" :disabled="isBusy" @click="openGallery">
				<template #icon>
					<FontAwesomeIcon :icon="faFilm" fixed-width />
				</template>
			</Button>
			<input ref="fileInput" type="file" accept="video/mp4,video/quicktime,video/x-m4v,video/webm,.mp4,.mov,.m4v,.webm" class="hidden" @change="onFileChosen" />
		</div>
		<p class="text-xs text-gray-400">{{ ctrans("MP4, MOV, M4V or WebM, up to 2 GB") }}</p>

		<div v-if="progress !== null" class="space-y-1">
			<div class="h-1.5 overflow-hidden rounded bg-gray-100">
				<div class="h-full bg-[var(--app-accent)] transition-all" :style="{ width: progress + '%' }" />
			</div>
			<p class="text-xs text-gray-500">{{ ctrans("Uploading :percent%", { percent: progress }) }}</p>
		</div>

		<div v-if="isConverting" class="flex items-center gap-2 text-xs text-gray-500">
			<LoadingIcon />
			{{ ctrans("Converting the video, this can take a few minutes. Keep this page open.") }}
		</div>

		<p v-if="error" class="flex items-start gap-1 text-xs text-red-600">
			<FontAwesomeIcon :icon="faTimes" class="mt-0.5" fixed-width />
			{{ error }}
		</p>

		<Dialog v-model:visible="isGalleryOpen" modal :header="ctrans('Our videos')" :style="{ width: '48rem' }" :breakpoints="{ '768px': '95vw' }">
			<InputText v-model="search" class="mb-3 w-full" size="small" :placeholder="ctrans('Search by title or Vimeo id')" />
			<div v-if="isLoadingVideos && !videos.length" class="grid grid-cols-3 gap-3 sm:grid-cols-4">
				<div v-for="n in 8" :key="n" class="skeleton aspect-video rounded" />
			</div>
			<p v-else-if="!videos.length" class="py-6 text-center text-sm text-gray-500">{{ ctrans("No videos found") }}</p>
			<div v-else class="grid max-h-[60vh] grid-cols-3 gap-3 overflow-y-auto sm:grid-cols-4">
				<button v-for="video in videos" :key="video.url" type="button"
					class="group text-left focus:outline-none" @click="choose(video.url)">
					<div class="aspect-video overflow-hidden rounded bg-black ring-[var(--app-accent)] group-hover:ring-2 group-focus-visible:ring-2">
						<img v-if="video.poster" :src="video.poster" alt="" loading="lazy" class="h-full w-full object-contain" />
					</div>
					<div class="mt-1 truncate text-xs text-gray-600">{{ video.title || ctrans("Untitled video") }}</div>
				</button>
			</div>
		</Dialog>
	</div>
</template>
