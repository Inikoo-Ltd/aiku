export type MobileLayoutIssueKind = "too_wide" | "text_outside_box" | "overlaps_next"

export interface MobileLayoutIssue {
	block: string | null
	kind: MobileLayoutIssueKind
}

export interface Box {
	left: number
	top: number
	right: number
	bottom: number
}

const TOLERANCE = 4

const isEmpty = (box: Box) => box.right <= box.left || box.bottom <= box.top

export const intersect = (box: Box, clip: Box | null): Box =>
	clip
		? {
			left: Math.max(box.left, clip.left),
			top: Math.max(box.top, clip.top),
			right: Math.min(box.right, clip.right),
			bottom: Math.min(box.bottom, clip.bottom),
		}
		: box

export const isOutside = (inner: Box, outer: Box): boolean =>
	inner.left < outer.left - TOLERANCE
	|| inner.right > outer.right + TOLERANCE
	|| inner.top < outer.top - TOLERANCE
	|| inner.bottom > outer.bottom + TOLERANCE

const isTransparent = (color: string) => color === "transparent" || /[,/]\s*0(\.0+)?%?\s*\)$/.test(color) && /^rgba|\//.test(color)

const looksLikeBox = (style: CSSStyleDeclaration) =>
	style.display !== "inline"
	&& (
		!isTransparent(style.backgroundColor)
		|| style.backgroundImage !== "none"
		|| (parseFloat(style.borderTopWidth) > 0 && parseFloat(style.borderBottomWidth) > 0)
	)

const MEDIA_TAGS = ["IMG", "VIDEO", "IFRAME", "CANVAS", "PICTURE"]

/* A closed <details> still gives its content a size, so display alone does not tell that it is hidden. */
const isRendered = (element: Element) => element.checkVisibility?.() ?? element.getClientRects().length > 0

const textBox = (element: Element): Box | null => {
	const textNodes = [...element.childNodes].filter((node) => node.nodeType === 3 && node.textContent?.trim())
	if (!textNodes.length) {
		return null
	}

	const boxes = textNodes.flatMap((node) => {
		const range = element.ownerDocument.createRange()
		range.selectNodeContents(node)
		return [...range.getClientRects()]
	})
	if (!boxes.length) {
		return null
	}

	return {
		left: Math.min(...boxes.map((box) => box.left)),
		top: Math.min(...boxes.map((box) => box.top)),
		right: Math.max(...boxes.map((box) => box.right)),
		bottom: Math.max(...boxes.map((box) => box.bottom)),
	}
}

const issuesOfBlock = (block: HTMLElement, pageWidth: number, isPageTooWide: boolean, hasNextBlock: boolean): Set<MobileLayoutIssueKind> => {
	const kinds = new Set<MobileLayoutIssueKind>()
	const blockBox = block.getBoundingClientRect()
	const view = block.ownerDocument.defaultView!

	const inspect = (element: Element, clip: Box | null, surroundingBox: Box | null) => {
		const style = view.getComputedStyle(element)
		if ((style.display !== "contents" && !isRendered(element)) || style.visibility === "hidden" || style.opacity === "0" || style.position === "fixed") {
			return
		}

		const elementBox = element.getBoundingClientRect()
		const isBox = looksLikeBox(style)
		const text = textBox(element)
		const nearestBox = isBox ? elementBox : surroundingBox
		const innerClip = style.overflowX !== "visible" || style.overflowY !== "visible" ? intersect(elementBox, clip) : clip

		const painted = [
			isBox || MEDIA_TAGS.includes(element.tagName) ? intersect(elementBox, clip) : null,
			text ? intersect(text, innerClip) : null,
		].filter((box): box is Box => box !== null && !isEmpty(box))

		for (const box of painted) {
			if (isPageTooWide && box.right > pageWidth + 1) {
				kinds.add("too_wide")
			}
			if (hasNextBlock && box.bottom > blockBox.bottom + TOLERANCE) {
				kinds.add("overlaps_next")
			}
		}

		if (text && nearestBox) {
			const visibleText = intersect(text, innerClip)
			if (!isEmpty(visibleText) && isOutside(visibleText, nearestBox)) {
				kinds.add("text_outside_box")
			}
		}

		for (const child of element.children) {
			inspect(child, innerClip, nearestBox)
		}
	}

	inspect(block, null, null)

	return kinds
}

/**
 * Heuristic layout check of a page shown at phone width. Blocks carry their name in
 * data-mobile-check-block. It warns, it never blocks publishing: a design can overlap on purpose.
 */
export const findMobileLayoutIssues = (page: Document): MobileLayoutIssue[] => {
	const pageWidth = page.documentElement.clientWidth
	const isPageTooWide = page.documentElement.scrollWidth > pageWidth + 1
	const blocks = [...page.querySelectorAll<HTMLElement>("[data-mobile-check-block]")].filter((block) => block.getBoundingClientRect().height > 0)

	const issues = blocks.flatMap((block, index) =>
		[...issuesOfBlock(block, pageWidth, isPageTooWide, index < blocks.length - 1)].map((kind) => ({
			block: block.dataset.mobileCheckBlock || null,
			kind,
		}))
	)

	if (isPageTooWide && !issues.some((issue) => issue.kind === "too_wide")) {
		issues.push({ block: null, kind: "too_wide" })
	}

	return issues
}
