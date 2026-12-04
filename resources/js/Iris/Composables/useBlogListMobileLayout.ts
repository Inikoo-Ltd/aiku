export type BlogListMobileLayout = "carousel" | "first_post" | "list"

const mobileLayouts: BlogListMobileLayout[] = ["carousel", "first_post", "list"]

export const blogListMobileLayoutOptions = [
	{ label: "Swipeable carousel", value: "carousel" },
	{ label: "First post and View more", value: "first_post" },
	{ label: "Full list", value: "list" },
]

export function blogListMobileLayout(value: unknown): BlogListMobileLayout {
	return mobileLayouts.includes(value as BlogListMobileLayout) ? (value as BlogListMobileLayout) : "carousel"
}

export function isHiddenOnMobile(layout: BlogListMobileLayout, index: number): boolean {
	return layout === "first_post" && index > 0
}

export function showsBlogListMobileViewMore(layout: BlogListMobileLayout, totalPosts: number): boolean {
	return layout === "first_post" && totalPosts > 1
}
