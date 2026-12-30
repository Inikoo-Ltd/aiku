<script setup lang="ts">
import { computed, ref } from "vue"
import { router } from "@inertiajs/vue3"
import { faExternalLink } from "@fal"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import WorkflowSteps from "@/Components/DataDisplay/WorkflowSteps.vue"
import ProductSettingForm from "@/Components/Catalogue/ProductSetting/ProductSettingForm.vue"
import SeoReviewSuggestions from "@/Components/Catalogue/ProductSetting/SeoReviewSuggestions.vue"
import SeoWebmasterValidation from "@/Components/Catalogue/ProductSetting/SeoWebmasterValidation.vue"
import WebpageIssues from "@/Components/Catalogue/ProductSetting/WebpageIssues.vue"
import { productEditPageSections, productSettingActionsId, type MasterProductData, type ProductEditPageSection, type ShopProductSetting } from "@/Components/Catalogue/ProductSetting/types"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"

const props = defineProps<{
    data: {
        can_edit: boolean
        overview_route: routeType
        master: MasterProductData
        shop: ShopProductSetting
    }
}>()

const sectionFromUrl = new URLSearchParams(window.location.search).get("section")
const currentSection = ref<ProductEditPageSection>(productEditPageSections.find((section) => section === sectionFromUrl) ?? "page_setting")

const selectSection = (section: ProductEditPageSection) => {
    currentSection.value = section

    const url = new URL(window.location.href)
    url.searchParams.set("tab", "edit_page")
    url.searchParams.set("section", section)
    router.replace({ url: `${url.pathname}${url.search}`, preserveState: true, preserveScroll: true })
}

const subMenu = computed(() => {
    const issueCount = props.data.shop.audit?.issue_count || undefined

    return [
        { value: "page_setting" as ProductEditPageSection | "workshop", label: ctrans("Page setting"), help: ctrans("Edit the product's webpage content and the fields search engines read, such as the meta title and description. The preview beside it shows how search engines and social media show the page.") },
        ...(props.data.shop.webpage?.workshop_route ? [{ value: "workshop" as const, label: ctrans("Workshop"), icon: faExternalLink, help: ctrans("Opens the webpage editor in a new window, to change the layout and blocks of the page.") }] : []),
        { value: "seo_review" as const, label: ctrans("SEO reviews and suggestions"), help: ctrans("The SEO team reviews the page and writes suggested changes, then sends them to the webmaster.") },
        { value: "webmaster_validation" as const, label: ctrans("Webmaster validation"), help: ctrans("The webmaster implements the SEO team's suggestions one by one, then validates them to close the review.") },
        { value: "issues" as const, label: ctrans("Issues"), count: issueCount, tone: issueCount ? "red" as const : undefined, help: ctrans("Problems the site audit or Crawl page found on the live page, such as broken links, missing meta tags or an error response.") },
    ]
})

const onSelectSection = (section?: ProductEditPageSection | "workshop") => {
    if (section === "workshop") {
        openWorkshop()
    } else if (section) {
        selectSection(section)
    }
}

const openWorkshop = () => {
    const workshopRoute = props.data.shop.webpage?.workshop_route
    if (workshopRoute) {
        window.open(route(workshopRoute.name, workshopRoute.parameters), "_blank")
    }
}

const selectWorkflowStep = (stepKey: string) => selectSection(stepKey === "seo_review" ? "seo_review" : "webmaster_validation")

const goToOverview = () => router.visit(route(props.data.overview_route.name, props.data.overview_route.parameters))

const reloadEditPage = () => router.reload({ only: ["edit_page"] })
</script>

<template>
    <div class="space-y-4 p-4">
        <nav class="flex flex-wrap items-center gap-2 border-b border-gray-200 pb-2" :aria-label="ctrans('Edit page sections')">
            <SegmentedToggle :modelValue="currentSection" :options="subMenu" :ariaLabel="ctrans('Edit page sections')" @update:modelValue="onSelectSection" />
        </nav>

        <WorkflowSteps
            v-if="currentSection === 'seo_review' || currentSection === 'webmaster_validation'"
            :steps="data.shop.workflow.steps"
            :current="data.shop.workflow.current"
            :selectableKeys="['seo_review', 'suggestions_implemented']"
            @select="selectWorkflowStep"
        />

        <WebpageIssues
            v-if="currentSection === 'issues'"
            :audit="data.shop.audit ?? { last_crawl_at: null, issue_count: 0, issue_groups: [] }"
            :crawlRoute="data.shop.webpage?.crawl_route ?? null"
        />

        <div v-if="currentSection !== 'issues'" :id="productSettingActionsId" class="empty:hidden" />

        <div v-if="currentSection !== 'issues'">
            <ProductSettingForm
                v-if="currentSection === 'page_setting'"
                :master="data.master"
                :shop="data.shop"
                :canEdit="data.can_edit"
                @saved="reloadEditPage"
            />

            <template v-else-if="!data.shop.review">
                <div class="rounded-lg border border-gray-200 bg-white px-4 py-10 text-center text-sm text-gray-500">
                    {{ ctrans("This product has no webpage in the shop") }}
                </div>
            </template>

            <SeoReviewSuggestions
                v-else-if="currentSection === 'seo_review'"
                :review="data.shop.review"
                :canEdit="data.shop.can_edit_seo"
                :shopCode="data.shop.shop.code"
                :structuredDataSource="data.shop.webpage?.structured_data_source ?? null"
                :internalLinkRoute="data.shop.webpage?.internal_link_route"
                @sent="goToOverview"
            />

            <SeoWebmasterValidation
                v-else
                :review="data.shop.review"
                :internalLinkRoute="data.shop.webpage?.internal_link_route"
                @validated="goToOverview"
            />
        </div>
    </div>
</template>
