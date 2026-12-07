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
