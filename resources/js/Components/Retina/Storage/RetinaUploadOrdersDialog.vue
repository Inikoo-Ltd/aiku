<script setup lang="ts">
import { computed, ref } from "vue"
import { router } from "@inertiajs/vue3"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes, faUpload, faDownload, faFileSpreadsheet } from "@fal"
import { ctrans } from "@/Composables/useTrans"

interface UploadedOrder {
    order: string
    name: string
    postcode: string
    items: { code: string; name: string | null; quantity: number }[]
    problems: string[]
    created: string | null
}

const visible = ref(false)
const file = ref<File | null>(null)
const fileInput = ref<HTMLInputElement | null>(null)
const orders = ref<UploadedOrder[]>([])
const created = ref<string[] | null>(null)
const isLoading = ref(false)
const error = ref<string | null>(null)

const validOrders = computed(() => orders.value.filter((order) => !order.problems.length && order.items.length))

const open = () => {
    file.value = null
    orders.value = []
    created.value = null
    error.value = null
    visible.value = true
}

const send = async (confirm: boolean) => {
    if (!file.value) {
        return
    }

    const form = new FormData()
    form.append("file", file.value)
    form.append("confirm", confirm ? "1" : "0")

    isLoading.value = true
    error.value = null
    try {
        const response = await axios.post(route("retina.models.fulfilment-orders.upload"), form)
        orders.value = response.data.orders
        if (confirm) {
            created.value = response.data.created
            router.reload({ only: ["data"] })
        }
    } catch (e: any) {
        error.value = e?.response?.data?.message ?? ctrans("The file could not be read.")
    } finally {
        isLoading.value = false
    }
}

const onFileChosen = (event: Event) => {
    file.value = (event.target as HTMLInputElement).files?.[0] ?? null
    created.value = null
    send(false)
}
</script>

<template>
    <div class="inline-block">
    <Button type="tertiary" :label="ctrans('Upload orders')" @click="open">
        <template #icon>
            <FontAwesomeIcon :icon="faUpload" fixed-width aria-hidden="true" />
        </template>
    </Button>

    <Dialog v-model:visible="visible" modal :header="ctrans('Upload orders')" :style="{ width: '44rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div class="space-y-3 text-sm">
            <p class="text-gray-600">
                {{ ctrans("One line per product: order, sku, quantity, and the name, address, postcode and notes of the order. We choose the pallets.") }}
                <a :href="route('retina.models.fulfilment-orders.template')" class="whitespace-nowrap text-gray-600 underline hover:text-[var(--app-accent)]">
                    <FontAwesomeIcon :icon="faDownload" fixed-width aria-hidden="true" />
                    {{ ctrans("Download the template") }}
                </a>
            </p>

            <input ref="fileInput" type="file" accept=".csv,.xlsx,.xls,.txt" class="hidden" @change="onFileChosen" />
            <Button type="tertiary" full :label="file ? file.name : ctrans('Choose a CSV or Excel file')" @click="fileInput?.click()">
                <template #icon>
                    <FontAwesomeIcon :icon="faFileSpreadsheet" fixed-width aria-hidden="true" />
                </template>
            </Button>

            <div v-if="isLoading" class="flex justify-center py-4"><LoadingIcon /></div>
            <p v-if="error" class="text-xs text-red-600">{{ error }}</p>

            <p v-if="created?.length" class="text-green-700">
                <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                {{ ctrans(":count orders created: :references", { count: String(created.length), references: created.join(", ") }) }}
            </p>

            <table v-if="orders.length && !isLoading" class="w-full text-left">
                <thead class="whitespace-nowrap border-b text-xs text-gray-500">
                    <tr>
                        <th class="py-1 pr-2">{{ ctrans("Order") }}</th>
                        <th class="py-1 pr-2">{{ ctrans("Ship to") }}</th>
                        <th class="py-1 pr-2">{{ ctrans("Products") }}</th>
                        <th class="py-1">{{ ctrans("Status") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="order in orders" :key="order.order" class="border-b align-top">
                        <td class="whitespace-nowrap py-1 pr-2 font-medium">{{ order.order }}</td>
                        <td class="py-1 pr-2">{{ [order.name, order.postcode].filter(Boolean).join(", ") }}</td>
                        <td class="py-1 pr-2">
                            <div v-for="item in order.items" :key="item.code">
                                {{ item.quantity }} × <span class="whitespace-nowrap">{{ item.code }}</span>
                            </div>
                        </td>
                        <td class="py-1">
                            <span v-if="order.created" class="text-green-700">
                                <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />{{ ctrans("Created") }}: <span class="whitespace-nowrap">{{ order.created }}</span>
                            </span>
                            <span v-else-if="!order.problems.length" class="text-green-700">
                                <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />{{ ctrans("Ready") }}
                            </span>
                            <div v-else-if="created" class="text-xs font-medium text-red-600">{{ ctrans("Not created") }}</div>
                            <div v-for="problem in order.problems" :key="problem" class="text-xs text-red-600">{{ problem }}</div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="created ? ctrans('Close') : ctrans('Cancel')" @click="visible = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button
                    v-if="!created"
                    type="primary"
                    full
                    :label="ctrans('Create :count orders', { count: String(validOrders.length) })"
                    :loading="isLoading"
                    :disabled="!validOrders.length"
                    @click="send(true)"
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
