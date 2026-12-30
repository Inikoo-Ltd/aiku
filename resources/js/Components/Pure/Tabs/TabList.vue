<script setup lang="ts">
import { ref } from "vue"
import { useResizeObserver } from "@vueuse/core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faChevronLeft, faChevronRight } from "@far"
import { moveFocus } from "@/Composables/rovingFocus"
import { ctrans } from "@/Composables/useTrans"

const viewport = ref<HTMLElement | null>(null)
const list = ref<HTMLElement | null>(null)
const hasEarlierTabs = ref(false)
const hasLaterTabs = ref(false)

const measure = () => {
    if (!viewport.value) {
        return
    }
    const { scrollLeft, scrollWidth, clientWidth } = viewport.value
    const scrolled = Math.abs(scrollLeft)
    hasEarlierTabs.value = scrolled > 1
    hasLaterTabs.value = scrolled < scrollWidth - clientWidth - 1
}

useResizeObserver([viewport, list], measure)

const scrollTabs = (steps: 1 | -1) => {
    if (!viewport.value) {
        return
    }
    const readingDirection = getComputedStyle(viewport.value).direction === "rtl" ? -1 : 1
    viewport.value.scrollBy({ left: steps * readingDirection * viewport.value.clientWidth * 0.7, behavior: "smooth" })
}

const onKeydown = (event: KeyboardEvent) => {
    const tabs = Array.from(list.value?.querySelectorAll<HTMLElement>("[role='tab']:not(:disabled)") ?? [])
    moveFocus(event, tabs, { next: "ArrowRight", previous: "ArrowLeft" })
}
</script>

<template>
    <div class="app-tablist">
        <button v-if="hasEarlierTabs" type="button" tabindex="-1" class="app-tablist-nav-button app-tablist-prev-button" :aria-label="ctrans('Previous')" @click="scrollTabs(-1)">
            <FontAwesomeIcon :icon="faChevronLeft" fixed-width aria-hidden="true" />
        </button>
        <div ref="viewport" class="app-tablist-content" @scroll.passive="measure">
            <div ref="list" class="app-tablist-tab-list" role="tablist" @keydown="onKeydown">
                <slot />
            </div>
        </div>
        <button v-if="hasLaterTabs" type="button" tabindex="-1" class="app-tablist-nav-button app-tablist-next-button" :aria-label="ctrans('Next')" @click="scrollTabs(1)">
            <FontAwesomeIcon :icon="faChevronRight" fixed-width aria-hidden="true" />
        </button>
    </div>
</template>
