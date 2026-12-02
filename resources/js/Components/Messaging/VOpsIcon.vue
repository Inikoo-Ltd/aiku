<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { useId } from "vue"
import { faShoppingCart } from "@fal"

const [width, height, , , cartPath] = faShoppingCart.icon
const maskId = `vops-open-basket-${useId()}`
const WIDER = 1.12
</script>

<template>
    <svg :viewBox="`0 0 ${width * WIDER} ${height}`" class="svg-inline--fa fa-fw inline-block shrink-0" aria-hidden="true">
        <mask :id="maskId">
            <rect :width="width" :height="height" fill="white" />
            <rect x="150" y="56" :width="width - 150" height="48" fill="black" />
        </mask>
        <path fill="currentColor" :d="cartPath as string" :mask="`url(#${maskId})`" :transform="`scale(${WIDER} 1)`" />
        <path
            d="M224 18h220a30 30 0 0 1 30 30v104a30 30 0 0 1-30 30h-116l-58 48v-48h-46a30 30 0 0 1-30-30V48a30 30 0 0 1 30-30z"
            fill="none"
            stroke="currentColor"
            stroke-width="32"
            stroke-linejoin="round"
            transform="translate(36 0)" />
    </svg>
</template>
