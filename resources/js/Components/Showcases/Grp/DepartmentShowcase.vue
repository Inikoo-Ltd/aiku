<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome";
import { faInfoCircle } from "@fas";
import { faAlbumCollection } from "@fal";
import { library } from "@fortawesome/fontawesome-svg-core";
import { Link, router } from "@inertiajs/vue3";
import { ctrans } from "@/Composables/useTrans";
import ProductCategoryCard from "@/Components/ProductCategoryCard.vue";
import Message from "@/Components/Pure/Message.vue";
import ReviewContent from '@/Components/ReviewContent.vue';
import SalesAnalyticsCompact from '@/Components/Product/SalesAnalyticsCompact.vue';
import SalesAnalysisTeaser from '@/Components/SalesAnalysis/SalesAnalysisTeaser.vue';
import SalesAnalysisMovers from '@/Components/SalesAnalysis/SalesAnalysisMovers.vue';
import ProductCategoryStats from '@/Components/Product/ProductCategoryStats.vue';
import FamilyPageScore from '@/Components/Catalogue/FamilyPageScore.vue'
import { faExternalLink } from '@far';
import { routeType } from "@/types/route"

library.add(faAlbumCollection);
const props = defineProps<{
    data: {
        webpage_url?: string;
        has_webpage?: boolean;
        page_score?: any;
        department: {
            name: string;
            description: string;
            image: Array<string>;
            url_master: any;
            translation_box: {
                title: string
                save_route: routeType
            }
            description_title: string
            description_extra: string
            stats: any
        };
        routeList: {
            collectionRoute: any;
            collections_route: any;
        };
        routes: {
            attach_collections_route: any;
            detach_collections_route: any;
        };
        collections: {
            data: Array<{
                id: number;
                name: string;
                description: string;
                image: Array<string>;
            }>;
        };
    };
    salesData?: object;
    salesAnalysisTeaser?: object;
    breakdownRoute?: (row: { id: number; slug: string | null }) => string | null;
}>();

const navigateTo = () => {
    const routeParams = route().params;
    router.visit(route("grp.org.shops.show.catalogue.departments.edit", {
        ...routeParams,
        section: 1
    }));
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
                v-if="!data.department.description || !data.department.description_title || !data.department.description_extra"
                severity="error" closable>
                <template #icon>
                    <FontAwesomeIcon :icon="faInfoCircle" fixed-width />
                </template>
                <div class="ml-2">
                    <div class="flex gap-2 flex-wrap box-border">
                        <span v-if="!data.department.description_title">{{ ctrans("Description Title is missing")
                        }}.</span>
                        <span v-if="!data.department.description">{{ ctrans("Description is missing") }}.</span>
                        <span v-if="!data.department.description_extra">{{ ctrans("Extra description is missing")
                        }}.</span>
                    </div>
                    {{ ctrans("Please") }}
                    <Link @click="navigateTo()" class="underline font-bold cursor-pointer">
                    {{ ctrans("add missing description fields") }}
                    </Link>.
                </div>
            </Message>
        </div>

        <FamilyPageScore v-if="data.page_score" :data="data.page_score" class="mt-4" />

        <div class="grid grid-cols-1 gap-4 [@container(min-width:44rem)]:grid-cols-[minmax(16rem,1fr)_minmax(0,2fr)] [@container(min-width:76rem)]:grid-cols-[minmax(17rem,5fr)_minmax(0,11fr)_minmax(18rem,4fr)] mt-4">
            <div class="min-w-0">
                <ProductCategoryCard subtle :data="data.department" />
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
                <ProductCategoryStats v-if="data.department.stats" :stats="data.department.stats" />

                <!-- Review Content -->
                <ReviewContent :data="data.department" />
            </div>
        </div>
    </div>
</template>
