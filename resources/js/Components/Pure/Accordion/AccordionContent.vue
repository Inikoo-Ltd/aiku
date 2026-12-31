<script setup lang="ts">
import { accordionPanelKey } from "@/Composables/accordionContext"
import { injectRequired } from "@/Composables/injectRequired"

const { isOpen, headerId, contentId } = injectRequired(accordionPanelKey)
</script>

<template>
    <Transition name="app-collapsible">
        <section v-show="isOpen" :id="contentId" class="app-accordioncontent" :aria-labelledby="headerId">
            <div class="app-accordioncontent-wrapper">
                <div class="app-accordioncontent-content">
                    <slot />
                </div>
            </div>
        </section>
    </Transition>
</template>
