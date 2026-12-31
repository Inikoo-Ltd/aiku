<script setup lang="ts">
import { computed } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faChevronDown, faChevronUp } from "@far"
import { accordionKey, accordionPanelKey } from "@/Composables/accordionContext"
import { injectRequired } from "@/Composables/injectRequired"

const { slots } = injectRequired(accordionKey)
const { isOpen, headerId, contentId, toggle } = injectRequired(accordionPanelKey)

const customIcon = computed(() => (isOpen.value ? slots.collapseicon : slots.expandicon))
</script>

<template>
    <button :id="headerId" type="button" class="app-accordionheader" :aria-expanded="isOpen" :aria-controls="contentId" @click="toggle">
        <slot />
        <component :is="customIcon" v-if="customIcon" />
        <FontAwesomeIcon v-else :icon="isOpen ? faChevronUp : faChevronDown" class="shrink-0 text-sm" fixed-width aria-hidden="true" />
    </button>
</template>
