<script setup lang="ts">
import { computed } from "vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCompressAlt, faExpandAlt } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ctrans } from "@/Composables/useTrans"
import { isVerbaFull } from "@/Composables/useVerbaFull"

library.add(faCompressAlt, faExpandAlt)

const label = computed(() => (isVerbaFull.value ? ctrans("Show the side bars") : ctrans("Full view: hide the side bars")))
</script>

<template>
    <div class="hidden md:block">
        <button
            type="button"
            class="flex h-7 items-center rounded-md px-2 text-xs ring-1 focus:outline-none focus:ring-2 focus:ring-[var(--app-accent)]"
            :class="isVerbaFull ? 'bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)] ring-[var(--app-accent-muted)]' : 'text-gray-500 ring-gray-300 hover:bg-gray-200'"
            :aria-label="label"
            :aria-pressed="isVerbaFull"
            v-tooltip.bottom="label"
            @click="isVerbaFull = !isVerbaFull">
            <FontAwesomeIcon :icon="isVerbaFull ? 'fal fa-compress-alt' : 'fal fa-expand-alt'" fixed-width aria-hidden="true" />
        </button>
    </div>
</template>

<style>
@media (min-width: 768px) {
    html.verba-full :is(#leftSidebar, #messagingSidebar, .verba-full-hidden) {
        display: none !important;
    }

    html.verba-full #grp_app > main {
        margin-inline: 0 !important;
    }

    html.verba-full :is(#topbar_grp, #grp_footer) {
        padding-right: 0 !important;
    }

    html.verba-full .verba-full-edge {
        right: 0 !important;
    }
}
</style>
