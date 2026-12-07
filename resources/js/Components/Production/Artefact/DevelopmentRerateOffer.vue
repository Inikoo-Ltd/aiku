<script setup lang="ts">
import { ref } from "vue"
import { router } from "@inertiajs/vue3"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans, ctransChoice } from "@/Composables/useTrans"

const props = defineProps<{
    offer: { sessions: number, hours: number, route: { name: string, parameters: any } }
}>()

const isRerating = ref(false)
const rerateError = ref<string | null>(null)

const rerateAsDevelopment = () => {
    rerateError.value = null
    router.post(route(props.offer.route.name, props.offer.route.parameters), {}, {
        preserveScroll: true,
        onStart: () => isRerating.value = true,
        onFinish: () => isRerating.value = false,
        onError: (errors) => rerateError.value = Object.values(errors).join(" "),
    })
}
</script>

<template>
    <div class="mx-4 mt-3 flex flex-wrap items-center gap-2 rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800">
        <span>{{ ctransChoice(':count session (:hours h) on this product, in pay weeks not yet locked, was paid by speed. Pay it as development?|:count sessions (:hours h) on this product, in pay weeks not yet locked, were paid by speed. Pay them as development?', offer.sessions, { hours: offer.hours }) }}</span>
        <Button type="secondary" size="xs" :label="ctrans('Pay as development')" :loading="isRerating" @click="rerateAsDevelopment" />
        <span v-if="rerateError" class="text-xs text-red-700">{{ rerateError }}</span>
    </div>
</template>
