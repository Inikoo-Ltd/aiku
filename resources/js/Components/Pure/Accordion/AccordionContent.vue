<script setup lang="ts">
import { inject } from "vue"
import { accordionPanelKey } from "@/Composables/accordionContext"

const { isOpen, headerId, contentId } = inject(accordionPanelKey)!
</script>

<template>
    <Transition name="app-collapsible">
        <div v-show="isOpen" :id="contentId" role="region" class="app-accordioncontent" :aria-labelledby="headerId">
            <div class="app-accordioncontent-wrapper">
                <div class="app-accordioncontent-content">
                    <slot />
                </div>
            </div>
        </div>
    </Transition>
</template>
