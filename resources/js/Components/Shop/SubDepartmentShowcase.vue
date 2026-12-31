<script setup lang="ts">
import { faUnlink, faThLarge, faBars, faSeedling, faCheck, faInfoCircle } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { routeType } from '@/types/route'
import { ref, provide } from 'vue'
import { Image as ImageTS } from '@/types/Image'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { ctrans } from "@/Composables/useTrans"
import ProductCategoryCard from "../ProductCategoryCard.vue"
import Message from "@/Components/Pure/Message.vue"
import { Link, router } from "@inertiajs/vue3";
import ReviewContent from "../ReviewContent.vue"
import SalesAnalyticsCompact from '@/Components/Product/SalesAnalyticsCompact.vue'
import SalesAnalysisTeaser from '@/Components/SalesAnalysis/SalesAnalysisTeaser.vue'
import SalesAnalysisMovers from '@/Components/SalesAnalysis/SalesAnalysisMovers.vue'
import ProductCategoryStats from '@/Components/Product/ProductCategoryStats.vue';
import FamilyPageScore from '@/Components/Catalogue/FamilyPageScore.vue'
import { faExternalLink } from "@far"

library.add(faUnlink, faThLarge, faBars, faSeedling, faCheck)

const props = defineProps<{
    data: {
        translation_box: {
            title: string
            save_route: routeType
        }
        subDepartment: {
            slug: string
            image_id: ImageTS | string | null
            code: string
            name: string
            state: string
            created_at: string
            updated_at: string
            description: string
            description_title: string
            description_extra: string
            stats: any
        }

        routes: {
            detach_family: routeType,
            attach_collections_route: routeType,
            detach_collections_route: routeType
        }
        collections: {
            data: {
                id: number
                name: string
                description?: string
                image?: ImageTS[]
            }[]
        },
        routeList: {
            collectionRoute: string,
            collections_route: string
        },
        has_wepage?: boolean
        webpage_url?: string
        page_score?: any
    },
    salesData?: object
    salesAnalysisTeaser?: object
    breakdownRoute?: (row: { id: number; slug: string | null }) => string | null
}>()

const isModalOpen = ref(false)
provide('isModalOpen', isModalOpen)

const navigateTo = () => {
    const routeParams = route().params;

    switch (route().current()) {
        case "grp.org.shops.show.catalogue.sub_departments.show":
            router.visit(route("grp.org.shops.show.catalogue.sub_departments.edit", {
                ...routeParams,
                section: 1
            }));
            break;
        default:
            router.visit(route("grp.org.shops.show.catalogue.departments.show.sub_departments.edit", {
                ...routeParams,
                section: 1
            }));
            break;
    }
}
</script>

<template>
    <div v-if="data.webpage_url"
		class="w-full bg-[var(--app-accent-soft)] border border-[var(--app-accent-muted)] px-4 py-3 mb-3 shadow-sm">
		<div class="flex items-center gap-2 text-[var(--app-accent-strong)] text-sm">
			<FontAwesomeIcon :icon="faExternalLink" class="text-[var(--app-accent)]" fixed-width />
			<a :href="data.webpage_url" target="_blank" rel="noopener noreferrer"
				class="font-medium break-all hover:underline hover:text-[var(--app-accent-deep)] transition-colors duration-200">
				{{ data.webpage_url }}
			</a>
		</div>
	</div>
    <div class="px-4 pb-8 m-5 [container-type:inline-size]">
        <div class="space-y-4">

            <Message
                v-if="!data.subDepartment.description || !data.subDepartment.description_title || !data.subDepartment.description_extra"
                severity="error" closable>
                <template #icon>
                    <FontAwesomeIcon :icon="faInfoCircle" fixed-width />
                </template>
                <div class="ml-2">
                    <div class="flex gap-2 flex-wrap box-border">
                        <span v-if="!data.subDepartment.description_title">{{ ctrans("Description Title is missing")
                            }}.</span>
                        <span v-if="!data.subDepartment.description">{{ ctrans("Description is missing") }}.</span>
                        <span v-if="!data.subDepartment.description_extra">{{ ctrans("Extra description is missing")
                            }}.</span>
                    </div>
                    {{ ctrans("Please") }}
                    <Link @click="navigateTo()" class="underline font-bold">
                    {{ ctrans("add missing description fields") }}
                    </Link>.
                </div>
            </Message>
        </div>

        <FamilyPageScore v-if="data.page_score" :data="data.page_score" class="mt-4" />

         <div class="grid grid-cols-1 gap-4 [@container(min-width:44rem)]:grid-cols-[minmax(16rem,1fr)_minmax(0,2fr)] [@container(min-width:76rem)]:grid-cols-[minmax(17rem,5fr)_minmax(0,11fr)_minmax(18rem,4fr)] mt-4">
            <div class="min-w-0">
                  <ProductCategoryCard subtle :data="data.subDepartment" />
            </div>
            <div class="min-w-0">
                <SalesAnalysisTeaser :teaser="salesAnalysisTeaser" class="mb-4" />

                <div class="flex flex-wrap gap-4">
                    <SalesAnalyticsCompact v-if="salesData" :salesData="salesData" class="min-w-0 grow basis-[23rem]" />
                    <SalesAnalysisMovers :teaser="salesAnalysisTeaser" :breakdownRoute="breakdownRoute" class="min-w-0 grow-[2] basis-[22rem]" />
                </div>
            </div>
            <div class="min-w-0 [@container(min-width:44rem)]:col-span-2 [@container(min-width:76rem)]:col-span-1 space-y-4">
                <!-- Product State Stats -->
                <ProductCategoryStats v-if="data.subDepartment.stats" :stats="data.subDepartment.stats" />

                <!-- Review Content -->
                <ReviewContent :data="data.subDepartment" />
            </div>
        </div>

    </div>
</template>
