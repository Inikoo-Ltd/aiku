import { computed, ref } from "vue"

/**
 * The "Show N more" list on phones: the first items show, the rest wait behind the button.
 * A press shows the next batch at once and the others a batch per frame, so the press is
 * answered after laying out one batch instead of the whole list.
 */
export const useMobileShowMore = (total: () => number, initial: number, batch = 24) => {
	const revealed = ref(0)
	const hiddenCount = computed(() => total() - initial)
	const hasShowMore = computed(() => hiddenCount.value > 4)
	const isCollapsed = computed(() => !revealed.value && hasShowMore.value)
	const isHiddenOnMobile = (index: number) => hasShowMore.value && index >= initial + revealed.value

	const showMore = () => {
		if (initial + revealed.value + batch >= total()) {
			revealed.value = Infinity
			return
		}

		revealed.value += batch
		requestAnimationFrame(() => setTimeout(showMore))
	}

	return { hiddenCount, isCollapsed, isHiddenOnMobile, showMore }
}
