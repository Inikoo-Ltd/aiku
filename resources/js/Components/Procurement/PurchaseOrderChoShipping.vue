<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 16 Dec 2026, Mijas, Spain
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref } from "vue"
import { router } from "@inertiajs/vue3"
import axios from "axios"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Dialog from "primevue/dialog"
import InputText from "primevue/inputtext"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import Textarea from "primevue/textarea"
import { routeType } from "@/types/route"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faShip, faPencil, faPlus } from "@fal"
library.add(faShip, faPencil, faPlus)

export interface ChoShippingDelivery {
    key: string
    reference: string | null
    shipping_agent: string | null
    tracking_number: string | null
    shipping_quote: number | string | null
    shipping_note: string | null
    tracking_field: "tracking_number" | "parcel_reference"
    has_quote: boolean
    update_route: routeType | null
}

export interface ChoShipping {
    currency_code: string
    deliveries: ChoShippingDelivery[]
}

const props = defineProps<{
    shipping: ChoShipping
    size?: "xs" | "md"
}>()

const locale = useLocaleStore()

const isLink = (value: string | null): boolean => !!value && /^https?:\/\/\S+$/i.test(value.trim())
// Any carrier: search the number, the carrier's own page is the first result.
const trackingUrl = (delivery: ChoShippingDelivery): string => {
    const tracking = (delivery.tracking_number ?? "").trim()
    if (isLink(tracking)) {
        return tracking
    }

    return `https://www.google.com/search?q=${encodeURIComponent([delivery.shipping_agent, tracking, "tracking"].filter(Boolean).join(" "))}`
}
const hasShipping = (delivery: ChoShippingDelivery): boolean =>
    !!(delivery.shipping_agent || delivery.tracking_number || delivery.shipping_quote != null || delivery.shipping_note)

const editing = ref<ChoShippingDelivery | null>(null)
const form = ref({ shipping_agent: "", tracking_number: "", shipping_quote: null as number | null, shipping_note: "" })
const errors = ref<Record<string, string>>({})
const isSaving = ref(false)

const openEdit = (delivery: ChoShippingDelivery) => {
    editing.value = delivery
    errors.value = {}
    form.value = {
        shipping_agent: delivery.shipping_agent ?? "",
        tracking_number: delivery.tracking_number ?? "",
        shipping_quote: delivery.shipping_quote == null || delivery.shipping_quote === "" ? null : Number(delivery.shipping_quote),
        shipping_note: delivery.shipping_note ?? "",
    }
}

const save = async () => {
    if (!editing.value?.update_route) {
        return
    }
    isSaving.value = true
    errors.value = {}
    const entry = editing.value
    try {
        await axios.patch(route(entry.update_route!.name, entry.update_route!.parameters), {
            shipping_agent: form.value.shipping_agent.trim() || null,
            [entry.tracking_field]: form.value.tracking_number.trim() || null,
            ...(entry.has_quote ? { shipping_quote: form.value.shipping_quote } : {}),
            shipping_note: form.value.shipping_note.trim() || null,
        })
        editing.value = null
        router.reload({ only: ["stages"] })
    } catch (error: any) {
        const fieldErrors = error?.response?.data?.errors ?? {}
        errors.value = Object.fromEntries(Object.entries(fieldErrors).map(([field, messages]) => [field === entry.tracking_field ? "tracking_number" : field, Array.isArray(messages) ? String(messages[0]) : String(messages)]))
        if (!Object.keys(errors.value).length) {
            errors.value = { form: error?.response?.data?.message || ctrans("Something went wrong") }
        }
    } finally {
        isSaving.value = false
    }
}

const quote = (delivery: ChoShippingDelivery): string => String(locale.currencyFormat(props.shipping.currency_code, Number(delivery.shipping_quote)))
</script>

<template>
    <div class="space-y-1.5 text-xs">
        <div v-for="delivery in shipping.deliveries" :key="delivery.key" class="space-y-0.5">
            <div v-if="shipping.deliveries.length > 1" class="font-medium text-gray-500">{{ delivery.reference }}</div>
            <dl v-if="hasShipping(delivery)" class="space-y-0.5">
                <div v-if="delivery.shipping_agent" class="flex justify-between gap-2">
                    <dt class="whitespace-nowrap text-gray-500">{{ ctrans("Shipping company") }}</dt>
                    <dd class="min-w-0 break-words text-right text-gray-700">{{ delivery.shipping_agent }}</dd>
                </div>
                <div v-if="delivery.tracking_number" class="flex justify-between gap-2">
                    <dt class="whitespace-nowrap text-gray-500">{{ ctrans("Tracking") }}</dt>
                    <dd class="min-w-0 text-right">
                        <a :href="trackingUrl(delivery)" target="_blank" rel="noopener noreferrer" class="break-all text-gray-700 underline hover:text-gray-900" @click.stop>
                            {{ isLink(delivery.tracking_number) ? ctrans("Track") : delivery.tracking_number }}
                        </a>
                    </dd>
                </div>
                <div v-if="delivery.shipping_quote != null && delivery.shipping_quote !== ''" class="flex justify-between gap-2">
                    <dt class="whitespace-nowrap text-gray-500">{{ ctrans("Shipping quote") }}</dt>
                    <dd class="text-right tabular-nums text-gray-700">{{ quote(delivery) }}</dd>
                </div>
                <div v-if="delivery.shipping_note" class="whitespace-pre-line text-gray-600">{{ delivery.shipping_note }}</div>
            </dl>
            <Button
                v-if="delivery.update_route"
                type="tertiary"
                :size="size ?? 'xs'"
                full
                :label="hasShipping(delivery) ? ctrans('Edit shipping') : ctrans('Add shipping')"
                @click.stop="openEdit(delivery)"
            >
                <template #icon>
                    <FontAwesomeIcon :icon="hasShipping(delivery) ? 'fal fa-pencil' : 'fal fa-ship'" class="text-gray-500" fixed-width aria-hidden="true" />
                </template>
            </Button>
        </div>
    </div>

    <Dialog
        :visible="!!editing"
        modal
        dismissableMask
        :header="ctrans('Shipping') + (editing && shipping.deliveries.length > 1 ? ' · ' + editing.reference : '')"
        :style="{ width: '26rem', maxWidth: 'calc(100vw - 2rem)' }"
        :draggable="false"
        @update:visible="(visible: boolean) => !visible && (editing = null)"
    >
        <form v-if="editing" class="space-y-3 text-sm" @submit.prevent="save">
            <label class="block">
                <span class="mb-1 block text-gray-700">{{ ctrans("Shipping company") }}</span>
                <InputText v-model="form.shipping_agent" class="w-full" size="small" maxlength="255" autofocus />
                <span v-if="errors.shipping_agent" class="mt-0.5 block text-xs text-red-600">{{ errors.shipping_agent }}</span>
            </label>
            <label class="block">
                <span class="mb-1 block text-gray-700">{{ ctrans("Tracking number or link") }}</span>
                <InputText v-model="form.tracking_number" class="w-full" size="small" maxlength="255" />
                <span v-if="errors.tracking_number" class="mt-0.5 block text-xs text-red-600">{{ errors.tracking_number }}</span>
            </label>
            <label v-if="editing.has_quote" class="block">
                <span class="mb-1 block text-gray-700">{{ ctrans("Shipping quote") }}</span>
                <InputNumber
                    v-model="form.shipping_quote"
                    class="w-full"
                    inputClass="w-full"
                    size="small"
                    mode="currency"
                    :currency="shipping.currency_code"
                    :min="0"
                    :minFractionDigits="0"
                    :maxFractionDigits="2"
                />
                <span v-if="errors.shipping_quote" class="mt-0.5 block text-xs text-red-600">{{ errors.shipping_quote }}</span>
            </label>
            <label class="block">
                <span class="mb-1 block text-gray-700">{{ ctrans("Note") }}</span>
                <Textarea v-model="form.shipping_note" class="w-full" rows="3" autoResize maxlength="2000" />
                <span v-if="errors.shipping_note" class="mt-0.5 block text-xs text-red-600">{{ errors.shipping_note }}</span>
            </label>
            <p class="text-xs text-gray-500">
                <template v-if="editing.has_quote">{{ ctrans("Upload the quote document from the Clean Hand Over stage.") }}</template>
                <template v-else>{{ ctrans("Copied to the stock delivery when it is made, where the quote amount is entered. Upload the quote document from the Clean Hand Over stage.") }}</template>
            </p>
            <p v-if="errors.form" class="text-xs text-red-600">{{ errors.form }}</p>
            <div class="flex justify-end gap-2">
                <Button type="tertiary" :label="ctrans('Cancel')" @click="editing = null" />
                <Button type="tertiary" :label="ctrans('Save')" :loading="isSaving" @click="save" />
            </div>
        </form>
    </Dialog>
</template>
