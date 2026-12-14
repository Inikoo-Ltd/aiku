import assert from "node:assert/strict"
import test from "node:test"
import { readFileSync } from "node:fs"
import { embeddableVideoUrl, mentionsVimeo, videoFromPaste } from "../../resources/js/Composables/hostedVideo.ts"

test("YouTube links staff copy become the player link, keeping where the video starts", () => {
	assert.equal(embeddableVideoUrl("https://www.youtube.com/watch?v=abc123"), "https://www.youtube.com/embed/abc123")
	assert.equal(embeddableVideoUrl("https://youtu.be/abc123?si=xyz"), "https://www.youtube.com/embed/abc123")
	assert.equal(embeddableVideoUrl("https://youtube.com/shorts/abc123"), "https://www.youtube.com/embed/abc123")
	assert.equal(embeddableVideoUrl("https://www.youtube.com/watch?v=abc123&t=90s"), "https://www.youtube.com/embed/abc123?start=90")
	assert.equal(embeddableVideoUrl("https://youtu.be/abc123?t=1m5s"), "https://www.youtube.com/embed/abc123?start=65")
})

test("Vimeo page links become the player link, unlisted ones with their hash", () => {
	assert.equal(embeddableVideoUrl("https://vimeo.com/1245756584"), "https://player.vimeo.com/video/1245756584")
	assert.equal(embeddableVideoUrl("https://vimeo.com/1245756584/a1b2c3d4e5"), "https://player.vimeo.com/video/1245756584?h=a1b2c3d4e5")
})

test("player links, our own videos and other links are left as they are", () => {
	for (const url of [
		"https://www.youtube.com/embed/abc123?autoplay=1",
		"https://www.youtube-nocookie.com/embed/abc123",
		"https://player.vimeo.com/video/1245756584?h=a1b2&autoplay=1",
		"https://v.awreels.com/v/0123456789abcdef0123456789abcdef.mp4",
		"not a link",
		"",
	]) {
		assert.equal(embeddableVideoUrl(url), url)
	}
})

test("a pasted link is taken as the video's player link", () => {
	assert.deepEqual(videoFromPaste("  https://www.youtube.com/watch?v=abc123  "), { url: "https://www.youtube.com/embed/abc123" })
	assert.deepEqual(videoFromPaste("https://cdn.example.com/clip.mp4"), { url: "https://cdn.example.com/clip.mp4" })
})

test("a pasted embed code is taken as the link of its iframe", () => {
	const youtube = '<iframe width="560" height="315" src="https://www.youtube.com/embed/abc123?si=x&amp;start=4" title="YouTube video player" frameborder="0" allowfullscreen></iframe>'
	assert.deepEqual(videoFromPaste(youtube), { url: "https://www.youtube.com/embed/abc123?si=x&start=4" })

	const vimeo = '<div style="padding:56.25% 0 0 0;position:relative;"><iframe src="https://player.vimeo.com/video/1245756584?h=a1b2&amp;badge=0" frameborder="0"></iframe></div><script src="https://player.vimeo.com/api/player.js"></script>'
	assert.deepEqual(videoFromPaste(vimeo), { url: "https://player.vimeo.com/video/1245756584?h=a1b2&badge=0" })
})

test("text that is not a link gives nothing, and HTML without an iframe stays embed code", () => {
	assert.equal(videoFromPaste(""), null)
	assert.equal(videoFromPaste("my video"), null)
	assert.equal(videoFromPaste("javascript:alert(1)"), null)
	assert.deepEqual(videoFromPaste("<blockquote>clip</blockquote>"), { embedCode: "<blockquote>clip</blockquote>" })
})

test("a Vimeo video is recognised in a link and in an embed code", () => {
	assert.equal(mentionsVimeo("https://player.vimeo.com/video/1"), true)
	assert.equal(mentionsVimeo('<iframe src="https://vimeo.com/1">'), true)
	assert.equal(mentionsVimeo("https://www.youtube.com/embed/abc"), false)
	assert.equal(mentionsVimeo(null), false)
})

test("the workshop Video and CTA video blocks and the catalogue Media tab set a video with the same picker", () => {
	const workshop = readFileSync("resources/js/Components/Workshop/Properties/VideoSettings.vue", "utf8")
	assert.match(workshop, /<VideoPicker\b/)
	assert.doesNotMatch(workshop, /Embed code|<Select\b|<Textarea\b/)

	const mediaTab = readFileSync("resources/js/Components/Goods/ImagesManagement.vue", "utf8")
	assert.match(mediaTab, /<VideoPicker v-if="!isVideoConverting" saves-upload-on-model/)
	assert.doesNotMatch(mediaTab, /putVideoFile|Save link|notify\(/)

	const ctaBlueprint = readFileSync("resources/js/Components/CMS/Webpage/CtaVideo1/Blueprint.ts", "utf8")
	assert.doesNotMatch(ctaBlueprint, /Please use embed url/)
})

test("the video player frames the player link, so YouTube and Vimeo page links already saved play", () => {
	const player = readFileSync("resources/js/Components/Video/HostedOrEmbedVideo.vue", "utf8")
	assert.match(player, /<iframe v-else :src="playerUrl"/)
	assert.match(player, /embeddableVideoUrl\(props\.src\)/)
})

test("the department description blocks say where their video is set", () => {
	for (const file of [
		"resources/js/Components/CMS/Webpage/DepartmentDescription2/DepartmentDescription2Workshop.vue",
		"resources/js/Components/CMS/Webpage/DepartmentDescription3/DepartmentDescription3Workshop.vue",
	]) {
		const source = readFileSync(file, "utf8")
		assert.match(source, /Add the video in the department's Media tab/, file)
		assert.doesNotMatch(source, /notify\(/, file)
	}
})
