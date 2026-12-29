<!--
  - Author Louis Perez
  - Created on 15-10-2026-19h-30m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { computed, onMounted, provide, ref, watch } from "vue"
import { Head, router, usePage } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import ProductDevelopmentTabs from "@/Components/Goods/ProductDevelopment/ProductDevelopmentTabs.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { capitalize } from "@/Composables/capitalize"
import { useTabChange } from "@/Composables/tab-change"
import { revealElement } from "@/Composables/useRevealElement"
import { productDevelopmentMentionables } from "@/Components/Goods/ProductDevelopment/productDevelopmentMentionables"
import { ctrans } from "@/Composables/useTrans"
import { PageHeadingTypes } from "@/types/PageHeading"
import { routeType } from "@/types/route"
import type { Navigation } from "@/types/Tabs"
import ProductDevelopmentActivity from "@/Components/Goods/ProductDevelopment/ProductDevelopmentActivity.vue"
import ProductDevelopmentActivityOrder from "@/Components/Goods/ProductDevelopment/ProductDevelopmentActivityOrder.vue"
import ProductDevelopmentSidePanel from "@/Components/Goods/ProductDevelopment/ProductDevelopmentSidePanel.vue"
import ProductDevelopmentHeaderMeta from "@/Components/Goods/ProductDevelopment/ProductDevelopmentHeaderMeta.vue"
import ProductDevelopmentStageStrip from "@/Components/Goods/ProductDevelopment/ProductDevelopmentStageStrip.vue"
import ProductDevelopmentRoleCards from "@/Components/Goods/ProductDevelopment/ProductDevelopmentRoleCards.vue"
import ProductDevelopmentFinalApproval from "@/Components/Goods/ProductDevelopment/ProductDevelopmentFinalApproval.vue"
import ProductDevelopmentRelease from "@/Components/Goods/ProductDevelopment/ProductDevelopmentRelease.vue"
import ProductDevelopmentWaitingOn from "@/Components/Goods/ProductDevelopment/ProductDevelopmentWaitingOn.vue"
import ProductDevelopmentPushPrompt from "@/Components/Goods/ProductDevelopment/ProductDevelopmentPushPrompt.vue"
import ProductDevelopmentBrief from "@/Components/Goods/ProductDevelopment/ProductDevelopmentBrief.vue"
import ProductDevelopmentProducts from "@/Components/Goods/ProductDevelopment/ProductDevelopmentProducts.vue"
import ProductDevelopmentCompliance from "@/Components/Goods/ProductDevelopment/ProductDevelopmentCompliance.vue"
import ProductDevelopmentComments from "@/Components/Goods/ProductDevelopment/ProductDevelopmentComments.vue"
import ProductDevelopmentTasks from "@/Components/Goods/ProductDevelopment/ProductDevelopmentTasks.vue"
import ProductDevelopmentFiles from "@/Components/Goods/ProductDevelopment/ProductDevelopmentFiles.vue"
import ProductDevelopmentDesign from "@/Components/Goods/ProductDevelopment/ProductDevelopmentDesign.vue"
import ProductDevelopmentFormulation from "@/Components/Goods/ProductDevelopment/ProductDevelopmentFormulation.vue"
import ProductDevelopmentBuyersList from "@/Components/Goods/ProductDevelopment/ProductDevelopmentBuyersList.vue"
import ProductDevelopmentCosting from "@/Components/Goods/ProductDevelopment/ProductDevelopmentCosting.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPlayCircle, faPauseCircle, faCheckCircle, faBan, faSparkles, faPaintBrush, faTag, faLightbulbOn, faClipboard, faAtom, faShieldCheck, faPencilRuler, faPaperclip, faTasks, faClock, faLock, faArrowRight, faPencil, faCalculator } from "@fal"
library.add(faPlayCircle, faPauseCircle, faCheckCircle, faBan, faSparkles, faPaintBrush, faTag, faLightbulbOn, faClipboard, faAtom, faShieldCheck, faPencilRuler, faPaperclip, faTasks, faClock, faLock, faArrowRight, faPencil, faCalculator)

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    header: any
    overview: {
        strip: any[]
        roles: any[]
        products: any[]
        waiting_on: any[]
    }
    stageMove: {
        can_move: boolean
        reason: string | null
        is_allowed: boolean
        is_done: boolean
        next_label: string
        route: routeType & { method: string }
    }
    tabs: {
        current: string
        navigation: Navigation
    }
    brief?: object
    products?: object
    formulation?: object
    buyers_list?: object
    costing?: object
    compliance?: object
    design?: object
    activity?: object
    files?: object
    tasks?: object
    comments: any
    recentActivity: any[]
    push?: { public_key: string, profile_route: routeType } | null
    reminders: { route: routeType, last_sent: { at: string, by: string, roles: string[] } | null } | null
    finalApproval: InstanceType<typeof ProductDevelopmentFinalApproval>["$props"]["data"] | null
    release: InstanceType<typeof ProductDevelopmentRelease>["$props"]["data"] | null
    editor: any
    canEditStageDates: boolean
}>()

const currentTab = ref(props.tabs.current)
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)

/** From "Waiting on": opens the tab the field lives on and brings the field into view. */
function jumpTo({ tab, target }: { tab: string, target: string }) {
    if (currentTab.value !== tab) {
        handleTabUpdate(tab)
    }
    revealElement(target)
}

/**
 * A notification can name what to bring into view: a field (?tab=products&focus=pd-check-12) or a comment, with the
 * artwork or trial run whose discussion holds it (?tab=design&artwork=3&comment=12).
 */
const linkParameters = new URLSearchParams(window.location.search)
const linkedId = (name: string) => Number(linkParameters.get(name)) || null
const linked = ref({ artwork: linkedId("artwork"), sample: linkedId("sample") })

watch(currentTab, () => linked.value = { artwork: null, sample: null })

onMounted(() => {
    const focus = linkParameters.get("focus")
    const comment = linkedId("comment")
    if (focus && /^pd-check-\d+$/.test(focus)) {
        revealElement(focus)
    } else if (comment) {
        revealElement(`pd-comment-${comment}`)
    }
})

const myId = (usePage().props.auth as { user?: { id: number } } | undefined)?.user?.id

provide(productDevelopmentMentionables, computed(() => (props.comments?.mentionables ?? []).filter((person) => person.id !== myId)))

const tabExtras = computed<Record<string, unknown>>(() => {
    const extras: Record<string, Record<string, unknown>> = {
        brief: { editor: props.editor },
        design: { linkedArtworkId: linked.value.artwork },
        formulation: { linkedSampleId: linked.value.sample },
    }

    return extras[currentTab.value] ?? {}
})

const component = computed(() => {
    const components: Record<string, any> = {
        brief: ProductDevelopmentBrief,
        products: ProductDevelopmentProducts,
        formulation: ProductDevelopmentFormulation,
        buyers_list: ProductDevelopmentBuyersList,
        compliance: ProductDevelopmentCompliance,
        design: ProductDevelopmentDesign,
        costing: ProductDevelopmentCosting,
        files: ProductDevelopmentFiles,
        tasks: ProductDevelopmentTasks,
        activity: ProductDevelopmentActivity,
    }

    return components[currentTab.value]
})

const moving = ref(false)
const moveError = ref<string | null>(null)

function openEditPage() {
    const target: routeType = props.header.edit_route
    router.visit(route(target.name, target.parameters))
}
const isOpen = computed(() => ["active", "on_hold"].includes(props.header.status?.value))
const recentOrder = ref<"newest" | "oldest">("newest")
const commentOrder = ref<"newest" | "oldest">("newest")

function moveToNextStage() {
    router.patch(route(props.stageMove.route.name, props.stageMove.route.parameters), {}, {
        preserveScroll: true,
        onStart: () => {
            moving.value = true
            moveError.value = null
        },
        onFinish: () => moving.value = false,
        onError: (errors) => moveError.value = Object.values(errors).join(" "),
    })
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template #otherBefore>
            <div v-if="(editor && isOpen) || (!stageMove.is_done && stageMove.is_allowed)" class="flex flex-col items-end gap-1">
                <div class="flex items-center gap-2">
                    <Button v-if="editor && isOpen" type="transparent" :tooltip="ctrans('Edit')" :aria-label="ctrans('Edit')" @click="openEditPage">
                        <template #icon><FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button
                        v-if="!stageMove.is_done && stageMove.is_allowed"
                        type="primary"
                        :icon="stageMove.can_move ? 'fal fa-arrow-right' : 'fal fa-lock'"
                        :label="ctrans('Move to :stage', { stage: stageMove.next_label })"
                        :disabled="!stageMove.can_move"
                        :loading="moving"
                        :tooltip="!stageMove.can_move ? stageMove.reason ?? undefined : undefined"
                        class="disabled:cursor-not-allowed disabled:opacity-50"
                        @click="moveToNextStage"
                    />
                </div>
                <span v-if="!stageMove.is_done && stageMove.is_allowed && !stageMove.can_move && stageMove.reason" class="text-xs text-amber-700">{{ stageMove.reason }}</span>
                <span v-if="moveError" class="text-xs text-red-600">{{ moveError }}</span>
            </div>
        </template>
    </PageHeading>

    <ProductDevelopmentHeaderMeta :header="header" />
    <ProductDevelopmentStageStrip :segments="overview.strip" :canEditDates="canEditStageDates" />
    <ProductDevelopmentRoleCards :roles="overview.roles" @jump="jumpTo" />

    <div class="grid gap-4 px-4 pb-6 md:px-6" :class="currentTab === 'costing' ? 'min-[2000px]:grid-cols-[minmax(0,1fr)_20rem]' : 'lg:grid-cols-[minmax(0,1fr)_20rem]'">
        <div class="min-w-0 space-y-3">
            <ProductDevelopmentTabs :current="currentTab" :navigation="tabs.navigation" @update:tab="handleTabUpdate" />
            <div :class="['products', 'compliance', 'brief', 'design', 'costing'].includes(currentTab) ? '' : 'overflow-hidden rounded-lg border border-gray-200 bg-white'">
                <component :is="component" :data="props[currentTab as keyof typeof props]" :tab="currentTab" v-bind="tabExtras" />
            </div>
        </div>

        <aside class="space-y-4">
            <ProductDevelopmentPushPrompt v-if="push" :push="push" />
            <ProductDevelopmentRelease v-if="release" :data="release" />
            <ProductDevelopmentFinalApproval v-if="finalApproval" :data="finalApproval" />
            <ProductDevelopmentWaitingOn v-if="header.status?.value !== 'cancelled'" :rows="overview.waiting_on" :reminders="reminders" @jump="jumpTo" />
            <ProductDevelopmentSidePanel :title="ctrans('Comments')">
                <template #actions>
                    <ProductDevelopmentActivityOrder v-model="commentOrder" />
                </template>
                <ProductDevelopmentComments :data="comments" :order="commentOrder" />
            </ProductDevelopmentSidePanel>
            <ProductDevelopmentSidePanel :title="ctrans('Recent activity')">
                <template #actions>
                    <ProductDevelopmentActivityOrder v-model="recentOrder" />
                </template>
                <div class="max-h-[28rem] overflow-y-auto [scrollbar-width:thin]">
                    <ProductDevelopmentActivity :data="recentActivity" :order="recentOrder" compact />
                </div>
            </ProductDevelopmentSidePanel>
        </aside>
    </div>
</template>
