<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3"
import { useLayoutStore } from "@/Stores/layout"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import { PageHeadingTypes } from "@/types/PageHeading"
import { faCode, faFlask, faRocket, faSpinnerThird } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue"
import Tabs from "@/Components/Navigation/Tabs.vue"
import CiRunCard, { CiRunDetail, CiRunSummary } from "@/Components/DevOps/CiRunCard.vue"
import TestStats, { TestStatsData } from "@/Components/DevOps/TestStats.vue"
import CodeHealth, { CodeHealthData } from "@/Components/DevOps/CodeHealth.vue"

library.add(faCode, faFlask, faRocket, faSpinnerThird)

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    ciRuns: {
        deploy: CiRunDetail | null
        tests: CiRunDetail | null
        recent_deploys: CiRunSummary[]
        recent_tests: CiRunSummary[]
        usual_deploy_seconds: number | null
        usual_tests_seconds: number | null
        test_stats: TestStatsData
    }
    codeHealth?: CodeHealthData | null
}>()

const groupId = (useLayoutStore() as any).group?.id
let ciReloadTimer: ReturnType<typeof setTimeout> | undefined
const reloadCiRuns = () => {
    clearTimeout(ciReloadTimer)
    ciReloadTimer = setTimeout(() => router.reload({ only: ["ciRuns"] }), 500)
}
onMounted(() => groupId && window.Echo.private(`grp.${groupId}.devops.ci`).listen(".ci-run-updated", reloadCiRuns))
onBeforeUnmount(() => {
    clearTimeout(ciReloadTimer)
    if (groupId) {
        window.Echo.private(`grp.${groupId}.devops.ci`).stopListening(".ci-run-updated", reloadCiRuns)
    }
})

const isRunning = (run: CiRunDetail | null) => run && run.status !== "completed" && !run.conclusion ? run : null
const runningDeploy = computed(() => isRunning(props.ciRuns.deploy))
const runningTests = computed(() => isRunning(props.ciRuns.tests))
const spinning = { icon: "fal fa-spinner-third", iconClass: "animate-spin text-sky-500" }

const tabs = computed(() => ({
    deployments: runningDeploy.value
        ? {
            title: runningDeploy.value.deploy_total
                ? `${ctrans("Deploying")} ${runningDeploy.value.deploy_done}/${runningDeploy.value.deploy_total}`
                : ctrans("Deploying"),
            ...spinning,
        }
        : { title: ctrans("Deployments"), icon: "fal fa-rocket" },
    tests: runningTests.value ? { title: ctrans("Testing"), ...spinning } : { title: ctrans("Tests"), icon: "fal fa-flask" },
    code: { title: ctrans("Code health"), icon: "fal fa-code" },
}))
const requestedTab = new URLSearchParams(window.location.search).get("tab") ?? ""
const currentTab = ref<string>(["tests", "code"].includes(requestedTab) ? requestedTab : "deployments")
const changeTab = (tab: string | number) => {
    currentTab.value = String(tab)
    const url = new URL(window.location.href)
    url.searchParams.set("tab", currentTab.value)
    window.history.replaceState(window.history.state, "", url)
}

watch(currentTab, (tab) => {
    if (tab === "code" && !props.codeHealth) {
        router.reload({ only: ["codeHealth"] })
    }
}, { immediate: true })
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <Tabs :current="currentTab" :navigation="tabs" @update:tab="changeTab" />

    <div class="p-4">
        <div v-if="currentTab === 'deployments'" class="mb-6 max-w-4xl">
            <CiRunCard :title="ctrans('Production deploy')" :run="ciRuns.deploy" :recent="ciRuns.recent_deploys" :usual-seconds="ciRuns.usual_deploy_seconds" />
        </div>
        <div v-if="currentTab === 'tests'" class="mb-6 max-w-4xl space-y-4">
            <TestStats :stats="ciRuns.test_stats" />
            <CiRunCard :title="ctrans('Tests on main')" :run="ciRuns.tests" :recent="ciRuns.recent_tests" :usual-seconds="ciRuns.usual_tests_seconds" />
        </div>
        <template v-if="currentTab === 'code'">
            <CodeHealth v-if="codeHealth" :health="codeHealth" class="mb-6 max-w-5xl" />
            <div v-else class="mb-6 max-w-5xl space-y-4" aria-busy="true">
                <div class="skeleton h-72 rounded-lg" />
                <div class="skeleton h-72 rounded-lg" />
            </div>
        </template>
    </div>
</template>
