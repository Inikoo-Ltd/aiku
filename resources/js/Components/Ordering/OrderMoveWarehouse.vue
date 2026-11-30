<!--
  -  Author: Raul Perusquia <raul@inikoo.com>
  -  Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  -  Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref } from "vue"
import { router } from "@inertiajs/vue3"
import { useConfirm } from "primevue/useconfirm"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faWarehouse } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"

type Move = { name: string, home: boolean, route: routeType }

defineProps<{
    data: { ships_from: string | null, moves: Move[] }
}>()

const confirm = useConfirm()
const error = ref<string | null>(null)
const loading = ref<string | null>(null)

const label = (move: Move) => move.home ? ctrans("Bring it back home") : ctrans("Dispatch from :warehouse", { warehouse: move.name })

const onMove = (move: Move) => {
    confirm.require({
        header: label(move),
        message: move.home
            ? ctrans("This order will ship from :warehouse again. The customer sees no difference.", { warehouse: move.name.replace(/\.$/, "") })
            : ctrans("This order will ship from :warehouse. The customer sees no difference.", { warehouse: move.name.replace(/\.$/, "") }),
        rejectProps: { label: ctrans("No") },
        acceptProps: { label: label(move) },
        accept: () => {
            router.patch(route(move.route.name, move.route.parameters), {}, {
                preserveScroll: true,
                onStart: () => {
                    error.value = null
                    loading.value = move.name
                },
                onError: (errors) => (error.value = errors?.cross_dispatch ?? Object.values(errors ?? {})[0] ?? ctrans("Could not send it, please try again")),
                onFinish: () => (loading.value = null),
            })
        },
    })
}
</script>

<template>
    <div class="m-3 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm text-gray-700">
        <div v-if="data.ships_from" class="flex items-center gap-2">
            <FontAwesomeIcon :icon="faWarehouse" class="text-gray-400" fixed-width aria-hidden="true" />
            {{ ctrans("Ships from :warehouse", { warehouse: data.ships_from }) }}
        </div>
        <Button
            v-for="move in data.moves"
            :key="move.name"
            type="tertiary"
            size="xs"
            :label="label(move)"
            :loading="loading === move.name"
            :disabled="loading !== null"
            @click="onMove(move)"
        />
        <div v-if="error" role="alert" class="text-xs text-red-600">{{ error }}</div>
    </div>
</template>
