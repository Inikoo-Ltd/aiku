<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { usePage } from "@inertiajs/vue3"
import InputText from "@/Components/Pure/InputText.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import HostedOrEmbedVideo from "@/Components/Video/HostedOrEmbedVideo.vue"
import HostedVideoChooser from "@/Components/Video/HostedVideoChooser.vue"
import { mentionsVimeo, videoFromPaste } from "@/Composables/hostedVideo"
import { ctrans } from "@/Composables/useTrans"

/**
 * The one way staff set a video, in the website workshop and in the catalogue Media tab: upload it, choose one of our
 * videos, or paste a link (a pasted embed code is taken as its player link).
 */
const props = defineProps<{
	src?: string | null
	embedCode?: string | null
	savesUploadOnModel?: boolean
	disabled?: boolean
}>()

const emits = defineEmits<{
	(e: "chosen", url: string): void
	(e: "uploaded", key: string): void
	(e: "removed"): void
}>()

const page = usePage()
const isVimeoAllowed = computed(() => Boolean(page.props.allow_vimeo_videos))

const link = ref("")
const linkError = ref<string | null>(null)

watch(link, () => (linkError.value = null))

const currentVideoUrl = computed(() => {
	if (props.src) {
		return props.src
	}
	const fromEmbedCode = props.embedCode ? videoFromPaste(props.embedCode) : null

	return fromEmbedCode && "url" in fromEmbedCode ? fromEmbedCode.url : null
})

const hasVideo = computed(() => Boolean(props.src || props.embedCode))

const useLink = () => {
	linkError.value = null
	const pasted = videoFromPaste(link.value)

	if (!pasted || !("url" in pasted)) {
		linkError.value = ctrans("Paste the video's link, for example https://www.youtube.com/watch?v=…")
		return
	}

	const isAlreadyThere = pasted.url === currentVideoUrl.value
	if (!isVimeoAllowed.value && mentionsVimeo(pasted.url) && !isAlreadyThere) {
		linkError.value = ctrans("Vimeo videos are no longer used. Upload the video instead.")
		return
	}

	emits("chosen", pasted.url)
	link.value = ""
}
</script>

<template>
	<div class="space-y-3">
		<div v-if="hasVideo" class="space-y-1">
			<div class="aspect-video w-full overflow-hidden rounded bg-black">
				<HostedOrEmbedVideo v-if="currentVideoUrl" class="h-full w-full" :src="currentVideoUrl" />
				<div v-else class="h-full w-full" v-html="embedCode" />
			</div>
			<button type="button" class="text-xs text-gray-500 hover:text-red-500 hover:underline disabled:opacity-40"
				:disabled="disabled" @click="emits('removed')">
				{{ ctrans("Remove video") }}
			</button>
		</div>

		<HostedVideoChooser :saves-upload-on-model="savesUploadOnModel" :disabled="disabled"
			@chosen="(url) => emits('chosen', url)" @uploaded="(key) => emits('uploaded', key)" />

		<div class="flex items-center gap-2 text-xs text-gray-400">
			<span class="h-px flex-1 bg-gray-200" />
			{{ ctrans("or paste a link") }}
			<span class="h-px flex-1 bg-gray-200" />
		</div>

		<div class="flex gap-2">
			<InputText v-model="link" class="min-w-0 flex-1" size="small" :disabled="disabled"
				:placeholder="isVimeoAllowed ? ctrans('YouTube or Vimeo link') : ctrans('YouTube link')"
				@keydown.enter.prevent="useLink" />
			<Button type="tertiary" :label="ctrans('Use link')" :disabled="disabled || !link.trim()" @click="useLink">
				<template #icon>
					<FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width />
				</template>
			</Button>
		</div>

		<p v-if="linkError" class="flex items-start gap-1 text-xs text-red-600">
			<FontAwesomeIcon :icon="faTimes" class="mt-0.5" fixed-width />
			{{ linkError }}
		</p>
	</div>
</template>
