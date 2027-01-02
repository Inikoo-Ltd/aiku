import { onBeforeUnmount, onMounted, onUpdated, ref } from "vue"
import { router } from "@inertiajs/vue3"
import { expandGallery } from "@/Common/Composables/useCompactImage"

type LightCard = { href: string | null, name: string, src: string, srcset?: string, avif?: string }

const fallbackImage = "/fallback/fallback.svg"
const lightCards = new WeakMap<object, LightCard>()

const densitySrcset = (url?: string, url2x?: string) => (url && url2x ? `${url} 1x, ${url2x} 2x` : url)

const pathOf = (url: unknown) => {
	if (typeof url !== "string" || !url) {
		return null
	}

	if (!/^https?:\/\//i.test(url)) {
		return url.startsWith("/") ? url : `/${url}`
	}

	try {
		const { pathname, search, hash } = new URL(url)

		return pathname + search + hash
	} catch {
		return null
	}
}

/**
 * A press on a light row opens the product inside the app, as a press on a card does. A press
 * with a modifier key or another mouse button is left to the browser (new tab, new window).
 */
export const visitLightRow = (event: MouseEvent) => {
	const href = (event.target as Element | null)?.closest?.("a[data-light-card]")?.getAttribute("href")
	if (!href || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
		return
	}

	event.preventDefault()
	router.visit(href)
}

/**
 * What a light row shows: the product's own address, its name as the card writes it and the same
 * picture addresses the card asks for, so the browser has them already when the row becomes a card.
 */
export const lightCard = (product: any): LightCard => {
	const known = lightCards.get(product)
	if (known) {
		return known
	}

	const image = expandGallery(product.web_images?.main?.gallery) ?? {}
	const hasUnits = product.units != 1 && !product.variant_sizes?.length
	const card = {
		href: pathOf(product.url),
		name: `${hasUnits ? `${product.units}x ` : ""}${product.variant_title || product.name}`,
		src: image.original || fallbackImage,
		srcset: densitySrcset(image.original, image.original_2x),
		avif: densitySrcset(image.avif, image.avif_2x),
	}

	lightCards.set(product, card)

	return card
}

export const nextCardCount = (cards: number, total: number, batch: number) => (cards + batch >= total ? Infinity : cards + batch)

const BATCH_MILLISECONDS = 20

/**
 * How many rows the next batch turns into cards, from how long the last batch took to draw: a
 * slow phone gets one or two a frame and stays free to answer a tap, a fast computer gets many.
 */
export const nextBatchSize = (batch: number, milliseconds: number, largest: number) =>
	Math.max(1, Math.min(largest, Math.round((batch * BATCH_MILLISECONDS) / Math.max(milliseconds, 1))))

/**
 * A long product list draws its first products as full cards and the others as a light row: a
 * link with the picture and the name, which is all a crawler needs and costs a fraction of a card
 * to start up. The light rows become cards a batch per frame, from the top, before the visitor
 * scrolls to them; rows still hidden on a phone wait until they are shown. A list loaded again
 * (sort, filter, the logged-in prices) keeps the cards it had and draws the others light too.
 */
export const useCardsOnDemand = (total: () => number, initial = 48, largestBatch = 24) => {
	const cards = ref(initial)
	const list = ref<HTMLElement | null>(null)
	let observer: IntersectionObserver | null = null
	let watchedRow: Element | null = null
	let batch = 4
	let batchStartedAt = 0

	const isCard = (index: number) => index < cards.value

	const watchFirstLightRow = () => {
		const row = list.value?.querySelector("[data-light-card]") ?? null
		if (!observer || row === watchedRow) {
			return
		}

		observer.disconnect()
		watchedRow = row
		if (row) {
			observer.observe(row)
		}
	}

	onMounted(() => {
		list.value?.addEventListener("click", visitLightRow)

		if (!window.IntersectionObserver) {
			cards.value = Infinity
			return
		}

		observer = new IntersectionObserver(
			(entries) => {
				if (entries.some((entry) => entry.isIntersecting)) {
					batchStartedAt = performance.now()
					cards.value = nextCardCount(cards.value, total(), batch)
				}
			},
			{ rootMargin: "100000px 0px 150% 0px" }
		)
		watchFirstLightRow()
	})

	onUpdated(() => {
		if (batchStartedAt) {
			batch = nextBatchSize(batch, performance.now() - batchStartedAt, largestBatch)
			batchStartedAt = 0
		}

		watchFirstLightRow()
	})

	onBeforeUnmount(() => {
		observer?.disconnect()
		list.value?.removeEventListener("click", visitLightRow)
	})

	return { list, isCard }
}
