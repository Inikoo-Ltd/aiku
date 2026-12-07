<script setup lang="ts">
import { offerEndAt } from "@/Composables/useOffers"

import Button from '@/Components/Elements/Buttons/Button.vue'
import Modal from '@/Components/Utils/Modal.vue'
import { ref, computed, watch } from 'vue'
import PureMultiselectInfiniteScroll from '../Pure/PureMultiselectInfiniteScroll.vue'
import { InputNumber, RadioButton, DatePicker } from 'primevue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { ctrans } from '@/Composables/useTrans'
import InformationIcon from '../Utils/InformationIcon.vue'
import { notify } from '@kyvg/vue3-notification'
import { router } from '@inertiajs/vue3'
import PureInput from '../Pure/PureInput.vue'
import axios from 'axios'

const props = defineProps<{
    shop_data: {
        id: number
        slug: string
        currency_code: string
        organisation: string
        offercampaign: string
        default_dates?: {
            start: string
        }
    }
}>()

const isOpenModal = ref(false)

const offerLabel = ref('')
const typeOffer = ref('quantity')
const offerQtyItems = ref<number | null>(null)
const offerAmount = ref<number | null>(0)
const discountPercentage = ref<number | null>(null)
const offerProductId = ref<number | null>(null)
const dateType = ref<'permanent' | 'interval'>('permanent')
const startDate = ref<Date | null>(null)
const endTime = ref<Date | null>(null)
const endDate = ref<Date | null>(null)

const isLoadingSubmit = ref(false)

const today = new Date(new Date().setHours(0, 0, 0, 0))

function formatDate(date: Date | null) {
    if (!date) return null

    const year = date.getFullYear()
    const month = String(date.getMonth() + 1).padStart(2, '0')
    const day = String(date.getDate()).padStart(2, '0')

    return `${year}-${month}-${day}`
}

const productFetchRoute = {
    name: 'grp.json.shop.products_including_not_for_sale',
    parameters: {
        shop: (route().params as any).shop
    }
}

const submitProductOffer = () => {
    isLoadingSubmit.value = true

    axios.post(
        route('grp.models.product_offer.store', {
            shop: props.shop_data.id,
        }),
        {
            name: offerLabel.value,
            type: typeOffer.value,
            product_id: offerProductId.value,
            trigger_data_item_quantity: offerQtyItems.value != null ? Math.floor(offerQtyItems.value) : null,
            trigger_data_item_amount: offerAmount.value,
            percentage_off: discountPercentage.value != null ? discountPercentage.value / 100 : null,
            duration: dateType.value,
            start_at: formatDate(startDate.value),
            end_at: dateType.value === 'interval' ? offerEndAt(formatDate(endDate.value), endTime.value) : null
        }
    )
        .then((response) => {
            notify({
                title: ctrans("Success"),
                text: ctrans("Successfully submit the data"),
                type: "success"
            })
            resetForm()
            isOpenModal.value = false

            router.visit(route('grp.org.shops.show.discounts.campaigns.offer.show', {
                organisation: props.shop_data.organisation,
                shop: props.shop_data.slug,
                offerCampaign: props.shop_data.offercampaign,
                offer: response.data.slug
            }))
        })
        .catch((error) => {
            const errors = error.response?.data?.errors || {}
            const errMsg = Object.values(errors).join('. ') || ctrans("Failed to submit the data, please try again")
            notify({
                title: ctrans("Something went wrong"),
                text: errMsg,
                type: "error"
            })
        })
        .finally(() => {
            isLoadingSubmit.value = false
        })
}

const resetForm = () => {
    offerLabel.value = ''
    typeOffer.value = 'quantity'
    offerQtyItems.value = null
    offerAmount.value = 0
    discountPercentage.value = null
    offerProductId.value = null
    dateType.value = 'permanent'
    startDate.value = props.shop_data.default_dates?.start ? new Date(props.shop_data.default_dates.start) : today
    endDate.value = null
    endTime.value = null
}

const isFormInvalid = computed(() => {

    if (!offerProductId.value) return true

    if (!offerLabel.value) return true

    if (!discountPercentage.value) return true

    if (typeOffer.value === 'quantity' && !offerQtyItems.value) {
        return true
    }

    if (typeOffer.value === 'amount' && !offerAmount.value) {
        return true
    }

    if (!startDate.value) return true

    if (dateType.value === 'interval' && !endDate.value) return true

    return false
})

watch(typeOffer, (val) => {
    if (val === 'quantity') {
        offerAmount.value = null
    } else if (val === 'amount') {
        offerQtyItems.value = null
    }
})

watch(dateType, (val) => {
    if (val === 'permanent') {
        endDate.value = null
        endTime.value = null
    }
})

resetForm();
</script>

<template>
    <div>
        <Button :label="ctrans('Create Product Offer')" @click="isOpenModal = true; resetForm();" icon="fas fa-badge-percent" />

        <Modal :isOpen="isOpenModal" width="w-full max-w-2xl" @close="isOpenModal = false; resetForm();">
            <div class="p-1 space-y-3">
                <h2 class="text-2xl font-bold mb-4 text-center">{{ ctrans('Create Product Offer') }}</h2>

                <div class="space-y-2">
                    <label for="amount" class="font-medium mb-2 flex items-center gap-x-1">
                        <FontAwesomeIcon icon="fas fa-asterisk" class="font-light text-xs text-red-400 align-middle" fixed-width />

                        {{ ctrans('Offer name') }}:
                    </label>


                    <PureInput v-model="offerLabel" :placeholder="ctrans('Enter offer name')" />

                </div>

                <div class="space-y-2">
                    <label for="amount" class="font-medium mb-2 flex items-center gap-x-1">
                        <FontAwesomeIcon icon="fas fa-asterisk" class="font-light text-xs text-red-400 align-middle" fixed-width />

                        {{ ctrans('Select product') }}:
                    </label>


                    <PureMultiselectInfiniteScroll v-model="offerProductId"  labelProp="name" :fetchRoute="productFetchRoute" placeholder="Select product" valueProp="id" :required="true">
                        <template #singlelabel="{ value }">
                            <div class="w-full text-left pl-4 leading-4 truncate mr-2">
                                {{ value.code }}
                                <span class="text-sm text-gray-400">({{ value.name }})</span>
                                <span class="text-sm text-gray-400"> · {{ ctrans('Stock') }}: {{ value.stock ?? 0 }}</span>
                            </div>
                        </template>

                        <template #option="{ option, isSelected }">
                            <div class="flex w-full items-center justify-between gap-x-2">
                                <div>
                                    {{ option.code }}
                                    <span class="text-sm"
                                        :class="isSelected(option) ? 'text-indigo-200' : 'text-gray-400'">({{ option.name }})</span>
                                </div>
                                <span class="text-sm whitespace-nowrap"
                                    :class="isSelected(option) ? 'text-indigo-200' : 'text-gray-400'">
                                    {{ ctrans('Stock') }}: {{ option.stock ?? 0 }}
                                </span>
                            </div>
                        </template>
                    </PureMultiselectInfiniteScroll>

                </div>

                <div class="space-y-2">
                    <div class="font-medium mb-2 flex items-center gap-x-1">
                        <FontAwesomeIcon icon="fas fa-asterisk" class="font-light text-xs text-red-400 align-middle" fixed-width />
                        {{ ctrans('Select offer type') }}:
                    </div>

                    <div class="flex items-center  xjustify-around gap-x-8">
                        <div class="space-y-2">
                            <div class="flex items-center gap-2">
                                <RadioButton v-model="typeOffer" inputId="type-quantity" name="quantity"
                                    value="quantity" size="small" />
                                <label for="type-quantity" class="cursor-pointer">
                                    {{ ctrans('By quantity') }}
                                    <InformationIcon :information="ctrans('Total quantities of the items')" />
                                </label>
                            </div>

                            <InputNumber v-model="offerQtyItems"
                                inputId="offer_quantity_item" :placeholder="ctrans('Enter number')"
                                :disabled="typeOffer !== 'quantity'" :min="0"
                                :suffix="' ' + ((offerQtyItems ?? 0) > 1 ? ctrans('items') : ctrans('item'))" />
                        </div>

                        <div class="space-y-2">
                            <div class="flex items-center gap-2">
                                <RadioButton v-model="typeOffer" inputId="type-amount" name="amount" value="amount"
                                    size="small" class="w-full" />
                                <label for="type-amount" class="cursor-pointer">{{ ctrans('By minimum amount')
                                }}</label>
                            </div>
                            <InputNumber v-model="offerAmount" inputId="offer_amount" mode="currency"
                                :currency="props.shop_data.currency_code" locale="en-US"
                                :disabled="typeOffer !== 'amount'" class="w-full" />
                        </div>
                    </div>
                </div>

                <!-- Section: Discount -->
                <div class="space-y-2">
                    <div class="font-medium mb-2 flex items-center gap-x-1">
                        <FontAwesomeIcon icon="fas fa-asterisk" class="font-light text-xs text-red-400 align-middle" fixed-width />
                        {{ ctrans('Discount') }}:
                    </div>


                    <InputNumber v-model="discountPercentage" inputId="offer_discount"
                        :placeholder="ctrans('Enter percentage')" suffix="%" :min="0" :max="100" class="w-full" />

                </div>

                <!-- Section: Offer Duration -->
                <div class="space-y-3">

                    <div class="font-medium flex items-center gap-x-1">
                        <FontAwesomeIcon icon="fas fa-asterisk" class="font-light text-xs text-red-400 align-middle" fixed-width />
                        {{ ctrans('Offer Duration') }}:
                    </div>

                    <div class="flex flex-wrap gap-4">
                        <label for="permanent"
                            class="flex items-center gap-2 px-3 py-2 rounded-lg border cursor-pointer transition-colors"
                            :class="dateType === 'permanent'
                                ? 'border-green-500 bg-green-50 text-green-700 font-semibold'
                                : 'border-gray-200 hover:border-gray-300'">
                            <RadioButton v-model="dateType" inputId="permanent" value="permanent" />
                            <span>{{ ctrans('Permanent') }}</span>
                        </label>

                        <label for="interval"
                            class="flex items-center gap-2 px-3 py-2 rounded-lg border cursor-pointer transition-colors"
                            :class="dateType === 'interval'
                                ? 'border-green-500 bg-green-50 text-green-700 font-semibold'
                                : 'border-gray-200 hover:border-gray-300'">
                            <RadioButton v-model="dateType" inputId="interval" value="interval" />
                            <span>{{ ctrans('Interval') }}</span>
                        </label>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Start Date -->
                        <div class="space-y-2">
                            <label class="font-medium mb-2 block">
                                <FontAwesomeIcon icon="fas fa-asterisk"
                                    class="font-light text-xs text-red-400 align-middle" fixed-width />
                                {{ ctrans('Start Date') }}
                                <InformationIcon
                                    :information="ctrans('If start date is empty, will start immediately')" />:
                            </label>

                            <DatePicker v-model="startDate" :minDate="today" showIcon dateFormat="yy-mm-dd" class="w-full"
                                :placeholder="ctrans('Select start date')" />
                        </div>

                        <!-- End Date (Only for Interval) -->
                        <div v-if="dateType === 'interval'" class="space-y-2">
                            <label class="font-medium mb-2 block">
                                {{ ctrans('End Date') }} <span class="text-red-500">*</span>
                                <InformationIcon
                                    :information="ctrans('If start date is empty, will start immediately')" />:
                            </label>

                            <DatePicker v-model="endDate" showIcon dateFormat="yy-mm-dd" class="w-full"
                                :minDate="startDate || undefined" :placeholder="ctrans('Select end date')" />
                            <DatePicker v-model="endTime" timeOnly hourFormat="24" :stepMinute="15" showClear class="w-full mt-2" :placeholder="ctrans('End of day')" />
                        </div>
                    </div>

                </div>

                <div class="mt-8 flex justify-end gap-x-4">
                    <Button @click="isOpenModal = false" type="cancel" />
                    <Button full icon="fad fa-save" :label="ctrans('Save')" @click="submitProductOffer"
                        :loading="isLoadingSubmit" :disabled="isFormInvalid">
                    </Button>
                </div>
            </div>
        </Modal>
    </div>
</template>
