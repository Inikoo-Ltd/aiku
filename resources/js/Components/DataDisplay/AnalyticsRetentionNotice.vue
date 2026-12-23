<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { Link } from "@inertiajs/vue3"
import { route } from "ziggy-js"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faInfoCircle } from "@fal"

library.add(faInfoCircle)

defineProps<{
    summary: string
    detail: string
}>()

const routeParams = route().params as Record<string, string>
const trafficHref = routeParams.shop && routeParams.website ? route("grp.org.shops.show.web.analytics.traffic", [routeParams.organisation, routeParams.shop, routeParams.website]) : null
</script>

<template>
    <div role="note" class="mx-4 mb-5 mt-4 flex items-start gap-3 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm">
        <FontAwesomeIcon icon="fal fa-info-circle" class="mt-0.5 shrink-0 text-[var(--app-accent-strong)]" fixed-width aria-hidden="true" />
        <p class="text-gray-700">
            <span class="font-medium text-gray-900">{{ summary }}</span>
            {{ detail }}
            <Link
                v-if="trafficHref"
                :href="trafficHref"
                class="font-medium text-[var(--app-accent-strong)] underline underline-offset-2 hover:text-[var(--app-accent-deep)] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--app-accent)]">
                {{ ctrans("See their daily totals on the Traffic page") }}
            </Link>
        </p>
    </div>
</template>
