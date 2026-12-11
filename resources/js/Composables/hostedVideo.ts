import { vimeoVideo, youtubeId } from "./bannerVideo.ts"

export function isVideoFile(url?: string | null): boolean {
	if (!url) {
		return false
	}

	try {
		return /\.(mp4|webm|ogg|mov)$/i.test(new URL(url).pathname)
	} catch {
		return false
	}
}

export function videoPosterUrl(url?: string | null): string | null {
	if (!url) {
		return null
	}

	try {
		const parsed = new URL(url)

		if (!/^\/v\/[0-9a-f]{32}\.mp4$/.test(parsed.pathname)) {
			return null
		}

		parsed.pathname = parsed.pathname.replace(/\.mp4$/, ".jpg")

		return parsed.href
	} catch {
		return null
	}
}

function startSeconds(value: string | null): number {
	const match = value?.match(/^(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s?)?$/)
	if (!value || !match) {
		return 0
	}

	return Number(match[1] ?? 0) * 3600 + Number(match[2] ?? 0) * 60 + Number(match[3] ?? 0)
}

/**
 * The link a page can put in an iframe: YouTube and Vimeo refuse to be framed from their watch pages, so the links
 * staff copy from the address bar or the Share button become the player link. Any other link is left as it is.
 */
export function embeddableVideoUrl(rawUrl: string): string {
	let url: URL
	try {
		url = new URL(rawUrl.trim())
	} catch {
		return rawUrl
	}

	const isPlayerAlready = url.pathname.startsWith("/embed/") || url.hostname === "player.vimeo.com"
	if (isPlayerAlready) {
		return rawUrl
	}

	const youtube = youtubeId(url)
	if (youtube) {
		const start = startSeconds(url.searchParams.get("t") ?? url.searchParams.get("start"))

		return `https://www.youtube.com/embed/${youtube}${start ? `?start=${start}` : ""}`
	}

	const vimeo = vimeoVideo(url)
	if (vimeo) {
		return `https://player.vimeo.com/video/${vimeo.id}${vimeo.hash ? `?h=${vimeo.hash}` : ""}`
	}

	return rawUrl
}

export type PastedVideo = { url: string } | { embedCode: string }

/**
 * What staff paste in a video's link field: a link, or the embed code YouTube's Share > Embed gives, which is taken as
 * its player link. Other HTML is kept as embed code. Text that is neither is null.
 */
export function videoFromPaste(text: string): PastedVideo | null {
	const pasted = text.trim()
	if (!pasted) {
		return null
	}

	if (pasted.startsWith("<")) {
		const iframeSource = pasted.match(/<iframe\b[^>]*?\ssrc\s*=\s*["']([^"']+)["']/i)?.[1]

		return iframeSource ? videoFromPaste(iframeSource.replace(/&amp;/g, "&")) ?? { embedCode: pasted } : { embedCode: pasted }
	}

	try {
		const url = new URL(pasted)
		if (url.protocol !== "https:" && url.protocol !== "http:") {
			return null
		}
	} catch {
		return null
	}

	return { url: embeddableVideoUrl(pasted) }
}

export function mentionsVimeo(value?: string | null): boolean {
	return /vimeo\.com/i.test(value ?? "")
}
