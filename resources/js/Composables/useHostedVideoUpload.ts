import { onBeforeUnmount, ref } from "vue"
import axios from "axios"
import { ctrans } from "@/Composables/useTrans"

const CHECK_EVERY_MS = 5000
const GIVE_UP_AFTER_MS = 35 * 60 * 1000

/**
 * A plain XMLHttpRequest, not axios: the video storage only accepts the Content-Type header, and axios adds others.
 */
function putVideoFile(url: string, file: File, contentType: string, onProgress: (percent: number) => void): Promise<void> {
	return new Promise((resolve, reject) => {
		const request = new XMLHttpRequest()
		request.open("PUT", url)
		request.setRequestHeader("Content-Type", contentType)
		request.upload.onprogress = (event) => {
			if (event.lengthComputable) {
				onProgress(Math.round((event.loaded / event.total) * 100))
			}
		}
		request.onload = () => (request.status >= 200 && request.status < 300 ? resolve() : reject(new Error(String(request.status))))
		request.onerror = () => reject(new Error("network"))
		request.send(file)
	})
}

/**
 * Uploads a video file from the browser straight to our video storage (up to 2 GB), has it converted on the queue and
 * resolves with the converted video's URL, for places that have no model column to save it in (the website workshop).
 */
export function useHostedVideoUpload() {
	const progress = ref<number | null>(null)
	const isConverting = ref(false)
	const error = ref<string | null>(null)
	let timer: ReturnType<typeof setTimeout> | null = null
	let isUnmounted = false

	onBeforeUnmount(() => {
		isUnmounted = true
		if (timer) {
			clearTimeout(timer)
			timer = null
		}
	})

	const waitForConvertedVideo = (key: string): Promise<string> =>
		new Promise((resolve, reject) => {
			const startedAt = Date.now()
			const check = async () => {
				try {
					const { data } = await axios.get(route("grp.json.video_upload_status"), { params: { key } })
					if (data.status === "ready") {
						return resolve(data.url)
					}
					if (data.status === "failed") {
						return reject(new Error("failed"))
					}
				} catch {
					// a failed check is tried again
				}
				if (isUnmounted || Date.now() - startedAt > GIVE_UP_AFTER_MS) {
					return reject(new Error("timeout"))
				}
				timer = setTimeout(check, CHECK_EVERY_MS)
			}
			timer = setTimeout(check, CHECK_EVERY_MS)
		})

	const upload = async (file: File): Promise<string | null> => {
		error.value = null
		progress.value = 0
		try {
			const { data } = await axios.post(route("grp.models.video_upload_url"), {
				extension: file.name.split(".").pop()?.toLowerCase() || "",
				size: file.size,
			})
			await putVideoFile(data.url, file, data.content_type, (percent) => (progress.value = percent))
			progress.value = null
			isConverting.value = true
			await axios.post(route("grp.models.video_uploads.store"), { video_upload: data.key })

			return await waitForConvertedVideo(data.key)
		} catch (exception: any) {
			const errors = exception?.response?.data?.errors
			error.value = errors?.extension?.[0] || errors?.size?.[0] || errors?.video_upload?.[0]
				|| ctrans("The video could not be uploaded. Please try again.")

			return null
		} finally {
			progress.value = null
			isConverting.value = false
		}
	}

	return { upload, progress, isConverting, error }
}
