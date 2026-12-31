<script setup lang="ts">
import { routeType } from '@/types/route';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { faInfoCircle } from "@fas";
import Message from "@/Components/Pure/Message.vue";
import { Link, router } from "@inertiajs/vue3";
import { library } from "@fortawesome/fontawesome-svg-core";
import { faAlbumCollection, faStarfighter } from "@fal";
import ReviewContent from '@/Components/ReviewContent.vue';
import ProductCategoryCard from '@/Components/ProductCategoryCard.vue';
import SalesAnalyticsCompact from '@/Components/Product/SalesAnalyticsCompact.vue';
import SalesAnalysisTeaser from '@/Components/SalesAnalysis/SalesAnalysisTeaser.vue';
import SalesAnalysisMovers from '@/Components/SalesAnalysis/SalesAnalysisMovers.vue';
import ProductCategoryStats from '@/Components/Product/ProductCategoryStats.vue';
import { ctrans } from '@/Composables/useTrans';
import { faExternalLink } from '@far';
import FamilyOfferLabelDiscount from '@/Components/Utils/Label/DiscountTemplate/CategoryQuantityOrderedOrderInterval/FamilyOfferLabelDiscount.vue'
import FamilyBestSellers from '@/Components/Catalogue/FamilyBestSellers.vue'
import FamilyPageScore from '@/Components/Catalogue/FamilyPageScore.vue'

library.add(faAlbumCollection, faStarfighter);

const props = defineProps<{
    data: {
        translation_box: {
            title: string
            save_route: routeType
        }
        family: {
            data: any,
        },
        routeList: {
            collectionRoute: routeType
        },
        routes: {
            detach_family: routeType
        }
        bestSellers?: {
            products: any[]
            currency: string
            route: routeType
        }
        is_shop_gr_active?: boolean
        gr_offer_data?: any
        follow_master_gr?: boolean
        tags: Array<any>
        show_gr_vol?: boolean
        webpage_url?: string
        page_score?: any
    },
    salesData?: object
    salesAnalysisTeaser?: object
    breakdownRoute?: (row: { id: number; slug: string | null }) => string | null
    actions?: any
}>();

const navigateTo = () => {
    const routeParams = route().params;

    switch (route().current()) {
        case "grp.org.shops.show.catalogue.families.show":
            router.visit(route("grp.org.shops.show.catalogue.families.edit", { ...routeParams, section: 1 }));
            break;

        case "grp.org.shops.show.catalogue.departments.show.sub_departments.show.family.show":
            router.visit(route("grp.org.shops.show.catalogue.departments.show.sub_departments.show.family.edit", { ...routeParams, section: 1 }));
            break;

        default:
            router.visit(route("grp.org.shops.show.catalogue.departments.show.families.edit", {
                ...routeParams,
                section: 1
            }));
            break;
    }
}

function offerRoute(offer: {}) {
    switch (route().current()) {
        case "grp.org.shops.show.catalogue.families.show":
            return route(
                "grp.org.shops.show.discounts.offers.show",
                [
                    (route().params as RouteParams).organisation,
                    (route().params as RouteParams).shop,
                    offer.slug])
        default:
            return ""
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
    <div class="pb-8 m-5 [container-type:inline-size]">
        <div class="space-y-4">
            <Message
                v-if="!data.family?.data.description || !data.family?.data.description_title || !data.family?.data.description_extra && actions"
                severity="error" closable>
                <template #icon>
                    <FontAwesomeIcon :icon="faInfoCircle" fixed-width />
                </template>
                <div class="ml-2">
                    <div class="flex gap-2 flex-wrap box-border">
                        <span v-if="!data.family?.data.description_title">{{ ctrans("Description Title is missing")
                            }}.</span>
                        <span v-if="!data.family?.data.description">{{ ctrans("Description is missing") }}.</span>
                        <span v-if="!data.family?.data.description_extra">{{ ctrans("Extra description is missing")
                            }}.</span>
                    </div>
                    {{ ctrans("Please") }}
                    <Link
                        @click="navigateTo"
                        class="underline font-bold">
                    {{ ctrans("add missing description fields") }}
                    </Link>.
                </div>
            </Message>
        </div>

        <FamilyPageScore v-if="data.page_score" :data="data.page_score" class="mt-4" />

        <div class="grid grid-cols-1 gap-4 [@container(min-width:44rem)]:grid-cols-[minmax(16rem,1fr)_minmax(0,2fr)] [@container(min-width:76rem)]:grid-cols-[minmax(17rem,5fr)_minmax(0,11fr)_minmax(18rem,4fr)] mt-4">
            <div class="min-w-0">
                <dd v-if="data.tags && data.tags.length > 0" class="font-medium flex flex-wrap gap-1 pb-3">
                    <span v-for="tag in data.tags" :key="tag.id" v-tooltip="'tag'"
                        class="px-2 py-0.5 rounded-full text-xs bg-green-50 border border-blue-100">
                        {{ tag.name }}
                    </span>
                </dd>
                <ProductCategoryCard subtle :data="data.family?.data"  />
            </div>

            <div class="min-w-0 offer">
                <SalesAnalysisTeaser :teaser="salesAnalysisTeaser" class="mb-4" />

                <div class="flex flex-wrap gap-4">
                    <SalesAnalyticsCompact v-if="salesData" :salesData="salesData" class="min-w-0 grow basis-[23rem]" />
                    <SalesAnalysisMovers :teaser="salesAnalysisTeaser" :breakdownRoute="breakdownRoute" class="min-w-0 grow-[2] basis-[22rem]" />
                </div>

                <template v-if="data.show_gr_vol">
                    <div class="mb-1 mt-4">
                        {{ ctrans("Active Gold Reward offer") }}:
                        <Link :href="offerRoute(data.gr_offer_data)" class="secondaryLink">
                            {{ data.gr_offer_data?.label }}
                        </Link>
                    </div>
                    <div class="flex items-center gap-x-2">
                        <FamilyOfferLabelDiscount :offer="data.gr_offer_data" :not-follow-master="data.follow_master_gr === false" />
                        <FontAwesomeIcon
                            v-if="data.follow_master_gr === false"
                            :icon="faStarfighter"
                            v-tooltip="ctrans('Not following master GR')"
                            class="text-xl text-red-500"
                            fixed-width
                            aria-hidden="true"
                        />
                    </div>
                </template>

                <FamilyBestSellers v-if="data.bestSellers" :data="data.bestSellers" class="mt-4" />
            </div>

            <div class="min-w-0 [@container(min-width:44rem)]:col-span-2 [@container(min-width:76rem)]:col-span-1 space-y-4">
                <!-- Product State Stats -->
                <ProductCategoryStats v-if="data.family?.data.stats" :stats="data.family?.data.stats" />

                <!-- Review Content -->
                <ReviewContent :data="data.family?.data"  />
            </div>
        </div>
    </div>
</template>

<style scoped>
.offer :deep(.background-primary) {
    background-color: #ff862f;
}

.offer :deep(.text-primary) {
    color:#ff862f;
}
</style>