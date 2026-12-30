<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faTrophy, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"

library.add(faTrophy, faTimes)

const props = defineProps<{
    supplierProductId: number
    stockId: number
    code: string
    supplierName: string | null
    supplierSlug?: string | null
    preferOthersIn: { id: number, code: string, supplier_code: string | null, supplier_slug?: string | null, keeps_own?: boolean }[]
}>()

const emits = defineEmits<{
    (e: "saved"): void
}>()

const isDialogOpen = ref(false)
const keepOrganisationIds = ref<number[]>([])
const isSaving = ref(false)
const error = ref<string | null>(null)

function open() {
    error.value = null
    keepOrganisationIds.value = props.preferOthersIn.filter((organisation) => organisation.keeps_own).map((organisation) => organisation.id)
    if (props.preferOthersIn.length) {
        isDialogOpen.value = true
        return
    }
    save()
}

function save() {
    isSaving.value = true
    error.value = null
    router.patch(
        route("grp.models.stock.supplier_product.set_preferred", [props.stockId, props.supplierProductId]),
        { keep_organisation_ids: keepOrganisationIds.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                isDialogOpen.value = false
                emits("saved")
            },
            onError: (errors) => (error.value = Object.values(errors).flat().join(" ") || ctrans("The preferred supplier could not be changed.")),
            onFinish: () => (isSaving.value = false),
        }
    )
}
</script>

<template>
    <span class="inline-flex flex-col">
        <button
            type="button"
            class="inline-flex items-center gap-1 whitespace-nowrap text-xs text-gray-500 outline-none hover:text-gray-900 focus-visible:text-gray-900 focus-visible:underline"
            :disabled="isSaving"
            data-track="action:supplier_product_set_preferred"
            @click="open">
            <FontAwesomeIcon icon="fal fa-trophy" fixed-width aria-hidden="true" />
            {{ ctrans("Set as preferred") }}
        </button>
        <span v-if="error && !isDialogOpen" class="text-xs text-red-600">{{ error }}</span>

        <Dialog v-model:visible="isDialogOpen" modal :header="ctrans('Preferred supplier for :code', { code })" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
            <p class="text-sm text-gray-700">
                <a v-if="supplierSlug" :href="route('grp.supply-chain.suppliers.show', [supplierSlug])" target="_blank" rel="noopener" class="font-semibold text-gray-900 hover:underline">{{ supplierName ?? code }}</a>
                <span v-else class="font-semibold">{{ supplierName ?? code }}</span>
                {{ ctrans("becomes the preferred supplier in every organisation that buys this product from it.") }}
            </p>
            <p class="mt-3 text-sm text-gray-700">{{ ctrans("Tick any organisation that should stay with its current supplier:") }}</p>
            <div class="mt-2 space-y-2">
                <label v-for="organisation in preferOthersIn" :key="organisation.id" class="flex items-center gap-2 text-sm">
                    <Checkbox v-model="keepOrganisationIds" :value="organisation.id" />
                    <span v-if="organisation.supplier_code">
                        {{ ctrans("Keep") }}
                        <a v-if="organisation.supplier_slug" :href="route('grp.supply-chain.suppliers.show', [organisation.supplier_slug])" target="_blank" rel="noopener" class="font-semibold text-gray-900 hover:underline" @click.stop>{{ organisation.supplier_code }}</a>
                        <span v-else class="font-semibold">{{ organisation.supplier_code }}</span>
                        {{ ctrans("in :organisation", { organisation: organisation.code }) }}
                    </span>
                    <span v-else>{{ ctrans("Keep their own in :organisation", { organisation: organisation.code }) }}</span>
                </label>
            </div>
            <p v-if="error" class="mt-3 text-xs text-red-600">{{ error }}</p>
            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isDialogOpen = false">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <Button type="primary" full :label="ctrans('Set as preferred')" :loading="isSaving" @click="save">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-trophy" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </div>
            </template>
        </Dialog>
    </span>
</template>
