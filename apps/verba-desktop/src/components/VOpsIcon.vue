<script setup lang="ts">
import { computed, useId } from "vue"
import { faShoppingCart } from "@fal"
import { faShoppingCart as faShoppingCartSolid } from "@fas"

const props = defineProps<{ solid?: boolean }>()

const WIDER = 1.12
const maskId = `vops-open-basket-${useId()}`
const cart = computed(() => (props.solid ? faShoppingCartSolid : faShoppingCart).icon)
const width = computed(() => cart.value[0])
const height = computed(() => cart.value[1])
const cartPath = computed(() => cart.value[4] as string)
</script>

<template>
    <svg :viewBox="`0 0 ${width * WIDER} ${height}`" class="svg-inline--fa vops-icon" aria-hidden="true">
        <mask :id="maskId">
            <rect :width="width" :height="height" fill="white" />
            <rect x="150" y="56" :width="width - 150" height="48" fill="black" />
        </mask>
        <path fill="currentColor" :d="cartPath" :mask="`url(#${maskId})`" :transform="`scale(${WIDER} 1)`" />
        <path
            d="M224 18h220a30 30 0 0 1 30 30v104a30 30 0 0 1-30 30h-116l-58 48v-48h-46a30 30 0 0 1-30-30V48a30 30 0 0 1 30-30z"
            :fill="solid ? 'currentColor' : 'none'"
            stroke="currentColor"
            stroke-width="32"
            stroke-linejoin="round"
            transform="translate(36 0)"
        />
    </svg>
</template>

<style scoped>
.vops-icon {
    width: 1.25em;
    height: 1em;
    overflow: visible;
}
</style>
