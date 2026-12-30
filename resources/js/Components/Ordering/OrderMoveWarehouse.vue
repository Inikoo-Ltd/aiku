<!--
  -  Author: Raul Perusquia <raul@inikoo.com>
  -  Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  -  Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref } from "vue"
import { router } from "@inertiajs/vue3"
import { useConfirm } from "@/Composables/useConfirm"
import Dialog from "@/Components/Utils/Dialog.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import Image from "@common/Components/Image.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faWarehouse, faTimes, faCheck, faBoxes, faImage } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"

type Move = { name: string, home: boolean, route: routeType }
type LineMove = { name: string, transaction_ids: number[], lines: { id: number, code: string, name: string, quantity: number, image_thumbnail: Record<string, string> | null }[], route: routeType }

defineProps<{
    data: { ships_from: string | null, moves: Move[], line_moves?: LineMove[] }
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

const lineMove = ref<LineMove | null>(null)
const selectedLines = ref<number[]>([])
const lineError = ref<string | null>(null)
const lineLoading = ref(false)

const openLineMove = (move: LineMove) => {
    lineMove.value = move
    selectedLines.value = []
    lineError.value = null
}

const onMoveLines = () => {
    if (!lineMove.value) {
        return
    }
    router.patch(route(lineMove.value.route.name, lineMove.value.route.parameters), { transaction_ids: selectedLines.value }, {
        preserveScroll: true,
        onStart: () => {
            lineError.value = null
            lineLoading.value = true
        },
        onSuccess: () => (lineMove.value = null),
        onError: (errors) => (lineError.value = errors?.cross_dispatch ?? Object.values(errors ?? {})[0] ?? ctrans("Could not send them, please try again")),
        onFinish: () => (lineLoading.value = false),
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
        <Button
            v-for="move in data.line_moves ?? []"
            :key="'lines-' + move.name"
            type="tertiary"
            size="xs"
            data-track="action:move-lines-to-warehouse"
            :label="ctrans('Send some lines from :warehouse', { warehouse: move.name })"
            :disabled="loading !== null"
            @click="openLineMove(move)"
        >
            <template #icon>
                <FontAwesomeIcon :icon="faBoxes" fixed-width aria-hidden="true" />
            </template>
        </Button>
        <div v-if="error" role="alert" class="text-xs text-red-600">{{ error }}</div>

        <Dialog
            :visible="lineMove !== null"
            modal
            :header="lineMove ? ctrans('Send some lines from :warehouse', { warehouse: lineMove.name }) : ''"
            :style="{ width: '32rem' }"
            :closable="!lineLoading"
            @update:visible="(visible: boolean) => { if (!visible) lineMove = null }"
        >
            <p class="mb-3 text-sm text-gray-600">
                {{ ctrans("The lines you tick go to a new order of the same customer, shipped from there with no shipping charge. The customer gets a second parcel and a second invoice.") }}
            </p>
            <div class="flex justify-end border-b border-gray-200 pb-1 text-xs font-semibold whitespace-nowrap text-gray-500">{{ ctrans("Quantity") }}</div>
            <ul class="max-h-80 divide-y divide-gray-100 overflow-y-auto">
                <li v-for="line in lineMove?.lines ?? []" :key="line.id" class="flex items-center gap-3 py-2 text-sm">
                    <Checkbox v-model="selectedLines" :inputId="'line-' + line.id" :value="line.id" />
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded border border-gray-200 bg-gray-50">
                        <Image v-if="line.image_thumbnail" :src="line.image_thumbnail" :alt="line.code" class="h-10 w-10" />
                        <FontAwesomeIcon v-else :icon="faImage" class="text-gray-300" fixed-width aria-hidden="true" />
                    </div>
                    <label :for="'line-' + line.id" class="flex min-w-0 flex-1 items-baseline gap-2">
                        <span class="whitespace-nowrap font-medium">{{ line.code }}</span>
                        <span class="truncate text-gray-500">{{ line.name }}</span>
                    </label>
                    <span class="whitespace-nowrap tabular-nums">{{ line.quantity }}</span>
                </li>
            </ul>
            <div v-if="lineError" role="alert" class="mt-2 text-xs text-red-600">{{ lineError }}</div>
            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" :disabled="lineLoading" @click="lineMove = null">
                        <template #icon>
                            <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <Button
                        type="primary"
                        full
                        :label="selectedLines.length === 1 ? ctrans('Send 1 line') : ctrans('Send :count lines', { count: selectedLines.length })"
                        :loading="lineLoading"
                        :disabled="!selectedLines.length || lineLoading"
                        @click="onMoveLines"
                    >
                        <template #icon>
                            <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </div>
            </template>
        </Dialog>
    </div>
</template>
