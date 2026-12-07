<script setup lang="ts">
import { computed, inject } from "vue"
import { ctrans } from "@/Composables/useTrans"
import BlogCardIris from "@/Iris/Components/IrisBlocks/BlogCardIris.vue"
import type { BlogPost } from "@/types/Iris/Blog"
import { getStyles } from "@/Composables/styles"
import {
	blogListMobileLayout,
	isHiddenOnMobile,
	showsBlogListMobileViewMore,
} from "@/Iris/Composables/useBlogListMobileLayout"

const props = defineProps<{
	fieldValue: {
		id?: string
		title?: string
		blogs?: BlogPost[]
		blog_index_url?: string
		show_published_date?: boolean
		show_cta?: boolean
		cta_label?: string
		show_view_all?: boolean
		view_all_label?: string
		number_of_posts?: number
		mobile_layout?: string
		card?: { container?: { properties?: any } }
		container?: { properties?: any }
	}
	screenType?: "mobile" | "tablet" | "desktop"
	indexBlock?: number | string
}>()

const layout: any = inject("layout", {})

const blogs = computed(() => {
	const all = props.fieldValue?.blogs ?? []
	const limit = Number(props.fieldValue?.number_of_posts)

	return limit > 0 ? all.slice(0, limit) : all
})

const mobileLayout = computed(() => blogListMobileLayout(props.fieldValue?.mobile_layout))

const isCarousel = computed(() => mobileLayout.value === "carousel" && blogs.value.length > 1)

const showsMobileViewMore = computed(() => showsBlogListMobileViewMore(mobileLayout.value, blogs.value.length))

const blogIndexUrl = computed(() => props.fieldValue?.blog_index_url || "/blog")

const columnClass = computed(() => {
	const total = Math.min(blogs.value.length, 5)

	return {
		1: "sm:grid-cols-1",
		2: "sm:grid-cols-2",
		3: "sm:grid-cols-2 lg:grid-cols-3",
		4: "sm:grid-cols-2 lg:grid-cols-4",
		5: "sm:grid-cols-3 lg:grid-cols-5",
	}[total] ?? "sm:grid-cols-3 lg:grid-cols-5"
})
</script>

<template>
	<div
		v-if="blogs.length"
		:id="fieldValue?.id ? fieldValue.id : 'blog-list' + indexBlock"
		component="blog-list"
		:style="{
			...getStyles(layout?.app?.webpage_layout?.container?.properties, screenType),
			...getStyles(fieldValue?.container?.properties, screenType),
		}">
		<div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
			<div v-if="fieldValue?.title" class="mb-8 text-center">
				<span class="text-2xl font-bold tracking-tight sm:text-3xl">
					{{ fieldValue.title }}
				</span>
			</div>

			<div
				:class="[
					isCarousel
						? '-mx-4 flex snap-x snap-mandatory gap-4 overflow-x-auto scroll-px-4 px-4 pb-2 pt-1 [scrollbar-width:none] sm:mx-0 sm:grid sm:gap-6 sm:overflow-visible sm:px-0 sm:pb-0 sm:pt-0 [&::-webkit-scrollbar]:hidden'
						: 'grid grid-cols-1 gap-6',
					columnClass,
				]">
				<div
					v-for="(post, index) in blogs"
					:key="post.id"
					:class="{
						'w-[82%] shrink-0 snap-start sm:w-auto': isCarousel,
						'hidden sm:block': isHiddenOnMobile(mobileLayout, index),
					}">
					<BlogCardIris
						:post="post"
						:cardProperties="fieldValue?.card?.container?.properties"
						:showPublishedDate="fieldValue?.show_published_date !== false"
						:showCta="fieldValue?.show_cta !== false"
						:ctaLabel="fieldValue?.cta_label"
						:screenType="screenType" />
				</div>
			</div>

			<div v-if="showsMobileViewMore" class="mt-6 text-center sm:hidden">
				<a
					:href="blogIndexUrl"
					class="inline-flex items-center rounded-full border border-gray-300 px-5 py-2 text-sm font-medium text-gray-800 hover:bg-gray-50">
					{{ ctrans("View more") }}
				</a>
			</div>

			<div
				v-if="fieldValue?.show_view_all"
				class="mt-8 text-center"
				:class="{ 'hidden sm:block': showsMobileViewMore }">
				<a
					:href="blogIndexUrl"
					class="inline-flex items-center rounded-full border border-gray-300 px-5 py-2 text-sm font-medium text-gray-800 hover:bg-gray-50">
					{{ ctrans(fieldValue?.view_all_label || "View all posts") }}
				</a>
			</div>
		</div>
	</div>
</template>
