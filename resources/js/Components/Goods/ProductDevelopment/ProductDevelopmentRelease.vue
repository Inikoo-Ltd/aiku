<script setup lang="ts">
import { ref } from "vue"
import { router } from "@inertiajs/vue3"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faIndustry, faCheckCircle, faCircle, faCheck, faUndo } from "@fal"
library.add(faIndustry, faCheckCircle, faCircle, faCheck, faUndo)

const props = defineProps<{
    data: {
        can_tick: boolean
        route: routeType
        rows: { key: string, label: string, done: boolean, manual: boolean, missing: string[], by: string | null }[]
    }
}>()

const busy = ref<string | null>(null)
const error = ref<string | null>(null)

function tick(key: string, done: boolean) {
    router.patch(route(props.data.route.name, props.data.route.parameters), { key, done }, {
        preserveScroll: true,
        onStart: () => {
            busy.value = key
            error.value = null
        },
        onFinish: () => busy.value = null,
        onError: (errors) => error.value = Object.values(errors).join(" "),
    })
}
</script>

<template>
    <section id="pd-release" class="rounded-lg border border-gray-200 bg-white">
        <header class="flex items-center gap-2 border-b border-gray-100 px-4 py-2.5">
            <FontAwesomeIcon icon="fal fa-industry" class="text-gray-400" fixed-width aria-hidden="true" />
            <h3 class="flex-1 text-sm font-semibold text-gray-800">{{ ctrans("Release to production") }}</h3>
        </header>
        <ul class="divide-y divide-gray-100">
            <li v-for="row in data.rows" :key="row.key" class="flex items-center gap-3 px-4 py-2.5 text-sm">
                <FontAwesomeIcon :icon="row.done ? 'fal fa-check-circle' : 'fal fa-circle'" :class="row.done ? 'text-green-600' : 'text-amber-500'" fixed-width aria-hidden="true" />
                <div class="min-w-0 flex-1">
                    <div class="text-gray-800">{{ row.label }}</div>
                    <div v-if="row.missing.length" class="truncate text-xs text-gray-500" v-tooltip="row.missing.join(', ')">{{ ctrans("Missing: :skus", { skus: row.missing.join(", ") }) }}</div>
                    <div v-else-if="row.by" class="text-xs text-gray-500">{{ ctrans("Ticked by :user", { user: row.by }) }}</div>
                </div>
                <template v-if="row.manual && data.can_tick">
                    <Button v-if="!row.done" type="tertiary" size="xs" :label="ctrans('Done')" :loading="busy === row.key" @click="tick(row.key, true)">
                        <template #icon><FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button v-else type="tertiary" size="xs" :label="ctrans('Undo')" :loading="busy === row.key" @click="tick(row.key, false)">
                        <template #icon><FontAwesomeIcon icon="fal fa-undo" fixed-width aria-hidden="true" /></template>
                    </Button>
                </template>
            </li>
        </ul>
        <p v-if="error" class="border-t border-gray-100 px-4 py-2 text-xs text-red-600">{{ error }}</p>
        <p v-else class="border-t border-gray-100 px-4 py-2 text-xs text-gray-500">{{ ctrans("When every check is done, completing Release to production closes the development.") }}</p>
    </section>
</template>
