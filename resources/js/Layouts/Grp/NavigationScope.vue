<script setup lang='ts'>
import { menuTheme } from '@/Composables/useNavigationTheme'
import { layoutStructure } from '@/Composables/useLayoutStructure'
import { computed, inject, onMounted, onUnmounted, watch } from 'vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import NavigationSimple from '@/Layouts/Grp/NavigationSimple.vue'
import { Navigation } from '@/types/Navigation'
import { useProductionQueueCounts } from '@/Stores/productionQueueCounts'
import { useLocalStorage } from '@vueuse/core'
import { ctrans } from '@/Composables/useTrans'
import { library } from '@fortawesome/fontawesome-svg-core'
import { faChevronDown } from '@fal'

library.add(faChevronDown)

const props = defineProps<{
    navs: {
        [key: string]: Navigation
    }
    icon: string
    scope: string
    root: string
}>()

const layout = inject('layout', layoutStructure)

const isExpanded = useLocalStorage<boolean>(`navigationScopeExpanded:${props.root}`, true)

const toggleExpanded = () => {
    isExpanded.value = !isExpanded.value
}

const queueCounts = useProductionQueueCounts()
const isProduction = computed(() => props.root === 'grp.org.productions.show.')

const followCurrentProduction = () => {
    if (!isProduction.value) {
        return
    }

    const { organisation, production } = layout.currentParams ?? {}
    if (organisation && production) {
        queueCounts.watch(organisation, production)
    }
}

onMounted(followCurrentProduction)
watch(() => layout.currentParams, followCurrentProduction, { deep: true })
onUnmounted(() => {
    if (isProduction.value) {
        queueCounts.unwatch()
    }
})

const numberFor = (nav: Navigation): number | null => {
    if (!isProduction.value || !queueCounts.counts) {
        return null
    }

    if (nav.root === 'grp.org.productions.show.to_produce.') {
        return queueCounts.counts.to_produce
    }

    return nav.root === 'grp.org.productions.show.pre_pick.' ? queueCounts.counts.pre_pick : null
}

</script>

<template>
    <div class="flex flex-col relative isolate border border-white/20 rounded"
        :class="layout.leftSidebar.show ? 'px-1' : 'px-0'"
        xstyle="{ 'box-shadow': `0 0 0 1px ${layout.app.navigation_theme[1]}55` }">
        <button type="button"
            class="w-full flex items-center pt-2 pl-2.5 pr-1.5 pb-2 gap-x-1.5 cursor-pointer rounded hover:bg-white/5 focus:outline-none focus-visible:ring-1 focus-visible:ring-white/40"
            :style="{ color: menuTheme(layout.app.navigation_theme)[1] + '99' }"
            :aria-expanded="isExpanded"
            :title="isExpanded ? ctrans('Collapse') : ctrans('Expand')"
            @click="toggleExpanded">
            <FontAwesomeIcon :icon="icon" class='text-xxs' fixed-width aria-hidden='true' />
            <Transition name="slide-to-left">
                <div v-if="layout.leftSidebar.show" class="flex flex-1 items-center justify-between gap-x-1.5">
                    <span class="text-xs leading-none text-left">
                        {{ scope }}
                    </span>
                    <FontAwesomeIcon icon="fal fa-chevron-down" class="text-xxs transition-transform duration-200"
                        :class="isExpanded ? 'rotate-180' : ''" fixed-width aria-hidden="true" />
                </div>
            </Transition>
        </button>

        <div v-show="isExpanded">
            <div v-for="nav, navIndex in navs" :key="scope + navIndex" class="flex flex-col gap-y-1 mb-1">
                <NavigationSimple :nav="nav" :navKey="scope + 's'" :number="numberFor(nav)" />
            </div>
        </div>

        <Transition name="slide-to-right">
            <div v-if="layout.currentRoute.includes(root)" class="absolute inset-0 bg-black/20 rounded -z-10" />
        </Transition>
    </div>
</template>