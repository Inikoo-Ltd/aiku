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

export const isTransparent = (color: string): boolean => {
	const alphaSign = color.startsWith("rgba(") ? "," : "/"
	return color === "transparent" || (color.includes(alphaSign) && Number.parseFloat(color.slice(color.lastIndexOf(alphaSign) + 1)) === 0)
}

const looksLikeBox = (style: CSSStyleDeclaration) =>
	style.display !== "inline"
	&& (
		!isTransparent(style.backgroundColor)
		|| style.backgroundImage !== "none"
		|| (Number.parseFloat(style.borderTopWidth) > 0 && Number.parseFloat(style.borderBottomWidth) > 0)
	)

const MEDIA_TAGS = new Set(["IMG", "VIDEO", "IFRAME", "CANVAS", "PICTURE"])

const isMedia = (element: Element) => MEDIA_TAGS.has(element.tagName)

/* A closed <details> still gives its content a size, so display alone does not tell that it is hidden. */
const isRendered = (element: Element) => element.checkVisibility()

const isHidden = (element: Element, style: CSSStyleDeclaration) =>
	(style.display !== "contents" && !isRendered(element))
	|| style.visibility === "hidden"
	|| style.opacity === "0"
	|| style.position === "fixed"

const clipsContent = (style: CSSStyleDeclaration) => style.overflowX !== "visible" || style.overflowY !== "visible"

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

const visibleTextBox = (element: Element, clip: Box | null): Box | null => {
	const text = textBox(element)
	return text && intersect(text, clip)
}

const isTextOutsideBox = (text: Box | null, surroundingBox: Box | null): boolean =>
	text !== null && surroundingBox !== null && !isEmpty(text) && isOutside(text, surroundingBox)

const issuesOfBlock = (block: HTMLElement, pageWidth: number, isPageTooWide: boolean, hasNextBlock: boolean): Set<MobileLayoutIssueKind> => {
	const kinds = new Set<MobileLayoutIssueKind>()
	const lowestBottom = block.getBoundingClientRect().bottom + TOLERANCE

	const inspectPainted = (box: Box | null) => {
		if (!box || isEmpty(box)) {
			return
		}
		if (isPageTooWide && box.right > pageWidth + 1) {
			kinds.add("too_wide")
		}
		if (hasNextBlock && box.bottom > lowestBottom) {
			kinds.add("overlaps_next")
		}
	}

	const inspect = (element: Element, clip: Box | null, surroundingBox: Box | null) => {
		const style = getComputedStyle(element)
		if (isHidden(element, style)) {
			return
		}

		const elementBox = element.getBoundingClientRect()
		const isBox = looksLikeBox(style)
		const nearestBox = isBox ? elementBox : surroundingBox
		const innerClip = clipsContent(style) ? intersect(elementBox, clip) : clip
		const visibleText = visibleTextBox(element, innerClip)

		if (isBox || isMedia(element)) {
			inspectPainted(intersect(elementBox, clip))
		}
		inspectPainted(visibleText)

		if (isTextOutsideBox(visibleText, nearestBox)) {
			kinds.add("text_outside_box")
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
			block: block.dataset.mobileCheckBlock ?? null,
			kind,
		}))
	)

	if (isPageTooWide && !issues.some((issue) => issue.kind === "too_wide")) {
		issues.push({ block: null, kind: "too_wide" })
	}

	return issues
}
