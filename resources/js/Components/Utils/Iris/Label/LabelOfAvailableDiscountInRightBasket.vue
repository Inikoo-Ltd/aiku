<script setup lang='ts'>
import { getBestOffer } from "@/Composables/useOffers"
import { computed } from "vue"

type Offer = {
    id: number
    type: string
    [key: string]: any
}

const props = defineProps<{
    offers_data: {
        products_triggers_label: string
    } | null
}>()

</script>

<template>
    <span v-html="offers_data?.products_triggers_label">
        
    </span>
</template>