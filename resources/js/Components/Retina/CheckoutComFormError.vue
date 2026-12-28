<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faSyncAlt } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"

const reloadPage = () => window.location.reload()
</script>

<template>
    <div role="alert" class="flex flex-col items-center gap-y-4 rounded border border-red-300 bg-red-50 px-4 py-8 text-center text-sm font-normal text-red-700">
        <div>{{ ctrans("The card form could not load. Check your internet connection, or turn off your ad blocker for this page, and try again.") }}</div>
        <Button type="tertiary" :label="ctrans('Try again')" @click="reloadPage">
            <template #icon>
                <FontAwesomeIcon :icon="faSyncAlt" fixed-width aria-hidden="true" />
            </template>
        </Button>
    </div>
</template>
